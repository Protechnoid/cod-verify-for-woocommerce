<?php
/**
 * Settings Page
 *
 * Handles the plugin settings page.
 *
 * @package COD_Verify_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings Page.
 */
class COD_Verify_Settings_Page {

	/**
	 * Settings tabs.
	 *
	 * Array of tab instances keyed by tab slug.
	 *
	 * @var array<string, COD_Verify_Settings_Tab_Interface>
	 */
	private array $tabs;

	/**
	 * Constructor.
	 *
	 * @param array<string, COD_Verify_Settings_Tab_Interface> $tabs Settings tab instances.
	 */
	public function __construct( array $tabs ) {

		$this->tabs = $tabs;
	}

	/**
	 * Register the plugin settings page.
	 *
	 * @return void
	 */
	public function register_admin_menu(): void {

		add_menu_page(
			__( 'COD Verify Settings', 'cod-verify-for-woocommerce' ),
			__( 'COD Verify', 'cod-verify-for-woocommerce' ),
			'manage_woocommerce',
			COD_Verify_Helper::PAGE_SETTINGS,
			array( $this, 'render_settings_page' ),
			'dashicons-shield-alt',
			56
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		?>

		<div class="wrap">

			<h1 class="cod-verify-h1">
				<?php esc_html_e( 'COD Verify Settings', 'cod-verify-for-woocommerce' ); ?>
			</h1>

			<p class="cod-verify-page-description">
				<?php
				esc_html_e(
					'Configure the core settings for COD Verify, including plugin status and the customer verification timeout.',
					'cod-verify-for-woocommerce'
				);
				?>
			</p>

			<?php $this->render_admin_notices(); ?>

			<?php
			$this->render_tabs();
			$this->render_active_tab();
			?>

		</div>

		<?php
	}

	/**
	 * Render admin notices.
	 *
	 * @return void
	 */
	private function render_admin_notices(): void {

		// Read-only redirect indicator. It does not perform a state-changing
		// action, so WordPress nonce verification is not applicable.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect indicator; no state-changing action is performed.
		$saved = isset( $_GET['saved'] ) ? sanitize_text_field( wp_unslash( $_GET['saved'] ) ) : '';

		if ( '1' === $saved ) {
			?>

			<div class="notice notice-success is-dismissible">

				<p>
					<?php esc_html_e( 'Settings saved successfully.', 'cod-verify-for-woocommerce' ); ?>
				</p>

			</div>

			<?php
		}

		$this->render_disabled_with_pending_notice();

		// Read-only redirect indicator, same as 'saved' above.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect indicator; no state-changing action is performed.
		$timeout_capped = isset( $_GET['timeout_capped'] ) ? sanitize_text_field( wp_unslash( $_GET['timeout_capped'] ) ) : '';

		if ( '1' === $timeout_capped ) {
			?>

			<div class="notice notice-warning is-dismissible">

				<p>
					<?php esc_html_e( 'The verification timeout was reduced to the maximum of 7 days.', 'cod-verify-for-woocommerce' ); ?>
				</p>

			</div>

			<?php
		}
	}

	/**
	 * Process a settings form submission for the active tab.
	 *
	 * Hooked on admin_init so it runs before any admin output is sent -
	 * the tab's save handler redirects after saving, and a redirect
	 * issued from inside the page render only works on servers that
	 * happen to buffer output.
	 *
	 * @return void
	 */
	public function handle_save(): void {

		// Read-only routing check. The tab's own save handler verifies
		// the nonce and the user's capability before changing anything.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only; the tab handler verifies its own nonce.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( COD_Verify_Helper::PAGE_SETTINGS !== $page ) {
			return;
		}

		$tab = $this->get_active_tab_instance();

		if ( null !== $tab ) {
			$tab->handle_save();
		}
	}

	/**
	 * Warn when verification is turned off while orders are still
	 * waiting in Pending Confirmation: their links no longer work and
	 * auto-cancel is paused, so they need a manual decision.
	 *
	 * @return void
	 */
	private function render_disabled_with_pending_notice(): void {

		if ( COD_Verify_Helper::is_plugin_enabled() || ! function_exists( 'wc_get_orders' ) ) {
			return;
		}

		$waiting = count(
			wc_get_orders(
				array(
					'status' => COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM,
					'limit'  => -1,
					'return' => 'ids',
				)
			)
		);

		if ( 0 === $waiting ) {
			return;
		}

		$orders_url = ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() )
			? admin_url( 'admin.php?page=wc-orders&status=wc-' . COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM )
			: admin_url( 'edit.php?post_type=shop_order&post_status=wc-' . COD_Verify_Helper::ORDER_STATUS_PENDING_CONFIRM );
		?>

		<div class="notice notice-warning">

			<p>
				<strong>
					<?php
					printf(
						/* translators: %d: number of orders waiting for verification. */
						esc_html( _n( '%d order is still waiting for verification.', '%d orders are still waiting for verification.', $waiting, 'cod-verify-for-woocommerce' ) ),
						(int) $waiting
					);
					?>
				</strong>
				<?php esc_html_e( 'While COD Verify is turned off, these orders won\'t be auto-cancelled and customers\' verification links won\'t work. Confirm or update them manually.', 'cod-verify-for-woocommerce' ); ?>
				<a href="<?php echo esc_url( $orders_url ); ?>"><?php esc_html_e( 'View waiting orders', 'cod-verify-for-woocommerce' ); ?></a>
			</p>

		</div>

		<?php
	}

	/**
	 * Render the active settings tab.
	 *
	 * @return void
	 */
	private function render_active_tab(): void {

		$tab = $this->get_active_tab_instance();

		if ( null !== $tab ) {
			$tab->render();
		}
	}

	/**
	 * Get the active tab instance, falling back to the first tab when
	 * the requested tab doesn't exist.
	 *
	 * @return COD_Verify_Settings_Tab_Interface|null
	 */
	private function get_active_tab_instance(): ?COD_Verify_Settings_Tab_Interface {

		$active_tab = $this->get_active_tab();

		if ( isset( $this->tabs[ $active_tab ] ) ) {
			return $this->tabs[ $active_tab ];
		}

		$first_tab = reset( $this->tabs );

		return false !== $first_tab ? $first_tab : null;
	}

	/**
	 * Get the active settings tab.
	 *
	 * @return string
	 */
	private function get_active_tab(): string {

		// Read-only navigation parameter. It does not perform a state-changing
		// action, so WordPress nonce verification is not applicable.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter; no state-changing action is performed.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return '' !== $tab
			? $tab
			: COD_Verify_Helper::SETTINGS_GENERAL;
	}

	/**
	 * Render the settings navigation tabs.
	 *
	 * @return void
	 */
	private function render_tabs(): void {

		// Don't render navigation if only one tab exists.
		if ( count( $this->tabs ) <= 1 ) {
			return;
		}

		$active_tab = $this->get_active_tab();

		echo '<h2 class="nav-tab-wrapper">';

		foreach ( $this->tabs as $tab ) {

			$url = add_query_arg(
				array(
					'page' => COD_Verify_Helper::PAGE_SETTINGS,
					'tab'  => $tab->get_slug(),
				),
				admin_url( 'admin.php' )
			);

			printf(
				'<a href="%1$s" class="nav-tab %2$s">%3$s</a>',
				esc_url( $url ),
				$active_tab === $tab->get_slug() ? 'nav-tab-active' : '',
				esc_html( $tab->get_title() )
			);
		}

		echo '</h2>';
	}
}
