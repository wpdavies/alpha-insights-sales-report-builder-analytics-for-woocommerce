<?php
/**
 * Field glossary for AI agents: what each warehouse entity contains and what its fields mean.
 *
 * Built from includes/mcp/schema/field-schema.json (generated from the React dashboard mappings by
 * scripts/build-mcp-schema.mjs), merged with mappings that registered data sources provide through
 * get_data_mapping(). Only entities registered on this site are described.
 *
 * @package Alpha Insights
 * @since 5.18.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_MCP_Schema {

	/**
	 * The warehouse sections an entity can return.
	 */
	const SECTIONS = array( 'totals', 'data_by_date', 'categorized_data', 'data_table' );

	/**
	 * Entities that only Alpha Insights Pro registers.
	 */
	const PRO_ENTITIES = array( 'expenses', 'facebook_campaigns', 'google_campaigns', 'subscriptions' );

	/**
	 * Entities whose data_filters are read under a different key (see get_data_filter() calls).
	 */
	const FILTER_KEY_ALIASES = array( 'analytics' => 'website_traffic' );

	/**
	 * Decoded field-schema.json.
	 *
	 * @var array|null
	 */
	private static $schema = null;

	/**
	 * Short plain-language summaries, so an agent can pick the right entity.
	 *
	 * @return array<string, string>
	 */
	public static function get_entity_summaries() {
		return array(
			'orders'             => __( 'Paid WooCommerce orders placed in the date range: revenue, tax, costs, gross profit, margins, discounts, payment gateways, order statuses and traffic sources. Costs and profit include refunds made in the range.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'customers'          => __( 'Customers who ordered in the date range: new vs returning, lifetime value, order counts, locations.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'products'           => __( 'Products sold in the date range: quantities, revenue, cost, profit and margin per product, plus categories, tags, brands and suppliers.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'coupons'            => __( 'Coupon usage in the date range: discount amounts, orders and revenue per coupon.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'taxes'              => __( 'Sales tax collected in the date range, by tax rate.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'refunds'            => __( 'Refunds issued in the date range: amounts, refunded products and reasons.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'refunds_internal'   => __( 'Individual refund records in the date range. The refunds entity summarises these; use it for refund-level detail.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'store_profit'       => __( 'Store profit and the Profit & Loss statement: gross profit from orders minus operating expenses, giving net profit. Same figures as the P&L report. The statement itself is categorized_data.profit_loss_statement_data; the alpha-insights/profit-loss tool returns it directly.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'expenses'           => __( 'Operating expenses recorded in Alpha Insights (paid in the date range), by category, supplier and paid/unpaid status.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'facebook_campaigns' => __( 'Facebook/Meta ad campaigns: spend, impressions, clicks, attributed orders, revenue, profit and ROAS.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'google_campaigns'   => __( 'Google Ads campaigns: spend, impressions, clicks, attributed orders, revenue, profit and ROAS.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'subscriptions'      => __( 'WooCommerce Subscriptions: active, new and cancelled subscriptions, recurring revenue and churn.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'analytics'          => __( 'Website analytics tracked by Alpha Insights: sessions, page views, traffic sources, product views, add to carts, conversion rates and funnels.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'experiments'        => __( 'A/B tests: visitors assigned and exposed per variant, conversions and conversion rates.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		);
	}

	/**
	 * The generated field schema.
	 *
	 * @return array
	 */
	private static function get_schema() {

		if ( null === self::$schema ) {
			$file         = WPD_AI_PATH . 'includes/mcp/schema/field-schema.json';
			$decoded      = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
			self::$schema = is_array( $decoded ) && isset( $decoded['entities'] ) && is_array( $decoded['entities'] ) ? $decoded : array( 'entities' => array() );
		}

		return self::$schema;

	}

	/**
	 * Entities registered on this site.
	 *
	 * @return string[]
	 */
	public static function get_registered_entities() {
		$entities = WPDAI_Custom_Data_Source_Registry::get_entity_names();
		// The example source is documentation only.
		return array_values( array_diff( $entities, array( 'example_custom_data' ) ) );
	}

	/**
	 * Whether an entity is registered on this site.
	 *
	 * @param string $entity Entity name.
	 * @return bool
	 */
	public static function is_registered( $entity ) {
		return in_array( (string) $entity, self::get_registered_entities(), true );
	}

	/**
	 * The key an entity's filters use inside data_filters.
	 *
	 * @param string $entity Entity name.
	 * @return string
	 */
	public static function get_filter_key( $entity ) {
		return isset( self::FILTER_KEY_ALIASES[ $entity ] ) ? self::FILTER_KEY_ALIASES[ $entity ] : $entity;
	}

	/**
	 * Overview of the registered entities, for list-entities.
	 *
	 * @return array
	 */
	public static function get_entity_overview() {

		$summaries = self::get_entity_summaries();
		$entities  = array();

		foreach ( self::get_registered_entities() as $entity ) {
			$description = self::describe_entity( $entity );
			$entities[]  = array(
				'entity'           => $entity,
				'label'            => $description['label'],
				'summary'          => isset( $summaries[ $entity ] ) ? $summaries[ $entity ] : '',
				'totals_count'     => count( $description['totals'] ),
				'date_series'      => count( $description['data_by_date'] ),
				'categorized_data' => array_keys( $description['categorized_data'] ),
				'data_tables'      => array_keys( $description['data_tables'] ),
				'filters'          => array_keys( $description['filters'] ),
			);
		}

		$pro_only = array();
		foreach ( self::PRO_ENTITIES as $entity ) {
			if ( ! self::is_registered( $entity ) ) {
				$pro_only[] = array(
					'entity'  => $entity,
					'summary' => isset( $summaries[ $entity ] ) ? $summaries[ $entity ] : '',
				);
			}
		}

		return array(
			'entities'          => $entities,
			'pro_only_entities' => $pro_only,
		);

	}

	/**
	 * Full field glossary for one entity, for describe-entity.
	 *
	 * @param string $entity Entity name (must be registered).
	 * @return array
	 */
	public static function describe_entity( $entity ) {

		$schema    = self::get_schema();
		$generated = isset( $schema['entities'][ $entity ] ) && is_array( $schema['entities'][ $entity ] ) ? $schema['entities'][ $entity ] : array();
		$summaries = self::get_entity_summaries();
		$filter_key = self::get_filter_key( $entity );

		$description = array(
			'entity'           => $entity,
			'label'            => ! empty( $generated['label'] ) ? $generated['label'] : wpdai_clean_string( $entity ),
			'summary'          => isset( $summaries[ $entity ] ) ? $summaries[ $entity ] : '',
			'totals'           => isset( $generated['totals'] ) && is_array( $generated['totals'] ) ? $generated['totals'] : array(),
			'data_by_date'     => isset( $generated['data_by_date'] ) && is_array( $generated['data_by_date'] ) ? $generated['data_by_date'] : array(),
			'categorized_data' => isset( $generated['categorized_data'] ) && is_array( $generated['categorized_data'] ) ? $generated['categorized_data'] : array(),
			'data_tables'      => isset( $generated['data_tables'] ) && is_array( $generated['data_tables'] ) ? $generated['data_tables'] : array(),
			'filters'          => array(),
			'filters_key'      => $filter_key,
		);

		// Filters can live under an alias (analytics reads website_traffic filters).
		foreach ( array( $entity, $filter_key ) as $key ) {
			if ( isset( $schema['entities'][ $key ]['filters'] ) && is_array( $schema['entities'][ $key ]['filters'] ) ) {
				$description['filters'] = array_merge( $description['filters'], $schema['entities'][ $key ]['filters'] );
			}
		}

		// Mappings from registered data sources (third-party sources, experiments) fill in or extend.
		$mappings = WPDAI_Custom_Data_Source_Registry::get_all_mappings();
		if ( isset( $mappings[ $entity ] ) && is_array( $mappings[ $entity ] ) ) {
			$mapping = $mappings[ $entity ];
			if ( isset( $mapping['totals']['totals'] ) && is_array( $mapping['totals']['totals'] ) ) {
				$description['totals'] = array_merge( self::clean_fields( $mapping['totals']['totals'] ), $description['totals'] );
				if ( ! empty( $mapping['totals']['label'] ) && empty( $generated['label'] ) ) {
					$description['label'] = $mapping['totals']['label'];
				}
			}
			foreach ( array( 'data_by_date', 'categorized_data' ) as $section ) {
				if ( isset( $mapping[ $section ] ) && is_array( $mapping[ $section ] ) ) {
					$description[ $section ] = array_merge( self::clean_fields( $mapping[ $section ] ), $description[ $section ] );
				}
			}
		}

		return $description;

	}

	/**
	 * One filter's definition.
	 *
	 * @param string $entity Entity name.
	 * @param string $filter Filter key.
	 * @return array|null
	 */
	public static function get_filter( $entity, $filter ) {
		$description = self::describe_entity( $entity );
		return isset( $description['filters'][ $filter ] ) ? $description['filters'][ $filter ] : null;
	}

	/**
	 * Keep only the keys an agent needs from a field map.
	 *
	 * @param array $fields Field key => definition.
	 * @return array
	 */
	private static function clean_fields( array $fields ) {
		$clean = array();
		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) ) continue;
			$clean[ $key ] = array_intersect_key( $field, array_flip( array( 'label', 'description', 'type', 'format', 'chart_calculation', 'metric_fields' ) ) );
		}
		return $clean;
	}

}
