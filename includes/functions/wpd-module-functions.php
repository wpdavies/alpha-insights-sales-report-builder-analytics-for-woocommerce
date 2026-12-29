<?php
/**
 *
 * Module Functions
 *
 * Optional parts of Alpha Insights that a store can switch on or off from
 * Settings → Modules. A switched-off module adds no menu items and runs no
 * background work.
 *
 * @package Alpha Insights
 * @since 6.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 * Option holding the on/off state of each module.
 */
define( 'WPD_AI_MODULES_OPTION', 'wpd_ai_modules' );

/**
 * Module keys with their default state and whether they need Pro.
 *
 * Kept free of translations so it can be read while the plugin loads.
 *
 * @return array<string, array{default: int, is_pro: bool}>
 */
function wpdai_get_module_defaults() {
	return apply_filters(
		'wpd_ai_module_defaults',
		array(
			'meta_ads'   => array( 'default' => 1, 'is_pro' => true ),
			'google_ads' => array( 'default' => 1, 'is_pro' => true ),
			'ab_testing' => array( 'default' => 0, 'is_pro' => false ),
			'inventory'  => array( 'default' => 0, 'is_pro' => true ),
		)
	);
}

/**
 * The modules a store can switch on or off, with their display text.
 *
 * @return array<string, array{label: string, description: string, is_pro: bool, default: int, beta: bool, logo_url: string, settings_url: string}>
 */
function wpdai_get_module_definitions() {

	$modules = array(
		'meta_ads' => array(
			'label'        => __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'description'  => __( 'Bring Facebook and Instagram ad spend and campaign results into your profit reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'is_pro'       => true,
			'default'      => 1,
			'beta'         => false,
			'logo_url'     => WPD_AI_URL_PATH . 'assets/img/integrations/meta-logo.png',
			'settings_url' => wpdai_admin_page_url( 'settings-facebook' ),
		),
		'google_ads' => array(
			'label'        => __( 'Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'description'  => __( 'Bring Google Ads spend and campaign results into your profit reports, and send profit conversions back to Google.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'is_pro'       => true,
			'default'      => 1,
			'beta'         => false,
			'logo_url'     => WPD_AI_URL_PATH . 'assets/img/integrations/google-ads-logo.png',
			'settings_url' => wpdai_admin_page_url( 'settings-google-ads' ),
		),
		'ab_testing' => array(
			'label'        => __( 'A/B Testing', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'description'  => __( 'Split visitors between versions of a page and see which one sells more.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'is_pro'       => false,
			'default'      => 0,
			'beta'         => true,
			'logo_url'     => '',
			'settings_url' => '',
		),
		'inventory' => array(
			'label'        => __( 'Inventory Planning', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'description'  => __( 'Stock Planner shows when each product will run out. Purchasing lists reorder links saved on your expenses.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'is_pro'       => true,
			'default'      => 0,
			'beta'         => false,
			'logo_url'     => '',
			'settings_url' => '',
		),
	);

	return apply_filters( 'wpd_ai_module_definitions', $modules );

}

/**
 * Saved on/off state for every module.
 *
 * The first time this runs on a store it works out sensible defaults and saves
 * them: a module that is off by default is switched on if the store already
 * has data for it, so updating the plugin never hides something in use.
 *
 * @param bool $refresh Re-read the saved option instead of the in-request cache.
 * @return array<string, int>
 */
function wpdai_get_module_settings( $refresh = false ) {

	static $settings = null;

	if ( null !== $settings && ! $refresh ) {
		return $settings;
	}

	$definitions = wpdai_get_module_defaults();
	$saved       = get_option( WPD_AI_MODULES_OPTION, false );

	if ( ! is_array( $saved ) ) {
		$saved = wpdai_get_initial_module_settings( $definitions );
		update_option( WPD_AI_MODULES_OPTION, $saved, true );
	}

	$settings = array();
	foreach ( $definitions as $key => $definition ) {
		$settings[ $key ] = isset( $saved[ $key ] ) ? (int) (bool) $saved[ $key ] : (int) $definition['default'];
	}

	return $settings;

}

/**
 * Work out the starting module state for a store that has never saved it.
 *
 * @param array $definitions Module defaults from wpdai_get_module_defaults().
 * @return array<string, int>
 */
function wpdai_get_initial_module_settings( $definitions ) {

	global $wpdb;

	$settings = array();
	foreach ( $definitions as $key => $definition ) {
		$settings[ $key ] = (int) $definition['default'];
	}

	// A/B Testing: keep it on for stores that already have tests.
	$experiments_table = $wpdb->prefix . 'wpd_ai_experiments';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off check, result saved to an option.
	$table_found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $experiments_table ) );
	if ( $table_found === $experiments_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name built from the prefix.
		if ( $wpdb->get_var( "SELECT 1 FROM `{$experiments_table}` LIMIT 1" ) ) {
			$settings['ab_testing'] = 1;
		}
	}

	// Inventory: keep it on for stores that already saved reorder links on expenses.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off check, result saved to an option.
	$has_reorder_links = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 1",
			'_wpd_repurchasing_url'
		)
	);
	if ( $has_reorder_links ) {
		$settings['inventory'] = 1;
	}

	return $settings;

}

/**
 * Whether a module is switched on.
 *
 * Pro modules are always off in the free version.
 *
 * @param string $module Module key, e.g. ab_testing.
 * @return bool
 */
function wpdai_is_module_enabled( $module ) {

	$definitions = wpdai_get_module_defaults();
	if ( ! isset( $definitions[ $module ] ) ) {
		return false;
	}

	if ( ! empty( $definitions[ $module ]['is_pro'] ) && ( ! defined( 'WPD_AI_PRO' ) || ! WPD_AI_PRO ) ) {
		return false;
	}

	$settings = wpdai_get_module_settings();
	$enabled  = ! empty( $settings[ $module ] );

	return (bool) apply_filters( 'wpd_ai_is_module_enabled', $enabled, $module );

}

/**
 * Save the module switches posted from Settings → Modules.
 *
 * @hook wpd_ai_save_settings
 * @param array $saved Saved settings and whether each changed.
 * @return array
 */
function wpdai_save_module_settings( $saved ) {

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before wpd_ai_save_settings runs.
	if ( ! isset( $_POST['wpd_ai_modules_submitted'] ) ) {
		return $saved;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before wpd_ai_save_settings runs.
	$posted      = isset( $_POST['wpd_ai_modules'] ) && is_array( $_POST['wpd_ai_modules'] ) ? array_map( 'absint', wp_unslash( $_POST['wpd_ai_modules'] ) ) : array();
	$definitions = wpdai_get_module_defaults();
	$current     = wpdai_get_module_settings();
	$new         = array();

	foreach ( $definitions as $key => $definition ) {
		// Pro modules can't be changed from the free version; keep what was saved.
		if ( ! empty( $definition['is_pro'] ) && ( ! defined( 'WPD_AI_PRO' ) || ! WPD_AI_PRO ) ) {
			$new[ $key ] = $current[ $key ];
			continue;
		}
		$new[ $key ] = ! empty( $posted[ $key ] ) ? 1 : 0;
	}

	$saved['Modules'] = update_option( WPD_AI_MODULES_OPTION, $new, true );

	// Refresh the in-request cache so the switches below show what was saved.
	wpdai_get_module_settings( true );

	// Menus are built from the module state, so send the user back to a fresh page load.
	if ( $saved['Modules'] ) {
		add_action( 'admin_notices', 'wpdai_modules_saved_reload_notice' );
	}

	return $saved;

}
add_filter( 'wpd_ai_save_settings', 'wpdai_save_module_settings' );

/**
 * Menus are already built when settings save, so tell the user the change shows on the next page.
 *
 * @return void
 */
function wpdai_modules_saved_reload_notice() {
	if ( ! function_exists( 'is_wpdai_page' ) || ! is_wpdai_page() ) {
		return;
	}
	$url = add_query_arg(
		array(
			'page'    => WPDAI_Admin_Menu::$settings_slug,
			'subpage' => 'integrations',
		),
		admin_url( 'admin.php' )
	);
	echo '<div class="notice notice-info wpd-notice"><p>' . wp_kses_post(
		sprintf(
			/* translators: %s: link to reload the Modules page */
			__( 'Your modules have been updated. <a href="%s">Reload the page</a> to see the new menu.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			esc_url( $url )
		)
	) . '</p></div>';
}

/**
 * Output the module switches shown at the top of Settings → Modules.
 *
 * @return void
 */
function wpdai_output_module_switches() {

	$definitions = wpdai_get_module_definitions();
	$settings    = wpdai_get_module_settings();
	$is_pro      = defined( 'WPD_AI_PRO' ) && WPD_AI_PRO;

	?>
	<div class="wpd-wrapper wpd-modules">
		<input type="hidden" name="wpd_ai_modules_submitted" value="1">
		<div class="wpd-modules-header">
			<div>
				<h3 class="wpd-modules-title"><?php esc_html_e( 'Modules', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h3>
				<p class="wpd-meta"><?php esc_html_e( 'Turn on only what your store uses. A module that is off is hidden from the menu and does no background work.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
			</div>
			<?php submit_button( __( 'Save Modules', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'primary', 'submit', false ); ?>
		</div>
		<div class="wpd-modules-list">
			<?php foreach ( $definitions as $key => $definition ) : ?>
				<?php
				$locked     = ! empty( $definition['is_pro'] ) && ! $is_pro;
				$checked    = ! $locked && ! empty( $settings[ $key ] );
				$field_id   = 'wpd-module-' . $key;
				$row_class  = 'wpd-module-row' . ( $locked ? ' wpd-module-row-locked' : '' ) . ( $checked ? ' wpd-module-row-on' : '' );
				?>
				<div class="<?php echo esc_attr( $row_class ); ?>">
					<div class="wpd-module-icon">
						<?php if ( ! empty( $definition['logo_url'] ) ) : ?>
							<img src="<?php echo esc_url( $definition['logo_url'] ); ?>" alt="">
						<?php else : ?>
							<span class="dashicons <?php echo esc_attr( 'inventory' === $key ? 'dashicons-archive' : 'dashicons-randomize' ); ?>"></span>
						<?php endif; ?>
					</div>
					<div class="wpd-module-text">
						<label for="<?php echo esc_attr( $field_id ); ?>" class="wpd-module-label">
							<?php echo esc_html( $definition['label'] ); ?>
							<?php if ( ! empty( $definition['beta'] ) ) : ?>
								<span class="wpd-module-badge"><?php esc_html_e( 'Beta', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $definition['is_pro'] ) ) : ?>
								<span class="wpd-module-badge wpd-module-badge-pro"><?php esc_html_e( 'Pro', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
							<?php endif; ?>
						</label>
						<div class="wpd-meta"><?php echo esc_html( $definition['description'] ); ?></div>
						<?php if ( $checked && ! empty( $definition['settings_url'] ) ) : ?>
							<a class="wpd-module-configure" href="<?php echo esc_url( $definition['settings_url'] ); ?>"><?php esc_html_e( 'Connect & configure', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?> &rarr;</a>
						<?php endif; ?>
					</div>
					<div class="wpd-module-switch">
						<?php if ( $locked ) : ?>
							<a href="#pro-feature" class="button wpd-trigger-upgrade-modal"><?php esc_html_e( 'Upgrade', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
						<?php else : ?>
							<label class="wpd-switch">
								<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="wpd_ai_modules[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?>>
								<span class="wpd-switch-slider" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php echo esc_html( $definition['label'] ); ?></span>
							</label>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php

}
