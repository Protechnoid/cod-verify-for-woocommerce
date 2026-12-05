<?php
/**
 * Order Status Metabox.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders a read-only COD verification status meta box on the order
 * edit screen sidebar.
 *
 * Purely informational - does not duplicate the Resend / Confirm
 * actions already available in the native Order Actions box, to
 * avoid two separate controls that could drift out of sync.
 */
class COD_Verify_Order_Status_Metabox {

	/**
	 * Token manager instance.
	 *
	 * @var COD_Verify_Token_Manager
	 */
	private COD_Verify_Token_Manager $token_manager;

	/**
	 * Constructor.
	 *
	 * @param COD_Verify_Token_Manager $token_manager Token manager instance.
	 */
	public function __construct( COD_Verify_Token_Manager $token_manager ) {

		$this->token_manager = $token_manager;
	}

	/**
	 * Register the meta box.
	 *
	 * Uses WooCommerce's own screen-detection so this works correctly
	 * whether HPOS (custom order tables) is enabled or the legacy
	 * post-based orders screen is in use.
	 *
	 * @param string                $screen_id     Screen ID (WooCommerce passes it first; unused).
	 * @param WP_Post|WC_Order|null $post_or_order Order being edited (WP_Post on legacy storage).
	 *
	 * @return void
	 */
	public function register_metabox( $screen_id = '', $post_or_order = null ): void {

		$order = ( $post_or_order instanceof WP_Post )
			? wc_get_order( $post_or_order->ID )
			: $post_or_order;

		// Only show the box on orders COD Verify actually handled. Non-COD
		// orders, and COD orders placed while verification was turned off
		// or before the plugin was installed, have nothing to report - on
		// an existing store that would otherwise be every old order.
		if ( ! $order instanceof WC_Order || ! self::went_through_verification( $order ) ) {
			return;
		}

		$screen = ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() )
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'cod-verify-verification-status',
			__( 'COD Verification', 'cod-verify-for-woocommerce' ),
			array( $this, 'render_metabox' ),
			$screen,
			'side',
			'high'
		);
	}

	/**
	 * Whether COD Verify handled this order at some point.
	 *
	 * A verification token (and expiry) is written when an order enters
	 * Pending Confirmation; invalidation blanks the values but keeps the
	 * meta rows, so their presence is a reliable "went through
	 * verification" signal for confirmed, cancelled and manually moved
	 * orders alike.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return bool
	 */
	public static function went_through_verification( WC_Order $order ): bool {

		return 'cod' === $order->get_payment_method()
			&& (
				COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM === $order->get_status()
				|| $order->meta_exists( COD_Verify_Helper::META_TOKEN_EXPIRES )
			);
	}

	/**
	 * Render the meta box.
	 *
	 * WooCommerce passes either a WP_Post (legacy) or a WC_Order
	 * (HPOS) depending on storage mode - normalize to WC_Order either
	 * way.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post or order object.
	 *
	 * @return void
	 */
	public function render_metabox( $post_or_order ): void {

		$order = ( $post_or_order instanceof WP_Post )
			? wc_get_order( $post_or_order->ID )
			: $post_or_order;

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		// The box is only registered for orders that went through
		// verification (see register_metabox()), so non-COD orders and
		// orders placed while verification was off never reach here.

		if ( $this->token_manager->is_token_used( $order ) ) {
			$this->render_confirmed_state( $order );
			return;
		}

		if ( COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM === $order->get_status() ) {
			$this->render_pending_state( $order );
			return;
		}

		$this->render_not_confirmed_state( $order );
	}

	/**
	 * Render the "confirmed" state.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return void
	 */
	private function render_confirmed_state( WC_Order $order ): void {

		$confirmed_via = $order->get_meta( COD_Verify_Helper::META_CONFIRMED_VIA );
		$confirmed_at  = (int) $order->get_meta( COD_Verify_Helper::META_CONFIRMED_AT );

		$via_label = ( 'admin' === $confirmed_via )
			? __( 'Confirmed by admin (verified outside the plugin)', 'cod-verify-for-woocommerce' )
			: __( 'Confirmed by customer via link', 'cod-verify-for-woocommerce' );

		echo '<p style="margin-top:0;"><strong style="color:#2a8a43;">&#10003; ' . esc_html__( 'Confirmed', 'cod-verify-for-woocommerce' ) . '</strong></p>';
		echo '<p>' . esc_html( $via_label ) . '</p>';

		if ( $confirmed_at ) {

			echo '<p>' . esc_html__( 'Confirmed at:', 'cod-verify-for-woocommerce' ) . '<br>'
				. esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $confirmed_at ) )
				. '</p>';
		}
	}

	/**
	 * Render the "awaiting verification" state.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return void
	 */
	private function render_pending_state( WC_Order $order ): void {

		$expires_at = (int) $order->get_meta( COD_Verify_Helper::META_TOKEN_EXPIRES );

		echo '<p style="margin-top:0;"><strong style="color:#b45f06;">&#8987; ' . esc_html__( 'Awaiting customer verification', 'cod-verify-for-woocommerce' ) . '</strong></p>';

		if ( $expires_at ) {

			$now = time();

			if ( $expires_at > $now ) {

				echo '<p>' . esc_html__( 'Link expires:', 'cod-verify-for-woocommerce' ) . '<br>'
					. esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expires_at ) )
					. '<br>'
					. esc_html(
						sprintf(
							/* translators: %s: human-readable time difference, e.g. "43 minutes". */
							__( '(in %s)', 'cod-verify-for-woocommerce' ),
							human_time_diff( $now, $expires_at )
						)
					)
					. '</p>';

			} else {

				echo '<p>' . esc_html__( 'Verification link has expired. Awaiting auto-cancel, or use Order actions to resend or confirm manually.', 'cod-verify-for-woocommerce' ) . '</p>';
			}
		}

		if ( ! COD_Verify_Helper::is_plugin_enabled() ) {

			// Verification is switched off in COD Verify settings: the link
			// no longer works and auto-cancel is paused, so this order will
			// stay here until someone acts on it.
			echo '<p style="padding:8px 10px;background:#fcf0f1;border-left:4px solid #d63638;">'
				. '<strong>' . esc_html__( 'COD Verify is turned off.', 'cod-verify-for-woocommerce' ) . '</strong> '
				. esc_html__( 'This order won\'t be auto-cancelled and the customer\'s verification link won\'t work. Confirm it from Order actions, or change its status manually.', 'cod-verify-for-woocommerce' )
				. '</p>';

			return;
		}

		echo '<p style="color:#666;">' . esc_html__( 'Use the Order actions box to resend the link or confirm on the customer\'s behalf.', 'cod-verify-for-woocommerce' ) . '</p>';
	}

	/**
	 * Render the "not confirmed via verification" state.
	 *
	 * Distinguishes the plugin's own auto-cancel timeout (a specific,
	 * known outcome) from an order that left Pending Confirmation
	 * without customer verification, either through a manual status
	 * change or because COD Verify was deactivated.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return void
	 */
	private function render_not_confirmed_state( WC_Order $order ): void {

		$cancelled_via = $order->get_meta( COD_Verify_Helper::META_CANCELLED_VIA );

		if ( 'auto_cancel' === $cancelled_via ) {

			echo '<p style="margin-top:0;"><strong style="color:#999;">&#10007; ' . esc_html__( 'Auto-cancelled (verification timeout)', 'cod-verify-for-woocommerce' ) . '</strong></p>';
			echo '<p style="color:#666;">' . esc_html__( 'The customer did not verify this order before the deadline, so it was automatically cancelled.', 'cod-verify-for-woocommerce' ) . '</p>';
			return;
		}

		echo '<p style="margin-top:0;"><strong>' . esc_html__( 'Not confirmed via verification', 'cod-verify-for-woocommerce' ) . '</strong></p>';
		echo '<p style="color:#666;">' . esc_html__( 'This order left Pending Confirmation without being verified. It may have been moved to another status manually or because COD Verify was deactivated.', 'cod-verify-for-woocommerce' ) . '</p>';
	}
}
