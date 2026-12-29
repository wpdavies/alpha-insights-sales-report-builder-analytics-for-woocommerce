<?php
/**
 * Live share checks: whether a live share token is valid for a report, and whether a config carries
 * live share links. The Pro live share pages and AJAX handlers use these before serving data to a visitor
 * who is not logged in.
 *
 * Split out of WPDAI_Report_Builder in 6.0.0. WPDAI_Report_Builder keeps a method of the same name for
 * each public method here, so existing callers keep working.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Live_Share {

    /** Filter keys a live share visitor may change: the date range and its comparison. */
    const VISITOR_FILTER_KEYS = array( 'date_preset', 'date_from', 'date_to', 'comparison_date_selection', 'comparison_date_from', 'comparison_date_to', 'date_format_display' );

    /**
     * The live share link of a report with this secret key, or null. Compared in constant time.
     *
     * @since 6.0.0
     * @param mixed  $config     Report config.
     * @param string $secret_key Secret key.
     * @return array|null
     */
    public static function find_link( $config, $secret_key ) {
        if ( ! is_array( $config ) || empty( $config['live_share_links'] ) || ! is_array( $config['live_share_links'] ) || ! is_string( $secret_key ) || '' === $secret_key ) {
            return null;
        }
        foreach ( $config['live_share_links'] as $link ) {
            if ( is_array( $link ) && isset( $link['secret_key'] ) && is_string( $link['secret_key'] ) && hash_equals( $link['secret_key'], $secret_key ) ) {
                return $link;
            }
        }
        return null;
    }

    /**
     * Whether a live share link has passed its expiry date (stored in the site's timezone).
     *
     * @since 6.0.0
     * @param array $link Live share link.
     * @return bool
     */
    public static function link_expired( array $link ) {
        if ( empty( $link['expiry_date'] ) ) {
            return false;
        }
        try {
            $tz = wp_timezone();
            return new DateTime( 'now', $tz ) > new DateTime( (string) $link['expiry_date'], $tz );
        } catch ( Exception $e ) {
            return true;
        }
    }

    /**
     * Validate live share authentication: "report_slug:secret_key" for a link that has not expired.
     *
     * @param string $live_share_auth Live share auth.
     * @return bool
     */
    public static function validate_live_share_auth( $live_share_auth ) {
        return '' !== self::slug_for_auth( $live_share_auth );
    }

    /**
     * The report slug a live share auth string is valid for, or '' when it is not valid.
     *
     * @since 6.0.0
     * @param mixed $live_share_auth "report_slug:secret_key".
     * @return string
     */
    public static function slug_for_auth( $live_share_auth ) {
        if ( ! is_string( $live_share_auth ) ) {
            return '';
        }
        $parts = explode( ':', $live_share_auth );
        if ( count( $parts ) !== 2 && count( $parts ) !== 3 ) {
            return '';
        }
        $slug = $parts[0];
        if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $slug ) ) {
            return '';
        }
        $link = self::find_link( get_option( 'wpd_dashboard_config_' . $slug ), $parts[1] );
        if ( ! $link || self::link_expired( $link ) ) {
            return '';
        }
        // A password link also needs the proof the page got once the password was entered.
        if ( ! empty( $link['require_password'] ) && ( ! isset( $parts[2] ) || ! hash_equals( self::password_proof( $slug, $link ), $parts[2] ) ) ) {
            return '';
        }
        return $slug;
    }

    /**
     * The auth string a live share page sends with its data requests: "slug:secret_key", plus a proof
     * of the password for a password link. Only give it out once the password has been checked.
     *
     * @since 6.0.0
     * @param string $slug Report slug.
     * @param array  $link Live share link.
     * @return string
     */
    public static function auth_for_link( $slug, array $link ) {
        $auth = $slug . ':' . ( isset( $link['secret_key'] ) ? $link['secret_key'] : '' );
        return empty( $link['require_password'] ) ? $auth : $auth . ':' . self::password_proof( $slug, $link );
    }

    /**
     * Proof of a link's password: a site-keyed hash of the link and its password hash, so it changes when
     * the password does.
     *
     * @param string $slug Report slug.
     * @param array  $link Live share link.
     * @return string
     */
    private static function password_proof( $slug, array $link ) {
        return wp_hash( 'wpd_live_share|' . $slug . '|' . ( isset( $link['secret_key'] ) ? $link['secret_key'] : '' ) . '|' . ( isset( $link['password'] ) ? $link['password'] : '' ) );
    }

    /**
     * What a live share visitor's browser gets of the report's links: their own link's ID and key, which
     * it sends back. Never the other links' keys or the password hashes.
     *
     * @since 6.0.0
     * @param array  $config     Report config.
     * @param string $secret_key The visitor's secret key.
     * @return array Config.
     */
    public static function for_visitor( array $config, $secret_key ) {
        $link                       = self::find_link( $config, $secret_key );
        $config['live_share_links'] = $link ? array( array( 'id' => isset( $link['id'] ) ? $link['id'] : '', 'secret_key' => $link['secret_key'] ) ) : array();
        return $config;
    }

    /**
     * The report a live share visitor may see: the stored report, with only the date range taken from
     * what the browser sent. A visitor never chooses widgets or data filters.
     *
     * @since 6.0.0
     * @param string $live_share_auth "report_slug:secret_key".
     * @param array  $posted          Config or filters sent by the browser.
     * @return array|null Stored config, or null when the auth is not valid.
     */
    public static function stored_config_for_visitor( $live_share_auth, array $posted = array() ) {
        $slug = self::slug_for_auth( $live_share_auth );
        if ( '' === $slug ) {
            return null;
        }
        $config = get_option( 'wpd_dashboard_config_' . $slug );
        if ( ! is_array( $config ) ) {
            return null;
        }
        $filters = isset( $posted['filters'] ) && is_array( $posted['filters'] ) ? $posted['filters'] : array();
        $stored  = isset( $config['filters'] ) && is_array( $config['filters'] ) ? $config['filters'] : array();
        $config['filters'] = array_merge( $stored, array_intersect_key( $filters, array_flip( self::VISITOR_FILTER_KEYS ) ) );
        $config['dashboard_id'] = $slug;
        return $config;
    }

    /**
     * Check if config has the required live share structure.
     * Used when processing requests authenticated via the live share nonce.
     *
     * @param array $config Report configuration.
     * @return bool True if config has valid live_share_links structure.
     */
    public static function config_has_valid_live_share_structure( $config ) {
        $live_share_links = isset( $config['live_share_links'] ) ? $config['live_share_links'] : null;
        if ( ! is_array( $live_share_links ) || empty( $live_share_links ) ) {
            return false;
        }
        foreach ( $live_share_links as $link ) {
            if ( ! is_array( $link ) || empty( $link['id'] ) || empty( $link['secret_key'] ) ) {
                return false;
            }
        }
        return true;
    }

}
