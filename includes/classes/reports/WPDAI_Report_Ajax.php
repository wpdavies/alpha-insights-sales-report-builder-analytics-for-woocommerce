<?php
/**
 * Report AJAX handlers (admin-ajax.php). Each one checks the nonce and the user's access, then calls
 * WPDAI_Report_Store or WPDAI_Report_Data_Service. The REST routes are in WPDAI_Reporting_API.
 *
 * Split out of WPDAI_Report_Builder in 6.0.0. WPDAI_Report_Builder keeps a method of the same name for
 * each public method here, so existing callers keep working.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Ajax {

    /**
     * Register AJAX actions early in WordPress lifecycle
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function register_ajax_actions() {

        // AJAX handlers
        add_action('wp_ajax_wpd_get_available_reports', [__CLASS__, 'get_available_reports_ajax_handler']);
        add_action('wp_ajax_wpd_create_report', [__CLASS__, 'create_report_ajax_handler']);
        add_action('wp_ajax_wpd_delete_report', [__CLASS__, 'delete_report_ajax_handler']);
        add_action('wp_ajax_wpd_get_default_reports', [__CLASS__, 'get_default_reports_ajax_handler']);
        add_action('wp_ajax_wpd_import_default_report', [__CLASS__, 'import_default_report_ajax_handler']);
        add_action('wp_ajax_wpd_reset_default_report', [__CLASS__, 'reset_default_report_ajax_handler']);
        add_action('wp_ajax_wpd_import_all_default_reports', [__CLASS__, 'import_all_default_reports_ajax_handler']);
        add_action('wp_ajax_wpd_import_json_report', [__CLASS__, 'import_json_report_ajax_handler']);
        add_action('wp_ajax_wpd_search_report_query_parameters', [__CLASS__, 'search_report_query_parameters_ajax_handler']);
        add_action('wp_ajax_wpd_get_metric_catalogue', [__CLASS__, 'get_metric_catalogue_ajax_handler']);
        add_action( 'admin_init', [ 'WPDAI_Report_Store', 'maybe_install_new_default_reports' ] );

    }

    /**
     * The metric catalogue over AJAX, for sites where the REST API is blocked.
     *
     * @since 6.0.0
     *
     * @return void
     */
    public static function get_metric_catalogue_ajax_handler() {
        if ( ! check_ajax_referer( WPD_AI_AJAX_NONCE_ACTION, 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
            return;
        }
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
            return;
        }
        wp_send_json_success( WPDAI_Metric_Catalogue::client_payload() );
    }

    /**
     * Static AJAX handler for importing all default reports
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function import_all_default_reports_ajax_handler() {
        // Check nonce for security
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error( array(
                'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Get override parameter, defaults to true for backward compatibility
        $override = isset($_POST['override']) ? filter_var($_POST['override'], FILTER_VALIDATE_BOOLEAN) : true;

        $results = WPDAI_Report_Store::import_all_default_reports( $override );
        wp_send_json($results);
    }

    /**
     * AJAX handler: search query parameter keys/values for report filter autosuggest.
     *
     * @since 5.7.4
     *
     * @return void
     */
    public static function search_report_query_parameters_ajax_handler() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error(
                array(
                    'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                )
            );
            return;
        }

        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error(
                array(
                    'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                )
            );
            return;
        }

        $source    = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
        $search    = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $param_key = isset( $_POST['param_key'] ) ? sanitize_text_field( wp_unslash( $_POST['param_key'] ) ) : '';

        $report_filters = new WPDAI_Report_Filters();
        $results        = $report_filters->search_query_parameter_suggestions( $source, $search, $param_key );

        wp_send_json_success( $results );
    }

    /**
     * Static AJAX handler for importing JSON report
     *
     * @since 4.8.0
     *
     * @return void
     */
    public static function import_json_report_ajax_handler() {
        // Check nonce for security
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error( array(
                'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        $report_data_json = sanitize_textarea_field($_POST['report_data'] ?? '');
        $overwrite = isset($_POST['overwrite']) && $_POST['overwrite'] === '1';

        if (empty($report_data_json)) {
            wp_send_json_error( array(
                'message' => __( 'No report data provided.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        $report_data = json_decode(stripslashes($report_data_json), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            wp_send_json_error( array(
                'message' => __( 'Invalid JSON format.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        if ( ! is_array( $report_data ) || ( empty( $report_data['dashboard_id'] ) && empty( $report_data['name'] ) ) ) {
            wp_send_json_error( array(
                'message' => __( 'This file is not an Alpha Insights report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Slugs are handled for the user: a file without one, or one imported as a copy, gets a free slug
        $as_copy = isset( $_POST['as_copy'] ) && '1' === $_POST['as_copy'];
        if ( empty( $report_data['dashboard_id'] ) || $as_copy ) {
            $report_data['dashboard_id'] = WPDAI_Report_Store::get_unique_report_slug( ! empty( $report_data['name'] ) ? $report_data['name'] : (string) ( $report_data['dashboard_id'] ?? '' ) );
            $overwrite                   = false;
        }

        $results = WPDAI_Report_Store::import_json_report($report_data, $overwrite);
        wp_send_json($results);
    }

    /**
     * Static AJAX handler for importing default report
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function import_default_report_ajax_handler() {
        // Check nonce for security
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error( array(
                'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        $report_slug = sanitize_text_field($_POST['report_slug'] ?? '');

        $results = WPDAI_Report_Store::import_default_report($report_slug);
        wp_send_json($results);
    }

    /**
     * Static AJAX handler for getting default reports
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function get_default_reports_ajax_handler() {
        // Check nonce for security (optional for read operations, but recommended)
        if ( ! empty($_POST['nonce']) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
            if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
                ) );
                return;
        }
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        $results = WPDAI_Report_Store::get_default_reports();
        wp_send_json($results);
    }

    /**
     * Static AJAX handler for resetting default report
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function reset_default_report_ajax_handler() {
        // Check nonce for security
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error( array(
                'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        $report_slug = sanitize_text_field($_POST['report_slug'] ?? '');

        $results = WPDAI_Report_Store::reset_default_report($report_slug);
        wp_send_json($results);
    }

    /**
     * Static AJAX handler for getting available reports
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function get_available_reports_ajax_handler() {
        // Check nonce for security (optional for read operations, but recommended)
        if ( ! empty($_POST['nonce']) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
            if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
                ) );
                return;
            }
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        $results = WPDAI_Report_Store::get_available_reports();
        wp_send_json($results);
    }

    /**
     * Static AJAX handler for creating new reports
     *
     * @since 4.7.0
     *
     * @return void
     */
    public static function create_report_ajax_handler() {
        // Check nonce for security
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
            if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error( array(
                'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        $report_name = sanitize_text_field( wp_unslash( $_POST['report_name'] ?? '' ) );
        if ( '' === $report_name ) {
            wp_send_json_error( array(
                'message' => __( 'Report name is required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // The slug is not shown to users: build it from the name (or the suggested slug) and keep it unique
        $suggested_slug = sanitize_text_field( wp_unslash( $_POST['report_slug'] ?? '' ) );
        $report_slug    = WPDAI_Report_Store::get_unique_report_slug( '' !== $suggested_slug ? $suggested_slug : $report_name );

        // Version and menu order are not edited in the UI: keep a valid version, and list new reports after the built-in ones
        $version_number = sanitize_text_field( wp_unslash( $_POST['version_number'] ?? '1.0' ) );
        if ( ! preg_match( '/^\d+\.\d{1,2}$/', $version_number ) ) {
            $version_number = '1.0';
        }

        // Build config data array from POST data
        $report_config = array(
            'name' => $report_name,
            'menu_order' => isset( $_POST['menu_order'] ) && '' !== $_POST['menu_order'] ? intval( $_POST['menu_order'] ) : 500,
            'report_category' => wpdai_normalize_report_category( sanitize_text_field( wp_unslash( $_POST['report_category'] ?? '' ) ) ),
            'version_number' => $version_number,
            'appear_in_menu' => isset($_POST['appear_in_menu']) ? (bool) $_POST['appear_in_menu'] : true,
            'icon' => sanitize_text_field($_POST['icon'] ?? 'bar_chart'),
            'color' => sanitize_text_field($_POST['color'] ?? 'blue')
        );
        
        // If a full config is provided (for duplicate mode), decode and merge it
        if (!empty($_POST['report_config'])) {
            // Sanitize and decode JSON config from POST data
            $full_config_raw = $_POST['report_config'];
            $full_config = wpdai_sanitize_and_decode_json_config( $full_config_raw, false );
            
            // Only merge if we got a valid array (ignore errors silently in this context)
            if ( ! is_wp_error( $full_config ) && is_array( $full_config ) ) {
                // A copy is a new report: it gets its own timestamps and share links
                unset( $full_config['created_at'], $full_config['updated_at'], $full_config['live_share_links'], $full_config['dashboard_id'] );

                // Merge the full config with the basic fields, preferring the basic fields for metadata
                $report_config = array_merge($full_config, $report_config);
            }
        }

        $results = WPDAI_Report_Store::create_report($report_slug, $report_config);
        wp_send_json($results);
    }

    /**
     *
     * Static AJAX handler for deleting reports
     *
     */
    public static function delete_report_ajax_handler() {
        // Check nonce for security
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
            if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error( array(
                'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Check capability
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array(
                'message' => __( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
            ) );
            return;
        }

        // Validate required fields
        if (empty($_POST['report_id'])) {
            wp_send_json_error( array(
                'message' => __('Missing report ID.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce')
            ) );
            return;
        }

        $report_id = sanitize_text_field($_POST['report_id'] ?? '');

        $results = WPDAI_Report_Store::delete_report($report_id);
        wp_send_json($results);
    }

}
