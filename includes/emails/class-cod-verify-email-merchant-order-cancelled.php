<?php
/**
 * Merchant Order Cancelled Email.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Merchant Order Cancelled Email.
 */
class COD_Verify_Email_Merchant_Order_Cancelled extends WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {

		$this->id          = 'cod_verify_merchant_order_cancelled';
		$this->title       = __( 'Merchant Order Cancelled', 'cod-verify-for-woocommerce' );
		$this->description = __(
			'Email sent to the store owner when a COD order is automatically cancelled because verification was not completed before the timeout.',
			'cod-verify-for-woocommerce'
		);

		$this->customer_email = false;

		$this->template_html  = 'emails/merchant-order-cancelled.php';
		$this->template_plain = 'emails/plain/merchant-order-cancelled.php';
		$this->template_base  = COD_VERIFY_PLUGIN_PATH . 'includes/templates/';

		$this->subject = __(
			'COD Order #{order_number} Cancelled — Customer Failed to Verify',
			'cod-verify-for-woocommerce'
		);

		$this->heading = __(
			'COD Order #{order_number} Cancelled',
			'cod-verify-for-woocommerce'
		);

		parent::__construct();
	}

	/**
	 * Trigger the email.
	 *
	 * @param int|WC_Order $order Order object or order ID.
	 *
	 * @return void
	 */
	public function trigger( $order ): void {

		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$this->object = $order;

		$mailer = WC()->mailer();

		$emails = $mailer->get_emails();

		$new_order_email = $emails['WC_Email_New_Order'] ?? null;

		if ( $new_order_email instanceof WC_Email_New_Order ) {
			$this->recipient = $new_order_email->get_recipient();
		} else {
			$this->recipient = get_option( 'admin_email' );
		}

		$this->placeholders = array(
			'{customer_name}' => $order->get_billing_first_name(),
			'{store_name}'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{order_number}'  => $order->get_order_number(),
		);

		if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
			return;
		}

		$this->send(
			$this->get_recipient(),
			$this->get_subject(),
			$this->get_content(),
			$this->get_headers(),
			$this->get_attachments()
		);
	}

	/**
	 * Always report this email as enabled.
	 *
	 * Sending is controlled exclusively by this plugin's own Settings
	 * page (see COD_Verify_Settings_General / COD_Verify_Emails), not by
	 * WooCommerce's native per-email Enable/Disable toggle - this
	 * override prevents that native toggle from creating a second,
	 * conflicting on/off switch for the same email.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {

		return true;
	}

	/**
	 * Remove the native Enable/Disable field from this email's
	 * WooCommerce > Settings > Emails screen.
	 *
	 * Prevents a redundant, non-functional toggle from appearing
	 * there - this email's on/off state is controlled solely by this
	 * plugin's own Settings page.
	 *
	 * @return void
	 */
	public function init_form_fields(): void {

		parent::init_form_fields();

		unset( $this->form_fields['enabled'] );
	}

	/**
	 * Get template arguments.
	 *
	 * @return array
	 */
	protected function get_template_args(): array {

		return array(
			'order'         => $this->object,
			'email_heading' => $this->get_heading(),
			'email'         => $this,
		);
	}

	/**
	 * Get HTML content.
	 *
	 * @return string
	 */
	public function get_content_html(): string {

		return wc_get_template_html(
			$this->template_html,
			$this->get_template_args(),
			'',
			$this->template_base
		);
	}

	/**
	 * Get plain text content.
	 *
	 * @return string
	 */
	public function get_content_plain(): string {

		return wc_get_template_html(
			$this->template_plain,
			$this->get_template_args(),
			'',
			$this->template_base
		);
	}
}
