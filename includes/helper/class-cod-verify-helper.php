<?php
/**
 * Helper class
 *
 * Provides shared constants used throughout the plugin.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared plugin constants.
 */
class COD_Verify_Helper {

	/**
	 * Order statuses.
	 */
	const ORDER_STATUS_PENDING_CONFIRM = 'pending-confirm';

	/**
	 * Order meta keys.
	 */
	const META_TOKEN         = '_cod_verify_token';
	const META_TOKEN_EXPIRES = '_cod_verify_token_expires';
	const META_TOKEN_USED    = '_cod_verify_token_used';
	const META_CONFIRMED_AT  = '_cod_verify_confirmed_at';
	const META_CONFIRMED_VIA = '_cod_verify_confirmed_via';
	const META_CANCELLED_VIA = '_cod_verify_cancelled_via';

	/**
	 * Action Scheduler hook names.
	 */
	const ACTION_CANCEL_ORDER = 'cod_verify_cancel_unconfirmed_order';

	/**
	 * Action Scheduler group.
	 */
	const ACTION_GROUP = 'cod-verify';

	/**
	 * Settings option names.
	 */
	const OPTION_GENERAL_SETTINGS = 'cod_verify_settings_general';

	/**
	 * Transient/option flag: set on activation, tells the plugin to
	 * reschedule auto-cancel actions for orders left in Pending
	 * Confirmation once WooCommerce (and Action Scheduler) are ready.
	 */
	const OPTION_RESCHEDULE_FLAG = 'cod_verify_reschedule_pending_orders';

	/**
	 * Verification timeout units.
	 */
	const TIMEOUT_MINUTES = 'minutes';
	const TIMEOUT_HOURS   = 'hours';

	/**
	 * Longest allowed verification timeout: 7 days, expressed in each
	 * unit. Keeps a typo (e.g. a value in seconds entered as hours) from
	 * holding orders in Pending Confirmation for months.
	 */
	const MAX_TIMEOUT_MINUTES = 10080;
	const MAX_TIMEOUT_HOURS   = 168;

	/**
	 * Admin page slug.
	 */
	const PAGE_SETTINGS = 'cod-verify-settings';

	/**
	 * Settings tabs.
	 */
	const SETTINGS_GENERAL = 'general';

	/**
	 * Get the General plugin settings.
	 *
	 * @return array
	 */
	public static function get_general_settings(): array {

		$settings = get_option(
			self::OPTION_GENERAL_SETTINGS,
			array()
		);

		return wp_parse_args(
			$settings,
			array(
				'enabled'                  => 1,
				'timeout'                  => 6,
				'timeout_unit'             => self::TIMEOUT_HOURS,
				'notify_merchant'          => 1,
				// Default all controllable notification emails to
				// enabled, so upgrading to this setting doesn't
				// silently change behavior for existing installs -
				// these emails always sent unconditionally before
				// this setting existed.
				'merchant_order_confirmed' => 1,
				'merchant_order_cancelled' => 1,
				'customer_order_confirmed' => 1,
				'customer_order_cancelled' => 1,
			)
		);
	}

	/**
	 * Check whether the plugin is enabled.
	 *
	 * @return bool
	 */
	public static function is_plugin_enabled(): bool {

		$settings = self::get_general_settings();

		return (bool) $settings['enabled'];
	}

	/**
	 * Keep a timeout value between 1 and the 7-day maximum for its unit.
	 *
	 * Unknown units are treated as hours, matching get_token_lifetime().
	 *
	 * @param int    $value Timeout value.
	 * @param string $unit  Timeout unit (minutes or hours).
	 *
	 * @return int
	 */
	public static function clamp_timeout( int $value, string $unit ): int {

		$max = self::TIMEOUT_MINUTES === $unit
			? self::MAX_TIMEOUT_MINUTES
			: self::MAX_TIMEOUT_HOURS;

		return min( max( 1, $value ), $max );
	}

	/**
	 * Get the token lifetime in seconds.
	 *
	 * @return int
	 */
	public static function get_token_lifetime(): int {

		$settings = self::get_general_settings();

		$unit  = sanitize_key( $settings['timeout_unit'] );
		$value = self::clamp_timeout( absint( $settings['timeout'] ), $unit );

		switch ( $unit ) {

			case self::TIMEOUT_MINUTES:
				return $value * MINUTE_IN_SECONDS;

			case self::TIMEOUT_HOURS:
			default:
				// Default to hours for unknown or invalid values.
				return $value * HOUR_IN_SECONDS;
		}
	}

	/**
	 * Get the token lifetime label.
	 *
	 * @return string
	 */
	public static function get_token_lifetime_label(): string {

		$settings = self::get_general_settings();

		$unit  = sanitize_key( $settings['timeout_unit'] );
		$value = self::clamp_timeout( absint( $settings['timeout'] ), $unit );

		$labels = array(
			self::TIMEOUT_MINUTES => _n(
				'minute',
				'minutes',
				$value,
				'cod-verify-for-woocommerce'
			),
			self::TIMEOUT_HOURS   => _n(
				'hour',
				'hours',
				$value,
				'cod-verify-for-woocommerce'
			),
		);

		/* translators: 1: Timeout value, 2: Timeout unit. */
		return sprintf(
			'%1$d %2$s',
			$value,
			// Default to hours for unknown or invalid values.
			$labels[ $unit ] ?? $labels[ self::TIMEOUT_HOURS ]
		);
	}
}
