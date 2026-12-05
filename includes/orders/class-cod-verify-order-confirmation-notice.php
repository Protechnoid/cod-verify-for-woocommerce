<?php
/**
 * Order Confirmation Notice.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Displays a COD verification notice on the WooCommerce
 * order confirmation page.
 */
class COD_Verify_Order_Confirmation_Notice {

	/**
	 * Render the verification notice.
	 *
	 * @param int $order_id Order ID.
	 *
	 * @return void
	 */
	public function render_notice( $order_id ): void {

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( 'cod' !== $order->get_payment_method() ) {
			return;
		}

		$settings = COD_Verify_Helper::get_general_settings();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		if ( COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM !== $order->get_status() ) {
			return;
		}

		// Self-contained markup and styling (assets/css/order-notice.css)
		// rather than WooCommerce's .woocommerce-info, which every theme
		// styles differently - the notice should look the same everywhere.
		?>
		<div class="cod-verify-order-notice" role="status">
			<span class="cod-verify-order-notice__icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<rect x="3" y="5" width="18" height="14" rx="2"></rect>
					<path d="M3 7l9 6 9-6"></path>
				</svg>
			</span>
			<div class="cod-verify-order-notice__body">
				<p class="cod-verify-order-notice__title">
					<?php esc_html_e( 'Action required: Verify your Cash on Delivery order', 'cod-verify-for-woocommerce' ); ?>
				</p>
				<p class="cod-verify-order-notice__text">
					<?php esc_html_e( 'Please check your email and open the verification link to confirm your order. Your order will be processed after verification.', 'cod-verify-for-woocommerce' ); ?>
				</p>
			</div>
		</div>
		<?php
	}
}
