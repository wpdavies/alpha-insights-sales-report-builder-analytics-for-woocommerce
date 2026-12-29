<?php
/**
 * AI agent access (Abilities API + MCP): settings, access control and loading.
 *
 * Alpha Insights registers read-only abilities with the WordPress Abilities API (core since 6.9).
 * Each one is also a REST endpoint (wp-abilities/v1), and the MCP Adapter plugin serves them to
 * AI agents over MCP, alongside WooCommerce's abilities. Agents authenticate as a WordPress user,
 * normally with an Application Password.
 *
 * @package Alpha Insights
 * @since 5.18.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_MCP {

	/**
	 * Settings option.
	 */
	const OPTION = 'wpd_ai_mcp_settings';

	/**
	 * Recent calls, newest first.
	 */
	const LOG_OPTION = 'wpd_ai_mcp_access_log';

	/**
	 * How many calls the access log keeps.
	 */
	const LOG_SIZE = 50;

	/**
	 * Ability namespace and category slug.
	 */
	const NAMESPACE_PREFIX = 'alpha-insights';

	/**
	 * Plugin file of the MCP Adapter plugin from WordPress.org.
	 */
	const ADAPTER_PLUGIN_FILE = 'mcp-adapter/mcp-adapter.php';

	/**
	 * Route of the dedicated Alpha Insights MCP server.
	 */
	const SERVER_NAMESPACE = 'alpha-insights';
	const SERVER_ROUTE     = 'mcp';

	/**
	 * Load the MCP classes and hook them in.
	 *
	 * @return void
	 */
	public static function init() {

		$dir = WPD_AI_PATH . 'includes/mcp/';

		require_once $dir . 'WPDAI_MCP_Schema.php';
		require_once $dir . 'WPDAI_MCP_Query_Service.php';
		require_once $dir . 'WPDAI_MCP_Abilities.php';
		require_once $dir . 'WPDAI_MCP_Server.php';
		require_once $dir . 'WPDAI_MCP_Notice.php';

		// Pro-only abilities. The free build removes /pro/ folders.
		if ( file_exists( $dir . 'pro/WPDAI_MCP_Pro_Abilities.php' ) ) {
			require_once $dir . 'pro/WPDAI_Report_AI.php';
			require_once $dir . 'pro/WPDAI_AI_Chat.php';
			require_once $dir . 'pro/WPDAI_MCP_Pro_Abilities.php';
			WPDAI_AI_Chat::init();
		}

		WPDAI_MCP_Abilities::init();
		WPDAI_MCP_Server::init();
		WPDAI_MCP_Notice::init();

		if ( class_exists( 'WPDAI_MCP_Pro_Abilities' ) ) {
			WPDAI_MCP_Pro_Abilities::init();
		}

	}

	/**
	 * Saved settings with defaults.
	 *
	 * @return array{enabled: bool, allowed_users: int[], rate_limit: int, customer_details: bool}
	 */
	public static function get_settings() {

		$settings = get_option( self::OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();

		return array(
			'enabled'       => ! empty( $settings['enabled'] ),
			'allowed_users' => isset( $settings['allowed_users'] ) && is_array( $settings['allowed_users'] ) ? array_values( array_filter( array_map( 'absint', $settings['allowed_users'] ) ) ) : array(),
			'rate_limit'    => isset( $settings['rate_limit'] ) && absint( $settings['rate_limit'] ) > 0 ? absint( $settings['rate_limit'] ) : 60,
			// Off by default: customer names, emails, phones and addresses are hidden from AI.
			'customer_details' => ! empty( $settings['customer_details'] ),
		);

	}

	/**
	 * Whether the integration has been switched on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = self::get_settings();
		return $settings['enabled'];
	}

	/**
	 * Whether this WordPress has the Abilities API (core since 6.9).
	 *
	 * @return bool
	 */
	public static function abilities_api_available() {
		return function_exists( 'wp_register_ability' );
	}

	/**
	 * Whether an MCP Adapter is loaded, from the plugin or bundled in another plugin.
	 *
	 * @return bool
	 */
	public static function adapter_available() {
		return class_exists( 'WP\MCP\Core\McpAdapter' );
	}

	/**
	 * Capability a user needs before they can be allowed AI agent access.
	 *
	 * @return string
	 */
	public static function get_required_capability() {
		/**
		 * Filters the capability required to read Alpha Insights data through abilities and MCP.
		 *
		 * @since 5.18.0
		 * @param string $capability Default manage_woocommerce, the same as the reporting REST API.
		 */
		return (string) apply_filters( 'wpd_ai_mcp_capability', 'manage_woocommerce' );
	}

	/**
	 * Permission callback shared by every Alpha Insights ability.
	 *
	 * Access needs all of: the integration switched on, the required capability, and the user
	 * being on the integration's allowed list (empty by default, so access is opt-in per user).
	 *
	 * @return true|WP_Error
	 */
	public static function check_permission() {

		if ( ! self::is_enabled() ) {
			return new WP_Error( 'wpd_ai_mcp_disabled', __( 'AI agent access is turned off. Turn it on in Alpha Insights > Settings > AI.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 403 ) );
		}

		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'wpd_ai_mcp_not_logged_in', __( 'Authenticate as a WordPress user, for example with an Application Password.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 401 ) );
		}

		if ( ! current_user_can( self::get_required_capability() ) ) {
			return new WP_Error( 'wpd_ai_mcp_forbidden', __( 'This user is not allowed to read Alpha Insights data.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 403 ) );
		}

		$settings = self::get_settings();
		if ( ! in_array( get_current_user_id(), $settings['allowed_users'], true ) ) {
			return new WP_Error( 'wpd_ai_mcp_user_not_allowed', __( 'This user has not been given AI agent access. An administrator can add them in Alpha Insights > Settings > AI.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 403 ) );
		}

		return true;

	}

	/**
	 * Count a call against the current user's per-minute limit.
	 *
	 * @return true|WP_Error
	 */
	public static function check_rate_limit() {

		$settings = self::get_settings();
		$key      = 'wpd_ai_mcp_rate_' . get_current_user_id() . '_' . gmdate( 'YmdHi' );
		$count    = (int) get_transient( $key );

		if ( $count >= $settings['rate_limit'] ) {
			return new WP_Error(
				'wpd_ai_mcp_rate_limited',
				/* translators: %d: calls allowed per minute */
				sprintf( __( 'Too many requests. Alpha Insights allows %d calls a minute per user; try again shortly.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $settings['rate_limit'] ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;

	}

	/**
	 * Run an ability callback with rate limiting and an access log entry.
	 *
	 * @param string   $ability  Ability name, for the log.
	 * @param mixed    $input    Ability input.
	 * @param callable $callback Receives the input array, returns array|WP_Error.
	 * @return array|WP_Error
	 */
	public static function run( $ability, $input, callable $callback ) {

		$input = is_array( $input ) ? $input : array();

		$rate_limit = self::check_rate_limit();
		if ( is_wp_error( $rate_limit ) ) {
			self::log_call( $ability, $input, 0, $rate_limit->get_error_code() );
			return $rate_limit;
		}

		$start = microtime( true );
		try {
			$result = call_user_func( $callback, $input );
			if ( ! is_wp_error( $result ) && ! self::get_settings()['customer_details'] && ! in_array( $ability, self::SCHEMA_ABILITIES, true ) ) {
				$result = self::redact_customer_details( $result );
			}
		} catch ( Throwable $e ) {
			wpdai_write_log( 'MCP ability ' . $ability . ' failed: ' . $e->getMessage(), 'mcp' );
			$result = new WP_Error( 'wpd_ai_mcp_error', __( 'Alpha Insights could not complete this request. Details are in the Alpha Insights logs.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 500 ) );
		}

		self::log_call( $ability, $input, microtime( true ) - $start, is_wp_error( $result ) ? $result->get_error_code() : 'ok' );

		return $result;

	}

	/**
	 * Abilities that return field definitions and report layouts, never store data: customer detail
	 * redaction would hide their column labels.
	 */
	const SCHEMA_ABILITIES = array( 'list-entities', 'describe-entity', 'field-schema', 'list-reports', 'find-metrics', 'get-report-layout', 'create-report', 'update-report', 'add-widgets' );

	/**
	 * Keys whose text is a customer's personal details: names, emails, phones, addresses, IPs.
	 */
	const CUSTOMER_DETAIL_KEYS = '/(^|_)(e?mail|email_address|emails|phone|first_name|last_name|full_name|customer_name|display_name|company|address(_1|_2)?|postcode|zip|ip_address|user_agent)(_|$)|^customers_by_email_address$/';

	/**
	 * Hide customer details in a result sent to AI: text under customer detail keys becomes "[hidden]", and
	 * email addresses anywhere, keys included, become a stable stand-in (customer_1a2b3c4d), so rows of
	 * one customer still group together. Numbers and IDs are kept.
	 *
	 * @param mixed $value Result.
	 * @param bool  $hide  Whether this value sits under a customer detail key.
	 * @return mixed
	 */
	public static function redact_customer_details( $value, $hide = false ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$detail = is_string( $key ) && preg_match( self::CUSTOMER_DETAIL_KEYS, strtolower( $key ) );
				$key    = is_string( $key ) ? self::redact_emails( $key ) : $key;
				$out[ $key ] = self::redact_customer_details( $item, $hide || $detail );
			}
			return $out;
		}
		if ( is_object( $value ) ) {
			return self::redact_customer_details( get_object_vars( $value ), $hide );
		}
		if ( is_string( $value ) ) {
			return $hide && '' !== $value ? '[hidden]' : self::redact_emails( $value );
		}
		return $value;
	}

	/**
	 * Email addresses in text, replaced with stable stand-ins.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function redact_emails( $text ) {
		if ( false === strpos( $text, '@' ) ) {
			return $text;
		}
		return preg_replace_callback(
			'/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
			function ( $match ) {
				return 'customer_' . substr( md5( strtolower( $match[0] ) . wp_salt( 'auth' ) ), 0, 8 );
			},
			$text
		);
	}

	/**
	 * Add a call to the access log.
	 *
	 * @param string $ability  Ability name.
	 * @param array  $input    Ability input.
	 * @param float  $duration Seconds.
	 * @param string $status   'ok' or an error code.
	 * @return void
	 */
	private static function log_call( $ability, array $input, $duration, $status ) {

		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();

		$detail = array();
		foreach ( array( 'entity', 'entities', 'report_id', 'date_preset', 'date_from', 'date_to' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$detail[ $key ] = is_array( $input[ $key ] ) ? implode( ',', array_map( 'strval', $input[ $key ] ) ) : (string) $input[ $key ];
			}
		}

		array_unshift(
			$log,
			array(
				'time'     => time(),
				'user_id'  => get_current_user_id(),
				'ability'  => $ability,
				'detail'   => $detail,
				'duration' => round( (float) $duration, 2 ),
				'status'   => $status,
			)
		);

		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_SIZE ), false );

	}

	/**
	 * Recent calls, newest first.
	 *
	 * @return array
	 */
	public static function get_access_log() {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * URL of the dedicated Alpha Insights MCP server.
	 *
	 * @return string
	 */
	public static function get_server_url() {
		return rest_url( self::SERVER_NAMESPACE . '/' . self::SERVER_ROUTE );
	}

	/**
	 * URL of the MCP Adapter's default server, which also lists WooCommerce abilities.
	 *
	 * @return string
	 */
	public static function get_default_server_url() {
		return rest_url( 'mcp/mcp-adapter-default-server' );
	}

	/**
	 * URL of the AI Agents integration screen.
	 *
	 * @return string
	 */
	public static function get_settings_url() {
		return add_query_arg(
			array(
				'page'    => WPDAI_Admin_Menu::$settings_slug,
				'subpage' => 'ai',
			),
			admin_url( 'admin.php' )
		);
	}

}
