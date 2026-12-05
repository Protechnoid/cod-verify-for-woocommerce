<?php
/**
 * Main plugin class.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

require_once COD_VERIFY_PLUGIN_PATH . 'includes/helper/class-cod-verify-helper.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/orders/class-cod-verify-order-status.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/tokens/class-cod-verify-token-manager.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/orders/class-cod-verify-order-auto-cancel.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/confirmation/class-cod-verify-confirmation-handler.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/assets/class-cod-verify-assets.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/orders/class-cod-verify-order-initializer.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/orders/class-cod-verify-order-resend-handler.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/orders/class-cod-verify-order-manual-confirm-handler.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/orders/class-cod-verify-order-status-metabox.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/orders/class-cod-verify-order-confirmation-notice.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/links/class-cod-verify-link-manager.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/emails/class-cod-verify-emails.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/settings/class-cod-verify-settings.php';

/**
 * Main plugin class.
 */
class COD_Verify_Plugin {

	/**
	 * Plugin loader.
	 *
	 * @var COD_Verify_Loader
	 */
	private COD_Verify_Loader $loader;

	/**
	 * Runs the plugin.
	 *
	 * @return void
	 */
	public function run(): void {

		$this->loader = new COD_Verify_Loader();

		$this->define_hooks();

		$this->loader->run();
	}

	/**
	 * Registers all plugin hooks.
	 *
	 * @return void
	 */
	private function define_hooks(): void {

		/**
		 * Restore auto-cancel scheduling for orders left in Pending
		 * Confirmation across a deactivate/reactivate cycle. Runs on
		 * wp_loaded rather than woocommerce_init - woocommerce_init
		 * fires from inside WordPress's own init action, before
		 * WooCommerce has finished registering its order-type-to-
		 * classname map, so wc_get_orders() is not yet safe to call
		 * there (throws "Could not find classname for order ID").
		 * wp_loaded fires strictly after init completes, once WooCommerce
		 * is fully ready.
		 */
		$this->loader->add_action(
			'wp_loaded',
			new COD_Verify_Activator(),
			'maybe_reschedule_pending_orders'
		);

		$order_status = new COD_Verify_Order_Status();

		$this->loader->add_action(
			'init',
			$order_status,
			'register_order_status'
		);

		$this->loader->add_filter(
			'wc_order_statuses',
			$order_status,
			'add_order_status'
		);

		$token_manager = new COD_Verify_Token_Manager();

		// Order auto cancel — created before COD_Verify_Confirmation_Handler.
		// since the confirmation handler needs this exact instance.
		// injected, to temporarily detach its status-changed listener.
		// around the customer-confirmation transition.
		$order_auto_cancel = new COD_Verify_Order_Auto_Cancel( $token_manager );

		$confirmation_handler = new COD_Verify_Confirmation_Handler( $token_manager, $order_auto_cancel );

		$assets = new COD_Verify_Assets();

		/**
		 * Handle customer confirmation requests before the theme template loads.
		 */
		$this->loader->add_action(
			'template_redirect',
			$confirmation_handler,
			'handle_confirmation_request'
		);

		$this->loader->add_action(
			'wp_enqueue_scripts',
			$assets,
			'enqueue_frontend_assets'
		);

		$this->loader->add_action(
			'admin_enqueue_scripts',
			$assets,
			'enqueue_admin_assets'
		);

		$order_initializer = new COD_Verify_Order_Initializer( $token_manager );

		$this->loader->add_action(
			'woocommerce_checkout_order_processed',
			$order_initializer,
			'initialize_order',
			10,
			3
		);

		// Checkout block / Store API orders never fire the classic hook above.
		$this->loader->add_action(
			'woocommerce_store_api_checkout_order_processed',
			$order_initializer,
			'initialize_store_api_order'
		);

		$order_resend_handler = new COD_Verify_Order_Resend_Handler( $order_initializer );

		$this->loader->add_filter(
			'woocommerce_order_actions',
			$order_resend_handler,
			'add_order_action'
		);

		// Order manual confirmation handler.
		$this->loader->add_action(
			'woocommerce_order_action_cod_verify_resend_verification',
			$order_resend_handler,
			'handle_order_action'
		);

		$order_manual_confirm_handler = new COD_Verify_Order_Manual_Confirm_Handler( $token_manager, $order_auto_cancel );

		$this->loader->add_filter(
			'woocommerce_order_actions',
			$order_manual_confirm_handler,
			'add_order_action'
		);

		$this->loader->add_action(
			'woocommerce_order_action_cod_verify_manual_confirm',
			$order_manual_confirm_handler,
			'handle_order_action'
		);

		$order_status_metabox = new COD_Verify_Order_Status_Metabox( $token_manager );

		$this->loader->add_action(
			'add_meta_boxes',
			$order_status_metabox,
			'register_metabox',
			10,
			2
		);

		$order_confirmation_notice = new COD_Verify_Order_Confirmation_Notice();

		$this->loader->add_action(
			'woocommerce_before_thankyou',
			$order_confirmation_notice,
			'render_notice',
			10
		);

		$settings = new COD_Verify_Settings();

		$this->loader->add_action(
			'admin_menu',
			$settings,
			'register_admin_menu'
		);

		// Save settings before any admin output, so the post-save redirect works.
		$this->loader->add_action(
			'admin_init',
			$settings,
			'handle_save'
		);

		// Email.
		$email = new COD_Verify_Emails();

		$this->loader->add_filter(
			'woocommerce_email_classes',
			$email,
			'register_email_classes'
		);

		$this->loader->add_action(
			'cod_verify_customer_confirmation_ready',
			$email,
			'trigger_customer_confirmation_email'
		);

		$this->loader->add_action(
			'cod_verify_customer_confirmation_ready',
			$email,
			'trigger_merchant_awaiting_confirmation_email'
		);

		$this->loader->add_action(
			'cod_verify_order_confirmed',
			$email,
			'trigger_order_confirmed_emails'
		);

		// Admin resend - customer confirmation email only, deliberately.
		// not wired to trigger_merchant_awaiting_confirmation_email since.
		// this is a merchant-initiated action.
		$this->loader->add_action(
			'cod_verify_verification_link_resent',
			$email,
			'trigger_customer_confirmation_email'
		);

		// Order auto cancel hooks.
		$this->loader->add_action(
			COD_Verify_Helper::ACTION_CANCEL_ORDER,
			$order_auto_cancel,
			'auto_cancel_order'
		);

		$this->loader->add_action(
			'woocommerce_order_status_changed',
			$order_auto_cancel,
			'handle_pending_confirmation_exit',
			10,
			4
		);

		$this->loader->add_action(
			'cod_verify_order_cancelled',
			$email,
			'trigger_order_cancelled_emails'
		);
	}
}
