<?php
/**
 * Handles automatic cancellation of unconfirmed COD orders.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles automatic cancellation scheduling and cleanup.
 */
class COD_Verify_Order_Auto_Cancel {

	/**
	 * Token manager instance.
	 *
	 * @var COD_Verify_Token_Manager
	 */
	private COD_Verify_Token_Manager $token_manager;

	/**
	 * Constructor.
	 *
	 * @param COD_Verify_Token_Manager $token_manager Token manager instance.
	 */
	public function __construct( COD_Verify_Token_Manager $token_manager ) {

		$this->token_manager = $token_manager;
	}

	/**
	 * Automatically cancel an unconfirmed order.
	 *
	 * @param int $order_id WooCommerce order ID.
	 *
	 * @return void
	 */
	public function auto_cancel_order( int $order_id ): void {

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		// Verification is turned off in COD Verify settings: don't cancel
		// now, but don't drop the job either - check again in an hour, so an
		// order still waiting when verification is switched back on is
		// cancelled then instead of staying in Pending Confirmation forever.
		if ( ! COD_Verify_Helper::is_plugin_enabled() ) {

			if ( COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM === $order->get_status() ) {
				as_schedule_single_action(
					time() + HOUR_IN_SECONDS,
					COD_Verify_Helper::ACTION_CANCEL_ORDER,
					array( $order_id ),
					COD_Verify_Helper::ACTION_GROUP
				);
			}

			return;
		}

		if ( COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM !== $order->get_status() ) {
			return;
		}

		$order->update_meta_data(
			COD_Verify_Helper::META_CANCELLED_VIA,
			'auto_cancel'
		);

		$order->save();

		// Detach the generic exit-listener around this transition,
		// same reason COD_Verify_Confirmation_Handler and
		// COD_Verify_Order_Manual_Confirm_Handler do: this is the plugin's
		// own deliberate cancellation (timeout reached), not an
		// external/manual status change, so it sets its own
		// META_CANCELLED_VIA signal explicitly below rather than
		// being overwritten by the listener meant for genuinely
		// external changes.
		remove_action(
			'woocommerce_order_status_changed',
			array( $this, 'handle_pending_confirmation_exit' ),
			10
		);

		try {

			$order->update_status(
				'cancelled',
				__(
					'Order automatically cancelled because the customer did not verify the COD order before the verification timeout.',
					'cod-verify-for-woocommerce'
				)
			);

		} finally {

			add_action(
				'woocommerce_order_status_changed',
				array( $this, 'handle_pending_confirmation_exit' ),
				10,
				4
			);
		}

		$order->add_order_note(
			__(
				'COD verification timeout reached. Order was automatically cancelled.',
				'cod-verify-for-woocommerce'
			)
		);

		// Invalidate the token explicitly, since the generic listener
		// that would normally do this was detached above.
		$this->token_manager->invalidate_token( $order );

		do_action(
			'cod_verify_order_cancelled',
			$order
		);
	}

	/**
	 * Unschedule the pending auto-cancel Action Scheduler job for an
	 * order, if one exists.
	 *
	 * Safe to call even when nothing is scheduled. Shared by
	 * handle_pending_confirmation_exit() (external/manual status
	 * changes) and COD_Verify_Confirmation_Handler (the customer's own
	 * successful confirmation) - both need the stale job cleaned up,
	 * but only the former should also invalidate the token.
	 *
	 * @param int $order_id WooCommerce order ID.
	 *
	 * @return void
	 */
	public function unschedule_auto_cancel( int $order_id ): void {

		as_unschedule_all_actions(
			COD_Verify_Helper::ACTION_CANCEL_ORDER,
			array( $order_id ),
			COD_Verify_Helper::ACTION_GROUP
		);
	}

	/**
	 * Terminate verification when an order leaves the Pending
	 * Confirmation status via a genuinely external/manual status
	 * change - anything NOT already handled by one of the plugin's
	 * own deliberate transitions (customer link confirmation, admin
	 * manual confirmation, or the auto-cancel timeout), all three of
	 * which detach this exact listener around their own status change
	 * and record their own outcome explicitly.
	 *
	 * Fires on every other status change reaching this hook (manual
	 * admin action, bulk action, another plugin, the REST API).
	 *
	 * Three things happen together, atomically, whenever an order
	 * leaves Pending Confirmation this way:
	 *
	 * 1. The scheduled auto-cancel Action Scheduler job is unscheduled,
	 *    so it can't later cancel an order that has already moved on.
	 * 2. The verification token is invalidated, so any previously
	 *    issued link stops working immediately - even if the order is
	 *    later moved back into Pending Confirmation. Verification is
	 *    never silently restarted on re-entry; only an explicit admin
	 *    "Resend verification link" action can issue a working link
	 *    again.
	 * 3. META_CANCELLED_VIA is recorded as 'external', distinguishing
	 *    this from the plugin's own auto-cancel timeout for the
	 *    order-screen status indicator.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Previous status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order object.
	 *
	 * @return void
	 */
	public function handle_pending_confirmation_exit(
		int $order_id,
		string $from,
		string $to,
		WC_Order $order
	): void {

		if ( COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM !== $from ) {
			return;
		}

		if ( COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM === $to ) {
			return;
		}

		$this->unschedule_auto_cancel( $order_id );

		$this->token_manager->invalidate_token( $order, false );

		$order->update_meta_data(
			COD_Verify_Helper::META_CANCELLED_VIA,
			'external'
		);

		$order->save();

		$this->send_customer_status_email( $order, $to );
	}

	/**
	 * When true, leaving Pending Confirmation sends no customer email.
	 *
	 * Set by COD_Verify_Deactivator, which moves every waiting order to
	 * On hold as housekeeping - customers shouldn't be emailed about that.
	 *
	 * @var bool
	 */
	public static bool $suppress_customer_emails = false;

	/**
	 * Map of target status => WooCommerce customer email to send when an
	 * order is moved out of Pending Confirmation manually.
	 *
	 * WooCommerce only sends these for specific "from" statuses (pending,
	 * failed, on-hold, ...), which never include Pending Confirmation, so
	 * without this the customer would hear nothing. Completed and Refunded
	 * are not listed: WooCommerce already sends those from any status.
	 */
	const CUSTOMER_EMAIL_FOR_STATUS = array(
		'processing' => 'WC_Email_Customer_Processing_Order',
		'on-hold'    => 'WC_Email_Customer_On_Hold_Order',
		'cancelled'  => 'WC_Email_Customer_Cancelled_Order',
		'failed'     => 'WC_Email_Customer_Failed_Order',
	);

	/**
	 * Send WooCommerce's own customer email for the order's new status
	 * after a manual / external move out of Pending Confirmation.
	 *
	 * Uses WooCommerce's emails (not this plugin's), since the customer
	 * did not verify: e.g. the plugin's "cancelled" email explains a
	 * verification timeout, which is not why a merchant cancelled it.
	 * Each email still respects its own WooCommerce > Settings > Emails
	 * on/off switch.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $to    New status (without wc- prefix).
	 *
	 * @return void
	 */
	private function send_customer_status_email( WC_Order $order, string $to ): void {

		if ( self::$suppress_customer_emails || ! isset( self::CUSTOMER_EMAIL_FOR_STATUS[ $to ] ) ) {
			return;
		}

		/**
		 * Filters whether to email the customer when an order is moved out
		 * of Pending Confirmation manually (status dropdown, bulk action,
		 * REST API, another plugin).
		 *
		 * @param bool     $send  Whether to send. Default true.
		 * @param WC_Order $order Order object.
		 * @param string   $to    New status.
		 */
		if ( ! apply_filters( 'cod_verify_send_customer_email_on_manual_status_change', true, $order, $to ) ) {
			return;
		}

		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ self::CUSTOMER_EMAIL_FOR_STATUS[ $to ] ] ?? null;

		if ( $email instanceof WC_Email ) {
			$email->trigger( $order->get_id(), $order );
		}
	}
}
