<?php
/**
 * Settings Module
 *
 * Registers and manages plugin settings.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

require_once COD_VERIFY_PLUGIN_PATH . 'includes/settings/class-cod-verify-settings-tab-interface.php';

require_once COD_VERIFY_PLUGIN_PATH . 'includes/settings/class-cod-verify-settings-general.php';

require_once COD_VERIFY_PLUGIN_PATH . 'includes/settings/class-cod-verify-settings-page.php';

/**
 * Settings Module.
 */
class COD_Verify_Settings {

	/**
	 * Settings page.
	 *
	 * @var COD_Verify_Settings_Page
	 */
	private COD_Verify_Settings_Page $page;

	/**
	 * Settings tabs.
	 *
	 * @var array<string, COD_Verify_Settings_Tab_Interface>
	 */
	private array $tabs = array();

	/**
	 * Constructor.
	 */
	public function __construct() {

		$this->tabs = array(
			COD_Verify_Helper::SETTINGS_GENERAL => new COD_Verify_Settings_General(),
		);

		$this->page = new COD_Verify_Settings_Page(
			$this->tabs
		);
	}

	/**
	 * Register the settings admin menu.
	 */
	public function register_admin_menu() {

		$this->page->register_admin_menu();
	}

	/**
	 * Process settings form submissions.
	 *
	 * Hooked on admin_init, before any admin output is sent.
	 *
	 * @return void
	 */
	public function handle_save(): void {

		$this->page->handle_save();
	}
}
