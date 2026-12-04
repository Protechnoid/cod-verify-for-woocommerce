<?php
/**
 * Link Manager.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin links.
 */
class COD_Verify_Link_Manager {

	/**
	 * Get the confirmation URL for an order.
	 *
	 * @param WC_Order $order WooCommerce order object.
	 *
	 * @return string
	 */
	public static function get_confirmation_url( WC_Order $order ): string {

		$token_manager = new COD_Verify_Token_Manager();

		$token = $token_manager->get_token( $order );

		if ( empty( $token ) ) {
			return '';
		}

		return add_query_arg(
			array(
				'cod_verify_order_id' => $order->get_id(),
				'cod_verify_token'    => $token,
			),
			home_url( '/' )
		);
	}
}
