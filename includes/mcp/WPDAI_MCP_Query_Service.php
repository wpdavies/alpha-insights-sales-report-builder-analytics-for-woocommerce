<?php
/**
 * Runs read-only queries against the data warehouse for AI agents.
 *
 * Every figure comes from WPDAI_Data_Warehouse and the registered data sources, the same code the
 * reports use. This class only validates input, builds the warehouse filter, and trims the result
 * to what was asked for, so responses stay small enough for an agent to read.
 *
 * @package Alpha Insights
 * @since 5.18.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_MCP_Query_Service {

	/**
	 * Date presets the warehouse understands (wpdai_get_dates_from_preset()).
	 */
	const DATE_PRESETS = array( 'today', 'yesterday', 'this_week', 'this_month', 'last_month', 'month_to_date', 'this_year', 'last_year', 'last_7_days', 'last_30_days', 'last_90_days', 'last_12_months', 'ytd', 'all_time' );

	/**
	 * Date groupings for data_by_date.
	 */
	const DATE_GROUPINGS = array( 'day', 'month', 'quarter', 'year' );

	/**
	 * Comparison presets (WPDAI_Report_Builder::calculate_dates_from_presets()).
	 */
	const COMPARISON_PRESETS = array( 'previous_period', 'previous_year' );

	/**
	 * Most entities one query can request.
	 */
	const MAX_ENTITIES = 6;

	/** Rows per table widget in get-report. */
	const REPORT_TABLE_ROWS = self::DEFAULT_ROW_LIMIT;

	/**
	 * Data table paging.
	 */
	const DEFAULT_ROW_LIMIT = 25;
	const MAX_ROW_LIMIT     = 500;

	/**
	 * Ranges longer than this group date series by month unless a grouping is given.
	 */
	const AUTO_MONTH_GROUPING_DAYS = 120;

	/**
	 * Query one or more entities.
	 *
	 * @param array $input See WPDAI_MCP_Abilities::get_query_input_schema().
	 * @return array|WP_Error
	 */
	public static function query( array $input ) {

		$start = microtime( true );

		// Entities
		$entities = isset( $input['entities'] ) && is_array( $input['entities'] ) ? array_values( array_unique( array_map( 'strval', $input['entities'] ) ) ) : array();
		if ( isset( $input['entity'] ) && is_string( $input['entity'] ) ) {
			$entities[] = $input['entity'];
			$entities   = array_values( array_unique( $entities ) );
		}
		if ( empty( $entities ) ) {
			return self::error( 'wpd_ai_mcp_no_entity', __( 'Give at least one entity. Call alpha-insights/list-entities to see what is available.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		}
		if ( count( $entities ) > self::MAX_ENTITIES ) {
			/* translators: %d: maximum number of entities */
			return self::error( 'wpd_ai_mcp_too_many_entities', sprintf( __( 'Request at most %d entities in one query.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::MAX_ENTITIES ) );
		}
		$unknown = array_diff( $entities, WPDAI_MCP_Schema::get_registered_entities() );
		if ( ! empty( $unknown ) ) {
			return self::unknown_entity_error( $unknown );
		}

		// Dates
		$filters = self::build_date_filters( $input );
		if ( is_wp_error( $filters ) ) {
			return $filters;
		}

		// Sections and paging
		$sections = isset( $input['sections'] ) && is_array( $input['sections'] ) ? array_values( array_intersect( WPDAI_MCP_Schema::SECTIONS, $input['sections'] ) ) : array( 'totals' );
		if ( empty( $sections ) ) {
			$sections = array( 'totals' );
		}
		$fields = isset( $input['fields'] ) && is_array( $input['fields'] ) ? array_values( array_filter( array_map( 'strval', $input['fields'] ) ) ) : array();
		$table  = self::get_table_options( isset( $input['data_table'] ) && is_array( $input['data_table'] ) ? $input['data_table'] : array() );

		// Long ranges: group date series by month, unless the caller chose a grouping.
		if ( in_array( 'data_by_date', $sections, true ) && empty( $input['date_format_display'] ) && self::days_in_range( $filters ) > self::AUTO_MONTH_GROUPING_DAYS ) {
			$filters['date_format_display'] = 'month';
		}

		// Entity filters
		if ( isset( $input['data_filters'] ) && is_array( $input['data_filters'] ) ) {
			// Callers key filters by entity name; some entities read them under another key.
			$filters['data_filters'] = array();
			foreach ( $input['data_filters'] as $filter_entity => $entity_filters ) {
				if ( is_array( $entity_filters ) ) {
					$filters['data_filters'][ WPDAI_MCP_Schema::get_filter_key( (string) $filter_entity ) ] = $entity_filters;
				}
			}
		}

		// Data tables: build only as many rows as this page needs; none when not asked for.
		// Sorting needs every row, so order_by builds the full table.
		$wants_table = in_array( 'data_table', $sections, true );
		foreach ( WPDAI_MCP_Schema::get_registered_entities() as $registered ) {
			if ( ! $wants_table || ! in_array( $registered, $entities, true ) ) {
				$filters['data_table_limit'][ $registered ] = false;
			} else {
				$filters['data_table_limit'][ $registered ] = '' !== $table['order_by'] ? 0 : $table['offset'] + $table['limit'];
			}
		}

		// P&L and expenses only need order totals from the sales source.
		if ( ! array_diff( $entities, WPDAI_Report_Builder::SALES_TOTALS_ONLY_ENTITIES ) ) {
			$filters['sales_data_scope'] = 'totals';
		}

		$memory_setting = WPDAI_Report_Builder::raise_memory_limit_for_report();

		try {

			$primary = self::run_warehouse( $filters, $entities );

			$response = array(
				'meta' => array(
					'currency'            => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
					'timezone'            => wp_timezone_string(),
					'date_from'           => $primary['date_from'],
					'date_to'             => $primary['date_to'],
					'date_format_display' => isset( $filters['date_format_display'] ) ? $filters['date_format_display'] : 'day',
					'sections'            => $sections,
					'incomplete'          => $primary['incomplete'],
					'errors'              => $primary['errors'],
				),
				'data' => array(),
			);

			foreach ( $entities as $entity ) {
				$response['data'][ $entity ] = self::shape_entity( $entity, isset( $primary['data'][ $entity ] ) ? $primary['data'][ $entity ] : array(), $sections, $fields, $table );
			}

			// Comparison period, when asked for and there is memory headroom.
			$comparison = self::get_comparison_dates( $input, $filters );
			if ( is_wp_error( $comparison ) ) {
				return $comparison;
			}
			if ( $comparison ) {
				if ( $primary['incomplete'] || wpdai_is_memory_usage_greater_than() ) {
					$response['meta']['errors'][] = __( 'Comparison data was skipped because PHP memory is close to its limit. Results cover the selected date range only.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
				} else {
					$comparison_filters                     = $filters;
					$comparison_filters['date_from']        = $comparison['from'];
					$comparison_filters['date_to']          = $comparison['to'];
					unset( $comparison_filters['date_preset'] );
					foreach ( array_keys( $comparison_filters['data_table_limit'] ) as $registered ) {
						$comparison_filters['data_table_limit'][ $registered ] = false;
					}

					$secondary = self::run_warehouse( $comparison_filters, $entities );
					$comparison_sections = array_values( array_diff( $sections, array( 'data_table' ) ) );

					$response['meta']['comparison_date_from'] = $secondary['date_from'];
					$response['meta']['comparison_date_to']   = $secondary['date_to'];
					$response['meta']['incomplete']           = $response['meta']['incomplete'] || $secondary['incomplete'];
					$response['meta']['errors']               = array_merge( $response['meta']['errors'], $secondary['errors'] );
					$response['comparison']                   = array();
					foreach ( $entities as $entity ) {
						$response['comparison'][ $entity ] = self::shape_entity( $entity, isset( $secondary['data'][ $entity ] ) ? $secondary['data'][ $entity ] : array(), $comparison_sections, $fields, $table );
					}
				}
			}

			$response['meta']['errors']         = array_values( array_unique( array_map( 'strval', $response['meta']['errors'] ) ) );
			$response['meta']['execution_time'] = round( microtime( true ) - $start, 2 );

			return $response;

		} finally {
			WPDAI_Report_Builder::restore_memory_limit( $memory_setting );
		}

	}

	/**
	 * The Profit & Loss statement for a period, as on the P&L report.
	 *
	 * @param array $input Dates and an optional comparison.
	 * @return array|WP_Error
	 */
	public static function profit_loss( array $input ) {

		if ( ! WPDAI_MCP_Schema::is_registered( 'store_profit' ) ) {
			return self::unknown_entity_error( array( 'store_profit' ) );
		}

		$result = self::query(
			array_merge(
				array_intersect_key( $input, array_flip( array( 'date_preset', 'date_from', 'date_to', 'comparison', 'comparison_date_from', 'comparison_date_to' ) ) ),
				array(
					'entities' => array( 'store_profit' ),
					'sections' => array( 'totals', 'categorized_data' ),
				)
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$statement = function( $entity_data ) {
			$pl = isset( $entity_data['categorized_data']['profit_loss_statement_data'] ) ? $entity_data['categorized_data']['profit_loss_statement_data'] : array();
			return array(
				'statement' => $pl,
				'totals'    => isset( $entity_data['totals'] ) ? $entity_data['totals'] : array(),
			);
		};

		$response = array(
			'meta'    => $result['meta'],
			'current' => $statement( $result['data']['store_profit'] ),
			'notes'   => array(
				__( 'total_cost_of_sales = cost_of_goods_sold + shipping_expenses + payment_gateway_costs + every custom_order_cost_data line. refund_cost_adjustments is already included in those lines.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				__( 'gross_profit = net_revenue - total_cost_of_sales. net_profit_before_income_tax = gross_profit - total_operating_expenses.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				__( 'Orders count on the date they were placed; refunds adjust revenue and costs on the date of the refund. Operating expenses count on the date they were paid.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			),
		);

		if ( isset( $result['comparison']['store_profit'] ) ) {
			$response['comparison'] = $statement( $result['comparison']['store_profit'] );
		}

		return $response;

	}

	/**
	 * Valid values for one entity filter.
	 *
	 * @param array $input entity, filter, optional search and param_key.
	 * @return array|WP_Error
	 */
	public static function get_filter_options( array $input ) {

		$entity = isset( $input['entity'] ) ? (string) $input['entity'] : '';
		$filter = isset( $input['filter'] ) ? (string) $input['filter'] : '';
		$search = isset( $input['search'] ) ? sanitize_text_field( (string) $input['search'] ) : '';

		if ( ! WPDAI_MCP_Schema::is_registered( $entity ) ) {
			return self::unknown_entity_error( array( $entity ) );
		}

		$definition = WPDAI_MCP_Schema::get_filter( $entity, $filter );
		if ( null === $definition ) {
			$available = array_keys( WPDAI_MCP_Schema::describe_entity( $entity )['filters'] );
			/* translators: 1: filter key, 2: entity, 3: available filters */
			return self::error( 'wpd_ai_mcp_unknown_filter', sprintf( __( 'Unknown filter "%1$s" for %2$s. Available filters: %3$s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $filter, $entity, implode( ', ', $available ) ) );
		}

		$response = array(
			'entity'      => $entity,
			'filter'      => $filter,
			'filters_key' => WPDAI_MCP_Schema::get_filter_key( $entity ),
			'definition'  => $definition,
			'options'     => array(),
			'usage'       => sprintf(
				/* translators: 1: data_filters key, 2: filter key */
				__( 'Pass as data_filters: { "%1$s": { "%2$s": <value> } } in alpha-insights/query. Multi-select filters take an array of option values.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				WPDAI_MCP_Schema::get_filter_key( $entity ),
				$filter
			),
		);

		$source = isset( $definition['data_source'] ) ? $definition['data_source'] : '';

		if ( 'static' === $source && isset( $definition['options'] ) ) {
			$response['options'] = $definition['options'];
		} elseif ( 'localized' === $source && ! empty( $definition['localized_key'] ) ) {
			$response['options'] = self::get_localized_filter_options( $definition['localized_key'] );
		} elseif ( 'ajax_query_parameters' === $source ) {
			$report_filters        = new WPDAI_Report_Filters();
			$param_key             = isset( $input['param_key'] ) ? sanitize_text_field( (string) $input['param_key'] ) : '';
			$suggestions           = $report_filters->search_query_parameter_suggestions( isset( $definition['ajax_source'] ) ? $definition['ajax_source'] : $entity, $search, $param_key );
			$response['options']   = $suggestions;
			$response['usage']     = sprintf(
				/* translators: 1: data_filters key, 2: filter key */
				__( 'Pass as data_filters: { "%1$s": { "%2$s": [ { "key": "utm_source", "value": "facebook" } ] } }. Multiple pairs match any (OR). Give param_key to list the values seen for one key.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				WPDAI_MCP_Schema::get_filter_key( $entity ),
				$filter
			);
			return $response;
		}

		if ( in_array( $filter, array( 'products' ), true ) && empty( $response['options'] ) ) {
			$response['usage'] .= ' ' . __( 'Products accept product IDs or product names (matched by search).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		// Search and cap long lists.
		if ( '' !== $search ) {
			$response['options'] = array_values( array_filter( $response['options'], function( $option ) use ( $search ) {
				return false !== stripos( (string) $option['label'], $search ) || false !== stripos( (string) $option['value'], $search );
			} ) );
		}
		$response['total_options'] = count( $response['options'] );
		$response['options']       = array_slice( $response['options'], 0, 500 );

		return $response;

	}

	/**
	 * Saved Report Builder reports.
	 *
	 * @return array
	 */
	public static function list_reports() {

		$builder  = new WPDAI_Report_Builder();
		$response = $builder->get_available_reports();
		$reports  = array();

		if ( ! empty( $response['data']['reports'] ) && is_array( $response['data']['reports'] ) ) {
			foreach ( $response['data']['reports'] as $report ) {
				$config    = isset( $report['config'] ) && is_array( $report['config'] ) ? $report['config'] : array();
				$reports[] = array(
					'report_id'      => $report['dashboard_id'],
					'name'           => $report['name'],
					'category'       => $report['report_category'],
					'last_updated'   => $report['last_updated'],
					'default_filters' => isset( $config['filters'] ) && is_array( $config['filters'] ) ? array_intersect_key( $config['filters'], array_flip( array( 'date_preset', 'date_from', 'date_to', 'comparison_date_selection' ) ) ) : array(),
					'widgets'        => count( self::get_report_widgets( $config ) ),
				);
			}
		}

		return array( 'reports' => $reports );

	}

	/**
	 * Run a saved report, optionally for different dates.
	 *
	 * @param array $input report_id, optional date_preset / date_from / date_to / comparison.
	 * @return array|WP_Error
	 */
	public static function get_report( array $input ) {

		$report_id = isset( $input['report_id'] ) ? sanitize_key( (string) $input['report_id'] ) : '';
		// Schema 2, whether the report is stored as 5.x or 6.0.
		$config = '' !== $report_id ? WPDAI_Report_Store::get_schema2( $report_id ) : false;

		if ( ! is_array( $config ) ) {
			return self::error( 'wpd_ai_mcp_unknown_report', __( 'Report not found. Call alpha-insights/list-reports for report IDs.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 404 );
		}

		// Date and comparison overrides. Dates without a preset replace the report's saved preset.
		$overrides = array();
		if ( ! empty( $input['date_preset'] ) || ! empty( $input['date_from'] ) ) {
			$dates = self::build_date_filters( $input );
			if ( is_wp_error( $dates ) ) {
				return $dates;
			}
			$overrides = array_intersect_key( $dates, array_flip( array( 'date_preset', 'date_from', 'date_to' ) ) );
		}
		if ( isset( $input['comparison'] ) ) {
			$overrides['comparison_date_selection'] = in_array( $input['comparison'], self::COMPARISON_PRESETS, true ) ? $input['comparison'] : null;
			$overrides['comparison_date_from']      = null;
			$overrides['comparison_date_to']        = null;
		}
		// Data filters chosen on the report page (Ask AI and the AI summary send them; the ability schema does not).
		if ( isset( $input['data_filters'] ) && is_array( $input['data_filters'] ) ) {
			$overrides['data_filters'] = $input['data_filters'];
		}

		// Tables of up to 1,000 rows are too much for an AI client: DEFAULT_ROW_LIMIT rows a table here.
		$cap    = function () {
			return self::REPORT_TABLE_ROWS;
		};
		add_filter( 'wpd_ai_report_table_row_cap', $cap );
		$result = WPDAI_Report_Widget_Data::resolve( $config, array( 'filters' => $overrides ) );
		remove_filter( 'wpd_ai_report_table_row_cap', $cap );
		if ( is_wp_error( $result ) ) {
			return self::error( 'wpd_ai_mcp_report_failed', $result->get_error_message(), 500 );
		}

		$period     = isset( $result['period'] ) && is_array( $result['period'] ) ? $result['period'] : array();
		$comparison = isset( $result['comparison_period'] ) && is_array( $result['comparison_period'] ) ? $result['comparison_period'] : array();
		$widgets    = array();
		foreach ( self::get_report_widgets( $config ) as $widget ) {
			if ( isset( $result['widgets'][ $widget['id'] ] ) ) {
				$widget['result'] = $result['widgets'][ $widget['id'] ];
			}
			$widgets[] = $widget;
		}

		return array(
			'meta'    => array(
				'report_id'            => $report_id,
				'name'                 => isset( $config['name'] ) ? $config['name'] : $report_id,
				'currency'             => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
				'timezone'             => wp_timezone_string(),
				'date_from'            => isset( $period['from'] ) ? $period['from'] : null,
				'date_to'              => isset( $period['to'] ) ? $period['to'] : null,
				'comparison_date_from' => isset( $comparison['from'] ) ? $comparison['from'] : null,
				'comparison_date_to'   => isset( $comparison['to'] ) ? $comparison['to'] : null,
				'incomplete'           => ! empty( $result['incomplete'] ),
				'errors'               => isset( $result['errors'] ) ? array_values( (array) $result['errors'] ) : array(),
				'note'                 => __( 'Each widget has its result: metric values with their comparison, or rows for splits and lists. Tables return at most 25 rows (truncated is true when cut); use alpha-insights/query with limit and offset for more.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			),
			'widgets' => $widgets,
		);

	}

	/**
	 * Run one warehouse fetch.
	 *
	 * @param array    $filters  Warehouse filter.
	 * @param string[] $entities Entities to fetch.
	 * @return array{data: array, date_from: string, date_to: string, incomplete: bool, errors: array}
	 */
	private static function run_warehouse( array $filters, array $entities ) {

		$warehouse = wpdai_data_warehouse( $filters );
		$data      = $warehouse->fetch_data( $entities );

		$result = array(
			'data'       => $data,
			'date_from'  => $warehouse->get_date_from(),
			'date_to'    => $warehouse->get_date_to(),
			'incomplete' => $warehouse->is_incomplete(),
			'errors'     => array_values( array_filter( array_map( 'strval', (array) $warehouse->get_errors() ) ) ),
		);

		unset( $warehouse );

		return $result;

	}

	/**
	 * Trim one entity's data to the sections, fields and rows asked for.
	 *
	 * @param string $entity   Entity name.
	 * @param array  $data     Entity data from the warehouse.
	 * @param array  $sections Sections to return.
	 * @param array  $fields   Keys to keep in totals, data_by_date and categorized_data (all when empty).
	 * @param array  $table    Data table options.
	 * @return array
	 */
	private static function shape_entity( $entity, array $data, array $sections, array $fields, array $table ) {

		$shaped = array();

		foreach ( array( 'totals', 'data_by_date', 'categorized_data' ) as $section ) {
			if ( ! in_array( $section, $sections, true ) ) continue;
			$values = isset( $data[ $section ] ) && is_array( $data[ $section ] ) ? $data[ $section ] : array();
			if ( ! empty( $fields ) ) {
				// Each section names its keys differently (order_count_by_date vs total_order_count).
				// A section that matches none of the fields comes back whole rather than empty.
				$matched = array_intersect_key( $values, array_flip( $fields ) );
				if ( ! empty( $matched ) || empty( $values ) ) {
					$values = $matched;
				} else {
					$shaped['notes'][] = sprintf(
						/* translators: %s: section name */
						__( 'No requested fields are in %s, so all of its keys are returned. Field names differ per section: see describe-entity.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						$section
					);
				}
			}
			$shaped[ $section ] = $values;
		}

		if ( in_array( 'data_table', $sections, true ) ) {
			$shaped['data_table'] = self::shape_tables( $entity, isset( $data['data_table'] ) && is_array( $data['data_table'] ) ? $data['data_table'] : array(), $table );
		}

		if ( isset( $data['total_db_records'] ) ) {
			$shaped['total_db_records'] = (int) $data['total_db_records'];
		}

		return $shaped;

	}

	/**
	 * Page, sort and trim an entity's data tables.
	 *
	 * @param string $entity Entity name.
	 * @param array  $tables Table name => rows.
	 * @param array  $table  Data table options.
	 * @return array
	 */
	private static function shape_tables( $entity, array $tables, array $table ) {

		$schema_tables = WPDAI_MCP_Schema::describe_entity( $entity )['data_tables'];
		$shaped        = array();

		foreach ( $tables as $name => $rows ) {

			if ( '' !== $table['table'] && $name !== $table['table'] ) continue;
			if ( ! is_array( $rows ) ) continue;

			$rows = array_values( array_filter( $rows, 'is_array' ) );
			$built = count( $rows );

			if ( '' !== $table['order_by'] ) {
				$key       = $table['order_by'];
				$direction = 'asc' === $table['order'] ? 1 : -1;
				usort( $rows, function( $a, $b ) use ( $key, $direction ) {
					$x = isset( $a[ $key ] ) ? $a[ $key ] : null;
					$y = isset( $b[ $key ] ) ? $b[ $key ] : null;
					if ( is_numeric( $x ) && is_numeric( $y ) ) {
						return ( (float) $x <=> (float) $y ) * $direction;
					}
					return strnatcasecmp( is_scalar( $x ) ? (string) $x : '', is_scalar( $y ) ? (string) $y : '' ) * $direction;
				} );
			}

			$page = array_slice( $rows, $table['offset'], $table['limit'] );

			// Columns: as asked, else the documented columns for this table, else whole rows.
			// Display-only HTML columns (product cards, image tags) are left out unless asked for.
			$schema_columns = isset( $schema_tables[ $name ]['columns'] ) && is_array( $schema_tables[ $name ]['columns'] ) ? $schema_tables[ $name ]['columns'] : array();
			$html_columns   = array();
			foreach ( $schema_columns as $column_key => $column ) {
				if ( is_array( $column ) && isset( $column['format'] ) && 'html' === $column['format'] ) {
					$html_columns[ $column_key ] = true;
				}
			}
			$columns = $table['columns'];
			if ( empty( $columns ) && ! empty( $schema_columns ) ) {
				$columns = array_values( array_diff( array_keys( $schema_columns ), array_keys( $html_columns ) ) );
			}
			$keep = empty( $columns ) ? null : array_flip( $columns );
			$page = array_map( function( $row ) use ( $keep, $html_columns ) {
				if ( null !== $keep ) {
					$row = array_intersect_key( $row, $keep );
				}
				return self::clean_row( $row, $html_columns );
			}, $page );

			$returned = count( $page );
			$shaped[ $name ] = array(
				'rows'     => $page,
				'offset'   => $table['offset'],
				'limit'    => $table['limit'],
				'returned' => $returned,
				// Without order_by, only offset + limit rows are built, so a full page may mean more rows exist.
				'has_more' => ( $table['offset'] + $returned ) < $built || ( '' === $table['order_by'] && $built >= $table['offset'] + $table['limit'] ),
			);

		}

		return $shaped;

	}

	/**
	 * Make a data table row compact for agents: HTML columns become plain text,
	 * and lists of taxonomy terms (categories, tags, brands) become lists of names.
	 *
	 * @param array $row          One data table row.
	 * @param array $html_columns Column key => true for columns documented as HTML.
	 * @return array
	 */
	private static function clean_row( array $row, array $html_columns ) {

		foreach ( $row as $key => $value ) {

			if ( isset( $html_columns[ $key ] ) && is_string( $value ) ) {
				$row[ $key ] = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $value ) ) );
				continue;
			}

			if ( is_array( $value ) && ! empty( $value ) ) {
				$names    = array();
				$is_terms = true;
				foreach ( $value as $item ) {
					if ( is_object( $item ) ) {
						$item = get_object_vars( $item );
					}
					if ( ! is_array( $item ) || ! isset( $item['term_id'], $item['name'] ) ) {
						$is_terms = false;
						break;
					}
					$names[] = html_entity_decode( (string) $item['name'], ENT_QUOTES, 'UTF-8' );
				}
				if ( $is_terms ) {
					$row[ $key ] = $names;
				}
			}

		}

		return $row;

	}

	/**
	 * Warehouse date filters from the input.
	 *
	 * @param array $input date_preset, or date_from and date_to, and date_format_display.
	 * @return array|WP_Error
	 */
	private static function build_date_filters( array $input ) {

		$filters = array();

		if ( ! empty( $input['date_preset'] ) ) {
			if ( ! in_array( $input['date_preset'], self::DATE_PRESETS, true ) ) {
				/* translators: %s: list of presets */
				return self::error( 'wpd_ai_mcp_bad_preset', sprintf( __( 'Unknown date_preset. Use one of: %s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), implode( ', ', self::DATE_PRESETS ) ) );
			}
			$dates = wpdai_get_dates_from_preset( $input['date_preset'] );
			if ( ! $dates ) {
				return self::error( 'wpd_ai_mcp_bad_preset', __( 'That date preset could not be resolved.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			}
			$filters['date_preset'] = $input['date_preset'];
			$filters['date_from']   = $dates['from'];
			$filters['date_to']     = $dates['to'];
		} elseif ( ! empty( $input['date_from'] ) || ! empty( $input['date_to'] ) ) {
			$from = isset( $input['date_from'] ) ? (string) $input['date_from'] : '';
			$to   = isset( $input['date_to'] ) ? (string) $input['date_to'] : wp_date( 'Y-m-d' );
			if ( ! self::is_date( $from ) || ! self::is_date( $to ) ) {
				return self::error( 'wpd_ai_mcp_bad_date', __( 'date_from and date_to must be dates in YYYY-MM-DD format (site timezone).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			}
			if ( $from > $to ) {
				return self::error( 'wpd_ai_mcp_bad_date', __( 'date_from must be on or before date_to.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			}
			$filters['date_from'] = $from;
			$filters['date_to']   = $to;
		} else {
			$dates                  = wpdai_get_dates_from_preset( 'last_30_days' );
			$filters['date_preset'] = 'last_30_days';
			$filters['date_from']   = $dates['from'];
			$filters['date_to']     = $dates['to'];
		}

		if ( ! empty( $input['date_format_display'] ) ) {
			if ( ! in_array( $input['date_format_display'], self::DATE_GROUPINGS, true ) ) {
				/* translators: %s: list of groupings */
				return self::error( 'wpd_ai_mcp_bad_grouping', sprintf( __( 'date_format_display must be one of: %s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), implode( ', ', self::DATE_GROUPINGS ) ) );
			}
			$filters['date_format_display'] = $input['date_format_display'];
		}

		return $filters;

	}

	/**
	 * Comparison dates from the input, if a comparison was asked for.
	 *
	 * @param array $input   Ability input.
	 * @param array $filters Primary warehouse filters.
	 * @return array{from: string, to: string}|false|WP_Error
	 */
	private static function get_comparison_dates( array $input, array $filters ) {

		if ( ! empty( $input['comparison_date_from'] ) || ! empty( $input['comparison_date_to'] ) ) {
			$from = isset( $input['comparison_date_from'] ) ? (string) $input['comparison_date_from'] : '';
			$to   = isset( $input['comparison_date_to'] ) ? (string) $input['comparison_date_to'] : '';
			if ( ! self::is_date( $from ) || ! self::is_date( $to ) || $from > $to ) {
				return self::error( 'wpd_ai_mcp_bad_date', __( 'comparison_date_from and comparison_date_to must both be YYYY-MM-DD dates, from on or before to.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			}
			return array( 'from' => $from, 'to' => $to );
		}

		if ( empty( $input['comparison'] ) ) {
			return false;
		}

		if ( ! in_array( $input['comparison'], self::COMPARISON_PRESETS, true ) ) {
			/* translators: %s: list of comparison presets */
			return self::error( 'wpd_ai_mcp_bad_comparison', sprintf( __( 'comparison must be one of: %s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), implode( ', ', self::COMPARISON_PRESETS ) ) );
		}

		if ( isset( $filters['date_preset'] ) && 'all_time' === $filters['date_preset'] ) {
			return false;
		}

		$resolved = WPDAI_Report_Builder::calculate_dates_from_presets(
			array(
				'date_from'                 => $filters['date_from'],
				'date_to'                   => $filters['date_to'],
				'comparison_date_selection' => $input['comparison'],
			)
		);

		if ( empty( $resolved['comparison_date_from'] ) || empty( $resolved['comparison_date_to'] ) ) {
			return false;
		}

		return array( 'from' => $resolved['comparison_date_from'], 'to' => $resolved['comparison_date_to'] );

	}

	/**
	 * Data table options with defaults and bounds.
	 *
	 * @param array $options table, limit, offset, order_by, order, columns.
	 * @return array
	 */
	private static function get_table_options( array $options ) {

		$limit = isset( $options['limit'] ) ? (int) $options['limit'] : self::DEFAULT_ROW_LIMIT;

		return array(
			'table'    => isset( $options['table'] ) ? sanitize_key( (string) $options['table'] ) : '',
			'limit'    => max( 1, min( self::MAX_ROW_LIMIT, $limit ) ),
			'offset'   => isset( $options['offset'] ) ? max( 0, (int) $options['offset'] ) : 0,
			'order_by' => isset( $options['order_by'] ) ? sanitize_key( (string) $options['order_by'] ) : '',
			'order'    => isset( $options['order'] ) && 'asc' === strtolower( (string) $options['order'] ) ? 'asc' : 'desc',
			'columns'  => isset( $options['columns'] ) && is_array( $options['columns'] ) ? array_values( array_filter( array_map( 'strval', $options['columns'] ) ) ) : array(),
		);

	}

	/**
	 * Options for a filter whose values come from the store.
	 *
	 * @param string $localized_key e.g. orders.order_statuses.
	 * @return array<int, array{value: string, label: string}>
	 */
	private static function get_localized_filter_options( $localized_key ) {

		$filters = new WPDAI_Report_Filters();

		$sources = array(
			'orders.order_statuses'                 => function() { return function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array(); },
			'orders.traffic_sources'                => array( $filters, 'get_filter_values_traffic_sources' ),
			'website_traffic.traffic_sources'       => array( $filters, 'get_filter_values_traffic_sources' ),
			'products.products'                     => array( $filters, 'get_filter_values_products' ),
			'website_traffic.products'              => array( $filters, 'get_filter_values_products' ),
			'products.product_categories'           => array( $filters, 'get_filter_values_product_categories' ),
			'products.product_tags'                 => array( $filters, 'get_filter_values_product_tags' ),
			'products.product_brands'               => array( $filters, 'get_filter_values_product_brands' ),
			'products.product_suppliers'            => array( $filters, 'get_filter_values_product_suppliers' ),
			'customers.billing_countries'           => array( $filters, 'get_filter_values_billing_countries' ),
			'facebook_campaigns.campaigns'          => array( $filters, 'get_filter_values_facebook_campaigns' ),
			'google_campaigns.campaigns'            => array( $filters, 'get_filter_values_google_campaigns' ),
			'expenses.expense_categories'           => array( $filters, 'get_filter_values_expense_categories' ),
			'website_traffic.session_contains_events' => array( $filters, 'get_filter_values_website_traffic_events' ),
			'experiments.experiments'               => array( $filters, 'get_filter_values_experiments' ),
		);

		if ( ! isset( $sources[ $localized_key ] ) || ! is_callable( $sources[ $localized_key ] ) ) {
			return array();
		}

		$values  = call_user_func( $sources[ $localized_key ] );
		$options = array();

		foreach ( (array) $values as $value => $label ) {
			if ( is_array( $label ) ) {
				$options[] = array_merge( array( 'value' => (string) $value ), $label );
			} else {
				$options[] = array( 'value' => (string) $value, 'label' => wp_strip_all_tags( (string) $label ) );
			}
		}

		return $options;

	}

	/**
	 * A short description of each widget in a report config.
	 *
	 * @param array $config Report config.
	 * @return array
	 */
	private static function get_report_widgets( array $config ) {

		$config  = WPDAI_Report_Schema::migrate( $config );
		$widgets = array();

		foreach ( isset( $config['widgets'] ) && is_array( $config['widgets'] ) ? $config['widgets'] : array() as $widget ) {
			if ( ! is_array( $widget ) || empty( $widget['id'] ) ) continue;
			$data    = isset( $widget['data'] ) && is_array( $widget['data'] ) ? $widget['data'] : array();
			$metrics = array();
			foreach ( isset( $data['metrics'] ) && is_array( $data['metrics'] ) ? $data['metrics'] : array() as $ref ) {
				if ( isset( $ref['metric'] ) ) {
					$metrics[] = 'custom' === $ref['metric'] && isset( $ref['label'] ) ? $ref['label'] : $ref['metric'];
				}
			}
			$widgets[] = array_filter( array(
				'id'       => (string) $widget['id'],
				'display'  => isset( $widget['display'] ) ? $widget['display'] : '',
				'title'    => isset( $widget['title'] ) ? $widget['title'] : '',
				'metrics'  => $metrics,
				'split_by' => isset( $data['split_by'] ) ? $data['split_by'] : '',
				'list'     => isset( $data['list'] ) ? $data['list'] : '',
				'columns'  => isset( $data['columns'] ) && is_array( $data['columns'] ) ? $data['columns'] : array(),
			) );
		}

		return $widgets;

	}

	/**
	 * Days covered by the filter's date range, inclusive.
	 *
	 * @param array $filters Warehouse filters with date_from and date_to.
	 * @return int
	 */
	private static function days_in_range( array $filters ) {
		if ( empty( $filters['date_from'] ) || empty( $filters['date_to'] ) ) return 0;
		$from = strtotime( $filters['date_from'] );
		$to   = strtotime( $filters['date_to'] );
		return ( $from && $to ) ? (int) floor( ( $to - $from ) / DAY_IN_SECONDS ) + 1 : 0;
	}

	/**
	 * Whether a string is a real YYYY-MM-DD date.
	 *
	 * @param string $date Date string.
	 * @return bool
	 */
	private static function is_date( $date ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $parts ) ) return false;
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * Error for entities this site does not have.
	 *
	 * @param string[] $entities Unknown entity names.
	 * @return WP_Error
	 */
	private static function unknown_entity_error( array $entities ) {

		$pro = array_intersect( $entities, WPDAI_MCP_Schema::PRO_ENTITIES );
		if ( ! empty( $pro ) && ! ( defined( 'WPD_AI_PRO' ) && WPD_AI_PRO ) ) {
			/* translators: %s: entity names */
			return self::error( 'wpd_ai_mcp_pro_entity', sprintf( __( '%s requires Alpha Insights Pro, which this store does not have.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), implode( ', ', $pro ) ) );
		}

		return self::error(
			'wpd_ai_mcp_unknown_entity',
			/* translators: 1: unknown entities, 2: available entities */
			sprintf( __( 'Unknown entity: %1$s. Available entities: %2$s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), implode( ', ', $entities ), implode( ', ', WPDAI_MCP_Schema::get_registered_entities() ) )
		);

	}

	/**
	 * A WP_Error with an HTTP status.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message for the agent.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

}
