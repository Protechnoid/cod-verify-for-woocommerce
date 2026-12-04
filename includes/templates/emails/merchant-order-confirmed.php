<?php
/**
 * Merchant Order Confirmed Email.
 *
 * @package COD_Verify_For_WooCommerce
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var WC_Email $email
 * @var bool     $confirmed_by_admin Whether an admin confirmed the order on the customer's behalf.
 */

defined( 'ABSPATH' ) || exit;

// This template fires WooCommerce's own email hooks (woocommerce_email_header,
// woocommerce_email_order_details, etc.) so other extensions can add content,
// exactly as WooCommerce's core email templates do. Those hook names belong to
// WooCommerce and must not be prefixed.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
?>

<?php do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<?php if ( ! empty( $confirmed_by_admin ) ) : ?>

	<p>
		<?php esc_html_e( 'A Cash on Delivery order has been confirmed by an admin on the customer\'s behalf.', 'cod-verify-for-woocommerce' ); ?>
	</p>

	<p>
		<?php
		printf(
			/* translators: %s: order number */
			esc_html__( 'Order #%s was confirmed manually (verification received outside the verification link, e.g. by phone or WhatsApp) and is now being processed.', 'cod-verify-for-woocommerce' ),
			esc_html( $order->get_order_number() )
		);
		?>
	</p>

<?php else : ?>

	<p>
		<?php esc_html_e( 'A new Cash on Delivery order has been successfully confirmed by the customer.', 'cod-verify-for-woocommerce' ); ?>
	</p>

	<p>
		<?php
		printf(
			/* translators: %s: order number */
			esc_html__( 'Order #%s has completed customer verification and is now being processed.', 'cod-verify-for-woocommerce' ),
			esc_html( $order->get_order_number() )
		);
		?>
	</p>

<?php endif; ?>

<?php
do_action( 'woocommerce_email_order_details', $order, false, false, $email );
do_action( 'woocommerce_email_order_meta', $order, false, false, $email );
do_action( 'woocommerce_email_customer_details', $order, false, false, $email );
?>

<?php do_action( 'woocommerce_email_footer', $email ); ?>
