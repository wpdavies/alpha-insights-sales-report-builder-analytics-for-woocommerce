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
			require_once $dir . 'pro/WPDAI_MCP_Pro_Abilities.php';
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
	 * @return array{enabled: bool, allowed_users: int[], rate_limit: int}
	 */
	public static function get_settings() {

		$settings = get_option( self::OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();

		return array(
			'enabled'       => ! empty( $settings['enabled'] ),
			'allowed_users' => isset( $settings['allowed_users'] ) && is_array( $settings['allowed_users'] ) ? array_values( array_filter( array_map( 'absint', $settings['allowed_users'] ) ) ) : array(),
			'rate_limit'    => isset( $settings['rate_limit'] ) && absint( $settings['rate_limit'] ) > 0 ? absint( $settings['rate_limit'] ) : 60,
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
			return new WP_Error( 'wpd_ai_mcp_disabled', __( 'AI agent access is turned off. Turn it on in Alpha Insights > Settings > Integrations > AI Agents (MCP).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 403 ) );
		}

		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'wpd_ai_mcp_not_logged_in', __( 'Authenticate as a WordPress user, for example with an Application Password.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 401 ) );
		}

		if ( ! current_user_can( self::get_required_capability() ) ) {
			return new WP_Error( 'wpd_ai_mcp_forbidden', __( 'This user is not allowed to read Alpha Insights data.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 403 ) );
		}

		$settings = self::get_settings();
		if ( ! in_array( get_current_user_id(), $settings['allowed_users'], true ) ) {
			return new WP_Error( 'wpd_ai_mcp_user_not_allowed', __( 'This user has not been given AI agent access. An administrator can add them in Alpha Insights > Settings > Integrations > AI Agents (MCP).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 403 ) );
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
		} catch ( Throwable $e ) {
			wpdai_write_log( 'MCP ability ' . $ability . ' failed: ' . $e->getMessage(), 'mcp' );
			$result = new WP_Error( 'wpd_ai_mcp_error', __( 'Alpha Insights could not complete this request. Details are in the Alpha Insights logs.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 500 ) );
		}

		self::log_call( $ability, $input, microtime( true ) - $start, is_wp_error( $result ) ? $result->get_error_code() : 'ok' );

		return $result;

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
				'page'         => WPDAI_Admin_Menu::$settings_slug,
				'subpage'      => 'integrations',
				'integrations' => 'ai-agents',
			),
			admin_url( 'admin.php' )
		);
	}

}
