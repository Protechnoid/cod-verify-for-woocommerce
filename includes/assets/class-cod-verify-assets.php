<?php
/**
 * Assets.
 *
 * Registers and enqueues plugin assets.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Assets class.
 */
class COD_Verify_Assets {

	/**
	 * Enqueue frontend assets.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets(): void {

		// These public query parameters identify the verification page.
		// No nonce is applicable because this is a customer-facing email link.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public verification URLs use the secure order token instead of a WordPress nonce.
		if ( ! isset( $_GET['cod_verify_order_id'], $_GET['cod_verify_token'] ) ) {
			return;
		}

		wp_enqueue_style(
			'cod-verify-confirmation-status',
			COD_VERIFY_PLUGIN_URL . 'assets/css/confirmation-status.css',
			array(),
			COD_VERIFY_VERSION
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets(): void {

		$screen = get_current_screen();

		if ( ! $screen || 'toplevel_page_' . COD_Verify_Helper::PAGE_SETTINGS !== $screen->id ) {
			return;
		}

		wp_enqueue_style(
			'cod-verify-admin',
			COD_VERIFY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			COD_VERIFY_VERSION
		);
	}
}
