<?php
/**
 * Customer Order Confirmed Email - Plain Text.
 *
 * @package COD_Verify_For_WooCommerce
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

// This template fires WooCommerce's own email hooks (woocommerce_email_header,
// woocommerce_email_order_details, etc.) so other extensions can add content,
// exactly as WooCommerce's core email templates do. Those hook names belong to
// WooCommerce and must not be prefixed.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
?>

<?php echo esc_html( $email_heading ); ?>


<?php
printf(
	/* translators: %s: customer first name */
	esc_html__( 'Hello %s,', 'cod-verify-for-woocommerce' ),
	esc_html( $order->get_billing_first_name() )
);
?>


<?php esc_html_e( 'Thank you for confirming your Cash on Delivery order.', 'cod-verify-for-woocommerce' ); ?>


<?php
printf(
	/* translators: %s: order number */
	esc_html__(
		'Your order #%s has been successfully confirmed and is now being processed.',
		'cod-verify-for-woocommerce'
	),
	esc_html( $order->get_order_number() )
);
?>


<?php esc_html_e( 'Order details:', 'cod-verify-for-woocommerce' ); ?>


<?php
do_action( 'woocommerce_email_order_details', $order, false, true, $email );
do_action( 'woocommerce_email_order_meta', $order, false, true, $email );
do_action( 'woocommerce_email_customer_details', $order, false, true, $email );
?>


<?php
esc_html_e( 'Thank you for shopping with us.', 'cod-verify-for-woocommerce' );
