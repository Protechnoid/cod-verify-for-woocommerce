<?php
/**
 * Uninstall handler.
 *
 * Runs when the plugin is deleted from the Plugins screen (after
 * being deactivated). Not loaded through the plugin's normal
 * bootstrap, so nothing here can rely on COD_Verify_Helper or any other
 * plugin class being available - constants and hook/option names are
 * intentionally hardcoded to match includes/helper/class-cod-verify-helper.php.
 * Keep them in sync if those values ever change there.
 *
 * @package COD_Verify_For_WooCommerce
 */

// If uninstall is not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// If WooCommerce's order functions aren't available (e.g. WooCommerce
// was deactivated/removed first), there's nothing safe to migrate -
// just remove this plugin's own options and stop.
if ( ! function_exists( 'wc_get_orders' ) ) {

	delete_option( 'cod_verify_settings_general' );
	delete_option( 'cod_verify_reschedule_pending_orders' );

	return;
}

/**
 * Move any order still sitting in Pending Confirmation to On-hold
 * before this plugin's custom order status registration disappears.
 *
 * Without this, those orders would be left pointing at a post_status
 * ('wc-pending-confirm') that WooCommerce no longer recognizes once
 * this plugin is gone, showing as blank/invalid in the order list.
 *
 * On-hold (a standard WooCommerce status) is used rather than
 * Cancelled or Processing - it signals "needs manual review" without
 * this migration silently deciding whether the order succeeded or
 * failed. That decision is left to the store owner.
 *
 * The literal 'wc-pending-confirm' post_status is used directly
 * (rather than the unprefixed 'pending-confirm' slug used elsewhere
 * in the plugin) since this plugin's status registration is not
 * active during uninstall - querying the raw DB value is the only
 * way to reliably find these orders in this context.
 *
 * All matching order IDs are collected up front, then each order is
 * loaded one at a time. Paging through the status query instead would
 * skip orders: every order moved to On-hold drops out of the result
 * set, so page 2 would start past orders that were never processed.
 * Loading orders individually also keeps memory use low on stores
 * with many affected orders.
 */
$cod_verify_order_ids = wc_get_orders(
	array(
		'status' => 'wc-pending-confirm',
		'limit'  => -1,
		'return' => 'ids',
	)
);

foreach ( $cod_verify_order_ids as $cod_verify_order_id ) {

	$cod_verify_order = wc_get_order( $cod_verify_order_id );

	if ( ! $cod_verify_order instanceof WC_Order ) {
		continue;
	}

	// set_status() + save() is used instead of update_status()
	// here deliberately - update_status() auto-generates its own
	// "Order status changed from X to Y" note text using
	// wc_get_order_status_name(), which can't find a label for
	// Pending Confirmation in this context (this plugin's status
	// registration doesn't run during uninstall.php), producing a
	// misleading fallback label. Setting the status directly and
	// adding our own note avoids that lookup entirely.
	$cod_verify_order->set_status( 'on-hold' );
	$cod_verify_order->save();

	$cod_verify_order->add_order_note(
		__(
			'Order automatically moved out of Pending Confirmation to On-hold because the COD Verify for WooCommerce plugin was uninstalled. Please review this order manually.',
			'cod-verify-for-woocommerce'
		)
	);
}

/**
 * Remove any remaining scheduled Action Scheduler jobs for the
 * auto-cancel hook, across every order - otherwise Action Scheduler
 * would keep trying to fire a hook whose callback no longer exists.
 */
if ( function_exists( 'as_unschedule_all_actions' ) ) {

	as_unschedule_all_actions( 'cod_verify_cancel_unconfirmed_order' );
}

/**
 * Remove plugin options only. Order-level meta (_cod_verify_token,
 * _cod_verify_confirmed_via, _cod_verify_confirmed_at, etc.) is intentionally left
 * in place on existing orders - it's historical business data about
 * those specific orders, not plugin configuration, and isn't
 * something a store owner would expect to lose when removing a
 * plugin. It's also inert once the plugin is gone - no code reads it.
 */
delete_option( 'cod_verify_settings_general' );
delete_option( 'cod_verify_reschedule_pending_orders' );
