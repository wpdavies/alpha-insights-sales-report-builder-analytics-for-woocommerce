<?php
/**
 *
 * React Dashboard Handler for Alpha Insights
 *
 * @package Alpha Insights
 * @since 4.7.0
 * @version 1.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Builder {

    /**
     * Entities that need only order totals from the sales source (see the sales_data_scope warehouse filter).
     *
     * @since 5.17.0
     * @var array<string>
     */
    const SALES_TOTALS_ONLY_ENTITIES = WPDAI_Report_Data_Service::SALES_TOTALS_ONLY_ENTITIES;

    /**
     *
     * The site creation date
     *
     */
    private string $site_creation_date;

    /**
     *
     * The cache build batch size
     *
     */
    private int $cache_build_batch_size = 50;

    /**
     * 
     * The dashboard slug
     * 
     **/
    private $dashboard_slug;

    /**
     * Whether to enqueue dashboard scripts when rendering (disabled for Live Share, which prints scripts separately).
     *
     * @var bool
     */
    private $enqueue_scripts_on_render = true;

    /**
     * 
     *  Mandatory report slugs, cannot be deleted
     * 
     **/
    public static $mandatory_report_slugs = array('orders', 'facebook', 'google-ads', 'expenses', 'profit-loss-statement', 'analytics-overview');

    /**
     * Constructor for WPDAI_Report_Builder class
     *
     * @since 4.7.0
     *
     * @param string|null $dashboard_slug Optional dashboard slug for specific report loading
     */
    public function __construct( $dashboard_slug = null ) {

        $this->site_creation_date = wpdai_get_site_creation_date( WPD_AI_PHP_ISO_DATE ); // Y-m-d
        $this->cache_build_batch_size = get_option( 'wpd_ai_cache_build_batch_size', 50 );
        $this->dashboard_slug = $dashboard_slug;

    }

    /**
     * Control script enqueuing when rendering the dashboard container (e.g. false for Live Share).
     *
     * @param bool $enqueue Whether to call enqueue_scripts from render_dashboard_from_config().
     * @return void
     */
    public function set_enqueue_scripts_on_render( $enqueue ) {
        $this->enqueue_scripts_on_render = (bool) $enqueue;
    }

    /**
     * Output the complete report dashboard
     *
     * @since 4.7.0
     *
     * @return void
     */
	public function output_report() {

		// Get dashboard ID from URL parameter
		$dashboard_id = null;
        $dashboard_config = null;
		
        // Prioritize loading by passed in parameter
        if ( ! empty( $this->dashboard_slug ) ) {

            $dashboard_id = $this->dashboard_slug;
            $dashboard_config = get_option('wpd_dashboard_config_' . $dashboard_id);

        }
        
        // Fallback to loading by URL parameter
        if ( empty( $dashboard_config ) && isset($_GET['subpage']) ) {

            $dashboard_id = sanitize_text_field($_GET['subpage']);
            $dashboard_config = get_option('wpd_dashboard_config_' . $dashboard_id);

        }

		// If no configuration found, pass null to trigger ReportSelector
		if (empty($dashboard_config)) {

			$dashboard_config = null;

            // Auto-install mandatory reports if they're missing
            if ( in_array($dashboard_id, self::$mandatory_report_slugs) ) {
                
                $install_result = $this->auto_install_mandatory_report($dashboard_id);
                
                if ( $install_result['success'] ) {
                    // Reload the config after successful installation
                    $dashboard_config = get_option('wpd_dashboard_config_' . $dashboard_id);
                    
                    // Ensure dashboard_id is set in the configuration
                    if ( $dashboard_config && !isset($dashboard_config['dashboard_id']) ) {
                        $dashboard_config['dashboard_id'] = $dashboard_id;
                    }
                    
                    // Ensure name field is set (for header display)
                    if ( $dashboard_config && !isset($dashboard_config['name']) ) {
                        $dashboard_config['name'] = ucfirst(str_replace('_', ' ', $dashboard_id));
                    }
                }
            }

		} else {
			// Ensure dashboard_id is set in the configuration
			if (!isset($dashboard_config['dashboard_id'])) {
				$dashboard_config['dashboard_id'] = $dashboard_id;
			}
			
			// Ensure name field is set (for header display)
			if (!isset($dashboard_config['name'])) {
				$dashboard_config['name'] = ucfirst(str_replace('_', ' ', $dashboard_id));
			}
		}

        /**
         * 
         * Action: wpd_ai_before_render_dashboard
         * 
         * Description: Fires before the React dashboard is rendered.
         * 
         * Parameters:
         * - $dashboard_id: The ID of the dashboard being rendered.
         * - $dashboard_config: The configuration array for the dashboard.
         * 
         */
        do_action( 'wpd_ai_before_render_dashboard', $dashboard_id, $dashboard_config );

		// Render the React dashboard
		$this->render_dashboard_from_config($dashboard_config);

	}

    /**
     * Render React dashboard with custom configuration
     *
     * @since 4.7.0
     *
     * @param array|null $config Dashboard configuration array or null for report selector
     * @return void
     */
    public function render_dashboard_from_config($config) {

        if ( $this->enqueue_scripts_on_render ) {
            $this->enqueue_scripts('wpd-react-dashboard');
        }

        // Make sure we've done our first install of default dashboard configs
        self::first_install_default_dashboard_configs();
        
        /**
         * The report config as it is put in the page for the React dashboard.
         *
         * @since 6.0.0
         * @param array|null $config Report config.
         */
        $config = apply_filters( 'wpd_ai_dashboard_render_config', $config );

        // If config is null or empty, don't set data-config attribute
        $config_attr = '';
        if ($config !== null && !empty($config)) {
            // Encode as JSON and escape for HTML attribute - use JSON_UNESCAPED_SLASHES to avoid escaping forward slashes
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON is escaped via esc_attr and wp_json_encode.
            $config_attr = ' data-config="' . esc_attr( wp_json_encode( $config, JSON_UNESCAPED_SLASHES ) ) . '"';
        }

        // Manage Reports (no report config): the one-time 6.0 card for stores that came from 5.x.
        if ( empty( $config ) && class_exists( 'WPDAI_Whats_New' ) ) {
            WPDAI_Whats_New::render();
        }

        // Output the React dashboard container - config_attr is already escaped, so don't escape again
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $config_attr is already escaped above.
        echo '<div id="wpd-react-dashboard"' . $config_attr . '></div>';
        echo '<!-- React Dashboard Container Created -->';
        
    }

    /**
     * Moved to WPDAI_Report_Store::first_install_default_dashboard_configs() in 6.0.0; kept so existing callers keep working.
     */
    public static function first_install_default_dashboard_configs() {
        return WPDAI_Report_Store::first_install_default_dashboard_configs();
    }

    /**
     * Enqueue React dashboard scripts and styles
     *
     * @since 4.7.0
     *
     * @param string $hook Current admin page hook
     * @return void
     */
    /**
     * What the report page's Ask AI panel needs. Pro adds chat and summaries with the owner's own key.
     *
     * @return array
     */
    private function get_ai_info() {
        if ( class_exists( 'WPDAI_AI_Chat' ) ) {
            return WPDAI_AI_Chat::client_info();
        }
        if ( ! class_exists( 'WPDAI_MCP' ) ) {
            return array( 'chat' => false, 'mcp_enabled' => false );
        }
        $settings = WPDAI_MCP::get_settings();
        return array(
            'chat'         => false,
            'configured'   => false,
            'allowed'      => in_array( get_current_user_id(), $settings['allowed_users'], true ),
            'mcp_enabled'  => $settings['enabled'],
            'server_url'   => WPDAI_MCP::get_server_url(),
            'settings_url' => WPDAI_MCP::get_settings_url(),
        );
    }

    public function enqueue_scripts($hook) {

        // Enqueue React dashboard integration script
        wp_enqueue_script(
            'wpd-react-dashboard-integration',
            WPD_AI_URL_PATH . 'assets/js/react-dashboard/dist/react-dashboard.js',
            array( 'jquery', 'wp-i18n' ),
            WPD_AI_VER,
            true
        );

        wpdai_set_react_script_translations( 'wpd-react-dashboard-integration', 'assets/js/react-dashboard/dist/react-dashboard.js', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );

        $localized_variables = array(
            'locale'                        => get_user_locale(),
            'ajax_url'                      => admin_url('admin-ajax.php'),
            'rest_url'                      => rest_url('alpha-insights/v1/'),
            'nonce'                         => wp_create_nonce( WPD_AI_AJAX_NONCE_ACTION ),
            'rest_nonce'                    => wp_create_nonce('wp_rest'),
            'react_dashboard_url'           => WPD_AI_URL_PATH . 'assets/js/react-dashboard',
            'currency_format_num_decimals' => wc_get_price_decimals(),
            'currency_format_symbol'       => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
            'currency_format_decimal_sep'  => wc_get_price_decimal_separator(),
            'currency_format_thousand_sep' => wc_get_price_thousand_separator(),
            'currency_format'              => get_woocommerce_price_format(),
            'cache_is_built'               => get_option( 'wpd_ai_all_orders_cached', 0 ),
            'cache_build_batch_size'       => $this->cache_build_batch_size,
            'site_creation_date'           => $this->site_creation_date,
            'site_name'                    => get_bloginfo( 'name' ),
            'site_timezone'                => wp_timezone_string(),
            'filters_data_map_values'      => $this->get_filters_data_map_values(),
            'default_report_ids'           => wpdai_get_default_react_report_ids(),
            'logo_icon_url'                => esc_url( wpdai_get_logo_icon_url() ),
            'current_user_id'              => get_current_user_id(),
            // Ask AI: connecting an AI app (every version), chat and summaries with the owner's key (Pro).
            'ai'                           => $this->get_ai_info(),
            'menu_slugs' => array(
                'sales_reports'         => WPDAI_Admin_Menu::$sales_report_slug,
                'website_traffic'       => WPDAI_Admin_Menu::$website_traffic_slug,
                'profit_loss_statement' => WPDAI_Admin_Menu::$profit_loss_statement_slug,
                'manage_expenses'       => WPDAI_Admin_Menu::$manage_expenses_slug,
                'expense_reports'       => WPDAI_Admin_Menu::$expense_reports_slug,
                'advertising'           => WPDAI_Admin_Menu::$advertising_slug,
                'cost_of_goods'         => WPDAI_Admin_Menu::$cost_of_goods_slug,
                'settings'              => WPDAI_Admin_Menu::$settings_slug,
                'about_help'            => WPDAI_Admin_Menu::$about_help_slug,
            ),
            'data_source_status'          => class_exists( 'WPDAI_Setup_Health' ) ? WPDAI_Setup_Health::get_data_source_status() : array(),
            'report_categories'           => wpdai_get_report_categories(),
            'metric_catalogue_url'        => WPDAI_Metric_Catalogue::client_url(),
            'default_report_category'     => wpdai_get_default_report_category(),
            // Orders still waiting for their one-time calculation: the page shows the calculation banner
            // while its first figures load, rather than a blank wait (ui/CalculationBanner).
            'order_calculation'           => wpdai_get_order_calculation_backlog() > 0 ? wpdai_get_order_calculation_progress() : null,
            // Which report screen opens: 6 (the 6.0 view and editor) or 5 (the 5.x builder, &view=5).
        );

        /**
         * 
         * Filter: wpd_ai_localized_report_builder_variables
         * 
         * Description: Filters the localized variables for the React dashboard.
         * 
         * Parameters:
         * - $localized_variables: The localized variables array.
         * 
         * Return: The filtered localized variables array.
         * 
         * 
         */
        $localized_variables = apply_filters( 'wpd_ai_localized_report_builder_variables', $localized_variables );

        // Localize script with WordPress data
        wp_localize_script('wpd-react-dashboard-integration', 'wpd_alpha_insights', $localized_variables);
    }

    /**
     * Moved to WPDAI_Report_Ajax::register_ajax_actions() in 6.0.0; kept so existing callers keep working.
     */
    public static function register_ajax_actions() {
        return WPDAI_Report_Ajax::register_ajax_actions();
    }

    /**
     * Moved to WPDAI_Report_Ajax::get_metric_catalogue_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function get_metric_catalogue_ajax_handler() {
        return WPDAI_Report_Ajax::get_metric_catalogue_ajax_handler();
    }

    /**
     * Moved to WPDAI_Report_Store::maybe_install_brand_performance_report() in 6.0.0; kept so existing callers keep working.
     */
    public static function maybe_install_brand_performance_report() {
        return WPDAI_Report_Store::maybe_install_brand_performance_report();
    }

    /**
     * Moved to WPDAI_Report_Store::maybe_install_supplier_performance_report() in 6.0.0; kept so existing callers keep working.
     */
    public static function maybe_install_supplier_performance_report() {
        return WPDAI_Report_Store::maybe_install_supplier_performance_report();
    }

    /**
     * Moved to WPDAI_Report_Ajax::import_all_default_reports_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function import_all_default_reports_ajax_handler() {
        return WPDAI_Report_Ajax::import_all_default_reports_ajax_handler();
    }

    /**
     * Moved to WPDAI_Report_Ajax::search_report_query_parameters_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function search_report_query_parameters_ajax_handler() {
        return WPDAI_Report_Ajax::search_report_query_parameters_ajax_handler();
    }
    
    /**
     * Moved to WPDAI_Report_Ajax::import_json_report_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function import_json_report_ajax_handler() {
        return WPDAI_Report_Ajax::import_json_report_ajax_handler();
    }
    
    /**
     * Moved to WPDAI_Report_Ajax::import_default_report_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function import_default_report_ajax_handler() {
        return WPDAI_Report_Ajax::import_default_report_ajax_handler();
    }

/**
     * Moved to WPDAI_Report_Ajax::get_default_reports_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function get_default_reports_ajax_handler() {
        return WPDAI_Report_Ajax::get_default_reports_ajax_handler();
    }

    /**
     * Moved to WPDAI_Report_Ajax::reset_default_report_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function reset_default_report_ajax_handler() {
        return WPDAI_Report_Ajax::reset_default_report_ajax_handler();
    }

    /**
     * Moved to WPDAI_Report_Ajax::get_available_reports_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function get_available_reports_ajax_handler() {
        return WPDAI_Report_Ajax::get_available_reports_ajax_handler();
    }

    /**
     * Moved to WPDAI_Report_Ajax::create_report_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function create_report_ajax_handler() {
        return WPDAI_Report_Ajax::create_report_ajax_handler();
    }

    /**
     * Moved to WPDAI_Report_Ajax::delete_report_ajax_handler() in 6.0.0; kept so existing callers keep working.
     */
    public static function delete_report_ajax_handler() {
        return WPDAI_Report_Ajax::delete_report_ajax_handler();
    }

    /**
     * Creates a data map to populate dynamic filters
     *
     * @since 4.7.0
     *
     * @return array Data map containing filter values for orders, analytics, and traffic sources
     */
    public function get_filters_data_map_values() {

        $report_filters = new WPDAI_Report_Filters();

        // Cache filter values to avoid duplicate queries
        // These filters are used in multiple places, so we fetch them once
        $traffic_sources = $report_filters->get_filter_values_traffic_sources();

        // Potentially expensive queries that can be strings instead
        $products = $report_filters->get_filter_values_products();

        $filter_data_map = array(
            'orders' => array(
                'order_statuses' => array_merge( array( 'any' => 'Any' ), wc_get_order_statuses() ),
                'traffic_sources' => $traffic_sources,
                'query_parameters' => array(),
            ),
            'products' => array(
                'products' => $products,
                'product_categories' => $report_filters->get_filter_values_product_categories(),
                'product_tags' => $report_filters->get_filter_values_product_tags(),
                'product_brands' => $report_filters->get_filter_values_product_brands(),
                'product_suppliers' => $report_filters->get_filter_values_product_suppliers(),
            ),
            'customers' => array(
                'billing_countries' => $report_filters->get_filter_values_billing_countries(),
            ),
            'facebook_campaigns' => array(
                'campaigns' => $report_filters->get_filter_values_facebook_campaigns()
            ),
            'google_campaigns' => array(
                'campaigns' => $report_filters->get_filter_values_google_campaigns()
            ),
            'expenses' => array(
                'expense_categories' => $report_filters->get_filter_values_expense_categories()
            ),
            'website_traffic' => array(
                'traffic_sources' => $traffic_sources,
                'query_parameters' => array(),
                'session_contains_events' => $report_filters->get_filter_values_website_traffic_events(),
                'products' => $products
            ),
            'experiments' => array(
                'experiments' => $report_filters->get_filter_values_experiments(),
            ),
        );

        return $filter_data_map;

    }

/**
     * Moved to WPDAI_Report_Data_Service::get_uncached_order_count() in 6.0.0; kept so existing callers keep working.
     */
    public function get_uncached_order_count() {
        return WPDAI_Report_Data_Service::get_uncached_order_count();
    }

/**
     * Moved to WPDAI_Report_Data_Service::build_order_cache_batch() in 6.0.0; kept so existing callers keep working.
     */
    public function build_order_cache_batch($batch_size = 50) {
        return WPDAI_Report_Data_Service::build_order_cache_batch( $batch_size );
    }

/**
     * Moved to WPDAI_Report_Data_Service::mark_cache_complete() in 6.0.0; kept so existing callers keep working.
     */
    public function mark_cache_complete() {
        return WPDAI_Report_Data_Service::mark_cache_complete();
    }

    /**
     * Moved to WPDAI_Report_Store::get_available_reports() in 6.0.0; kept so existing callers keep working.
     */
    public function get_available_reports() {
        return WPDAI_Report_Store::get_available_reports();
    }

    /**
     * Moved to WPDAI_Report_Store::delete_report() in 6.0.0; kept so existing callers keep working.
     */
    public function delete_report($report_id) {
        return WPDAI_Report_Store::delete_report( $report_id );
    }

    /**
     * Core method for creating reports
     *
     * @since 4.7.0
     *
     * @param string $report_slug The unique slug for the report
     * @param array $report_config Configuration array for the report (must include 'name')
     * @return array Response array indicating success or failure
     */
    /**
     * Moved to WPDAI_Report_Store::get_unique_report_slug() in 6.0.0; kept so existing callers keep working.
     */
    public static function get_unique_report_slug( $base ) {
        return WPDAI_Report_Store::get_unique_report_slug( $base );
    }

    /**
     * Moved to WPDAI_Report_Store::create_report() in 6.0.0; kept so existing callers keep working.
     */
    public function create_report($report_slug, $report_config) {
        return WPDAI_Report_Store::create_report( $report_slug, $report_config );
    }

/**
     * Moved to WPDAI_Report_Store::update_report() in 6.0.0; kept so existing callers keep working.
     */
    public function update_report($original_slug, $config_data) {
        return WPDAI_Report_Store::update_report( $original_slug, $config_data );
    }

    /**
     * Moved to WPDAI_Report_Data_Service::raise_memory_limit_for_report() in 6.0.0; kept so existing callers keep working.
     */
    public static function raise_memory_limit_for_report() {
        return WPDAI_Report_Data_Service::raise_memory_limit_for_report();
    }

    /**
     * Moved to WPDAI_Report_Data_Service::restore_memory_limit() in 6.0.0; kept so existing callers keep working.
     */
    public static function restore_memory_limit( $original_setting ) {
        return WPDAI_Report_Data_Service::restore_memory_limit( $original_setting );
    }

    /**
     * Moved to WPDAI_Report_Data_Service::get_live_dashboard_data_from_config() in 6.0.0; kept so existing callers keep working.
     */
    public static function get_live_dashboard_data_from_config( $config ) {
        return WPDAI_Report_Data_Service::get_live_dashboard_data_from_config( $config );
    }

/**
     * Moved to WPDAI_Report_Data_Service::calculate_dates_from_presets() in 6.0.0; kept so existing callers keep working.
     */
    public static function calculate_dates_from_presets( $filters ) {
        return WPDAI_Report_Data_Service::calculate_dates_from_presets( $filters );
    }

/**
     *
     * Log a message
     *
     */
    public static function log( $log ) {
        wpdai_write_log( $log, 'report' );
    }

    /**
     *
     * Log an error
     *
     */
    public static function log_error( $log ) {
        wpdai_write_log( $log, 'report_error' );
    }

/**
     * Moved to WPDAI_Report_Store::get_default_reports() in 6.0.0; kept so existing callers keep working.
     */
    public function get_default_reports() {
        return WPDAI_Report_Store::get_default_reports();
    }

/**
     * Moved to WPDAI_Report_Store::auto_install_mandatory_report() in 6.0.0; kept so existing callers keep working.
     */
    public function auto_install_mandatory_report($report_slug) {
        return WPDAI_Report_Store::auto_install_mandatory_report( $report_slug );
    }

    /**
     * Moved to WPDAI_Report_Store::import_default_report() in 6.0.0; kept so existing callers keep working.
     */
    public function import_default_report($report_slug) {
        return WPDAI_Report_Store::import_default_report( $report_slug );
    }

    /**
     * Moved to WPDAI_Report_Store::reset_default_report() in 6.0.0; kept so existing callers keep working.
     */
    public function reset_default_report($report_slug) {
        return WPDAI_Report_Store::reset_default_report( $report_slug );
    }

/**
     * Moved to WPDAI_Report_Store::save_report_config() in 6.0.0; kept so existing callers keep working.
     */
    public function save_report_config($report_slug, $config_data) {
        return WPDAI_Report_Store::save_report_config( $report_slug, $config_data );
    }

/**
     * Moved to WPDAI_Report_Store::import_all_default_reports() in 6.0.0; kept so existing callers keep working.
     */
    public static function import_all_default_reports( $override = true ) {
        return WPDAI_Report_Store::import_all_default_reports( $override );
    }

    /**
     * Moved to WPDAI_Report_Store::import_single_default_report() in 6.0.0; kept so existing callers keep working.
     */
    public static function import_single_default_report( $dashboard_id, $report_data ) {
        return WPDAI_Report_Store::import_single_default_report( $dashboard_id, $report_data );
    }

    /**
     * Moved to WPDAI_Report_Store::import_json_report() in 6.0.0; kept so existing callers keep working.
     */
    public function import_json_report( $report_data, $overwrite = false ) {
        return WPDAI_Report_Store::import_json_report( $report_data, $overwrite );
    }
    
    /**
     * Moved to WPDAI_Report_Live_Share::validate_live_share_auth() in 6.0.0; kept so existing callers keep working.
     */
    public static function validate_live_share_auth($live_share_auth) {
        return WPDAI_Report_Live_Share::validate_live_share_auth( $live_share_auth );
    }

    /**
     * Moved to WPDAI_Report_Live_Share::config_has_valid_live_share_structure() in 6.0.0; kept so existing callers keep working.
     */
    public static function config_has_valid_live_share_structure( $config ) {
        return WPDAI_Report_Live_Share::config_has_valid_live_share_structure( $config );
    }

}