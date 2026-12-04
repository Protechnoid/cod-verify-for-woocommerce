<?php
/**
 * Confirmation Status Template.
 *
 * @package COD_Verify_For_WooCommerce
 *
 * @var string $page_title
 * @var string $message
 * @var string $icon
 * @var WC_Order|null $order
 * @var bool $show_confirm_form Whether to show the "Confirm my order" form.
 */

defined( 'ABSPATH' ) || exit;

/*
 * Block themes have no header.php / footer.php, so get_header() and
 * get_footer() would fall back to deprecated core templates and render
 * an unstyled page. For block themes, render the theme's own header and
 * footer template parts inside a full document instead - the same
 * approach core uses in wp-includes/template-canvas.php. The parts are
 * rendered before wp_head() so styles their blocks enqueue are printed
 * in <head>.
 */
$cod_verify_is_block_theme = wp_is_block_theme();

if ( $cod_verify_is_block_theme ) {

	$cod_verify_header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
	$cod_verify_footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php
	echo $cod_verify_header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered block markup from the active theme's header template part, output unescaped as core does in template-canvas.php.

} else {

	get_header();
}
?>

<main class="cod-verify-wrapper">

	<div class="cod-verify-card cod-verify-card-<?php echo esc_attr( $icon ); ?>">

		<div class="cod-verify-icon">

			<?php if ( 'success' === $icon ) : ?>

				<svg
					width="72"
					height="72"
					viewBox="0 0 24 24"
					fill="none"
					aria-hidden="true"
				>
					<circle
						cx="12"
						cy="12"
						r="11"
						fill="#22c55e"
					/>

					<path
						d="M7 12.5L10.5 16L17 9"
						stroke="#fff"
						stroke-width="2.5"
						stroke-linecap="round"
						stroke-linejoin="round"
					/>
				</svg>

			<?php elseif ( 'info' === $icon ) : ?>

				<svg
					width="72"
					height="72"
					viewBox="0 0 24 24"
					fill="none"
					aria-hidden="true"
				>

					<circle
						cx="12"
						cy="12"
						r="11"
						fill="#3b82f6"
					/>

					<path
						d="M12 10V16"
						stroke="#fff"
						stroke-width="2.5"
						stroke-linecap="round"
					/>

					<circle
						cx="12"
						cy="7"
						r="1"
						fill="#fff"
					/>

				</svg>
				
			<?php else : ?>

				<svg
					width="72"
					height="72"
					viewBox="0 0 24 24"
					fill="none"
					aria-hidden="true"
				>

					<circle
						cx="12"
						cy="12"
						r="11"
						fill="#ef4444"
					/>

					<path
						d="M8 8L16 16"
						stroke="#fff"
						stroke-width="2.5"
						stroke-linecap="round"
					/>

					<path
						d="M16 8L8 16"
						stroke="#fff"
						stroke-width="2.5"
						stroke-linecap="round"
					/>

				</svg>


			<?php endif; ?>

		</div>

		<h1>

			<?php echo esc_html( $page_title ); ?>

		</h1>

		<p>

			<?php echo esc_html( $message ); ?>

		</p>

		<?php if ( $order ) : ?>

			<div class="cod-verify-order">

				<div class="cod-verify-order-row">

					<span class="cod-verify-label">
						<?php esc_html_e( 'Order Number', 'cod-verify-for-woocommerce' ); ?>
					</span>

					<span class="cod-verify-value">
						#<?php echo esc_html( $order->get_order_number() ); ?>
					</span>

				</div>

				<?php if ( 'success' === $icon ) : ?>

					<div class="cod-verify-order-row">

						<span class="cod-verify-label">
							<?php esc_html_e( 'Status', 'cod-verify-for-woocommerce' ); ?>
						</span>

						<span class="cod-verify-value">
							<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
						</span>

					</div>

				<?php endif; ?>

				<?php if ( ! empty( $show_confirm_form ) ) : ?>

					<div class="cod-verify-order-row">

						<span class="cod-verify-label">
							<?php esc_html_e( 'Order Total', 'cod-verify-for-woocommerce' ); ?>
						</span>

						<span class="cod-verify-value">
							<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
						</span>

					</div>

					<div class="cod-verify-order-row">

						<span class="cod-verify-label">
							<?php esc_html_e( 'Payment', 'cod-verify-for-woocommerce' ); ?>
						</span>

						<span class="cod-verify-value">
							<?php echo esc_html( $order->get_payment_method_title() ); ?>
						</span>

					</div>

				<?php endif; ?>

			</div>

		<?php endif; ?>

		<?php if ( ! empty( $show_confirm_form ) ) : ?>

			<form
				method="post"
				class="cod-verify-confirm-form"
				action="<?php echo esc_url( COD_Verify_Link_Manager::get_confirmation_url( $order ) ); ?>"
			>

				<?php wp_nonce_field( 'cod_verify_confirm_' . $order->get_id(), 'cod_verify_confirm_nonce' ); ?>

				<input type="hidden" name="cod_verify_confirm" value="1" />

				<button type="submit" class="cod-verify-button">
					<?php esc_html_e( 'Confirm my order', 'cod-verify-for-woocommerce' ); ?>
				</button>

			</form>

		<?php else : ?>

			<a
				class="cod-verify-button"
				href="<?php echo esc_url( home_url() ); ?>"
			>

				<?php esc_html_e( 'Continue Shopping', 'cod-verify-for-woocommerce' ); ?>

			</a>

		<?php endif; ?>

	</div>

</main>

<?php
if ( $cod_verify_is_block_theme ) {

	echo $cod_verify_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered block markup from the active theme's footer template part, output unescaped as core does in template-canvas.php.
	?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php

} else {

	get_footer();
}