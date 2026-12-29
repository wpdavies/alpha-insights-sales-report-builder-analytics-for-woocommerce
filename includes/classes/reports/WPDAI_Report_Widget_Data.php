<?php
/**
 * Data for schema 2 report widgets: only the values each widget shows.
 *
 * The widgets of a report name catalogue metrics, dimensions and lists. This class turns them into the
 * data paths the warehouse knows, fetches the entities behind them once through
 * WPDAI_Report_Data_Service (which keeps its memory guard, comparison period and table limits), and
 * returns each widget's values. Results are cached for 15 minutes per report, date range and filters.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Widget_Data {

	/** Seconds a result is cached. */
	const CACHE_TTL = 900;

	/** Seconds a realtime report's result is cached: it refreshes about this often. */
	const REALTIME_CACHE_TTL = 5;

	/** Minutes a realtime report covers, as in 5.x. */
	const REALTIME_MINUTES = 30;

	/**
	 * Most rows a table in a report fetches, even when set to no limit (5.x max_records 0). Every row is held
	 * in memory and sent to the browser: 16,000 sessions took 330 MB and 25 MB of JSON, and each session row
	 * costs about 43 KB while the report is built. 1,000 rows is 40 pages of 25; CSV export is for all rows.
	 */
	const TABLE_ROW_CAP = 1000;

	/** Transient prefix; the rest is a hash of everything the result depends on. */
	const CACHE_PREFIX = 'wpd_ai_rwd_';

	/** Option counting cache generations: bumping it drops every cached result. */
	const CACHE_GENERATION_OPTION = 'wpd_ai_report_data_generation';

	/** Metric ID of a formula a store owner wrote in the editor (Pro). */
	const FORMULA_METRIC = 'formula';

	/** Row keys kept on a list besides its chosen columns: what labels or links a row. */
	const LABEL_KEYS = array( 'name', 'title', 'label', 'campaign_name', 'product_name', 'customer_name', 'coupon_code', 'code', 'id', 'order_id', 'product_id', 'campaign_id' );

	/**
	 * Hook the REST route and the AJAX fallback.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'wp_ajax_wpd_ai_report_widget_data', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_wpd_ai_report_get_config', array( __CLASS__, 'ajax_config' ) );
		add_action( 'wp_ajax_wpd_ai_report_template_action', array( __CLASS__, 'ajax_template_action' ) );
		// Live share pages: visitors are not logged in, and are let in by their share link.
		add_action( 'wp_ajax_nopriv_wpd_ai_report_widget_data', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_wpd_ai_report_get_config', array( __CLASS__, 'ajax_config' ) );
		// Saved data that reports read has changed: cached results are stale.
		add_action( 'wpd_ai_ad_tables_checked', array( __CLASS__, 'flush' ) );
		add_action( 'wpd_ai_ad_tables_migration_complete', array( __CLASS__, 'flush' ) );
	}

	/**
	 * POST alpha-insights/v1/reports/{slug}/data
	 *
	 * @return void
	 */
	public static function register_route() {
		$permission = function () {
			return function_exists( 'wpdai_is_user_authorized_to_use_alpha_insights' ) && wpdai_is_user_authorized_to_use_alpha_insights();
		};
		register_rest_route(
			'alpha-insights/v1',
			'/reports/(?P<slug>[a-z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_config' ),
				'permission_callback' => $permission,
			)
		);
		// A default report template, to preview before it is installed or updated.
		register_rest_route(
			'alpha-insights/v1',
			'/templates/(?P<slug>[a-z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_template' ),
				'permission_callback' => $permission,
			)
		);
		register_rest_route(
			'alpha-insights/v1',
			'/templates/(?P<slug>[a-z0-9_-]+)/data',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_template_data' ),
				'permission_callback' => $permission,
			)
		);
		// Update a default report to its newest template (optionally keeping a copy), or dismiss the update.
		register_rest_route(
			'alpha-insights/v1',
			'/reports/(?P<slug>[a-z0-9_-]+)/template',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_template_action' ),
				'permission_callback' => $permission,
				'args'                => array(
					'action' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'update', 'update_keep_copy', 'dismiss' ) ),
				),
			)
		);
		register_rest_route(
			'alpha-insights/v1',
			'/reports/(?P<slug>[a-z0-9_-]+)/data',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => $permission,
				'args'                => array(
					'widget_ids' => array( 'type' => 'array', 'required' => false ),
					'widgets'    => array( 'type' => 'array', 'required' => false ),
					'filters'    => array( 'type' => 'object', 'required' => false ),
					'refresh'    => array( 'type' => 'boolean', 'required' => false, 'default' => false ),
				),
			)
		);
	}

	/**
	 * GET alpha-insights/v1/reports/{slug}: the report in schema 2.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_config( $request ) {
		$config = WPDAI_Report_Store::get_schema2( sanitize_key( (string) $request->get_param( 'slug' ) ) );
		if ( ! $config ) {
			return new WP_Error( 'wpd_ai_report_not_found', __( 'Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( self::config_response( sanitize_key( (string) $request->get_param( 'slug' ) ), $config ), 200 );
	}

	/**
	 * A report and its standing against its default template.
	 *
	 * @param string $slug   Report slug.
	 * @param array  $config Report in schema 2.
	 * @return array report, template_status
	 */
	private static function config_response( $slug, array $config ) {
		$status                    = WPDAI_Report_Templates::status( $config, $slug );
		$status['updates_enabled'] = WPDAI_Report_Templates::updates_enabled();
		return array(
			'report'          => $config,
			'template_status' => $status,
			// The editor's unpublished changes, if any (WPDAI_Report_Editor).
			'draft'           => class_exists( 'WPDAI_Report_Editor' ) ? WPDAI_Report_Editor::get_draft( $slug ) : null,
		);
	}

	/**
	 * Run a template action on a report.
	 *
	 * @param string $slug   Report slug.
	 * @param string $action update, update_keep_copy or dismiss.
	 * @return array|WP_Error The report's new config response, and copy (slug of a kept copy).
	 */
	public static function template_action( $slug, $action ) {
		$slug = sanitize_key( (string) $slug );
		if ( ! WPDAI_Report_Templates::updates_enabled() ) {
			return new WP_Error( 'wpd_ai_report_updates_off', __( 'Default report updates are not available yet.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( 'dismiss' === $action ) {
			$result = WPDAI_Report_Templates::dismiss( $slug );
			$copy   = '';
		} elseif ( 'update' === $action || 'update_keep_copy' === $action ) {
			$result = WPDAI_Report_Templates::update( $slug, 'update_keep_copy' === $action );
			$copy   = is_array( $result ) ? $result['copy'] : '';
		} else {
			return new WP_Error( 'wpd_ai_report_bad_action', __( 'Unknown action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::flush();
		$config = WPDAI_Report_Store::get_schema2( $slug );
		return self::config_response( $slug, is_array( $config ) ? $config : array() ) + array( 'copy' => $copy );
	}

	/**
	 * POST alpha-insights/v1/reports/{slug}/template
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_template_action( $request ) {
		$result = self::template_action( (string) $request->get_param( 'slug' ), (string) $request->get_param( 'action' ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * AJAX fallback for POST reports/{slug}/template.
	 *
	 * @return void
	 */
	public static function ajax_template_action() {
		if ( ! wpdai_verify_ajax_request() ) {
			return;
		}
		if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to change reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in wpdai_verify_ajax_request().
		$slug   = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$action = isset( $_POST['template_action'] ) ? sanitize_key( wp_unslash( $_POST['template_action'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$result = self::template_action( $slug, $action );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * GET alpha-insights/v1/templates/{slug}: a default report template, as a report.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_template( $request ) {
		$template = WPDAI_Report_Templates::get( sanitize_key( (string) $request->get_param( 'slug' ) ) );
		if ( ! $template ) {
			return new WP_Error( 'wpd_ai_template_not_found', __( 'Report template not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response(
			array(
				'report'   => WPDAI_Report_Templates::as_report( $template ),
				'template' => array(
					'id'      => $template['template_id'],
					'version' => (int) $template['template_version'],
					'changes' => $template['changes'],
				),
			),
			200
		);
	}

	/**
	 * POST alpha-insights/v1/templates/{slug}/data: widget data for a template.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_template_data( $request ) {
		wpdai_is_interactive_report_request( true );
		$template = WPDAI_Report_Templates::get( sanitize_key( (string) $request->get_param( 'slug' ) ) );
		if ( ! $template ) {
			return new WP_Error( 'wpd_ai_template_not_found', __( 'Report template not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$result = self::resolve(
			WPDAI_Report_Templates::as_report( $template ),
			array(
				'widget_ids' => $request->get_param( 'widget_ids' ),
				'filters'    => $request->get_param( 'filters' ),
				'refresh'    => (bool) $request->get_param( 'refresh' ),
			)
		);
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * REST callback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest( $request ) {
		wpdai_is_interactive_report_request( true );
		$result = self::for_report(
			(string) $request->get_param( 'slug' ),
			array(
				'widget_ids' => $request->get_param( 'widget_ids' ),
				'widgets'    => $request->get_param( 'widgets' ),
				'filters'    => $request->get_param( 'filters' ),
				'refresh'    => (bool) $request->get_param( 'refresh' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * AJAX fallback for sites where the REST API is blocked. Same arguments, as a JSON string in "request".
	 *
	 * @return void
	 */
	public static function ajax() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in ajax_access().
		$request = isset( $_POST['request'] ) ? json_decode( wp_unslash( $_POST['request'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded and sanitised per field.
		$request = is_array( $request ) ? $request : array();
		$slug    = isset( $request['slug'] ) ? sanitize_key( (string) $request['slug'] ) : '';
		$access  = self::ajax_access( $slug );
		wpdai_is_interactive_report_request( 'live_share' !== $access );
		if ( 'live_share' === $access ) {
			// A visitor sees the report as saved: no draft widgets, no data filters, no cache bypass.
			$filters = isset( $request['filters'] ) && is_array( $request['filters'] ) ? $request['filters'] : array();
			$request = array(
				'widget_ids' => isset( $request['widget_ids'] ) ? $request['widget_ids'] : null,
				'filters'    => array_intersect_key( $filters, array_flip( WPDAI_Report_Live_Share::VISITOR_FILTER_KEYS ) ),
			);
		}
		$result = self::for_report( $slug, $request );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		if ( 'live_share' === $access ) {
			// Load times and server memory are for the store's own team, not share link visitors.
			unset( $result['performance'] );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX fallback for GET reports/{slug}.
	 *
	 * @return void
	 */
	public static function ajax_config() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in ajax_access().
		$slug   = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$access = self::ajax_access( $slug );
		$config = WPDAI_Report_Store::get_schema2( $slug );
		if ( ! $config ) {
			wp_send_json_error( array( 'message' => __( 'Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
		}
		if ( 'live_share' === $access ) {
			// Never the links' keys and password hashes, nor the template standing.
			unset( $config['live_share_links'], $config['template'] );
			wp_send_json_success( array( 'report' => $config ) );
		}
		wp_send_json_success( self::config_response( $slug, $config ) );
	}

	/**
	 * Who is asking for a report over AJAX: a user allowed to use Alpha Insights, or a live share visitor
	 * whose link is for this report. Ends the request with an error otherwise.
	 *
	 * @param string $slug Report slug asked for.
	 * @return string user or live_share
	 */
	private static function ajax_access( $slug ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- This is the nonce check.
		$nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$auth  = isset( $_POST['live_share_auth'] ) && is_string( $_POST['live_share_auth'] ) ? sanitize_text_field( wp_unslash( $_POST['live_share_auth'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' !== $auth ) {
			if ( wp_verify_nonce( $nonce, 'wpd_live_share_nonce' ) && '' !== $slug && WPDAI_Report_Live_Share::slug_for_auth( $auth ) === $slug ) {
				return 'live_share';
			}
			wp_send_json_error( array( 'message' => __( 'This share link is not valid for this report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), 403 );
		}
		if ( ! wp_verify_nonce( $nonce, WPD_AI_AJAX_NONCE_ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), 403 );
		}
		if ( ! is_user_logged_in() || ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to view reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), 403 );
		}
		return 'user';
	}

	/**
	 * Widget data for a saved report.
	 *
	 * @param string $slug Report slug.
	 * @param array  $args widget_ids (only these), widgets (unsaved widget definitions, replacing saved ones
	 *                     with the same ID), filters (overrides: dates, comparison, data_filters), refresh.
	 * @return array|WP_Error
	 */
	public static function for_report( $slug, array $args = array() ) {
		$config = WPDAI_Report_Store::get_schema2( sanitize_key( $slug ) );
		if ( ! $config ) {
			return new WP_Error( 'wpd_ai_report_not_found', __( 'Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return self::resolve( $config, $args );
	}

	/**
	 * Widget data for a schema 2 config.
	 *
	 * @param array $config Schema 2 report config.
	 * @param array $args   See for_report().
	 * @return array|WP_Error { widgets: { id: result }, period, comparison_period, errors, incomplete, generated_at, cached, performance }
	 */
	public static function resolve( array $config, array $args = array() ) {

		if ( ! WPDAI_Report_Schema::is_current( $config ) ) {
			$config = WPDAI_Report_Schema::migrate( $config );
		}

		$widgets  = self::select_widgets( $config, $args );
		$filters  = self::merge_filters( isset( $config['filters'] ) && is_array( $config['filters'] ) ? $config['filters'] : array(), isset( $args['filters'] ) && is_array( $args['filters'] ) ? $args['filters'] : array() );
		$realtime = ! empty( $config['realtime_data'] );

		$key = self::CACHE_PREFIX . md5(
			wp_json_encode(
				array(
					'widgets'    => $widgets,
					'filters'    => $filters,
					// Relative dates move at midnight; a realtime window moves every few seconds.
					'day'        => $realtime ? 'rt' . (int) floor( time() / self::REALTIME_CACHE_TTL ) : wp_date( 'Y-m-d' ),
					'generation' => (int) get_option( self::CACHE_GENERATION_OPTION, 0 ),
					'catalogue'  => WPDAI_Metric_Catalogue::client_version(),
					'user'       => get_current_user_id(),
					// Callers can lower it (MCP), so results with another cap are cached apart.
					'row_cap'    => self::row_cap(),
				)
			)
		);
		if ( empty( $args['refresh'] ) ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		$out = array(
			'widgets'           => array(),
			'period'            => null,
			'comparison_period' => null,
			'errors'            => array(),
			'incomplete'        => false,
			// Orders left out because they are not calculated yet: progress for the calculation banner.
			'calculating'       => null,
			'generated_at'      => time(),
			'cached'            => false,
			'performance'       => null,
		);

		$data_widgets = array_filter(
			$widgets,
			function ( $widget ) {
				return ! in_array( $widget['display'], array( 'heading', 'note', 'legacy' ), true );
			}
		);
		if ( ! $data_widgets ) {
			return $out;
		}

		$data_config            = $config;
		$data_config['filters'] = $realtime ? self::realtime_filters( $filters ) : $filters;
		$data_config['rows']    = self::data_rows( $data_widgets );
		unset( $data_config['widgets'] );

		wpdai_deferred_orders( -1 );
		$response = WPDAI_Report_Data_Service::get_live_dashboard_data_from_config( $data_config );
		if ( empty( $response['success'] ) ) {
			return new WP_Error( 'wpd_ai_report_data_failed', isset( $response['error'] ) ? (string) $response['error'] : __( 'The report data could not be loaded.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 500 ) );
		}

		$data       = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();
		$comparison = isset( $response['comparison_data'] ) && is_array( $response['comparison_data'] ) ? $response['comparison_data'] : array();
		$applied    = isset( $response['filters_applied'] ) && is_array( $response['filters_applied'] ) ? $response['filters_applied'] : array();

		foreach ( $data_widgets as $widget ) {
			$out['widgets'][ $widget['id'] ] = self::widget_result( $widget, $data, $comparison );
			if ( $realtime ) {
				$out['widgets'][ $widget['id'] ] = self::realtime_series_keys( $out['widgets'][ $widget['id'] ], $out['generated_at'] );
			}
		}

		if ( ! empty( $applied['date_from'] ) && ! empty( $applied['date_to'] ) ) {
			$out['period'] = array( 'from' => $applied['date_from'], 'to' => $applied['date_to'] );
		}
		if ( ! empty( $applied['comparison_date_from'] ) && ! empty( $applied['comparison_date_to'] ) && $comparison ) {
			$out['comparison_period'] = array( 'from' => $applied['comparison_date_from'], 'to' => $applied['comparison_date_to'] );
		}
		// How long the data took and how much memory it used: the report's Performance panel. A cached copy keeps
		// the figures of the run that made it.
		$out['performance'] = isset( $response['performance'] ) && is_array( $response['performance'] ) ? $response['performance'] : null;
		$out['errors']     = isset( $response['errors'] ) && is_array( $response['errors'] ) ? array_values( array_map( 'strval', array_filter( $response['errors'], 'is_scalar' ) ) ) : array();
		$out['incomplete'] = ! empty( $out['errors'] );
		$status             = wpdai_report_calculation_status( $out['errors'] );
		$out['errors']      = $status['errors'];
		$out['calculating'] = $status['calculating'];

		// A partial result (memory, orders still calculating) is not worth keeping.
		if ( ! $out['incomplete'] ) {
			// Realtime reports refresh every few seconds: a stored copy must not outlive that.
			set_transient( $key, $out, $realtime ? self::REALTIME_CACHE_TTL : self::CACHE_TTL );
		}

		return $out;
	}

	/**
	 * Filters for a realtime report: the last REALTIME_MINUTES minutes, by minute, with no comparison, as 5.x
	 * did. The report's data filters still apply; its date range does not.
	 *
	 * @param array $filters Merged report filters.
	 * @return array
	 */
	private static function realtime_filters( array $filters ) {
		$now = time();
		unset( $filters['date_preset'], $filters['comparison_date_selection'], $filters['comparison_date_from'], $filters['comparison_date_to'] );
		$filters['date_from']           = wpdai_format_utc_timestamp_local( $now - ( self::REALTIME_MINUTES * MINUTE_IN_SECONDS ) );
		$filters['date_to']             = wpdai_format_utc_timestamp_local( $now );
		$filters['date_format_display'] = 'minute';
		$filters['minutes_ago']         = self::REALTIME_MINUTES;
		return $filters;
	}

	/**
	 * By minute, the warehouse keys a series by minutes ago (0 = now). Charts read dates, so each key becomes
	 * the site-local minute it stands for: "2026-12-29 14:05".
	 *
	 * @param array $result Widget result.
	 * @param int   $now    Unix time the data was read.
	 * @return array
	 */
	private static function realtime_series_keys( array $result, $now ) {
		if ( empty( $result['metrics'] ) || ! is_array( $result['metrics'] ) ) {
			return $result;
		}
		foreach ( $result['metrics'] as $index => $metric ) {
			foreach ( array( 'series', 'previous_series', 'series_by' ) as $field ) {
				if ( isset( $metric[ $field ] ) && is_array( $metric[ $field ] ) ) {
					$result['metrics'][ $index ][ $field ] = self::minutes_to_times( $metric[ $field ], $now );
				}
			}
			if ( isset( $metric['inputs'] ) && is_array( $metric['inputs'] ) ) {
				foreach ( $metric['inputs'] as $id => $input ) {
					foreach ( array( 'series', 'previous_series' ) as $field ) {
						if ( isset( $input[ $field ] ) && is_array( $input[ $field ] ) ) {
							$result['metrics'][ $index ]['inputs'][ $id ][ $field ] = self::minutes_to_times( $input[ $field ], $now );
						}
					}
				}
			}
		}
		return $result;
	}

	/**
	 * A series keyed by minutes ago, keyed by local time instead, oldest first. A series by group (each value
	 * a series) is converted group by group.
	 *
	 * @param array $series Series.
	 * @param int   $now    Unix time the data was read.
	 * @return array
	 */
	private static function minutes_to_times( array $series, $now ) {
		if ( ! $series ) {
			return $series;
		}
		$by_minute = true;
		foreach ( $series as $key => $value ) {
			if ( is_array( $value ) ) {
				$by_minute = false;
				break;
			}
			if ( ! is_int( $key ) && ! ctype_digit( (string) $key ) ) {
				return $series;
			}
		}
		if ( ! $by_minute ) {
			foreach ( $series as $group => $value ) {
				$series[ $group ] = is_array( $value ) ? self::minutes_to_times( $value, $now ) : $value;
			}
			return $series;
		}
		$out = array();
		krsort( $series, SORT_NUMERIC );
		foreach ( $series as $minutes => $value ) {
			$out[ wpdai_format_utc_timestamp_local( $now - ( (int) $minutes * MINUTE_IN_SECONDS ), 'Y-m-d H:i' ) ] = $value;
		}
		return $out;
	}

	/**
	 * Drop every cached widget result.
	 *
	 * @return void
	 */
	public static function flush() {
		update_option( self::CACHE_GENERATION_OPTION, (int) get_option( self::CACHE_GENERATION_OPTION, 0 ) + 1, false );
	}

	/**
	 * The widgets asked for: saved ones (all, or by ID), with unsaved definitions replacing or adding.
	 *
	 * @param array $config Schema 2 config.
	 * @param array $args   widget_ids, widgets.
	 * @return array Widgets, cleaned.
	 */
	private static function select_widgets( array $config, array $args ) {
		$by_id = array();
		foreach ( isset( $config['widgets'] ) && is_array( $config['widgets'] ) ? $config['widgets'] : array() as $widget ) {
			$widget = self::clean_widget( $widget );
			if ( $widget ) {
				$by_id[ $widget['id'] ] = $widget;
			}
		}
		$extra = array();
		foreach ( isset( $args['widgets'] ) && is_array( $args['widgets'] ) ? $args['widgets'] : array() as $widget ) {
			$widget = self::clean_widget( $widget );
			if ( $widget ) {
				$by_id[ $widget['id'] ] = $widget;
				$extra[]                = $widget['id'];
			}
		}
		if ( isset( $args['widget_ids'] ) && is_array( $args['widget_ids'] ) ) {
			$ids = array_unique( array_merge( array_map( 'strval', $args['widget_ids'] ), $extra ) );
			return array_values( array_intersect_key( $by_id, array_flip( $ids ) ) );
		}
		return array_values( $by_id );
	}

	/**
	 * A widget definition with only the keys data depends on, safely typed.
	 *
	 * @param mixed $widget Widget.
	 * @return array|null
	 */
	private static function clean_widget( $widget ) {
		if ( ! is_array( $widget ) || empty( $widget['id'] ) || empty( $widget['display'] ) ) {
			return null;
		}
		$data = isset( $widget['data'] ) && is_array( $widget['data'] ) ? $widget['data'] : array();
		$out  = array(
			'id'      => (string) $widget['id'],
			'display' => sanitize_key( $widget['display'] ),
			'data'    => array( 'metrics' => array() ),
			'options' => array(),
		);
		foreach ( isset( $data['metrics'] ) && is_array( $data['metrics'] ) ? $data['metrics'] : array() as $ref ) {
			$ref = self::clean_ref( $ref );
			if ( $ref ) {
				$out['data']['metrics'][] = $ref;
			}
		}
		foreach ( array( 'compare_to', 'secondary' ) as $key ) {
			$ref = isset( $data[ $key ] ) ? self::clean_ref( $data[ $key ] ) : null;
			if ( $ref ) {
				$out['data'][ $key ] = $ref;
			}
		}
		foreach ( array( 'split_by', 'list', 'source_path' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
				$out['data'][ $key ] = $data[ $key ];
			}
		}
		// Pro breakdowns and lists are shown in the free version with an upgrade prompt, never filled (3.12).
		if ( ! empty( $out['data']['split_by'] ) && WPDAI_Metric_Catalogue::is_locked( 'dimensions', $out['data']['split_by'] ) ) {
			unset( $out['data']['split_by'] );
		}
		if ( ! empty( $out['data']['list'] ) && WPDAI_Metric_Catalogue::is_locked( 'lists', $out['data']['list'] ) ) {
			unset( $out['data']['list'] );
		}
		if ( ! empty( $data['columns'] ) && is_array( $data['columns'] ) ) {
			$out['data']['columns'] = array_values( array_map( 'strval', array_filter( $data['columns'], 'is_scalar' ) ) );
			// Rows are trimmed to the shown columns: keep the ones the table filters and sorts on too.
			if ( ! empty( $data['sort']['by'] ) && is_scalar( $data['sort']['by'] ) ) {
				$out['data']['columns'][] = (string) $data['sort']['by'];
			}
			foreach ( isset( $data['row_filters'] ) && is_array( $data['row_filters'] ) ? $data['row_filters'] : array() as $filter ) {
				if ( is_array( $filter ) && ! empty( $filter['column'] ) && is_scalar( $filter['column'] ) ) {
					$out['data']['columns'][] = (string) $filter['column'];
				}
			}
			$out['data']['columns'] = array_values( array_unique( $out['data']['columns'] ) );
		}
		$out['data']['compare'] = ! empty( $data['compare'] );
		if ( isset( $data['max_records'] ) && is_numeric( $data['max_records'] ) ) {
			$out['data']['max_records'] = max( 0, (int) $data['max_records'] );
		}
		$options = isset( $widget['options'] ) && is_array( $widget['options'] ) ? $widget['options'] : array();
		if ( ! empty( $options['sparkline'] ) ) {
			$out['options']['sparkline'] = true;
		}
		return $out;
	}

	/**
	 * A metric reference, safely typed.
	 *
	 * @param mixed $ref Reference.
	 * @return array|null
	 */
	private static function clean_ref( $ref ) {
		if ( ! is_array( $ref ) || empty( $ref['metric'] ) || empty( $ref['shape'] ) ) {
			return null;
		}
		$out = array(
			'metric' => (string) $ref['metric'],
			'shape'  => in_array( $ref['shape'], array( 'total', 'over_time', 'over_time_by' ), true ) ? $ref['shape'] : 'total',
		);
		if ( ! empty( $ref['dimension'] ) ) {
			$out['dimension'] = (string) $ref['dimension'];
		}
		// A Pro metric in the free version: shown with an upgrade prompt, never filled (3.12). Kept, so the
		// other metrics' results stay at their indexes; it comes back missing.
		if ( WPDAI_Metric_Catalogue::is_locked( 'metrics', $out['metric'] ) || ( isset( $out['dimension'] ) && WPDAI_Metric_Catalogue::is_locked( 'dimensions', $out['dimension'] ) ) ) {
			$out['locked'] = true;
		}
		if ( 'custom' === $out['metric'] ) {
			if ( empty( $ref['path'] ) || ! is_string( $ref['path'] ) ) {
				return null;
			}
			$out['path'] = $ref['path'];
		}
		if ( self::FORMULA_METRIC === $out['metric'] ) {
			// A formula a store owner wrote (Pro): inputs are catalogue metrics, the expression is parsed by WPDAI_Formula.
			$formula = isset( $ref['formula'] ) && is_array( $ref['formula'] ) ? $ref['formula'] : array();
			$inputs  = array();
			foreach ( isset( $formula['inputs'] ) && is_array( $formula['inputs'] ) ? $formula['inputs'] : array() as $name => $metric ) {
				if ( preg_match( '/^[a-z]$/', (string) $name ) && is_string( $metric ) && WPDAI_Metric_Catalogue::get_metric( $metric ) ) {
					$inputs[ (string) $name ] = $metric;
				}
			}
			$expression = isset( $formula['expression'] ) && is_string( $formula['expression'] ) ? $formula['expression'] : '';
			if ( ! $inputs || ! WPDAI_Formula::is_valid( $expression, array_keys( $inputs ) ) || 'over_time_by' === $out['shape'] ) {
				return null;
			}
			$out['formula'] = array( 'expression' => $expression, 'inputs' => $inputs );
		}
		return $out;
	}

	/**
	 * Report filters with request overrides applied. A new date range drops the stored dates.
	 *
	 * @param array $stored    Report filters.
	 * @param array $overrides Request filters.
	 * @return array
	 */
	private static function merge_filters( array $stored, array $overrides ) {
		$allowed = array( 'date_preset', 'date_from', 'date_to', 'comparison_date_selection', 'comparison_date_from', 'comparison_date_to', 'data_filters' );
		$clean   = array();
		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $overrides ) ) {
				continue;
			}
			$value = $overrides[ $key ];
			if ( 'data_filters' === $key ) {
				$clean[ $key ] = is_array( $value ) ? $value : array();
			} elseif ( null === $value || '' === $value ) {
				$clean[ $key ] = null;
			} elseif ( in_array( $key, array( 'date_from', 'date_to', 'comparison_date_from', 'comparison_date_to' ), true ) ) {
				$clean[ $key ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ? (string) $value : null;
			} else {
				$clean[ $key ] = sanitize_key( (string) $value );
			}
		}
		if ( isset( $clean['date_preset'] ) && ! isset( $clean['date_from'] ) ) {
			$clean['date_from'] = null;
			$clean['date_to']   = null;
		}
		// Dates without a preset are a custom range: a saved preset would win over them
		// (WPDAI_Report_Data_Service::calculate_dates_from_presets()), so drop it.
		if ( isset( $clean['date_from'] ) && ! array_key_exists( 'date_preset', $clean ) ) {
			$clean['date_preset'] = null;
		}
		$filters = array_merge( $stored, $clean );
		foreach ( $filters as $key => $value ) {
			if ( null === $value ) {
				unset( $filters[ $key ] );
			}
		}
		return $filters;
	}

	/**
	 * Where a widget's values come from: one entry per value, with the data path.
	 *
	 * @param array $widget Clean widget.
	 * @return array[] { role, index?, metric?, shape?, path }
	 */
	public static function sources( array $widget ) {
		$sources = array();
		$data    = $widget['data'];

		foreach ( $data['metrics'] as $index => $ref ) {
			$path = self::ref_path( $ref );
			if ( $path ) {
				$sources[] = array( 'role' => 'metric', 'index' => $index, 'shape' => $ref['shape'], 'path' => $path );
			}
			if ( 'custom' === $ref['metric'] || ! empty( $ref['locked'] ) ) {
				continue;
			}
			if ( self::FORMULA_METRIC === $ref['metric'] ) {
				foreach ( isset( $ref['formula']['inputs'] ) ? $ref['formula']['inputs'] : array() as $name => $input_id ) {
					$input_path = WPDAI_Metric_Catalogue::path_of( $input_id, $ref['shape'] );
					if ( $input_path ) {
						$sources[] = array( 'role' => 'formula_input', 'index' => $index, 'name' => $name, 'shape' => $ref['shape'], 'path' => $input_path );
					}
				}
				continue;
			}
			$metric = WPDAI_Metric_Catalogue::get_metric( $ref['metric'] );
			// Series of a formula metric are regrouped (days into months) from their inputs.
			if ( $metric && 'over_time' === $ref['shape'] && ! empty( $metric['formula']['inputs'] ) ) {
				foreach ( $metric['formula']['inputs'] as $input_id ) {
					$input_path = WPDAI_Metric_Catalogue::path_of( $input_id, 'over_time' );
					if ( $input_path ) {
						$sources[] = array( 'role' => 'input', 'index' => $index, 'metric' => $input_id, 'path' => $input_path );
					}
				}
			}
			// The trend line of a number card.
			if ( $metric && 'total' === $ref['shape'] && ! empty( $widget['options']['sparkline'] ) ) {
				$spark_path = WPDAI_Metric_Catalogue::path_of( $ref['metric'], 'over_time' );
				if ( $spark_path ) {
					$sources[] = array( 'role' => 'sparkline', 'index' => $index, 'path' => $spark_path );
				}
			}
		}
		foreach ( array( 'compare_to', 'secondary' ) as $role ) {
			if ( isset( $data[ $role ] ) ) {
				$path = self::ref_path( $data[ $role ] );
				if ( $path ) {
					$sources[] = array( 'role' => $role, 'path' => $path );
				}
			}
		}
		if ( ! empty( $data['split_by'] ) ) {
			$group = WPDAI_Metric_Catalogue::get_group( 'dimensions', $data['split_by'] );
			if ( $group && ! empty( $group['source'] ) ) {
				$sources[] = array( 'role' => 'groups', 'path' => $group['source'] );
			}
		}
		if ( ! empty( $data['list'] ) ) {
			$group = WPDAI_Metric_Catalogue::get_group( 'lists', $data['list'] );
			if ( $group && ! empty( $group['source'] ) ) {
				$sources[] = array( 'role' => 'rows', 'path' => $group['source'] );
			}
		}
		if ( ! empty( $data['source_path'] ) ) {
			$parts     = explode( '.', $data['source_path'] );
			$sources[] = array( 'role' => isset( $parts[1] ) && 'data_table' === $parts[1] ? 'rows' : 'groups', 'path' => $data['source_path'] );
		}
		return $sources;
	}

	/**
	 * The data path of a metric reference, or null.
	 *
	 * @param array $ref Clean reference.
	 * @return string|null
	 */
	private static function ref_path( array $ref ) {
		if ( ! empty( $ref['locked'] ) ) {
			return null;
		}
		if ( 'custom' === $ref['metric'] ) {
			return $ref['path'];
		}
		if ( self::FORMULA_METRIC === $ref['metric'] ) {
			return null;
		}
		return WPDAI_Metric_Catalogue::path_of( $ref['metric'], $ref['shape'], isset( $ref['dimension'] ) ? $ref['dimension'] : '' );
	}

	/**
	 * The widgets as 5.x-shaped rows, which is what WPDAI_Report_Data_Service reads to decide the
	 * entities, formula inputs and table limits to fetch.
	 *
	 * @param array $widgets Clean widgets.
	 * @return array
	 */
	private static function data_rows( array $widgets ) {
		$items = array();
		foreach ( $widgets as $widget ) {
			$paths = array();
			$table = null;
			foreach ( self::sources( $widget ) as $source ) {
				if ( 'rows' === $source['role'] && 'table' === $widget['display'] ) {
					$table = $source['path'];
				} else {
					$paths[] = array( 'metric' => $source['path'] );
				}
			}
			if ( $table ) {
				// Every list is capped, with or without a saved limit: an uncapped list can run out of memory.
				$config = array(
					'metric'      => $table,
					'max_records' => self::capped_limit( isset( $widget['data']['max_records'] ) ? $widget['data']['max_records'] : 0 ),
				);
				$items[] = array( 'id' => $widget['id'] . '_table', 'type' => 'data_table', 'config' => $config );
			}
			if ( $paths ) {
				$items[] = array( 'id' => $widget['id'], 'type' => 'metric_list', 'config' => array( 'metrics' => $paths ) );
			}
		}
		return array( array( 'id' => 'data', 'columns' => array( array( 'id' => 'data', 'widgets' => $items ) ) ) );
	}

	/**
	 * A report as the data service reads it: 5.x rows built from schema 2 widgets. For callers that want
	 * the warehouse data of a whole report, such as the CSV export.
	 *
	 * @param array $config Report config, schema 2 or 5.x.
	 * @return array
	 */
	public static function data_config( array $config ) {
		if ( ! WPDAI_Report_Schema::is_current( $config ) ) {
			return $config;
		}
		$widgets = array_filter(
			self::select_widgets( $config, array() ),
			function ( $widget ) {
				return ! in_array( $widget['display'], array( 'heading', 'note', 'legacy' ), true );
			}
		);
		$out         = $config;
		$out['rows'] = self::data_rows( $widgets );
		unset( $out['widgets'] );
		return $out;
	}

	/**
	 * Most rows a table fetches. Filter: wpd_ai_report_table_row_cap.
	 *
	 * @return int
	 */
	public static function row_cap() {
		return max( 1, (int) apply_filters( 'wpd_ai_report_table_row_cap', self::TABLE_ROW_CAP ) );
	}

	/**
	 * A table's row limit within the cap: 0 (no limit) and anything larger become the cap.
	 *
	 * @param mixed $max_records Saved limit.
	 * @return int
	 */
	private static function capped_limit( $max_records ) {
		$limit = max( 0, (int) $max_records );
		return ( 0 === $limit || $limit > self::row_cap() ) ? self::row_cap() : $limit;
	}

	/**
	 * One widget's values.
	 *
	 * @param array $widget     Clean widget.
	 * @param array $data       Warehouse data, by entity.
	 * @param array $comparison Comparison period data, by entity.
	 * @return array
	 */
	private static function widget_result( array $widget, array $data, array $comparison ) {
		$compare = ! empty( $widget['data']['compare'] ) && ! empty( $comparison );
		$result  = array( 'metrics' => array() );
		$inputs  = array();

		foreach ( self::sources( $widget ) as $source ) {
			$value    = self::at( $data, $source['path'] );
			$previous = $compare ? self::at( $comparison, $source['path'] ) : null;

			switch ( $source['role'] ) {
				case 'metric':
					$index = $source['index'];
					if ( ! isset( $result['metrics'][ $index ] ) ) {
						$result['metrics'][ $index ] = array();
					}
					$key = 'total' === $source['shape'] ? 'value' : ( 'over_time' === $source['shape'] ? 'series' : 'series_by' );
					$result['metrics'][ $index ][ $key ] = 'value' === $key ? self::number( $value ) : self::map( $value );
					if ( $compare ) {
						$result['metrics'][ $index ][ 'value' === $key ? 'previous' : 'previous_' . $key ] = 'value' === $key ? self::number( $previous ) : self::map( $previous );
					}
					break;
				case 'input':
					$result['metrics'][ $source['index'] ]['inputs'][ $source['metric'] ] = array_filter(
						array(
							'series'          => self::map( $value ),
							'previous_series' => $compare ? self::map( $previous ) : null,
						),
						'is_array'
					);
					break;
				case 'formula_input':
					$inputs[ $source['index'] ][ $source['name'] ] = array( $value, $previous );
					break;
				case 'sparkline':
					$result['metrics'][ $source['index'] ]['series'] = self::map( $value );
					break;
				case 'compare_to':
					$result['compare_to'] = array( 'value' => self::number( $value ) );
					break;
				case 'secondary':
					$result['secondary'] = array( 'value' => self::number( $value ) );
					if ( $compare ) {
						$result['secondary']['previous'] = self::number( $previous );
					}
					break;
				case 'groups':
					$result['groups'] = is_array( $value ) ? $value : array();
					if ( $compare ) {
						$result['previous_groups'] = is_array( $previous ) ? $previous : array();
					}
					break;
				case 'rows':
					$rows                 = is_array( $value ) ? $value : array();
					$result['total_rows'] = count( $rows );
					// The warehouse returns every product when other widgets read products: cut to the cap here too.
					$rows                 = array_slice( $rows, 0, self::capped_limit( isset( $widget['data']['max_records'] ) ? $widget['data']['max_records'] : 0 ), true );
					$result['rows']       = self::rows( $rows, isset( $widget['data']['columns'] ) ? $widget['data']['columns'] : array() );
					// Stopped at the cap, not at the saved limit: there may be more rows than shown.
					if ( $result['total_rows'] >= self::row_cap() ) {
						$saved = isset( $widget['data']['max_records'] ) ? (int) $widget['data']['max_records'] : 0;
						if ( 0 === $saved || $saved > self::row_cap() ) {
							$result['truncated'] = true;
						}
					}
					break;
			}
		}

		// Formulas, from their inputs: a total, or each date of a series. Pro only.
		$is_pro = defined( 'WPD_AI_PRO' ) && WPD_AI_PRO;
		foreach ( $widget['data']['metrics'] as $index => $ref ) {
			if ( self::FORMULA_METRIC !== $ref['metric'] || ! $is_pro ) {
				continue;
			}
			$values = isset( $inputs[ $index ] ) ? $inputs[ $index ] : array();
			if ( 'total' === $ref['shape'] ) {
				$result['metrics'][ $index ] = array( 'value' => self::formula_value( $ref, $values, 0 ) );
				if ( $compare ) {
					$result['metrics'][ $index ]['previous'] = self::formula_value( $ref, $values, 1 );
				}
			} else {
				$result['metrics'][ $index ] = array( 'series' => self::formula_series( $ref, $values, 0 ) );
				if ( $compare ) {
					$result['metrics'][ $index ]['previous_series'] = self::formula_series( $ref, $values, 1 );
				}
			}
		}

		// Fill gaps left by a metric with no path, so indexes match the widget's metrics.
		foreach ( array_keys( $widget['data']['metrics'] ) as $index ) {
			if ( ! isset( $result['metrics'][ $index ] ) ) {
				$result['metrics'][ $index ] = array( 'missing' => true );
			}
		}
		ksort( $result['metrics'] );
		$result['metrics'] = array_values( $result['metrics'] );

		return $result;
	}

	/**
	 * A formula's total.
	 *
	 * @param array $ref    Formula reference.
	 * @param array $values name => array( current, previous ).
	 * @param int   $which  0 current, 1 previous.
	 * @return float|null
	 */
	private static function formula_value( array $ref, array $values, $which ) {
		$named = array();
		foreach ( $ref['formula']['inputs'] as $name => $metric ) {
			$named[ $name ] = isset( $values[ $name ][ $which ] ) ? self::number( $values[ $name ][ $which ] ) : null;
		}
		$value = WPDAI_Formula::evaluate( $ref['formula']['expression'], $named );
		return null === $value ? null : round( $value, 4 );
	}

	/**
	 * A formula's series: the formula on each date the inputs share.
	 *
	 * @param array $ref    Formula reference.
	 * @param array $values name => array( current series, previous series ).
	 * @param int   $which  0 current, 1 previous.
	 * @return array|null
	 */
	private static function formula_series( array $ref, array $values, $which ) {
		$series = array();
		foreach ( $ref['formula']['inputs'] as $name => $metric ) {
			$series[ $name ] = isset( $values[ $name ][ $which ] ) && is_array( $values[ $name ][ $which ] ) ? $values[ $name ][ $which ] : array();
		}
		$dates = array();
		foreach ( $series as $points ) {
			$dates += array_flip( array_keys( $points ) );
		}
		if ( ! $dates ) {
			return null;
		}
		$out = array();
		foreach ( array_keys( $dates ) as $date ) {
			$named = array();
			foreach ( $series as $name => $points ) {
				$named[ $name ] = isset( $points[ $date ] ) ? self::number( $points[ $date ] ) : 0;
			}
			$value        = WPDAI_Formula::evaluate( $ref['formula']['expression'], $named );
			$out[ $date ] = null === $value ? null : round( $value, 4 );
		}
		return $out;
	}

	/**
	 * Value at a dotted path in entity data.
	 *
	 * @param array  $data Data by entity.
	 * @param string $path entity.section.key[.more].
	 * @return mixed|null
	 */
	private static function at( array $data, $path ) {
		$value = $data;
		foreach ( explode( '.', (string) $path ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return null;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * A number, or null.
	 *
	 * @param mixed $value Value.
	 * @return float|int|null
	 */
	private static function number( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		return is_numeric( $value ) ? $value + 0 : null;
	}

	/**
	 * A keyed series (date or group => value or array), or null.
	 *
	 * @param mixed $value Value.
	 * @return array|null
	 */
	private static function map( $value ) {
		return is_array( $value ) ? $value : null;
	}

	/**
	 * Table rows as a list, each keeping its key in _key. With columns, only those columns and the keys that
	 * label a row are kept.
	 *
	 * @param array $rows    Rows by key, or a list.
	 * @param array $columns Columns to keep; empty for all.
	 * @return array
	 */
	private static function rows( array $rows, array $columns ) {
		$keep = $columns ? array_flip( array_merge( $columns, self::LABEL_KEYS ) ) : null;
		$out  = array();
		foreach ( $rows as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( null !== $keep ) {
				$row = array_intersect_key( $row, $keep );
			}
			$row['_key'] = (string) $key;
			$out[]       = $row;
		}
		return $out;
	}
}

WPDAI_Report_Widget_Data::register();
