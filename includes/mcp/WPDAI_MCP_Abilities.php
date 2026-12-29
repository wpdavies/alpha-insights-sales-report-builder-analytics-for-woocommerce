<?php
/**
 * Registers the Alpha Insights abilities with the WordPress Abilities API.
 *
 * Every ability is also a REST endpoint (/wp-json/wp-abilities/v1/abilities/alpha-insights/<name>/run,
 * GET with an `input` query parameter, because they are read-only) and, through the MCP Adapter,
 * an MCP tool on both the Alpha Insights server and the adapter's default server.
 *
 * @package Alpha Insights
 * @since 5.18.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_MCP_Abilities {

	/**
	 * URI of the field schema resource.
	 */
	const SCHEMA_RESOURCE_URI = 'alpha-insights://schema/fields';

	/**
	 * Hook registration in.
	 *
	 * @return void
	 */
	public static function init() {

		if ( ! WPDAI_MCP::abilities_api_available() ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );

	}

	/**
	 * Register the Alpha Insights ability category.
	 *
	 * @return void
	 */
	public static function register_category() {

		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			WPDAI_MCP::NAMESPACE_PREFIX,
			array(
				'label'       => __( 'Alpha Insights', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description' => __( 'Read-only WooCommerce analytics from Alpha Insights: sales, profit, costs, customers, products, traffic, advertising and saved reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			)
		);

	}

	/**
	 * Names of the tool abilities, for the MCP server.
	 *
	 * @return string[]
	 */
	public static function get_tool_names() {

		$names = array();
		foreach ( array_keys( self::get_definitions() ) as $name ) {
			$names[] = WPDAI_MCP::NAMESPACE_PREFIX . '/' . $name;
		}

		/**
		 * Filters the abilities the Alpha Insights MCP server lists as tools.
		 *
		 * @since 5.18.0
		 * @param string[] $names Ability names.
		 */
		return (array) apply_filters( 'wpd_ai_mcp_tool_abilities', $names );

	}

	/**
	 * Names of the resource abilities, for the MCP server.
	 *
	 * @return string[]
	 */
	public static function get_resource_names() {
		return array( WPDAI_MCP::NAMESPACE_PREFIX . '/field-schema' );
	}

	/**
	 * Register every ability.
	 *
	 * @return void
	 */
	public static function register_abilities() {

		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		foreach ( self::get_definitions() as $name => $definition ) {
			self::register( $name, $definition['label'], $definition['description'], $definition['input_schema'], $definition['callback'] );
		}

		// The field glossary as an MCP resource.
		wp_register_ability(
			WPDAI_MCP::NAMESPACE_PREFIX . '/field-schema',
			array(
				'label'               => __( 'Alpha Insights field schema', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'         => __( 'The full field glossary for every Alpha Insights entity, as JSON: labels, descriptions and formats of totals, date series, categorized data and data table columns, plus filters.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'category'            => WPDAI_MCP::NAMESPACE_PREFIX,
				'output_schema'       => array( 'type' => 'array' ),
				'execute_callback'    => function() {
					return WPDAI_MCP::run(
						'field-schema',
						array(),
						function() {
							$entities = array();
							foreach ( WPDAI_MCP_Schema::get_registered_entities() as $entity ) {
								$entities[ $entity ] = WPDAI_MCP_Schema::describe_entity( $entity );
							}
							return array(
								array(
									'uri'      => self::SCHEMA_RESOURCE_URI,
									'mimeType' => 'application/json',
									'text'     => wp_json_encode( array( 'entities' => $entities ) ),
								),
							);
						}
					);
				},
				'permission_callback' => array( 'WPDAI_MCP', 'check_permission' ),
				'meta'                => array(
					'show_in_rest' => true,
					'public'       => true,
					'mcp'          => array(
						'public'   => true,
						'type'     => 'resource',
						'uri'      => self::SCHEMA_RESOURCE_URI,
						'mimeType' => 'application/json',
					),
					'annotations'  => self::annotations(),
				),
			)
		);

		/**
		 * Fires after the Alpha Insights abilities are registered, for add-ons and Pro.
		 *
		 * @since 5.18.0
		 */
		do_action( 'wpd_ai_mcp_register_abilities' );

	}

	/**
	 * Register one tool ability: read-only unless annotations say otherwise.
	 *
	 * @param string     $name         Name without the namespace.
	 * @param string     $label        Label.
	 * @param string     $description  What it does and when to use it; agents read this.
	 * @param array      $input_schema JSON Schema of the input object.
	 * @param callable   $callback     Receives the input array, returns array|WP_Error.
	 * @param array|null $annotations  readonly, destructive, idempotent; default read-only.
	 * @return void
	 */
	public static function register( $name, $label, $description, array $input_schema, callable $callback, $annotations = null ) {

		wp_register_ability(
			WPDAI_MCP::NAMESPACE_PREFIX . '/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => WPDAI_MCP::NAMESPACE_PREFIX,
				'input_schema'        => $input_schema,
				// Responses vary by entity, so only the outer shape is declared.
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function( $input = null ) use ( $name, $callback ) {
					return WPDAI_MCP::run( $name, $input, $callback );
				},
				'permission_callback' => array( 'WPDAI_MCP', 'check_permission' ),
				'meta'                => array(
					'show_in_rest' => true,
					'public'       => true,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
					'annotations'  => is_array( $annotations ) ? array_merge( self::annotations(), $annotations ) : self::annotations(),
				),
			)
		);

	}

	/**
	 * Annotations shared by every read ability: read-only, safe to repeat.
	 *
	 * @return array
	 */
	private static function annotations() {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * Tool abilities: name => label, description, input schema, callback.
	 *
	 * @return array<string, array{label: string, description: string, input_schema: array, callback: callable}>
	 */
	public static function get_definitions() {

		$entity_enum = WPDAI_MCP_Schema::get_registered_entities();

		return array(

			'list-entities'      => array(
				'label'        => __( 'List Alpha Insights entities', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'  => __( 'Start here. Lists the data entities this store has (orders, products, customers, store_profit, analytics and so on), what each contains and which sections it supports, plus Pro-only entities that are not available on this site.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'input_schema' => self::empty_input_schema(),
				'callback'     => function() {
					return WPDAI_MCP_Schema::get_entity_overview();
				},
			),

			'describe-entity'    => array(
				'label'        => __( 'Describe an Alpha Insights entity', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'  => __( 'Field glossary for one entity: every totals key, date series, categorized data key and data table column with its label, description and format, plus the filters it accepts in data_filters. Call this before query so you know which fields and filters exist.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'entity' => array(
							'type'        => 'string',
							'enum'        => $entity_enum,
							'description' => __( 'Entity name from list-entities.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						),
					),
					'required'             => array( 'entity' ),
					'additionalProperties' => false,
				),
				'callback'     => function( $input ) {
					return WPDAI_MCP_Schema::describe_entity( $input['entity'] );
				},
			),

			'get-filter-options' => array(
				'label'        => __( 'Get filter options', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'  => __( 'Valid values for one entity filter, such as order statuses, product categories, products, countries, coupons, campaigns or expense categories. Use the returned values in query data_filters.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'entity' => array(
							'type'        => 'string',
							'enum'        => $entity_enum,
							'description' => __( 'Entity the filter belongs to.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						),
						'filter' => array(
							'type'        => 'string',
							'description' => __( 'Filter key, as listed under filters by describe-entity.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						),
						'search' => array(
							'type'        => 'string',
							'description' => __( 'Optional text to narrow long lists, matched against labels and values.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						),
					),
					'required'             => array( 'entity', 'filter' ),
					'additionalProperties' => false,
				),
				'callback'     => array( 'WPDAI_MCP_Query_Service', 'get_filter_options' ),
			),

			'query'              => array(
				'label'        => __( 'Query Alpha Insights data', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'  => __( 'Read any Alpha Insights data for a date range: totals, date series, categorized breakdowns and paged data tables for one or more entities, with optional filters and a comparison period. Figures match the Alpha Insights reports. Ask only for the sections and fields you need; totals alone is the default and the cheapest. If meta.incomplete is true, the figures are partial: PHP ran low on memory (use a shorter date range) or some orders were still being calculated in the background (retry in a few minutes). meta.errors says which.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array_merge(
						array(
							'entities'     => array(
								'type'        => 'array',
								'items'       => array(
									'type' => 'string',
									'enum' => $entity_enum,
								),
								'minItems'    => 1,
								'maxItems'    => WPDAI_MCP_Query_Service::MAX_ENTITIES,
								'description' => __( 'Entities to read, from list-entities.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
							),
							'sections'     => array(
								'type'        => 'array',
								'items'       => array(
									'type' => 'string',
									'enum' => WPDAI_MCP_Schema::SECTIONS,
								),
								'description' => __( 'Parts of each entity to return. Default ["totals"].', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
							),
							'fields'       => array(
								'type'        => 'array',
								'items'       => array( 'type' => 'string' ),
								'description' => __( 'Optional. Return only these keys from totals, data_by_date and categorized_data, using names from describe-entity. Each section has its own names (e.g. total_order_count in totals, order_count_by_date in data_by_date), so list the names for every section you ask for; a section that matches none is returned whole.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
							),
							'date_format_display' => array(
								'type'        => 'string',
								'enum'        => WPDAI_MCP_Query_Service::DATE_GROUPINGS,
								'description' => __( 'Grouping for data_by_date. Ranges over 120 days default to month.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
							),
							'data_filters' => array(
								'type'                 => 'object',
								'description'          => __( 'Filters keyed by entity, then by filter key from describe-entity, e.g. {"orders": {"order_status": ["wc-completed"]}}. Get valid values from get-filter-options.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
								'additionalProperties' => array( 'type' => 'object' ),
							),
							'data_table'   => array(
								'type'                 => 'object',
								'description'          => __( 'Paging for the data_table section.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
								'properties'           => array(
									'table'    => array(
										'type'        => 'string',
										'description' => __( 'Optional. One table of the entity, e.g. orders; default all of its tables.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
									),
									'limit'    => array(
										'type'        => 'integer',
										'minimum'     => 1,
										'maximum'     => WPDAI_MCP_Query_Service::MAX_ROW_LIMIT,
										/* translators: %d: default row count */
										'description' => sprintf( __( 'Rows per page. Default %d.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), WPDAI_MCP_Query_Service::DEFAULT_ROW_LIMIT ),
									),
									'offset'   => array(
										'type'    => 'integer',
										'minimum' => 0,
									),
									'order_by' => array(
										'type'        => 'string',
										'description' => __( 'Optional column to sort by. Sorting reads every row of the range, so it is slower.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
									),
									'order'    => array(
										'type' => 'string',
										'enum' => array( 'asc', 'desc' ),
									),
									'columns'  => array(
										'type'        => 'array',
										'items'       => array( 'type' => 'string' ),
										'description' => __( 'Optional columns to return; default a useful set from the schema.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
									),
								),
								'additionalProperties' => false,
							),
						),
						self::date_properties(),
						self::comparison_properties()
					),
					'required'             => array( 'entities' ),
					'additionalProperties' => false,
				),
				'callback'     => array( 'WPDAI_MCP_Query_Service', 'query' ),
			),

			'profit-loss'        => array(
				'label'        => __( 'Get the profit and loss statement', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'  => __( 'The store profit and loss statement for a date range, the same figures as the Alpha Insights P&L: revenue, cost of sales lines, gross profit, operating expenses and net profit, with an optional comparison period.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array_merge( self::date_properties(), self::comparison_properties() ),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'callback'     => array( 'WPDAI_MCP_Query_Service', 'profit_loss' ),
			),

			'list-reports'       => array(
				'label'        => __( 'List saved reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'  => __( 'Reports the store owner has built in the Alpha Insights Report Builder, with their widgets. Use get-report to read one exactly as the owner sees it.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'input_schema' => self::empty_input_schema(),
				'callback'     => function() {
					return WPDAI_MCP_Query_Service::list_reports();
				},
			),

			'get-report'         => array(
				'label'        => __( 'Get a saved report', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'description'  => __( 'Runs one saved Report Builder report and returns its data. Dates default to the report\'s own; give a date_preset or date_from and date_to to override them.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array_merge(
						array(
							'report_id' => array(
								'type'        => 'string',
								'description' => __( 'report_id from list-reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
							),
						),
						self::date_properties(),
						array(
							'comparison' => self::comparison_properties()['comparison'],
						)
					),
					'required'             => array( 'report_id' ),
					'additionalProperties' => false,
				),
				'callback'     => array( 'WPDAI_MCP_Query_Service', 'get_report' ),
			),

		);

	}

	/**
	 * Input schema for abilities that take no input.
	 *
	 * @return array
	 */
	private static function empty_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
	}

	/**
	 * Date range properties shared by the query abilities.
	 *
	 * @return array
	 */
	private static function date_properties() {
		return array(
			'date_preset' => array(
				'type'        => 'string',
				'enum'        => WPDAI_MCP_Query_Service::DATE_PRESETS,
				'description' => __( 'Named date range in the site timezone. Default last_30_days when no dates are given.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			),
			'date_from'   => array(
				'type'        => 'string',
				'pattern'     => '^\d{4}-\d{2}-\d{2}$',
				'description' => __( 'Start date, YYYY-MM-DD, site timezone. Ignored when date_preset is given.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			),
			'date_to'     => array(
				'type'        => 'string',
				'pattern'     => '^\d{4}-\d{2}-\d{2}$',
				'description' => __( 'End date, YYYY-MM-DD, inclusive. Default today.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			),
		);
	}

	/**
	 * Comparison period properties.
	 *
	 * @return array
	 */
	private static function comparison_properties() {
		return array(
			'comparison'           => array(
				'type'        => 'string',
				'enum'        => WPDAI_MCP_Query_Service::COMPARISON_PRESETS,
				'description' => __( 'Optional comparison period. It runs the query twice, so leave it out unless you need it.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			),
			'comparison_date_from' => array(
				'type'    => 'string',
				'pattern' => '^\d{4}-\d{2}-\d{2}$',
			),
			'comparison_date_to'   => array(
				'type'    => 'string',
				'pattern' => '^\d{4}-\d{2}-\d{2}$',
			),
		);
	}

}
