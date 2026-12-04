<?php
/**
 * Merchant Order Confirmed Email - Plain Text.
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

<?php echo esc_html( $email_heading ); ?>


<?php
if ( ! empty( $confirmed_by_admin ) ) {

	$cod_verify_intro = __( 'A Cash on Delivery order has been confirmed by an admin on the customer\'s behalf.', 'cod-verify-for-woocommerce' );

	/* translators: %s: order number */
	$cod_verify_detail = __( 'Order #%s was confirmed manually (verification received outside the verification link, e.g. by phone or WhatsApp) and is now being processed.', 'cod-verify-for-woocommerce' );

} else {

	$cod_verify_intro = __( 'A new Cash on Delivery order has been successfully confirmed by the customer.', 'cod-verify-for-woocommerce' );

	/* translators: %s: order number */
	$cod_verify_detail = __( 'Order #%s has completed customer verification and is now being processed.', 'cod-verify-for-woocommerce' );
}

echo esc_html( $cod_verify_intro ) . "\n\n\n";

printf( esc_html( $cod_verify_detail ), esc_html( $order->get_order_number() ) );
?>


<?php esc_html_e( 'Order details:', 'cod-verify-for-woocommerce' ); ?>


<?php
do_action( 'woocommerce_email_order_details', $order, false, true, $email );
do_action( 'woocommerce_email_order_meta', $order, false, true, $email );
do_action( 'woocommerce_email_customer_details', $order, false, true, $email );
