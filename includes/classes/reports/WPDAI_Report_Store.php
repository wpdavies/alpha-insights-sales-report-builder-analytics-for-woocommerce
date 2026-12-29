<?php
/**
 * Report store: saved report configs (one option per report) and the default report templates.
 *
 * Lists, creates, updates and deletes reports, keeps slugs unique, and installs, imports and resets the
 * default reports that ship in includes/reports/.
 *
 * Split out of WPDAI_Report_Builder in 6.0.0. WPDAI_Report_Builder keeps a method of the same name for
 * each public method here, so existing callers keep working.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Store {

    /** Option holding a report's config: prefix + slug. */
    const CONFIG_PREFIX = 'wpd_dashboard_config_';

    /**
     * Option holding a report's 5.x config from before its conversion to schema 2: prefix + slug. Kept
     * until 7.0. Deliberately not under CONFIG_PREFIX, which lists installed reports.
     */
    const V5_BACKUP_PREFIX = 'wpd_ai_report_v5_';

    /**
     * Option holding a report's 6.0 config, set aside by 5.18.6 or later when a store went back to 5.x:
     * prefix + slug. restore_after_rollback() puts it back.
     */
    const V6_STASH_PREFIX = 'wpd_ai_report_v6_';

    /** Set by 5.18.6 or later when it set the 6.0 reports aside; cleared by restore_after_rollback(). */
    const ROLLED_BACK_OPTION = 'wpd_ai_rolled_back_from_6';

    /**
     * After a store went back to 5.x and returned to 6.0, put back the reports 5.x set aside. A report that
     * was changed in 5.x keeps the 5.x version (it converts again when opened); the rest get their 6.0
     * config back, so 6.0 edits survive the round trip. Reports made in 6.0, which 5.x removed, come back.
     *
     * Runs once: the flag is autoloaded, so checking it costs nothing.
     *
     * @since 6.0.0
     * @return int Reports put back.
     */
    public static function restore_after_rollback() {
        if ( ! get_option( self::ROLLED_BACK_OPTION ) ) {
            return 0;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time upgrade step.
        $names    = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::V6_STASH_PREFIX ) . '%' ) );
        $restored = 0;
        foreach ( (array) $names as $option ) {
            $slug    = substr( $option, strlen( self::V6_STASH_PREFIX ) );
            $stashed = get_option( $option );
            $current = get_option( self::CONFIG_PREFIX . $slug );
            if ( is_array( $stashed ) && WPDAI_Report_Schema::is_current( $stashed ) ) {
                $unchanged = is_array( $current ) && ! WPDAI_Report_Schema::is_current( $current ) && $current == get_option( self::V5_BACKUP_PREFIX . $slug ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Same config, whatever the key order.
                if ( false === $current || $unchanged ) {
                    update_option( self::CONFIG_PREFIX . $slug, $stashed, false );
                    ++$restored;
                }
            }
            delete_option( $option );
        }
        delete_option( self::ROLLED_BACK_OPTION );
        if ( class_exists( 'WPDAI_Report_Widget_Data' ) ) {
            WPDAI_Report_Widget_Data::flush();
        }
        wpdai_write_log( sprintf( 'Back on 6.0 after 5.x: %d of %d reports set aside by 5.x put back.', $restored, count( (array) $names ) ), 'reports' );
        return $restored;
    }

    /**
     * A report's config by slug, in schema 2.
     *
     * A 5.x config is converted the first time it is loaded: the 5.x copy is kept as a backup and the
     * converted config is saved in its place.
     *
     * @since 6.0.0
     * @param string $slug    Report slug.
     * @param bool   $convert Convert and save a 5.x config. False returns the stored config as it is.
     * @return array|false Config, or false when there is no such report.
     */
    public static function get_config( $slug, $convert = true ) {

        $slug   = sanitize_key( (string) $slug );
        $config = '' !== $slug ? get_option( self::CONFIG_PREFIX . $slug ) : false;
        if ( is_string( $config ) ) {
            $decoded = json_decode( $config, true );
            $config  = is_array( $decoded ) ? $decoded : false;
        }
        if ( ! is_array( $config ) ) {
            return false;
        }
        if ( ! $convert || WPDAI_Report_Schema::is_current( $config ) ) {
            return $config;
        }

        $converted = WPDAI_Report_Schema::migrate( $config );

        // Keep the first 5.x copy: a later conversion of a restored report must not replace it.
        if ( false === get_option( self::V5_BACKUP_PREFIX . $slug ) ) {
            add_option( self::V5_BACKUP_PREFIX . $slug, $config, '', false );
        }
        update_option( self::CONFIG_PREFIX . $slug, $converted, false );

        wpdai_write_log( sprintf( 'Report %s converted to schema 2 (%d widgets).', $slug, count( $converted['widgets'] ) ), 'reports' );

        return $converted;
    }

    /**
     * A report in schema 2, whatever it is stored as. With WPDAI_Report_Schema::SAVE_ON_READ (on since
     * 6.0) a 5.x report is converted and saved, its 5.x config kept as a backup; with it off, the report
     * is converted in memory only.
     *
     * @since 6.0.0
     * @param string $slug Report slug.
     * @return array|false
     */
    public static function get_schema2( $slug ) {
        $config = self::get_config( $slug, WPDAI_Report_Schema::SAVE_ON_READ );
        if ( ! is_array( $config ) ) {
            return false;
        }
        return WPDAI_Report_Schema::is_current( $config ) ? $config : WPDAI_Report_Schema::migrate( $config );
    }

    /**
     * Reports with a 5.x backup.
     *
     * @since 6.0.0
     * @return array slug => array( name, has_report )
     */
    public static function get_v5_backups() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin tool listing.
        $names   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( self::V5_BACKUP_PREFIX ) . '%' ) );
        $backups = array();
        foreach ( (array) $names as $option ) {
            $slug   = substr( $option, strlen( self::V5_BACKUP_PREFIX ) );
            $backup = get_option( $option );
            if ( ! is_array( $backup ) ) {
                continue;
            }
            $backups[ $slug ] = array(
                'name'       => isset( $backup['name'] ) ? (string) $backup['name'] : $slug,
                'has_report' => false !== get_option( self::CONFIG_PREFIX . $slug ),
            );
        }
        return $backups;
    }

    /**
     * Put a report's 5.x config back. The backup is kept, so the report converts again when it is next
     * opened in 6.0; restoring is for going back to 5.x, or for converting again after a fix.
     *
     * @since 6.0.0
     * @param string $slug Report slug.
     * @return bool
     */
    public static function restore_v5( $slug ) {
        $slug   = sanitize_key( (string) $slug );
        $backup = get_option( self::V5_BACKUP_PREFIX . $slug );
        if ( ! is_array( $backup ) ) {
            return false;
        }
        update_option( self::CONFIG_PREFIX . $slug, $backup, false );
        wpdai_write_log( sprintf( 'Report %s restored to its 5.x layout.', $slug ), 'reports' );
        return true;
    }

    /**
     * First install default dashboard configs
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function first_install_default_dashboard_configs() {

        $initial_install = get_option( 'wpd_ai_initial_report_configs_install', 0 );
        if ( $initial_install == 0 ) {
            // Use override=false to skip any reports that might already exist
            self::import_all_default_reports( false );
            update_option( 'wpd_ai_initial_report_configs_install', 1, false );
        }

    }

    /** Option listing the default reports already installed once, so a deleted one is not put back. */
    const INSTALLED_DEFAULTS_OPTION = 'wpd_ai_default_reports_installed';

    /**
     * Default reports installed once, when the store can use them: those that depend on a module or data,
     * and those new in 6.0, so stores upgrading from 5.x get them too.
     */
    const CONDITIONAL_DEFAULTS = array( 'brand-performance', 'supplier-performance', 'experiments', 'subscriptions', 'marketing-overview', 'retention', 'inventory' );

    /**
     * The default reports, slug => report ready to save: the 6.0 templates once template updates are on
     * (reports new in 6.0 included, retired ones left out), the 5.x files until then.
     *
     * @since 6.0.0
     * @return array<string, array>
     */
    public static function default_report_set() {
        $set = array();
        if ( class_exists( 'WPDAI_Report_Templates' ) && WPDAI_Report_Templates::updates_enabled() ) {
            foreach ( WPDAI_Report_Templates::all() as $slug => $template ) {
                $set[ $slug ] = WPDAI_Report_Templates::for_install( $template );
            }
            return $set;
        }
        foreach ( (array) glob( WPD_AI_PATH . 'includes/reports/*.json' ) as $file ) {
            $data = json_decode( (string) file_get_contents( $file ), true );
            if ( is_array( $data ) && ! empty( $data['dashboard_id'] ) ) {
                $set[ (string) $data['dashboard_id'] ] = $data;
            }
        }
        return $set;
    }

    /**
     * Whether the store can use a default report: its module or data is there.
     *
     * @since 6.0.0
     * @param string $dashboard_id Default report slug.
     * @return bool
     */
    public static function is_default_report_eligible( $dashboard_id ) {
        if ( function_exists( 'wpdai_is_default_report_available' ) && ! wpdai_is_default_report_available( $dashboard_id ) ) {
            return false;
        }
        switch ( $dashboard_id ) {
            case 'brand-performance':
                return function_exists( 'wpdai_is_product_brand_reporting_enabled' ) && wpdai_is_product_brand_reporting_enabled()
                    && function_exists( 'wpdai_site_has_product_brand_data' ) && wpdai_site_has_product_brand_data();
            case 'supplier-performance':
                return function_exists( 'wpdai_is_product_supplier_reporting_enabled' ) && wpdai_is_product_supplier_reporting_enabled()
                    && function_exists( 'wpdai_site_has_product_supplier_data' ) && wpdai_site_has_product_supplier_data();
            case 'experiments':
                return function_exists( 'wpdai_is_module_enabled' ) && wpdai_is_module_enabled( 'ab_testing' );
        }
        if ( false !== strpos( $dashboard_id, 'subscription' ) ) {
            return function_exists( 'wpdai_is_wc_subscriptions_active' ) && wpdai_is_wc_subscriptions_active();
        }
        return true;
    }

    /**
     * A default report ready to install: the 6.0 template with its install record once template updates
     * are on (WPDAI_Report_Templates::updates_enabled()), the 5.x default until then.
     *
     * @since 6.0.0
     * @param string $dashboard_id Default report slug.
     * @return array|null
     */
    public static function default_report_data( $dashboard_id ) {
        $dashboard_id = sanitize_key( (string) $dashboard_id );
        if ( class_exists( 'WPDAI_Report_Templates' ) && WPDAI_Report_Templates::updates_enabled() ) {
            $template = WPDAI_Report_Templates::get( $dashboard_id );
            return $template ? WPDAI_Report_Templates::for_install( $template ) : null;
        }
        $file = WPD_AI_PATH . 'includes/reports/dashboard-config-' . $dashboard_id . '.json';
        if ( ! file_exists( $file ) ) {
            return null;
        }
        $data = json_decode( (string) file_get_contents( $file ), true );
        return is_array( $data ) && ! empty( $data['dashboard_id'] ) ? $data : null;
    }

    /**
     * Install each default report that depends on a module or data (brand, supplier, A/B test and
     * subscription reports) once the store can use it. Each is installed once: a store owner who deletes
     * one does not get it back. Replaces the one-off install functions of 5.x.
     *
     * @since 6.0.0
     * @return string[] Slugs installed.
     */
    public static function maybe_install_new_default_reports() {

        // The first install puts in every default report the store can use.
        if ( ! get_option( 'wpd_ai_initial_report_configs_install', 0 ) ) {
            return array();
        }

        $done = get_option( self::INSTALLED_DEFAULTS_OPTION, null );
        if ( ! is_array( $done ) ) {
            // First run on this site: the conditional reports already here count as installed.
            $done = array();
            foreach ( self::CONDITIONAL_DEFAULTS as $dashboard_id ) {
                if ( false !== get_option( self::CONFIG_PREFIX . $dashboard_id ) ) {
                    $done[] = $dashboard_id;
                }
            }
            update_option( self::INSTALLED_DEFAULTS_OPTION, $done, true );
        }

        $installed = array();
        foreach ( array_diff( self::CONDITIONAL_DEFAULTS, $done ) as $dashboard_id ) {
            if ( false !== get_option( self::CONFIG_PREFIX . $dashboard_id ) ) {
                $done[] = $dashboard_id;
                continue;
            }
            if ( ! self::is_default_report_eligible( $dashboard_id ) ) {
                continue;
            }
            $data = self::default_report_data( $dashboard_id );
            if ( ! $data ) {
                continue;
            }
            try {
                self::import_single_default_report( $dashboard_id, $data );
                $done[]      = $dashboard_id;
                $installed[] = $dashboard_id;
            } catch ( Exception $e ) {
                wpdai_write_log( sprintf( 'Could not install the %s default report: %s', $dashboard_id, $e->getMessage() ), 'reports' );
            }
        }

        if ( count( $done ) !== count( (array) get_option( self::INSTALLED_DEFAULTS_OPTION, array() ) ) ) {
            update_option( self::INSTALLED_DEFAULTS_OPTION, array_values( array_unique( $done ) ), true );
        }
        if ( $installed ) {
            wpdai_write_log( sprintf( 'Default reports installed: %s.', implode( ', ', $installed ) ), 'reports' );
        }
        return $installed;
    }

    /**
     * @deprecated 6.0.0 Use maybe_install_new_default_reports().
     * @return void
     */
    public static function maybe_install_brand_performance_report() {
        self::maybe_install_new_default_reports();
    }

    /**
     * @deprecated 6.0.0 Use maybe_install_new_default_reports().
     * @return void
     */
    public static function maybe_install_supplier_performance_report() {
        self::maybe_install_new_default_reports();
    }

    /**
     * Get available dashboard reports from the database
     *
     * @since 4.7.0
     *
     * @return array Response array containing all available reports with metadata
     */
    public static function get_available_reports() {
        
        $response = array();

        // Get all options that start with wpd_dashboard_config_ using direct DB query for autoload=false options
        global $wpdb;
        $dashboard_configs = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
                'wpd_dashboard_config_%'
            )
        );

        $reports = array();
        $raw_results = $dashboard_configs;

        if ( $dashboard_configs ) {
            foreach ( $dashboard_configs as $config ) {
                // Extract the dashboard ID from the option name
                $dashboard_id = str_replace( 'wpd_dashboard_config_', '', $config->option_name );
                
                // Parse the config data
                $config_data = maybe_unserialize( $config->option_value );
                
                if ( $config_data && is_array( $config_data ) ) {

                    // Get the last updated time from config
                    $last_updated = 'Unknown';
                    if ( ! empty( $config_data['updated_at'] ) ) {
                        // A timestamp (5.x, and the 6.0 editor), or a date string from an early 6.0 build.
                        $updated      = $config_data['updated_at'];
                        $last_updated = is_numeric( $updated ) ? gmdate( 'Y-m-d H:i:s', (int) $updated ) : (string) $updated;
                    }
                    
                    // Skip default reports that were auto-generated
                    $title = isset( $config_data['title'] ) ? $config_data['title'] : ucfirst( str_replace( '_', ' ', $dashboard_id ) );
                    
                    // Create a report object with full config
                    $report = array(
                        'dashboard_id' => $dashboard_id,
                        'name' => isset( $config_data['name'] ) ? $config_data['name'] : $title,
                        'last_updated' => $last_updated,
                        'report_category' => wpdai_get_report_category( $config_data ),
                        'version_number' => isset( $config_data['version_number'] ) ? $config_data['version_number'] : '1.0',
                        'appear_in_menu' => isset( $config_data['appear_in_menu'] ) ? $config_data['appear_in_menu'] : true,
                        'icon' => isset( $config_data['icon'] ) ? $config_data['icon'] : 'bar_chart',
                        'color' => isset( $config_data['color'] ) ? $config_data['color'] : 'blue',
                        'menu_order' => isset( $config_data['menu_order'] ) ? $config_data['menu_order'] : 0,
                        'is_mandatory' => in_array( $dashboard_id, WPDAI_Report_Builder::$mandatory_report_slugs ), // Flag if this report cannot be deleted
                        'live_share_links' => isset( $config_data['live_share_links'] ) ? $config_data['live_share_links'] : array(), // Add live share links to top level
                        'config' => $config_data // Include the full configuration
                    );
                        
                    $reports[] = $report;

                }
            }
        }

        // Sort reports by menu_order (lowest first)
        usort($reports, function($a, $b) {
            $menu_order_a = isset($a['config']['menu_order']) ? intval($a['config']['menu_order']) : 0;
            $menu_order_b = isset($b['config']['menu_order']) ? intval($b['config']['menu_order']) : 0;
            
            return $menu_order_a - $menu_order_b;
        });

        $response['success'] = true;
        $response['data'] = array(
            'reports' => $reports,
            'total' => count( $reports ),
            'debug' => array(
                'configs_found' => $dashboard_configs ? count($dashboard_configs) : 0,
                'query' => $wpdb->last_query,
            )
        );

        return $response;

    }

    /**
     * Core method for deleting reports
     *
     * @since 4.7.0
     *
     * @param string $report_id The dashboard ID of the report to delete
     * @return array Response array indicating success or failure
     */
    public static function delete_report($report_id) {
        $response = array();

        // Check if this is a mandatory report that cannot be deleted
        if ( in_array( $report_id, WPDAI_Report_Builder::$mandatory_report_slugs ) ) {
            $response['success'] = false;
            $response['message'] = __('This is a required Alpha Insights report and cannot be deleted. You can hide it from the menu by unchecking "Appear in Menu" in the report settings.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            $response['error_code'] = 'mandatory_report';
            return $response;
        }

        // Check if report exists
        $existing_config = get_option('wpd_dashboard_config_' . $report_id);
        if ($existing_config === false) {
            $response['success'] = false;
            $response['message'] = __('Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // Delete the report configuration
        $deleted = delete_option('wpd_dashboard_config_' . $report_id);
        
        // Also clean up the separate last updated option if it exists
        delete_option('wpd_dashboard_last_updated_' . $report_id);
        // And an unpublished draft from the 6.0 editor. The 5.x backup stays, so a deleted report can come back.
        if ( class_exists( 'WPDAI_Report_Editor' ) ) {
            delete_option( WPDAI_Report_Editor::DRAFT_PREFIX . $report_id );
        }
        
        if ($deleted) {
            $response['success'] = true;
            $response['message'] = __('Report deleted successfully.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
        } else {
            $response['success'] = false;
            $response['message'] = __('Failed to delete report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
        }

        return $response;
    }

    /**
     * A report slug that is free to use, built from a name or suggested slug.
     *
     * Avoids installed reports, built-in reports that are not installed yet, and screens
     * that use the subpage parameter (such as Manage Reports).
     *
     * @since 6.0.0
     *
     * @param string $base Report name or suggested slug.
     * @return string
     */
    public static function get_unique_report_slug( $base ) {

        $base = sanitize_title( $base );
        $base = trim( preg_replace( '/[^a-z0-9-]+/', '-', $base ), '-' );
        if ( '' === $base ) {
            $base = 'report';
        }
        $base = substr( $base, 0, 60 );

        $reserved = array( 'manage-reports' );
        if ( function_exists( 'wpdai_get_builtin_report_category_map' ) ) {
            $reserved = array_merge( $reserved, array_keys( wpdai_get_builtin_report_category_map() ) );
        }

        $slug   = $base;
        $suffix = 2;
        while ( in_array( $slug, $reserved, true ) || false !== get_option( 'wpd_dashboard_config_' . $slug ) ) {
            $slug = $base . '-' . $suffix;
            $suffix++;
        }

        return $slug;

    }

    public static function create_report($report_slug, $report_config) {
        $response = array();

        // Validate input
        if (empty($report_slug) || empty($report_config)) {
            $response['success'] = false;
            $response['message'] = __('Report slug and config data are required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // Validate required fields
        if (empty($report_config['name'])) {
            $response['success'] = false;
            $response['message'] = __('Report name is required in config data.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        $report_slug = sanitize_title($report_slug);
        $report_name = sanitize_text_field($report_config['name']);
        $menu_order = isset($report_config['menu_order']) ? intval($report_config['menu_order']) : 0;
        $report_category = wpdai_get_report_category( $report_config );
        $version_number = isset($report_config['version_number']) ? sanitize_text_field($report_config['version_number']) : '1.0';
        $appear_in_menu = isset($report_config['appear_in_menu']) ? (bool) $report_config['appear_in_menu'] : true;

        // Validate slug format
        if (!preg_match('/^[a-z0-9-]+$/', $report_slug)) {
            $response['success'] = false;
            $response['message'] = __('Report slug can only contain lowercase letters, numbers, and hyphens.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // Validate version number format (major.minor with 1-2 decimal places)
        if (!preg_match('/^\d+\.\d{1,2}$/', $version_number)) {
            $response['success'] = false;
            $response['message'] = __('Version number must be in format major.minor (e.g., 1.0, 1.21, 2.05).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // Check if report slug already exists
        $existing_config = get_option('wpd_dashboard_config_' . $report_slug);
        if ($existing_config !== false) {
            $response['success'] = false;
            $response['message'] = __('A report with this slug already exists. Please choose a different slug.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // Get icon and color from config with defaults
        $icon = isset($report_config['icon']) ? sanitize_text_field($report_config['icon']) : 'bar_chart';
        $color = isset($report_config['color']) ? sanitize_text_field($report_config['color']) : 'blue';

        // Create the report configuration
        // Start with the report_config if it has additional data (rows, filters, etc.)
        $config = is_array($report_config) ? $report_config : array();
        
        // Ensure required fields are set, overriding anything from report_config
        $config['dashboard_id'] = $report_slug;
        $config['name'] = $report_name;
        $config['menu_order'] = $menu_order;
        $config['report_category'] = $report_category;
        $config['version_number'] = $version_number;
        $config['appear_in_menu'] = $appear_in_menu;
        $config['icon'] = $icon;
        $config['color'] = $color;
        
        // Set defaults for optional fields if not present
        if (!isset($config['realtime_data'])) {
            $config['realtime_data'] = false;
        }
        if (!isset($config['filters'])) {
            $config['filters'] = array(
                'date_preset' => 'last_30_days',
                'comparison_date_selection' => 'previous_period'
            );
        }
        
        // Always update timestamps
        if (!isset($config['created_at'])) {
            $config['created_at'] = current_time('timestamp');
        }
        $config['updated_at'] = current_time('timestamp');

        // Save the configuration with autoload=false for better performance
        $option_name = 'wpd_dashboard_config_' . $report_slug;
        $saved = update_option($option_name, $config, false);
        
        if ($saved !== false) {
            $response['success'] = true;
            $response['message'] = __('Report created successfully!', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            $response['data'] = array(
                'report_slug' => $report_slug,
                'report_name' => $report_name
            );
        } else {
            $response['success'] = false;
            $response['message'] = __('Failed to create report. Please try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
        }

        return $response;
    }

    /**
     * Core method for updating reports
     *
     * @since 4.7.0
     *
     * @param string $original_slug The original slug to identify the report to update
     * @param array $config_data Configuration array containing updated report data
     * @return array Response array indicating success or failure
     */
    public static function update_report($original_slug, $config_data) {
        $response = array();

        // Validate input
        if (empty($original_slug) || empty($config_data)) {
            $response['success'] = false;
            $response['message'] = __('Original slug and config data are required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // Extract values from config data with defaults
        $report_slug = isset($config_data['dashboard_id']) ? $config_data['dashboard_id'] : $original_slug;
        $report_name = isset($config_data['name']) ? $config_data['name'] : '';
        $menu_order = isset($config_data['menu_order']) ? intval($config_data['menu_order']) : 0;
        $report_category = wpdai_get_report_category( $config_data );
        $version_number = isset($config_data['version_number']) ? sanitize_text_field($config_data['version_number']) : '1.0';
        $appear_in_menu = isset($config_data['appear_in_menu']) ? (bool) $config_data['appear_in_menu'] : true;

        // Validate slug format
        if (!preg_match('/^[a-z0-9-]+$/', $report_slug)) {
            $response['success'] = false;
            $response['message'] = __('Report slug can only contain lowercase letters, numbers, and hyphens.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // Check if original report exists
        $existing_config = get_option('wpd_dashboard_config_' . $original_slug);
        if ($existing_config === false) {
            $response['success'] = false;
            $response['message'] = __('Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            return $response;
        }

        // If slug changed, check if new slug already exists
        if ($report_slug !== $original_slug) {
            $new_slug_exists = get_option('wpd_dashboard_config_' . $report_slug);
            if ($new_slug_exists !== false) {
                $response['success'] = false;
                $response['message'] = __('A report with this slug already exists. Please choose a different slug.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
                return $response;
            }
        }

        // Merge existing config with new data - preserve all existing config and only update specific fields
        $config = $existing_config; // Start with the complete existing configuration
        
        // Update only the fields that are provided in config_data
        $config['dashboard_id'] = $report_slug;
        if (!empty($report_name)) {
            $config['name'] = $report_name;
        }
        $config['menu_order'] = $menu_order;
        $config['report_category'] = $report_category;
        $config['version_number'] = $version_number;
        $config['appear_in_menu'] = $appear_in_menu;
        $config['updated_at'] = current_time('timestamp');
        
        // Ensure required fields exist
        if (!isset($config['filters'])) {
            $config['filters'] = array();
        }
        if (!isset($config['created_at'])) {
            $config['created_at'] = current_time('timestamp');
        }

        // If slug changed, delete old option and create new one
        if ($report_slug !== $original_slug) {
            delete_option('wpd_dashboard_config_' . $original_slug);
        }

        // Save the updated configuration with autoload=false for better performance
        $option_name = 'wpd_dashboard_config_' . $report_slug;
        $saved = update_option($option_name, $config, false);
        
        if ($saved !== false) {
            $response['success'] = true;
            $response['message'] = __('Report updated successfully!', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
            $response['data'] = array(
                'report_slug' => $report_slug,
                'report_name' => $config['name']
            );
        } else {
            $response['success'] = false;
            $response['message'] = __('Failed to update report. Please try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce');
        }

        return $response;
    }

    /**
     * Core method for getting default reports
     *
     * @since 4.7.0
     *
     * @return array Response array containing all available default reports with installation status
     */
    public static function get_default_reports() {
        $response = array();

        try {
            $default_set = self::default_report_set();
            if ( empty( $default_set ) ) {
                throw new Exception( 'No default reports found' );
            }

            // Get currently installed reports
            $installed_reports = self::get_installed_report_slugs();

            $default_reports = array();

            foreach ( $default_set as $actual_dashboard_id => $report_data ) {

                if ( function_exists( 'wpdai_is_default_report_available' ) && ! wpdai_is_default_report_available( $actual_dashboard_id ) ) {
                    continue;
                }

                // Check if this report is currently installed by looking at the actual report data
                $is_installed = false;
                if ( in_array( $actual_dashboard_id, $installed_reports ) ) {
                    $is_installed = true;
                }

                $default_reports[] = array(
                    'slug' => $actual_dashboard_id,
                    'name' => isset( $report_data['name'] ) ? $report_data['name'] : ucwords( str_replace( '-', ' ', $actual_dashboard_id ) ),
                    'category' => wpdai_normalize_report_category( isset( $report_data['report_category'] ) ? $report_data['report_category'] : '', $actual_dashboard_id ),
                    'version' => isset( $report_data['version_number'] ) ? $report_data['version_number'] : '1.0',
                    'icon' => isset( $report_data['icon'] ) ? $report_data['icon'] : 'bar_chart',
                    'color' => isset( $report_data['color'] ) ? $report_data['color'] : 'blue',
                    'is_installed' => $is_installed,
                );
            }

            $response['success'] = true;
            $response['data'] = $default_reports;

        } catch ( Exception $e ) {
            $response['success'] = false;
            $response['message'] = $e->getMessage();
        }

        return $response;
    }

    /**
     * Auto-install a mandatory report if it doesn't exist
     * This is called when a user tries to view a mandatory report that hasn't been installed
     *
     * @since 4.7.0
     *
     * @param string $report_slug The slug of the mandatory report to auto-install
     * @return array Response array indicating success or failure
     */
    public static function auto_install_mandatory_report($report_slug) {
        $response = array();
        
        if ( empty( $report_slug ) ) {
            $response['success'] = false;
            $response['message'] = __( 'Report slug is required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
            return $response;
        }

        // Verify this is actually a mandatory report
        if ( ! in_array( $report_slug, WPDAI_Report_Builder::$mandatory_report_slugs ) ) {
            $response['success'] = false;
            $response['message'] = __( 'This report is not a mandatory report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
            return $response;
        }

        try {
            $default_reports = self::default_report_set();
            $report_data     = isset( $default_reports[ $report_slug ] ) ? $default_reports[ $report_slug ] : null;
            if ( ! $report_data ) {
                throw new Exception( 'Mandatory report configuration file not found: ' . $report_slug );
            }

            // Import the report configuration (overwrite if exists)
            $option_name = 'wpd_dashboard_config_' . $report_slug;
            $saved = update_option( $option_name, $report_data, false );

            if ( $saved !== false ) {
                $response['success'] = true;
                $response['message'] = sprintf( 
                    /* translators: %s: Report name or slug */
                    __( 'Mandatory report "%s" has been automatically installed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                    $report_data['name'] ?? $report_slug
                );
                $response['data'] = array(
                    'report_slug' => $report_slug,
                    'report_name' => $report_data['name'] ?? $report_slug,
                    'auto_installed' => true
                );
            } else {
                throw new Exception( 'Failed to save mandatory report configuration' );
            }

        } catch ( Exception $e ) {
            $response['success'] = false;
            $response['message'] = $e->getMessage();
        }

        return $response;
    }

    /**
     * Core method for importing default report
     *
     * @since 4.7.0
     *
     * @param string $report_slug The slug of the report to import
     * @return array Response array indicating success or failure
     */
    public static function import_default_report($report_slug) {
        $response = array();
        
        if ( empty( $report_slug ) ) {
            $response['success'] = false;
            $response['message'] = __( 'Report slug is required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
            return $response;
        }

        if ( function_exists( 'wpdai_is_default_report_available' ) && ! wpdai_is_default_report_available( $report_slug ) ) {
            $response['success'] = false;
            $response['message'] = __( 'This report requires Alpha Insights Pro.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
            return $response;
        }

        try {
            $default_reports = self::default_report_set();
            $report_data     = isset( $default_reports[ $report_slug ] ) ? $default_reports[ $report_slug ] : null;
            if ( ! $report_data ) {
                throw new Exception( 'Report not found in default reports' );
            }

            // Check if report already exists
            $existing_config = get_option( 'wpd_dashboard_config_' . $report_slug );
            if ( $existing_config !== false ) {
                throw new Exception( 'Report already exists. Please delete the existing report first.' );
            }

            // Import the report configuration
            $option_name = 'wpd_dashboard_config_' . $report_slug;
            $saved = update_option( $option_name, $report_data, false );

            if ( $saved !== false ) {
                $response['success'] = true;
                $response['message'] = __( 'Report imported successfully!', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
                $response['data'] = array(
                    'report_slug' => $report_slug,
                    'report_name' => $report_data['name'] ?? $report_slug
                );
            } else {
                throw new Exception( 'Failed to save report configuration' );
            }

        } catch ( Exception $e ) {
            $response['success'] = false;
            $response['message'] = $e->getMessage();
        }

        return $response;
    }

    /**
     * Core method for resetting a default report
     *
     * @since 4.7.0
     *
     * @param string $report_slug The slug of the report to reset to default
     * @return array Response array indicating success or failure
     */
    public static function reset_default_report($report_slug) {
        $response = array();

        if ( empty( $report_slug ) ) {
            $response['success'] = false;
            $response['message'] = __( 'Report slug is required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
            return $response;
        }

        try {
            $default_reports = self::default_report_set();
            $report_data     = isset( $default_reports[ $report_slug ] ) ? $default_reports[ $report_slug ] : null;
            if ( ! $report_data ) {
                throw new Exception( 'Default report file not found for dashboard_id: ' . $report_slug );
            }

            // Use the dashboard_id from the JSON config, not the filename slug
            $actual_dashboard_id = isset( $report_data['dashboard_id'] ) ? $report_data['dashboard_id'] : $report_slug;

            // Set timestamps and ensure report_category, version_number, appear_in_menu, icon, and color are set
            $report_data['created_at'] = current_time( 'timestamp' );
            $report_data['updated_at'] = current_time( 'timestamp' );
            $report_data['report_category'] = wpdai_get_report_category( $report_data );
            if ( ! isset( $report_data['version_number'] ) ) {
                $report_data['version_number'] = '1.0';
            }
            if ( ! isset( $report_data['appear_in_menu'] ) ) {
                $report_data['appear_in_menu'] = true;
            }
            if ( ! isset( $report_data['icon'] ) ) {
                $report_data['icon'] = 'bar_chart';
            }
            if ( ! isset( $report_data['color'] ) ) {
                $report_data['color'] = 'blue';
            }

            // Save the report using the actual dashboard_id from the config (this will overwrite any existing customizations) with autoload=false for better performance
            $option_name = 'wpd_dashboard_config_' . $actual_dashboard_id;
            $saved = update_option( $option_name, $report_data, false );
            
            if ( $saved !== false ) {
                $response['success'] = true;
                $response['message'] = __( 'Report reset to default successfully!', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
                $response['data'] = array(
                    'report_slug' => $actual_dashboard_id,
                    'report_name' => $report_data['name']
                );
            } else {
                throw new Exception( 'Failed to reset report' );
            }

        } catch ( Exception $e ) {
            $response['success'] = false;
            $response['message'] = $e->getMessage();
        }

        return $response;
    }

    /**
     * Core method for saving report config
     *
     * @since 4.7.0
     *
     * @param string $report_slug The unique slug identifying the report
     * @param array $config_data The configuration data to save
     * @return array Response array indicating success or failure
     */
    public static function save_report_config($report_slug, $config_data) {
        $response = array();

        try {
            if ( empty( $report_slug ) || empty( $config_data ) ) {
                throw new Exception( 'Missing required parameters' );
            }

            // Save the configuration with autoload=false for better performance
            $option_name = 'wpd_dashboard_config_' . $report_slug;
            $existing_config = get_option( $option_name, null );

            // A 6.0 report (Manage Reports settings, or its Advanced JSON tab): widgets get the editor's
            // checks, a legacy widget keeps its stored config, and live share links stay as they are.
            if ( class_exists( 'WPDAI_Report_Editor' ) && is_array( $config_data ) && WPDAI_Report_Schema::is_current( $config_data ) ) {
                $legacy = array();
                foreach ( is_array( $existing_config ) && isset( $existing_config['widgets'] ) && is_array( $existing_config['widgets'] ) ? $existing_config['widgets'] : array() as $stored_widget ) {
                    if ( is_array( $stored_widget ) && isset( $stored_widget['id'], $stored_widget['legacy'] ) ) {
                        $legacy[ (string) $stored_widget['id'] ] = $stored_widget['legacy'];
                    }
                }
                $widgets               = isset( $config_data['widgets'] ) && is_array( $config_data['widgets'] ) ? array_slice( $config_data['widgets'], 0, WPDAI_Report_Editor::MAX_WIDGETS ) : array();
                $config_data['widgets'] = array_values( array_filter( array_map( function ( $widget ) use ( $legacy ) {
                    return WPDAI_Report_Editor::sanitize_widget( $widget, $legacy );
                }, $widgets ) ) );
                unset( $config_data['live_share_links'] );
                if ( is_array( $existing_config ) && isset( $existing_config['live_share_links'] ) ) {
                    $config_data['live_share_links'] = $existing_config['live_share_links'];
                }
            }
            
            // Check if the config is the same as existing
            if ( $existing_config === $config_data ) {
                // Config hasn't changed, but this is still a successful operation
                $response['success'] = true;
                $response['message'] = __( 'Report configuration is already up to date!', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
            } else {
                // Config has changed, save it
                $saved = update_option( $option_name, $config_data, false );
                
                if ( $saved !== false ) {
                    // update_option returns false only if the value is the same or if there's an error
                    // Since we already checked for same value above, this should be successful
                    $response['success'] = true;
                    $response['message'] = __( 'Report configuration saved successfully!', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
                } else {
                    throw new Exception( 'Failed to save report configuration' );
                }
            }

        } catch ( Exception $e ) {
            $response['success'] = false;
            $response['message'] = $e->getMessage();
        }

        return $response;
    }

    /**
     *
     * Helper method to get installed report slugs
     *
     */
    private static function get_installed_report_slugs() {
        global $wpdb;
        // Use direct DB query for autoload=false options
        $dashboard_configs = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
                'wpd_dashboard_config_%'
            )
        );

        $slugs = array();
        if ( $dashboard_configs ) {
            foreach ( $dashboard_configs as $config ) {
                // Parse the report data to get the actual slug from the configuration
                $report_data = json_decode( $config->option_value, true );
                if ( $report_data && isset( $report_data['dashboard_id'] ) ) {
                    $actual_slug = $report_data['dashboard_id'];
                    // Include all dashboard_ids from installed reports
                    $slugs[] = $actual_slug;
                }
            }
        }

        return $slugs;
    }

    /**
     * Core method to import all available default reports
     *
     * Server-side version that returns array instead of JSON response.
     *
     * @since 4.7.0
     *
     * @param bool $override If true, overwrites existing reports. If false, skips already installed reports.
     * @return array Result array with success status, message, and details
     */
    public static function import_all_default_reports( $override = true ) {
        $response = array();

        try {
            $default_set = self::default_report_set();
            if ( empty( $default_set ) ) {
                throw new Exception( 'No default reports found' );
            }

            $imported_count = 0;
            $skipped_count = 0;
            $errors = array();
            $imported_reports = array();
            $skipped_reports = array();

            foreach ( $default_set as $dashboard_id => $report_data ) {
                try {
                    // Reports for a module or data the store does not have (brands, suppliers, subscriptions,
                    // A/B tests, stock, ad platforms) are left out.
                    if ( ! self::is_default_report_eligible( $dashboard_id ) ) {
                        continue;
                    }

                    // Check if report already exists and override is false
                    if ( ! $override ) {
                        $existing_config = get_option( 'wpd_dashboard_config_' . $dashboard_id );
                        if ( $existing_config !== false ) {
                            // Report already exists, skip it
                            $skipped_count++;
                            $skipped_reports[] = $dashboard_id;
                            continue;
                        }
                    }

                    // Import the report using the existing import logic
                    self::import_single_default_report( $dashboard_id, $report_data );
                    $imported_count++;
                    $imported_reports[] = $dashboard_id;
                    
                } catch ( Exception $e ) {
                    $errors[] = 'Error importing ' . $dashboard_id . ': ' . $e->getMessage();
                }
            }

            if ( $imported_count > 0 || $skipped_count > 0 ) {
                $response['success'] = true;
                
                // Build message based on imported and skipped counts
                if ( $imported_count > 0 && $skipped_count > 0 ) {
                    $response['message'] = sprintf( 
                        /* translators: 1: Number of imported reports, 2: Number of skipped reports */
                        __( 'Successfully imported %1$d reports. %2$d reports were already installed and skipped.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 
                        $imported_count,
                        $skipped_count
                    );
                } elseif ( $imported_count > 0 ) {
                    $response['message'] = sprintf( 
                        /* translators: %d: Number of imported reports */
                        __( 'Successfully imported %d default reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 
                        $imported_count 
                    );
                } else {
                    $response['message'] = sprintf( 
                        /* translators: %d: Number of skipped reports */
                        __( 'All %d reports were already installed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 
                        $skipped_count 
                    );
                }
                
                $response['imported_count'] = $imported_count;
                $response['imported_reports'] = $imported_reports;
                $response['skipped_count'] = $skipped_count;
                $response['skipped_reports'] = $skipped_reports;
                
                if ( ! empty( $errors ) ) {
                    $response['warnings'] = $errors;
                }
            } else {
                $response['success'] = false;
                $response['message'] = __( 'No reports could be imported.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
                $response['imported_count'] = 0;
                $response['imported_reports'] = array();
                $response['skipped_count'] = 0;
                $response['skipped_reports'] = array();
                if ( ! empty( $errors ) ) {
                    $response['errors'] = $errors;
                }
            }

        } catch ( Exception $e ) {
            $response['success'] = false;
            $response['message'] = $e->getMessage();
            $response['imported_count'] = 0;
            $response['imported_reports'] = array();
        }

        return $response;
    }

    /**
     *
     * Helper method to import a single default report
     *
     */
    public static function import_single_default_report( $dashboard_id, $report_data ) {
        // Set timestamps and ensure required fields are set (same as individual import)
        $report_data['created_at'] = current_time( 'timestamp' );
        $report_data['updated_at'] = current_time( 'timestamp' );
        $report_data['report_category'] = wpdai_get_report_category( $report_data );
        if ( ! isset( $report_data['version_number'] ) ) {
            $report_data['version_number'] = '1.0';
        }
        if ( ! isset( $report_data['appear_in_menu'] ) ) {
            $report_data['appear_in_menu'] = true;
        }
        if ( ! isset( $report_data['realtime_data'] ) ) {
            $report_data['realtime_data'] = false;
        }

        // Use the same option name pattern as the individual import method with autoload=false for better performance
        $saved = update_option( 'wpd_dashboard_config_' . $dashboard_id, $report_data, false );
        
        if ( ! $saved ) {
            throw new Exception( 'Failed to save report: ' . esc_html( $dashboard_id ) );
        }
    }

    /**
     * Import a report from JSON data
     *
     * @since 4.8.0
     *
     * @param array $report_data The report data from JSON
     * @param bool $overwrite Whether to overwrite existing report
     * @return array Response array with success status and message
     */
    public static function import_json_report( $report_data, $overwrite = false ) {
        $response = array();

        try {
            // Validate required fields
            if ( empty( $report_data['dashboard_id'] ) ) {
                throw new Exception( 'Report dashboard_id is required' );
            }

            $dashboard_id = sanitize_text_field( $report_data['dashboard_id'] );
            
            // Check if report already exists
            $existing_report = get_option( 'wpd_dashboard_config_' . $dashboard_id );
            
            if ( $existing_report && ! $overwrite ) {
                $response['success'] = false;
                $response['message'] = sprintf( 
                    /* translators: %s: Report dashboard ID/slug */
                    __( 'Report with slug "%s" already exists. Please enable overwrite to replace it.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 
                    $dashboard_id 
                );
                return $response;
            }

            // Dashboard ID is already set from the JSON, just ensure it's sanitized
            $report_data['dashboard_id'] = $dashboard_id;

            // A 6.0 export: its widgets get the same checks as the editor's (displays, sizes, options).
            if ( class_exists( 'WPDAI_Report_Editor' ) && WPDAI_Report_Schema::is_current( $report_data ) ) {
                $widgets                = isset( $report_data['widgets'] ) && is_array( $report_data['widgets'] ) ? $report_data['widgets'] : array();
                $report_data['widgets'] = array_values( array_filter( array_map( array( 'WPDAI_Report_Editor', 'sanitize_widget' ), array_slice( $widgets, 0, WPDAI_Report_Editor::MAX_WIDGETS ) ) ) );
                unset( $report_data['live_share_links'] );
            }
            
            // Set timestamps
            if ( $existing_report && $overwrite ) {
                // Preserve created_at if it exists
                $report_data['created_at'] = $existing_report['created_at'] ?? current_time( 'timestamp' );
                $report_data['updated_at'] = current_time( 'timestamp' );
            } else {
                $report_data['created_at'] = current_time( 'timestamp' );
                $report_data['updated_at'] = current_time( 'timestamp' );
            }
            
            // Set default values for optional fields
            $report_data['report_category'] = wpdai_get_report_category( $report_data );
            if ( ! isset( $report_data['version_number'] ) ) {
                $report_data['version_number'] = '1.0';
            }
            if ( ! isset( $report_data['appear_in_menu'] ) ) {
                $report_data['appear_in_menu'] = true;
            }
            if ( ! isset( $report_data['realtime_data'] ) ) {
                $report_data['realtime_data'] = false;
            }

            // Save the report with autoload=false for better performance
            $saved = update_option( 'wpd_dashboard_config_' . $dashboard_id, $report_data, false );
            
            if ( ! $saved && ! $existing_report ) {
                throw new Exception( 'Failed to save report' );
            }

            $response['success'] = true;
            $response['message'] = $overwrite 
                ? __( 'Report successfully imported and existing report was overwritten.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
                : __( 'Report successfully imported.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
            $response['dashboard_id'] = $dashboard_id;
            if ( isset( $report_data['name'] ) ) {
                $response['report_name'] = $report_data['name'];
            }
            
        } catch ( Exception $e ) {
            $response['success'] = false;
            /* translators: %s: Error message */
            $response['message'] = sprintf( __( 'Error importing report: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), esc_html( $e->getMessage() ) );
        }

        return $response;
    }

}

add_action( 'init', array( 'WPDAI_Report_Store', 'restore_after_rollback' ), 1 );
