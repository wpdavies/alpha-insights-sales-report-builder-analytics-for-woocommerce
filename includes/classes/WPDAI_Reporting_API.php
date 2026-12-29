<?php
/**
 * REST API Handler for Alpha Insights Reports
 *
 * @package Alpha Insights
 * @since 4.7.0
 * @version 1.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Reporting_API {

    /**
     * Register REST API routes
     */
    public static function register_routes() {
        add_action('rest_api_init', function () {
            register_rest_route('alpha-insights/v1', '/catalogue', array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'get_catalogue'),
                'permission_callback' => array(__CLASS__, 'check_catalogue_permissions'),
                'args' => array(
                    'v' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_key',
                    ),
                ),
            ));
        });
    }

    /**
     * Who can read the metric catalogue: anyone who can use Alpha Insights.
     *
     * @return true|WP_Error
     */
    public static function check_catalogue_permissions() {
        if ( ! function_exists( 'wpdai_is_user_authorized_to_use_alpha_insights' ) || ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            return new WP_Error(
                'rest_forbidden',
                __('Sorry, you are not allowed to access this endpoint.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                array('status' => 403)
            );
        }
        return true;
    }

    /**
     * The metric catalogue for the browser.
     *
     * The URL carries the catalogue version, so a request for the current version can be cached by the
     * browser for a year: a new version gets a new URL. Any other version is sent uncached.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public static function get_catalogue($request) {
        $payload  = WPDAI_Metric_Catalogue::client_payload();
        $response = new WP_REST_Response( $payload, 200 );

        if ( (string) $request->get_param('v') === $payload['version'] ) {
            // Core sends no-cache headers for logged-in users after the response's own headers, which would
            // replace these. This request only: the filter runs once, after this callback.
            add_filter( 'rest_send_nocache_headers', '__return_false' );
            $response->header( 'Cache-Control', 'private, max-age=' . YEAR_IN_SECONDS . ', immutable' );
            $response->header( 'Expires', gmdate( 'D, d M Y H:i:s', time() + YEAR_IN_SECONDS ) . ' GMT' );
        } else {
            $response->header( 'Cache-Control', 'no-store, private' );
        }

        return $response;
    }

}
