<?php
/**
 * Plugin Name: COD Verify for WooCommerce
 * Plugin URI: https://protechnoid.com/cod-verify-for-woocommerce/
 * Description: Verify Cash on Delivery orders before processing to reduce fake and abandoned COD orders.
 * Version: 1.0.0
 * Requires at least: 6.8
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * Author: Sundaresan
 * Author URI: https://protechnoid.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cod-verify-for-woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 11.3
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

// Constants.

define( 'COD_VERIFY_VERSION', '1.0.0' );
define( 'COD_VERIFY_PLUGIN_FILE', __FILE__ );
define( 'COD_VERIFY_PLUGIN_PATH', plugin_dir_path( COD_VERIFY_PLUGIN_FILE ) ); // Filesystem path.
define( 'COD_VERIFY_PLUGIN_URL', plugin_dir_url( COD_VERIFY_PLUGIN_FILE ) ); // Browser URL.
define( 'COD_VERIFY_PLUGIN_BASENAME', plugin_basename( COD_VERIFY_PLUGIN_FILE ) ); // Plugin identifier.

/**
 * Declare WooCommerce compatibility.
 *
 * @return void
 */
function cod_verify_declare_woocommerce_compatibility(): void {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			COD_VERIFY_PLUGIN_FILE,
			true
		);
	}
}

add_action( 'before_woocommerce_init', 'cod_verify_declare_woocommerce_compatibility' );

require_once COD_VERIFY_PLUGIN_PATH . 'includes/helper/class-cod-verify-helper.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/core/class-cod-verify-plugin.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/core/class-cod-verify-loader.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/core/class-cod-verify-activator.php';
require_once COD_VERIFY_PLUGIN_PATH . 'includes/core/class-cod-verify-deactivator.php';

register_activation_hook( COD_VERIFY_PLUGIN_FILE, array( 'COD_Verify_Activator', 'activate' ) );
register_deactivation_hook( COD_VERIFY_PLUGIN_FILE, array( 'COD_Verify_Deactivator', 'deactivate' ) );

/**
 * Run the COD Verify plugin.
 *
 * @return void
 */
function cod_verify_run_plugin(): void {
	$plugin = new COD_Verify_Plugin();
	$plugin->run();
}

cod_verify_run_plugin();
