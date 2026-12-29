<?php
/**
 * Field glossary for AI agents: what each warehouse entity contains and what its fields mean.
 *
 * Read from the metric catalogue (WPDAI_Metric_Catalogue), which also covers registered custom data
 * sources. Only entities registered on this site are described. Sections are keyed by the warehouse key
 * names that alpha-insights/query returns and accepts in fields.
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

		$catalogue  = WPDAI_Metric_Catalogue::get_entity( $entity );
		$summaries  = self::get_entity_summaries();
		$filter_key = self::get_filter_key( $entity );
		$is_pro     = defined( 'WPD_AI_PRO' ) && WPD_AI_PRO;

		$description = array(
			'entity'           => $entity,
			'label'            => ! empty( $catalogue['label'] ) ? $catalogue['label'] : wpdai_clean_string( $entity ),
			'summary'          => isset( $summaries[ $entity ] ) ? $summaries[ $entity ] : '',
			'totals'           => array(),
			'data_by_date'     => array(),
			'categorized_data' => array(),
			'data_tables'      => array(),
			'filters'          => array(),
			'filters_key'      => $filter_key,
		);

		if ( ! is_array( $catalogue ) ) {
			return $description;
		}

		foreach ( $catalogue['metrics'] as $key => $metric ) {
			// A Pro metric in a free entity has no data in the free version.
			if ( ! $is_pro && ! empty( $metric['pro'] ) ) {
				continue;
			}
			$field = self::describe_metric( $entity . '.' . $key, $metric );

			foreach ( $metric['shapes'] as $shape => $paths ) {
				foreach ( (array) $paths as $dimension => $path ) {
					$parts = explode( '.', (string) $path, 3 );
					if ( 3 !== count( $parts ) || $parts[0] !== $entity ) {
						continue;
					}
					if ( 'totals' === $parts[1] ) {
						$description['totals'][ $parts[2] ] = $field;
					} elseif ( 'data_by_date' === $parts[1] ) {
						$series = $field;
						if ( 'over_time_by' === $shape ) {
							$series['split_by'] = (string) $dimension;
						}
						$description['data_by_date'][ $parts[2] ] = $series;
					}
				}
			}
		}

		foreach ( $catalogue['dimensions'] as $key => $dimension ) {
			$group = array_filter(
				array(
					'label'        => isset( $dimension['label'] ) ? $dimension['label'] : '',
					'description'  => isset( $dimension['description'] ) ? $dimension['description'] : '',
					'grouped_by'   => isset( $dimension['id'] ) ? $dimension['id'] : '',
					'value_format' => isset( $dimension['value_format'] ) ? $dimension['value_format'] : '',
					'value_metric' => isset( $dimension['value_metric'] ) ? $dimension['value_metric'] : '',
				)
			);
			if ( ! empty( $dimension['overlapping'] ) ) {
				$group['overlapping'] = true;
				$group['note']        = __( 'An item can belong to several groups, so the groups do not add up to the total.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
			}
			if ( ! empty( $dimension['statement'] ) ) {
				$group['statement'] = true;
				$group['note']      = __( 'A statement: one value per line listed in fields, not a split by some value.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
			}
			if ( ! empty( $dimension['fields'] ) && is_array( $dimension['fields'] ) ) {
				$group['fields'] = $dimension['fields'];
			}
			$description['categorized_data'][ $key ] = $group;
		}

		foreach ( $catalogue['lists'] as $key => $list ) {
			if ( ! $is_pro && ! empty( $list['pro'] ) ) {
				continue;
			}
			$description['data_tables'][ $key ] = array(
				'label'   => isset( $list['label'] ) ? $list['label'] : $key,
				'columns' => isset( $list['columns'] ) && is_array( $list['columns'] ) ? $list['columns'] : array(),
			);
		}

		// Filters can live under an alias (analytics reads website_traffic filters).
		foreach ( array_unique( array( $entity, $filter_key ) ) as $source ) {
			$source_catalogue = $source === $entity ? $catalogue : WPDAI_Metric_Catalogue::get_entity( $source );
			if ( is_array( $source_catalogue ) ) {
				$description['filters'] = array_merge( $description['filters'], $source_catalogue['filters'] );
			}
		}

		return $description;

	}

	/**
	 * What an agent needs to know about one metric.
	 *
	 * @param string $id     Metric ID.
	 * @param array  $metric Catalogue metric.
	 * @return array
	 */
	private static function describe_metric( $id, array $metric ) {
		$field = array(
			'label'  => $metric['label'],
			'format' => $metric['format'],
			'metric' => $id,
			'good'   => $metric['good'],
		);
		if ( ! empty( $metric['description'] ) ) {
			$field['description'] = $metric['description'];
		}
		if ( ! empty( $metric['formula']['expression'] ) ) {
			// A ratio: recalculate it from its inputs for a different period, never average it.
			$field['formula'] = $metric['formula'];
		} elseif ( ! empty( $metric['aggregate'] ) && 'average' === $metric['aggregate'] ) {
			$field['aggregate'] = 'average';
		}
		if ( ! empty( $metric['hidden'] ) ) {
			$field['deprecated'] = true;
		}
		return $field;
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

}
