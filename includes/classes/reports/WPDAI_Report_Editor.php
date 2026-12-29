<?php
/**
 * Editing schema 2 reports (6.0): drafts, Publish and Discard, and new reports.
 *
 * A report is edited as a draft, stored beside the report in its own option. The report itself changes
 * only when the draft is published, so a store owner (or an AI assistant, through the MCP abilities) can
 * work on a report without anyone else seeing a half-made one. Publishing writes the report in schema 2;
 * a 5.x report gets its 5.x copy kept as a backup first (WPDAI_Report_Store::restore_v5 puts it back).
 *
 * What a browser or an assistant sends is never stored as it is: sanitize_report() keeps the keys a
 * report has, types them, and takes everything else (live share links, the template record) from the
 * stored report.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Editor {

	/** Option prefix of a report's draft; the rest is the slug. */
	const DRAFT_PREFIX = 'wpd_ai_report_draft_';

	/** Most widgets one report can have. */
	const MAX_WIDGETS = 120;

	/** Report keys the editor may change. Everything else comes from the stored report. */
	const EDITABLE_KEYS = array( 'name', 'description', 'report_category', 'icon', 'color', 'menu_order', 'appear_in_menu', 'realtime_data', 'filters', 'widgets' );

	/** Displays a widget can have. legacy widgets are kept only as stored. */
	const DISPLAYS = array( 'number', 'metric_list', 'line', 'bar', 'area', 'ranked_bars', 'doughnut', 'table', 'pnl', 'funnel', 'waterfall', 'heading', 'note', 'ai_summary', 'legacy' );

	/** Report categories (the five menu groups). */
	const CATEGORIES = array( 'sales', 'products', 'customers', 'marketing', 'website' );

	/**
	 * Hook the routes.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_ajax_wpd_ai_report_editor', array( __CLASS__, 'ajax' ) );
	}

	/**
	 * POST reports            create a report
	 * POST reports/{slug}     publish (the report sent, or the stored draft)
	 * POST reports/{slug}/draft   save the draft;  DELETE: discard it
	 *
	 * @return void
	 */
	public static function register_routes() {
		$permission = function () {
			return function_exists( 'wpdai_is_user_authorized_to_use_alpha_insights' ) && wpdai_is_user_authorized_to_use_alpha_insights();
		};
		register_rest_route(
			'alpha-insights/v1',
			'/reports',
			array(
				'methods'             => 'POST',
				'callback'            => function ( $request ) {
					return self::respond( self::create( (array) $request->get_json_params() ) );
				},
				'permission_callback' => $permission,
			)
		);
		register_rest_route(
			'alpha-insights/v1',
			'/reports/(?P<slug>[a-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => function ( $request ) {
					$body = (array) $request->get_json_params();
					return self::respond( self::publish( (string) $request->get_param( 'slug' ), isset( $body['report'] ) && is_array( $body['report'] ) ? $body['report'] : null ) );
				},
				'permission_callback' => $permission,
			)
		);
		register_rest_route(
			'alpha-insights/v1',
			'/reports/(?P<slug>[a-z0-9_-]+)/draft',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => function ( $request ) {
						$body = (array) $request->get_json_params();
						return self::respond( self::save_draft( (string) $request->get_param( 'slug' ), isset( $body['report'] ) && is_array( $body['report'] ) ? $body['report'] : array() ) );
					},
					'permission_callback' => $permission,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => function ( $request ) {
						return self::respond( self::discard_draft( (string) $request->get_param( 'slug' ) ) );
					},
					'permission_callback' => $permission,
				),
			)
		);
	}

	/**
	 * A result as a REST response.
	 *
	 * @param array|WP_Error $result Result.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function respond( $result ) {
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * AJAX fallback for sites where the REST API is blocked: op create, publish, draft or discard, and the
	 * report as JSON in "report".
	 *
	 * @return void
	 */
	public static function ajax() {
		if ( ! check_ajax_referer( WPD_AI_AJAX_NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), 403 );
		}
		if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to edit reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded, then sanitised by sanitize_report().
		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$slug   = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$report = isset( $_POST['report'] ) ? json_decode( wp_unslash( $_POST['report'] ), true ) : null;
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		switch ( $op ) {
			case 'create':
				$result = self::create( is_array( $report ) ? $report : array() );
				break;
			case 'publish':
				$result = self::publish( $slug, is_array( $report ) ? $report : null );
				break;
			case 'draft':
				$result = self::save_draft( $slug, is_array( $report ) ? $report : array() );
				break;
			case 'discard':
				$result = self::discard_draft( $slug );
				break;
			default:
				$result = new WP_Error( 'wpd_ai_bad_op', __( 'Unknown editor action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Drafts
	 * ------------------------------------------------------------------------------------------ */

	/**
	 * A report's draft, or null.
	 *
	 * @param string $slug Report slug.
	 * @return array|null { report, updated_at, user_id, user, source (user or ai), note }
	 */
	public static function get_draft( $slug ) {
		$draft = get_option( self::DRAFT_PREFIX . sanitize_key( (string) $slug ) );
		return is_array( $draft ) && isset( $draft['report'] ) && is_array( $draft['report'] ) ? $draft : null;
	}

	/**
	 * Save a report's draft. The report is not changed until the draft is published.
	 *
	 * @param string $slug   Report slug.
	 * @param array  $report The draft, in schema 2.
	 * @param array  $meta   source (user or ai) and note (what changed, for an AI draft).
	 * @return array|WP_Error { draft }
	 */
	public static function save_draft( $slug, array $report, array $meta = array() ) {
		$slug   = sanitize_key( (string) $slug );
		$stored = WPDAI_Report_Store::get_schema2( $slug );
		if ( ! $stored ) {
			return new WP_Error( 'wpd_ai_report_not_found', __( 'Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$clean = self::sanitize_report( $report, $stored );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$user  = wp_get_current_user();
		$draft = array(
			'report'     => $clean,
			'updated_at' => time(),
			'user_id'    => (int) $user->ID,
			'user'       => $user->ID ? $user->display_name : '',
			'source'     => isset( $meta['source'] ) && 'ai' === $meta['source'] ? 'ai' : 'user',
			'note'       => isset( $meta['note'] ) ? sanitize_textarea_field( (string) $meta['note'] ) : '',
		);
		update_option( self::DRAFT_PREFIX . $slug, $draft, false );
		return array( 'draft' => $draft );
	}

	/**
	 * Throw away a report's draft.
	 *
	 * @param string $slug Report slug.
	 * @return array { discarded: bool, deleted: bool } deleted when a new report that was never published goes too.
	 */
	public static function discard_draft( $slug ) {
		$slug    = sanitize_key( (string) $slug );
		$had     = false !== get_option( self::DRAFT_PREFIX . $slug );
		$deleted = false;
		delete_option( self::DRAFT_PREFIX . $slug );
		// A report made by create() and never published is only a draft: it goes with it.
		$stored = WPDAI_Report_Store::get_config( $slug, false );
		if ( is_array( $stored ) && ! empty( $stored['unpublished'] ) ) {
			delete_option( WPDAI_Report_Store::CONFIG_PREFIX . $slug );
			$deleted = true;
		}
		return array( 'discarded' => $had, 'deleted' => $deleted );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Publish and create
	 * ------------------------------------------------------------------------------------------ */

	/**
	 * Publish a report: the one sent, or the stored draft when none is sent. The draft goes.
	 *
	 * @param string     $slug   Report slug.
	 * @param array|null $report Report in schema 2, or null to publish the draft.
	 * @return array|WP_Error { report } as config responses give it.
	 */
	public static function publish( $slug, $report = null ) {
		$slug   = sanitize_key( (string) $slug );
		$stored = WPDAI_Report_Store::get_config( $slug, false );
		if ( ! is_array( $stored ) ) {
			return new WP_Error( 'wpd_ai_report_not_found', __( 'Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		if ( null === $report ) {
			$draft = self::get_draft( $slug );
			if ( ! $draft ) {
				return new WP_Error( 'wpd_ai_no_draft', __( 'This report has no draft to publish.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			}
			$report = $draft['report'];
		}
		$current = WPDAI_Report_Schema::is_current( $stored ) ? $stored : WPDAI_Report_Schema::migrate( $stored );
		$clean   = self::sanitize_report( $report, $current );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		unset( $clean['unpublished'] );
		if ( ! empty( $stored['unpublished'] ) ) {
			// A new report goes in the menu when it is first published.
			$clean['appear_in_menu'] = true;
		}
		// A timestamp, as 5.x stored it: Manage Reports and the menu read it as one.
		$clean['updated_at'] = current_time( 'timestamp' );

		// The 5.x copy is kept the first time a 5.x report is saved in schema 2.
		if ( ! WPDAI_Report_Schema::is_current( $stored ) && false === get_option( WPDAI_Report_Store::V5_BACKUP_PREFIX . $slug ) ) {
			add_option( WPDAI_Report_Store::V5_BACKUP_PREFIX . $slug, $stored, '', false );
		}
		update_option( WPDAI_Report_Store::CONFIG_PREFIX . $slug, $clean, false );
		delete_option( self::DRAFT_PREFIX . $slug );

		/**
		 * A report was published from the editor.
		 *
		 * @param string $slug   Report slug.
		 * @param array  $report The report as saved.
		 */
		do_action( 'wpd_ai_report_published', $slug, $clean );

		return array( 'report' => $clean );
	}

	/**
	 * Create a report. It is unpublished (not in the menu, and gone if its draft is discarded) until
	 * it is published, unless publish is asked for.
	 *
	 * @param array $args name, report_category, description, widgets, filters, publish (bool), source, note.
	 * @return array|WP_Error { slug, report, draft }
	 */
	public static function create( array $args ) {
		$name = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'wpd_ai_report_name', __( 'Give the report a name.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		}
		$slug = WPDAI_Report_Store::get_unique_report_slug( sanitize_title( $name ) );
		$now  = current_time( 'timestamp' );
		$base = array(
			'schema'          => WPDAI_Report_Schema::VERSION,
			'dashboard_id'    => $slug,
			'name'            => $name,
			'report_category' => isset( $args['report_category'] ) && in_array( $args['report_category'], self::CATEGORIES, true ) ? $args['report_category'] : 'sales',
			'appear_in_menu'  => false,
			'unpublished'     => true,
			'created_at'      => $now,
			'updated_at'      => $now,
			'filters'         => array( 'date_preset' => 'last_30_days', 'comparison_date_selection' => 'previous_period', 'data_filters' => array() ),
			'widgets'         => array(),
		);
		if ( ! add_option( WPDAI_Report_Store::CONFIG_PREFIX . $slug, $base, '', false ) ) {
			return new WP_Error( 'wpd_ai_report_create', __( 'The report could not be created.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		}
		$report = array_merge( $base, array_intersect_key( $args, array_flip( array( 'description', 'widgets', 'filters' ) ) ) );
		if ( ! empty( $args['publish'] ) ) {
			$published = self::publish( $slug, $report );
			return is_wp_error( $published ) ? $published : array( 'slug' => $slug, 'report' => $published['report'], 'draft' => null );
		}
		$draft = self::save_draft( $slug, $report, $args );
		if ( is_wp_error( $draft ) ) {
			delete_option( WPDAI_Report_Store::CONFIG_PREFIX . $slug );
			return $draft;
		}
		return array( 'slug' => $slug, 'report' => $base, 'draft' => $draft['draft'] );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Sanitising
	 * ------------------------------------------------------------------------------------------ */

	/**
	 * A report as the editor may save it: the editable keys from what was sent, typed, and every other key
	 * from the stored report.
	 *
	 * @param array $incoming Report sent.
	 * @param array $stored   Stored report, in schema 2.
	 * @return array|WP_Error
	 */
	public static function sanitize_report( array $incoming, array $stored ) {
		$out           = $stored;
		$out['schema'] = WPDAI_Report_Schema::VERSION;

		if ( array_key_exists( 'name', $incoming ) ) {
			$name = sanitize_text_field( (string) $incoming['name'] );
			if ( '' === $name ) {
				return new WP_Error( 'wpd_ai_report_name', __( 'Give the report a name.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			}
			$out['name'] = $name;
		}
		if ( array_key_exists( 'description', $incoming ) ) {
			$out['description'] = sanitize_textarea_field( (string) $incoming['description'] );
		}
		if ( isset( $incoming['report_category'] ) && in_array( $incoming['report_category'], self::CATEGORIES, true ) ) {
			$out['report_category'] = $incoming['report_category'];
		}
		if ( isset( $incoming['icon'] ) ) {
			$out['icon'] = sanitize_key( (string) $incoming['icon'] );
		}
		if ( isset( $incoming['color'] ) ) {
			$color        = sanitize_hex_color( (string) $incoming['color'] );
			$out['color'] = $color ? $color : ( isset( $stored['color'] ) ? $stored['color'] : '' );
		}
		if ( isset( $incoming['menu_order'] ) && is_numeric( $incoming['menu_order'] ) ) {
			$out['menu_order'] = (int) $incoming['menu_order'];
		}
		foreach ( array( 'appear_in_menu', 'realtime_data' ) as $key ) {
			if ( array_key_exists( $key, $incoming ) ) {
				$out[ $key ] = (bool) $incoming[ $key ];
			}
		}
		if ( isset( $incoming['filters'] ) && is_array( $incoming['filters'] ) ) {
			$out['filters'] = self::sanitize_filters( $incoming['filters'] );
		}
		if ( isset( $incoming['widgets'] ) && is_array( $incoming['widgets'] ) ) {
			if ( count( $incoming['widgets'] ) > self::MAX_WIDGETS ) {
				/* translators: %d: most widgets a report can have */
				return new WP_Error( 'wpd_ai_report_widgets', sprintf( __( 'A report can have at most %d widgets.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::MAX_WIDGETS ) );
			}
			$legacy = array();
			foreach ( isset( $stored['widgets'] ) && is_array( $stored['widgets'] ) ? $stored['widgets'] : array() as $widget ) {
				if ( isset( $widget['id'], $widget['legacy'] ) ) {
					$legacy[ (string) $widget['id'] ] = $widget['legacy'];
				}
			}
			$widgets = array();
			$ids     = array();
			foreach ( $incoming['widgets'] as $widget ) {
				$clean = self::sanitize_widget( $widget, $legacy );
				if ( $clean && ! isset( $ids[ $clean['id'] ] ) ) {
					$ids[ $clean['id'] ] = true;
					$widgets[]           = $clean;
				}
			}
			$out['widgets'] = $widgets;
		}
		$out['filters'] = isset( $out['filters'] ) && is_array( $out['filters'] ) ? $out['filters'] : array( 'date_preset' => 'last_30_days', 'data_filters' => array() );
		$out['widgets'] = isset( $out['widgets'] ) && is_array( $out['widgets'] ) ? $out['widgets'] : array();
		return $out;
	}

	/**
	 * Report filters, typed.
	 *
	 * @param array $filters Filters.
	 * @return array
	 */
	private static function sanitize_filters( array $filters ) {
		$out = array(
			'date_preset'  => isset( $filters['date_preset'] ) ? sanitize_key( (string) $filters['date_preset'] ) : 'last_30_days',
			'data_filters' => array(),
		);
		foreach ( array( 'date_from', 'date_to', 'comparison_date_from', 'comparison_date_to' ) as $key ) {
			if ( isset( $filters[ $key ] ) && is_string( $filters[ $key ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters[ $key ] ) ) {
				$out[ $key ] = $filters[ $key ];
			}
		}
		if ( isset( $filters['comparison_date_selection'] ) && is_string( $filters['comparison_date_selection'] ) ) {
			$out['comparison_date_selection'] = sanitize_key( $filters['comparison_date_selection'] );
		}
		if ( isset( $filters['data_filters'] ) && is_array( $filters['data_filters'] ) ) {
			foreach ( $filters['data_filters'] as $entity => $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				foreach ( $group as $key => $value ) {
					$out['data_filters'][ sanitize_key( (string) $entity ) ][ sanitize_key( (string) $key ) ] = self::scalars( $value, 2 );
				}
			}
		}
		return $out;
	}

	/**
	 * One widget, typed, or null when it cannot be one.
	 *
	 * @param mixed $widget Widget.
	 * @param array $legacy Stored legacy configs by widget ID: a legacy widget keeps its stored config.
	 * @return array|null
	 */
	public static function sanitize_widget( $widget, array $legacy = array() ) {
		if ( ! is_array( $widget ) || empty( $widget['id'] ) || ! is_scalar( $widget['id'] ) ) {
			return null;
		}
		$id      = substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $widget['id'] ), 0, 64 );
		$display = isset( $widget['display'] ) ? sanitize_key( (string) $widget['display'] ) : '';
		if ( '' === $id || ! in_array( $display, self::DISPLAYS, true ) ) {
			return null;
		}
		if ( 'legacy' === $display && ! isset( $legacy[ $id ] ) ) {
			return null;
		}
		$data = isset( $widget['data'] ) && is_array( $widget['data'] ) ? $widget['data'] : array();
		$out  = array(
			'id'      => $id,
			'display' => $display,
			'data'    => array( 'metrics' => array() ),
			'options' => array(),
			'layout'  => array(),
		);
		if ( isset( $widget['title'] ) && is_scalar( $widget['title'] ) && '' !== (string) $widget['title'] ) {
			$out['title'] = sanitize_text_field( (string) $widget['title'] );
		}
		foreach ( isset( $data['metrics'] ) && is_array( $data['metrics'] ) ? array_slice( $data['metrics'], 0, 20 ) : array() as $ref ) {
			$ref = self::sanitize_ref( $ref );
			if ( $ref ) {
				$out['data']['metrics'][] = $ref;
			}
		}
		foreach ( array( 'compare_to', 'secondary' ) as $key ) {
			$ref = isset( $data[ $key ] ) ? self::sanitize_ref( $data[ $key ] ) : null;
			if ( $ref ) {
				$out['data'][ $key ] = $ref;
			}
		}
		foreach ( array( 'split_by', 'list', 'source_path' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
				$out['data'][ $key ] = preg_replace( '/[^A-Za-z0-9_.-]/', '', $data[ $key ] );
			}
		}
		if ( ! empty( $data['columns'] ) && is_array( $data['columns'] ) ) {
			$out['data']['columns'] = array_values( array_map( 'sanitize_key', array_filter( array_slice( $data['columns'], 0, 40 ), 'is_scalar' ) ) );
		}
		if ( isset( $data['compare'] ) ) {
			$out['data']['compare'] = (bool) $data['compare'];
		}
		foreach ( array( 'limit', 'max_records' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ) {
				$out['data'][ $key ] = max( 0, (int) $data[ $key ] );
			}
		}
		if ( isset( $data['sort']['by'] ) && is_scalar( $data['sort']['by'] ) ) {
			$out['data']['sort'] = array(
				'by'        => sanitize_key( (string) $data['sort']['by'] ),
				'direction' => isset( $data['sort']['direction'] ) && 'asc' === $data['sort']['direction'] ? 'asc' : 'desc',
			);
		}
		if ( ! empty( $data['row_filters'] ) && is_array( $data['row_filters'] ) ) {
			foreach ( array_slice( $data['row_filters'], 0, 10 ) as $filter ) {
				if ( is_array( $filter ) && ! empty( $filter['column'] ) && is_scalar( $filter['column'] ) ) {
					$row = array(
						'column'   => sanitize_key( (string) $filter['column'] ),
						'operator' => isset( $filter['operator'] ) ? sanitize_key( (string) $filter['operator'] ) : 'equals',
						'value'    => isset( $filter['value'] ) && is_scalar( $filter['value'] ) ? sanitize_text_field( (string) $filter['value'] ) : '',
					);
					if ( isset( $filter['value2'] ) && is_scalar( $filter['value2'] ) ) {
						$row['value2'] = sanitize_text_field( (string) $filter['value2'] );
					}
					$out['data']['row_filters'][] = $row;
				}
			}
		}
		if ( isset( $widget['options'] ) && is_array( $widget['options'] ) ) {
			$out['options'] = self::sanitize_options( $widget['options'] );
		}
		if ( isset( $widget['target']['value'] ) && is_numeric( $widget['target']['value'] ) ) {
			$out['target'] = array(
				'value' => (float) $widget['target']['value'],
				'per'   => isset( $widget['target']['per'] ) && 'month' === $widget['target']['per'] ? 'month' : 'range',
			);
		}
		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $breakpoint ) {
			if ( isset( $widget['layout'][ $breakpoint ] ) && is_array( $widget['layout'][ $breakpoint ] ) ) {
				$p = $widget['layout'][ $breakpoint ];
				$w = isset( $p['w'] ) ? max( 1, min( WPDAI_Report_Schema::COLUMNS, (int) $p['w'] ) ) : 6;
				$out['layout'][ $breakpoint ] = array(
					'x' => isset( $p['x'] ) ? max( 0, min( WPDAI_Report_Schema::COLUMNS - $w, (int) $p['x'] ) ) : 0,
					'y' => isset( $p['y'] ) ? max( 0, min( 10000, (int) $p['y'] ) ) : 0,
					'w' => $w,
					'h' => isset( $p['h'] ) ? max( 1, min( 40, (int) $p['h'] ) ) : 5,
				);
			}
		}
		if ( empty( $out['layout']['desktop'] ) ) {
			$out['layout']['desktop'] = array( 'x' => 0, 'y' => 10000, 'w' => 6, 'h' => 5 );
		}
		if ( 'legacy' === $display ) {
			$out['legacy'] = $legacy[ $id ];
		}
		return $out;
	}

	/**
	 * A metric reference, typed.
	 *
	 * @param mixed $ref Reference.
	 * @return array|null
	 */
	private static function sanitize_ref( $ref ) {
		if ( ! is_array( $ref ) || empty( $ref['metric'] ) || ! is_string( $ref['metric'] ) ) {
			return null;
		}
		$out = array(
			'metric' => preg_replace( '/[^A-Za-z0-9_.-]/', '', $ref['metric'] ),
			'shape'  => isset( $ref['shape'] ) && in_array( $ref['shape'], array( 'total', 'over_time', 'over_time_by' ), true ) ? $ref['shape'] : 'total',
		);
		if ( ! empty( $ref['dimension'] ) && is_string( $ref['dimension'] ) ) {
			$out['dimension'] = sanitize_key( $ref['dimension'] );
		}
		if ( ! empty( $ref['label'] ) && is_scalar( $ref['label'] ) ) {
			$out['label'] = sanitize_text_field( (string) $ref['label'] );
		}
		if ( 'custom' === $out['metric'] ) {
			if ( empty( $ref['path'] ) || ! is_string( $ref['path'] ) ) {
				return null;
			}
			$out['path'] = preg_replace( '/[^A-Za-z0-9_.-]/', '', $ref['path'] );
		}
		if ( ! empty( $ref['formula'] ) && is_array( $ref['formula'] ) ) {
			$out['formula'] = self::sanitize_formula( $ref['formula'] );
		}
		return $out;
	}

	/**
	 * A formula metric (Pro): an expression over named metrics.
	 *
	 * @param array $formula expression, inputs { name: metric id }, format.
	 * @return array
	 */
	private static function sanitize_formula( array $formula ) {
		$inputs = array();
		foreach ( isset( $formula['inputs'] ) && is_array( $formula['inputs'] ) ? array_slice( $formula['inputs'], 0, 8, true ) : array() as $name => $metric ) {
			if ( is_string( $metric ) && preg_match( '/^[a-z]$/', (string) $name ) ) {
				$inputs[ $name ] = preg_replace( '/[^A-Za-z0-9_.-]/', '', $metric );
			}
		}
		return array(
			// Letters, numbers, operators and brackets only: evaluated by the browser's own parser, never eval.
			'expression' => isset( $formula['expression'] ) && is_string( $formula['expression'] ) ? substr( preg_replace( '/[^a-z0-9+\-*\/(). ]/', '', $formula['expression'] ), 0, 200 ) : '',
			'inputs'     => $inputs,
			'format'     => isset( $formula['format'] ) && in_array( $formula['format'], array( 'currency', 'percentage', 'decimal', 'integer' ), true ) ? $formula['format'] : 'decimal',
		);
	}

	/**
	 * Display options: scalars and small lists of them, text sanitised. Note links name reports by slug.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	private static function sanitize_options( array $options ) {
		$out = array();
		foreach ( array_slice( $options, 0, 40, true ) as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			if ( 'links' === $key && is_array( $value ) ) {
				$out['links'] = array();
				foreach ( array_slice( $value, 0, 10 ) as $link ) {
					if ( is_array( $link ) && ! empty( $link['report'] ) && is_scalar( $link['report'] ) ) {
						$out['links'][] = array(
							'label'  => isset( $link['label'] ) && is_scalar( $link['label'] ) ? sanitize_text_field( (string) $link['label'] ) : '',
							'report' => sanitize_key( (string) $link['report'] ),
						);
					}
				}
				continue;
			}
			if ( in_array( $key, array( 'text', 'prompt' ), true ) && is_scalar( $value ) ) {
				$out[ $key ] = sanitize_textarea_field( (string) $value );
				continue;
			}
			$out[ $key ] = self::scalars( $value, 1 );
		}
		return $out;
	}

	/**
	 * A scalar, or a list of scalars nested at most $depth deep, as text, number or bool.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Levels of arrays allowed.
	 * @return mixed
	 */
	private static function scalars( $value, $depth ) {
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}
		if ( is_array( $value ) && $depth > 0 ) {
			$out = array();
			foreach ( array_slice( $value, 0, 200, true ) as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_key( (string) $k ) ] = self::scalars( $v, $depth - 1 );
			}
			return $out;
		}
		return null;
	}
}

WPDAI_Report_Editor::register();
