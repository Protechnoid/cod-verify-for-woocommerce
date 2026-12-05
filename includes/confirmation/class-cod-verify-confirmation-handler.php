<?php
/**
 * Confirmation Handler
 *
 * Handles COD order confirmation requests.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Confirmation Handler class.
 */
class COD_Verify_Confirmation_Handler {

	/**
	 * Token Manager instance.
	 *
	 * @var COD_Verify_Token_Manager
	 */
	private COD_Verify_Token_Manager $token_manager;

	/**
	 * Order Auto Cancel instance.
	 *
	 * Used to temporarily detach the generic
	 * woocommerce_order_status_changed exit-listener around this
	 * class's own Pending Confirmation -> Processing transition, so a
	 * genuine customer confirmation never has its token metadata wiped
	 * by the listener meant for external/manual status changes.
	 *
	 * @var COD_Verify_Order_Auto_Cancel
	 */
	private COD_Verify_Order_Auto_Cancel $order_auto_cancel;

	/**
	 * Heading of the status page being rendered, used for the browser
	 * tab / document title.
	 *
	 * @var string
	 */
	private string $page_title = '';

	/**
	 * Constructor.
	 *
	 * @param COD_Verify_Token_Manager     $token_manager     Token manager instance.
	 * @param COD_Verify_Order_Auto_Cancel $order_auto_cancel Order auto cancel instance.
	 */
	public function __construct(
		COD_Verify_Token_Manager $token_manager,
		COD_Verify_Order_Auto_Cancel $order_auto_cancel
	) {

		$this->token_manager     = $token_manager;
		$this->order_auto_cancel = $order_auto_cancel;
	}

	/**
	 * Handle confirmation request.
	 *
	 * @return void
	 */
	public function handle_confirmation_request(): void {

		if ( ! COD_Verify_Helper::is_plugin_enabled() ) {
			return;
		}

		// Only handle frontend requests.
		if ( is_admin() ) {
			return;
		}

		// Only process verification URLs.
		//
		// These are public customer-facing verification URLs, so a
		// WordPress nonce is not applicable. The secure verification
		// token provides authentication for the request.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public verification URL uses the secure order token instead of a WordPress nonce.
		if ( ! isset( $_GET['cod_verify_order_id'], $_GET['cod_verify_token'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public verification URL uses the secure order token instead of a WordPress nonce.
		$order_id = absint( $_GET['cod_verify_order_id'] );

		$token = sanitize_text_field(
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public verification URL uses the secure order token instead of a WordPress nonce.
			wp_unslash( $_GET['cod_verify_token'] )
		);

		$order = wc_get_order( $order_id );

		// Ensure the order exists.
		if ( ! $order ) {
			$this->render_template( 'invalid_order' );
		}

		// Ensure the order is still waiting for confirmation. Checked
		// first, ahead of token mechanics: this is the authoritative
		// signal for whether verification still applies at all, and
		// covers a status change invalidating the token (see
		// COD_Verify_Order_Auto_Cancel::handle_pending_confirmation_exit())
		// with an accurate, status-aware message rather than a generic
		// "invalid token" result.
		if ( COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM !== $order->get_status() ) {
			$this->log_stale_link_note( $order );
			$this->render_template( 'invalid_status', $order );
		}

		// Validate the verification token.
		$stored_token = $this->token_manager->get_token( $order );

		// An invalidated token is stored as an empty string, and
		// hash_equals( '', '' ) is true - so reject empty values outright
		// rather than relying on the expiry check further down.
		if ( '' === $stored_token || '' === $token || ! hash_equals( $stored_token, $token ) ) {
			$this->render_template( 'invalid_token', $order );
		}

		// Prevent the same verification link from being used twice.
		if ( $this->token_manager->is_token_used( $order ) ) {
			$this->render_template( 'already_confirmed', $order );
		}

		// Ensure the verification link has not expired.
		if ( $this->token_manager->is_token_expired( $order ) ) {
			$this->render_template( 'expired', $order );
		}

		// Opening the link only shows a "Confirm my order" page; the order
		// is confirmed when the customer submits that form. Email security
		// scanners (e.g. Outlook Safe Links) open every link in a message
		// automatically - confirming on a plain GET would let them confirm
		// orders the customer never verified.
		if ( ! $this->is_confirm_submission( $order ) ) {
			$this->render_template( 'confirm_prompt', $order );
		}

		// Mark the verification token as used.
		// Saved together with the status change to Processing below.
		$this->token_manager->mark_token_used( $order, false );

		// Store the confirmation timestamp.
		$order->update_meta_data(
			COD_Verify_Helper::META_CONFIRMED_AT,
			time()
		);

		$order->update_meta_data(
			COD_Verify_Helper::META_CONFIRMED_VIA,
			'link'
		);

		// Add an internal order note.
		$order->add_order_note(
			__(
				'Customer confirmed the COD order via the verification link.',
				'cod-verify-for-woocommerce'
			)
		);

		// Move the order to Processing.
		//
		// This transition is the customer's own successful verification,
		// not an external/manual status change - so the generic exit
		// listener (which invalidates the token for external changes)
		// is temporarily detached around this specific call. This keeps
		// _cod_verify_token and _cod_verify_token_expires intact as a record of what
		// was actually used to confirm, while _cod_verify_token_used remains
		// the sole, truthful signal that the customer confirmed.
		remove_action(
			'woocommerce_order_status_changed',
			array( $this->order_auto_cancel, 'handle_pending_confirmation_exit' ),
			10
		);

		try {

			$order->update_status(
				'processing',
				__(
					'Order confirmed by customer via verification link.',
					'cod-verify-for-woocommerce'
				)
			);

		} finally {

			add_action(
				'woocommerce_order_status_changed',
				array( $this->order_auto_cancel, 'handle_pending_confirmation_exit' ),
				10,
				4
			);
		}

		// Clean up the now-stale scheduled auto-cancel job. This is
		// always safe and always correct to do here - the order is
		// confirmed, so it should never be auto-cancelled. This is
		// deliberately separate from token invalidation: the listener
		// above was detached specifically to preserve the token as a
		// record of what confirmed the order, but the scheduled job
		// itself has no such reason to be kept around.
		$this->order_auto_cancel->unschedule_auto_cancel( $order->get_id() );

		// Notify other plugin components that the order has been confirmed.
		do_action(
			'cod_verify_order_confirmed',
			$order
		);

		$this->render_template(
			'success',
			$order
		);
	}

	/**
	 * Whether the current request is the customer submitting the
	 * "Confirm my order" form for this order.
	 *
	 * The secure order token in the URL is what authenticates the
	 * customer; the nonce only guards the form itself. A missing or
	 * stale nonce (e.g. the page was left open for a day) simply shows
	 * the confirmation page again with a fresh form.
	 *
	 * @param WC_Order $order Order being confirmed.
	 *
	 * @return bool
	 */
	private function is_confirm_submission( WC_Order $order ): bool {

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

		if ( 'POST' !== $method || empty( $_POST['cod_verify_confirm'] ) || empty( $_POST['cod_verify_confirm_nonce'] ) ) {
			return false;
		}

		return (bool) wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['cod_verify_confirm_nonce'] ) ),
			'cod_verify_confirm_' . $order->get_id()
		);
	}

	/**
	 * Log an order note when a customer clicks a verification link
	 * for an order that is no longer in Pending Confirmation.
	 *
	 * Gives the merchant an audit trail if a customer reports a
	 * "broken" or "expired" link after the order's status changed.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return void
	 */
	private function log_stale_link_note( WC_Order $order ): void {

		$order->add_order_note(
			sprintf(
				/* translators: %s: current order status label. */
				__(
					'Customer clicked the verification link, but the order status had already changed to "%s". No action was taken.',
					'cod-verify-for-woocommerce'
				),
				wc_get_order_status_name( $order->get_status() )
			)
		);
	}

	/**
	 * Build a status-aware title/message/icon set for a stale
	 * verification link, based on what the order's current status
	 * actually is.
	 *
	 * The title is included here (not hardcoded in render_template())
	 * so it always stays in sync with the message and icon - e.g. a
	 * processing/completed order gets the reassuring "Order Already
	 * Processing" title alongside its success icon and message,
	 * instead of the alarming "Invalid Order Status" title that only
	 * fits the genuine invalid/generic case.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return array{title: string, message: string, icon: string}
	 */
	private function get_status_aware_result( WC_Order $order ): array {

		switch ( $order->get_status() ) {

			case 'cancelled':
				return array(
					'title'   => __( 'Order Cancelled', 'cod-verify-for-woocommerce' ),
					'message' => __( 'This order has been cancelled and no longer needs confirmation.', 'cod-verify-for-woocommerce' ),
					'icon'    => 'info',
				);

			case 'processing':
			case 'completed':
				return array(
					'title'   => __( 'Order Already Processing', 'cod-verify-for-woocommerce' ),
					'message' => __( 'Good news — this order is already being processed. No action needed.', 'cod-verify-for-woocommerce' ),
					'icon'    => 'success',
				);

			default:
				return array(
					'title'   => __( 'Invalid Order Status', 'cod-verify-for-woocommerce' ),
					'message' => __( 'This link is no longer valid for this order.', 'cod-verify-for-woocommerce' ),
					'icon'    => 'error',
				);
		}
	}

	/**
	 * Render confirmation status template.
	 *
	 * @param string        $status Confirmation status.
	 * @param WC_Order|null $order  Order object.
	 *
	 * @return void
	 */
	private function render_template(
		string $status,
		?WC_Order $order = null
	): void {

		$page_title = '';
		$message    = '';
		$icon       = '';

		switch ( $status ) {

			case 'success':
				$page_title = __( 'Order Confirmed', 'cod-verify-for-woocommerce' );
				$message    = __( 'Thank you! Your Cash on Delivery order has been confirmed successfully.', 'cod-verify-for-woocommerce' );
				$icon       = 'success';
				break;

			case 'invalid_order':
				$page_title = __( 'Invalid Order', 'cod-verify-for-woocommerce' );
				$message    = __( 'The requested order could not be found.', 'cod-verify-for-woocommerce' );
				$icon       = 'error';
				break;

			case 'invalid_status':
				$status_result = $this->get_status_aware_result( $order );
				$page_title    = $status_result['title'];
				$message       = $status_result['message'];
				$icon          = $status_result['icon'];
				break;

			case 'invalid_token':
				$page_title = __( 'Invalid Verification Link', 'cod-verify-for-woocommerce' );
				$message    = __( 'The verification link is invalid.', 'cod-verify-for-woocommerce' );
				$icon       = 'error';
				break;

			case 'already_confirmed':
				$page_title = __( 'Already Confirmed', 'cod-verify-for-woocommerce' );
				$message    = __( 'This order has already been confirmed.', 'cod-verify-for-woocommerce' );
				$icon       = 'info';
				break;

			case 'expired':
				$page_title = __( 'Verification Link Expired', 'cod-verify-for-woocommerce' );
				$message    = __( 'This verification link has expired.', 'cod-verify-for-woocommerce' );
				$icon       = 'error';
				break;

			case 'confirm_prompt':
				$page_title = __( 'Confirm Your Order', 'cod-verify-for-woocommerce' );
				$message    = __( 'Please confirm that you placed this Cash on Delivery order. We will start processing it as soon as you confirm.', 'cod-verify-for-woocommerce' );
				$icon       = 'info';
				break;
		}

		// Read by the template: show the confirmation form instead of the
		// "Continue Shopping" button.
		$show_confirm_form = 'confirm_prompt' === $status && $order instanceof WC_Order;

		nocache_headers();

		// Ask page-caching plugins (WP Rocket, LiteSpeed Cache, W3 Total
		// Cache, etc.) not to cache this page - it is unique per order and
		// its content depends on the order's current state.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by caching plugins.
		}

		// Rank Math and Yoast render their own robots meta tag independently
		// of WordPress core, so we redirect their output to noindex/nofollow
		// instead of adding a second, competing meta tag alongside theirs.
		add_filter( 'rank_math/frontend/robots', array( $this, 'force_noindex_robots_array' ), 999 );
		add_filter( 'wpseo_robots_array', array( $this, 'force_noindex_robots_array' ), 999 );

		// Only output our own tag when no SEO plugin is present to render one
		// via the filters above.
		if ( ! defined( 'RANK_MATH_VERSION' ) && ! defined( 'WPSEO_VERSION' ) ) {
			add_action( 'wp_head', array( $this, 'output_noindex_meta' ), 1 );
		}

		// Use the status heading as the document title. The URL is the
		// home page plus query args, so without this the browser tab
		// would just show the site's home page title. Rank Math and Yoast
		// build their own <title>, so they're filtered too.
		$this->page_title = $page_title;

		add_filter( 'document_title_parts', array( $this, 'filter_document_title_parts' ), 999 );
		add_filter( 'rank_math/frontend/title', array( $this, 'filter_seo_plugin_title' ), 999 );
		add_filter( 'wpseo_title', array( $this, 'filter_seo_plugin_title' ), 999 );

		require COD_VERIFY_PLUGIN_PATH . 'templates/confirmation-status.php';

		exit;
	}

	/**
	 * Set the core document title to "{status heading} - {site name}".
	 *
	 * @param array $parts Document title parts.
	 *
	 * @return array
	 */
	public function filter_document_title_parts( $parts ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by the filter signature; the parts are replaced entirely.

		return array(
			'title' => $this->page_title,
			'site'  => get_bloginfo( 'name', 'display' ),
		);
	}

	/**
	 * Replace the title Rank Math / Yoast would output with
	 * "{status heading} {separator} {site name}".
	 *
	 * @return string
	 */
	public function filter_seo_plugin_title(): string {

		/** This filter is documented in wp-includes/general-template.php */
		$separator = apply_filters( 'document_title_separator', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, applied here exactly as WordPress core does.

		return sprintf(
			'%1$s %2$s %3$s',
			$this->page_title,
			$separator,
			get_bloginfo( 'name', 'display' )
		);
	}

	/**
	 * Force a robots directives array to noindex/nofollow.
	 *
	 * Used with Rank Math's `rank_math/frontend/robots` filter and Yoast's
	 * `wpseo_robots_array` filter, both of which expect an associative
	 * array such as array( 'index' => 'index', 'follow' => 'follow', ... ).
	 *
	 * @param mixed $robots Existing robots directives array from the SEO plugin.
	 *
	 * @return array Modified robots directives array.
	 */
	public function force_noindex_robots_array( $robots ): array {

		if ( ! is_array( $robots ) ) {
			$robots = array();
		}

		$robots['index']  = 'noindex';
		$robots['follow'] = 'nofollow';

		return $robots;
	}

	/**
	 * Output a noindex/nofollow meta tag on the verification status page.
	 *
	 * Fallback for sites with no SEO plugin active. Prevents the
	 * confirm/cancel URL (home_url('/') plus query args) from being
	 * indexed, and signals crawlers/caches not to treat it as cacheable
	 * content.
	 *
	 * @return void
	 */
	public function output_noindex_meta(): void {

		echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
	}
}
