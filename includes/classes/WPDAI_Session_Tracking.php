<?php
/**
 * Attribution and cookie settings shared by the analytics scripts and experiments.
 *
 * Until 6.0 this class also tracked sessions; WPDAI_Event_Tracking and WPDAI_Session_Context do that now.
 *
 * @package Alpha Insights
 * @version 3.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Session_Tracking {

    /** Default attribution window in days when settings unavailable; landing/referral expire after this from first set. */
    private const DEFAULT_ATTRIBUTION_DAYS = 3;

    /** Setting value: attribution persists for the current session only (see is_session_only_attribution()). */
    private const ATTRIBUTION_SESSION_ONLY_DAYS = 0;

    /**
     * Whether landing page and referral attribution expire at session end (inactivity timeout).
     *
     * @return bool
     */
    public static function is_session_only_attribution() {
        if ( ! function_exists( 'wpdai_get_analytics_settings' ) ) {
            return false;
        }

        $settings = wpdai_get_analytics_settings();

        return isset( $settings['attribution_timeout_in_days'] )
            && self::ATTRIBUTION_SESSION_ONLY_DAYS === (int) $settings['attribution_timeout_in_days'];
    }

    /**
     *
     *  Get attribution timeout in seconds (landing page & referral URL expire after this from first set).
     *  Reads days from analytics settings (wpdai_get_analytics_settings), defaults to 3 days on failure.
     *  When "Session Only" is selected, returns the session inactivity timeout instead.
     *  Static so it can be used without instantiating the class (e.g. for script localization).
     *
     *  @return int Timeout in seconds
     *
     */
    public static function get_attribution_timeout_seconds() {
        if ( self::is_session_only_attribution() ) {
            $seconds = (int) apply_filters( 'wpd_session_timeout_seconds', 30 * MINUTE_IN_SECONDS );
            return (int) apply_filters( 'wpd_attribution_timeout_seconds', $seconds );
        }

        $days = self::DEFAULT_ATTRIBUTION_DAYS;
        if ( function_exists( 'wpdai_get_analytics_settings' ) ) {
            $settings = wpdai_get_analytics_settings();
            $days     = isset( $settings['attribution_timeout_in_days'] ) ? absint( $settings['attribution_timeout_in_days'] ) : self::DEFAULT_ATTRIBUTION_DAYS;
            $days     = $days >= 1 ? $days : self::DEFAULT_ATTRIBUTION_DAYS;
        }
        $seconds = $days * DAY_IN_SECONDS;
        return (int) apply_filters( 'wpd_attribution_timeout_seconds', $seconds );
    }

    /**
     * Get the main domain for cookie scope (available on subdomains).
     * No leading dot; per RFC 6265 the leading dot is deprecated.
     *
     * @return string Main domain (e.g. example.com) or empty string on failure
     */
    public static function get_cookie_domain() {
        $host = wp_parse_url( home_url(), PHP_URL_HOST );
    
        if ( empty( $host ) ) {
            return '';
        }
    
        return (string) apply_filters( 'wpd_ai_cookie_domain', $host );
    }
}
