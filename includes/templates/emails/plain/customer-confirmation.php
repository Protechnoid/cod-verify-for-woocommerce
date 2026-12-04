<?php
/**
 * Plain Customer Confirmation Email.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

// This template fires WooCommerce's own email hooks (woocommerce_email_header,
// woocommerce_email_order_details, etc.) so other extensions can add content,
// exactly as WooCommerce's core email templates do. Those hook names belong to
// WooCommerce and must not be prefixed.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/**
 * Available template variables.
 *
 * @var WC_Order               $order
 * @var COD_Verify_Email_Confirmation $email
 * @var string                $email_heading
 * @var string                $confirmation_url
 */

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";

printf(
	/* translators: %s: Customer first name. */
	esc_html__( 'Hi %s,', 'cod-verify-for-woocommerce' ) . "\n\n",
	esc_html( $order->get_billing_first_name() )
);

echo esc_html__(
	'Thank you for your order.',
	'cod-verify-for-woocommerce'
) . "\n\n";

echo esc_html__(
	'Before we can process your Cash on Delivery order, we need to verify it.',
	'cod-verify-for-woocommerce'
) . "\n\n";

echo esc_html__(
	'Please confirm your order using the link below:',
	'cod-verify-for-woocommerce'
) . "\n\n";

echo esc_url( $confirmation_url ) . "\n\n";

printf(
	/* translators: %s: Verification timeout (e.g. "6 hours" or "30 minutes"). */
	esc_html__(
		'This verification link expires in %s.',
		'cod-verify-for-woocommerce'
	),
	esc_html( COD_Verify_Helper::get_token_lifetime_label() )
);

echo "\n\n";
echo "----------------------------------------\n";
echo esc_html__( 'Order Details', 'cod-verify-for-woocommerce' );
echo "\n";
echo "----------------------------------------\n\n";

do_action(
	'woocommerce_email_order_details',
	$order,
	false,
	true,
	$email
);

echo "\n";
echo "----------------------------------------\n";
echo esc_html__( 'Customer Details', 'cod-verify-for-woocommerce' );
echo "\n";
echo "----------------------------------------\n\n";

do_action(
	'woocommerce_email_customer_details',
	$order,
	false,
	true,
	$email
);

if ( $email->get_additional_content() ) {

	echo "\n";
	echo "----------------------------------------\n";
	echo esc_html__( 'Additional Information', 'cod-verify-for-woocommerce' );
	echo "\n";
	echo "----------------------------------------\n\n";

	echo esc_html(
		wp_strip_all_tags( $email->get_additional_content() )
	);
	echo "\n";
}
