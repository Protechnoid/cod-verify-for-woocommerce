<?php
/**
 * Merchant Order Confirmed Email.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Merchant order confirmed email.
 */
class COD_Verify_Email_Merchant_Order_Confirmed extends WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {

		$this->id          = 'cod_verify_merchant_order_confirmed';
		$this->title       = __( 'Merchant Order Confirmed', 'cod-verify-for-woocommerce' );
		$this->description = __(
			'Email sent to the store owner after a COD order is confirmed, either by the customer via the verification link or by an admin on the customer\'s behalf.',
			'cod-verify-for-woocommerce'
		);

		$this->customer_email = false;

		$this->template_html  = 'emails/merchant-order-confirmed.php';
		$this->template_plain = 'emails/plain/merchant-order-confirmed.php';
		$this->template_base  = COD_VERIFY_PLUGIN_PATH . 'includes/templates/';

		$this->subject = __(
			'New COD Order Confirmed — Customer Verification Completed',
			'cod-verify-for-woocommerce'
		);

		$this->heading = __(
			'New COD Order Confirmed',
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
	 * Whether the current order was confirmed by an admin on the
	 * customer's behalf (Order actions > Confirm order), rather than by
	 * the customer clicking the verification link.
	 *
	 * @return bool
	 */
	private function is_confirmed_by_admin(): bool {

		return $this->object instanceof WC_Order
			&& 'admin' === $this->object->get_meta( COD_Verify_Helper::META_CONFIRMED_VIA );
	}

	/**
	 * Whether the merchant saved their own value for a setting (subject
	 * or heading) under WooCommerce > Settings > Emails.
	 *
	 * Reads the stored option directly: WC_Settings_API::get_option()
	 * caches the first default it is given on the object, so it can't be
	 * used to tell "customized" apart from "default" when the same email
	 * object sends for several orders in one request.
	 *
	 * @param string $key Setting key.
	 *
	 * @return bool
	 */
	private function is_setting_customized( string $key ): bool {

		$stored = get_option( $this->get_option_key(), array() );

		return is_array( $stored ) && isset( $stored[ $key ] ) && '' !== trim( (string) $stored[ $key ] );
	}

	/**
	 * Get the email subject, worded for who confirmed the order.
	 *
	 * An admin confirmation gets its own subject unless the merchant has
	 * customized the subject in WooCommerce's email settings.
	 *
	 * @return string
	 */
	public function get_subject() {

		if ( $this->is_confirmed_by_admin() && ! $this->is_setting_customized( 'subject' ) ) {

			/** This filter is documented in woocommerce/includes/emails/class-wc-email.php */
			return apply_filters(
				'woocommerce_email_subject_' . $this->id, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own per-email subject filter, applied as WC_Email does.
				$this->format_string( __( 'COD Order Confirmed by Admin', 'cod-verify-for-woocommerce' ) ),
				$this->object,
				$this
			);
		}

		return parent::get_subject();
	}

	/**
	 * Get the email heading, worded for who confirmed the order.
	 *
	 * @return string
	 */
	public function get_heading() {

		if ( $this->is_confirmed_by_admin() && ! $this->is_setting_customized( 'heading' ) ) {

			/** This filter is documented in woocommerce/includes/emails/class-wc-email.php */
			return apply_filters(
				'woocommerce_email_heading_' . $this->id, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own per-email heading filter, applied as WC_Email does.
				$this->format_string( __( 'COD Order Confirmed by Admin', 'cod-verify-for-woocommerce' ) ),
				$this->object,
				$this
			);
		}

		return parent::get_heading();
	}

	/**
	 * Get template arguments.
	 *
	 * @return array
	 */
	protected function get_template_args(): array {

		return array(
			'order'              => $this->object,
			'email_heading'      => $this->get_heading(),
			'email'              => $this,
			'confirmed_by_admin' => $this->is_confirmed_by_admin(),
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
