<?php
/**
 * Store Health: the fixed Dashboard page.
 *
 * Not a saved report. It reads the data warehouse directly, for the selected period
 * and the period before it, and builds a fixed set of blocks: headline figures,
 * ranked items that need attention, a profit waterfall, one card per report group,
 * the visit-to-order funnel and the products whose profit moved most.
 *
 * Extend it with these filters:
 * - wpd_ai_store_health_insights: add or change "Needs attention" items.
 * - wpd_ai_store_health_areas:    add or change the area cards.
 * - wpd_ai_store_health_data:     change the whole response.
 *
 * @package Alpha Insights
 * @since   6.0.0
 * @author  WPDavies
 * @link    https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Store_Health {

	/**
	 * Cache version. Bump when the response shape changes.
	 */
	const CACHE_VERSION = 3;

	/**
	 * How long a result is cached, in seconds.
	 */
	const CACHE_TTL = 900;

	/**
	 * User meta holding the last date selection.
	 */
	const RANGE_META = 'wpd_ai_store_health_range';

	/**
	 * Severity ranks, highest first.
	 *
	 * @var array<string, int>
	 */
	private static $severity_rank = array(
		'critical' => 3,
		'warning'  => 2,
		'info'     => 1,
	);

	/**
	 * Hook up AJAX.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_wpd_store_health_data', array( __CLASS__, 'ajax_get_data' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_rename_overview_report' ) );
	}

	/**
	 * The old Store Dashboard report stays as an editable report called Store Overview.
	 *
	 * @return void
	 */
	public static function maybe_rename_overview_report() {
		if ( get_option( 'wpd_ai_overview_renamed_5_19' ) ) {
			return;
		}
		$config = get_option( 'wpd_dashboard_config_overview' );
		if ( is_array( $config ) && isset( $config['name'] ) && 'Store Dashboard' === $config['name'] ) {
			$config['name'] = 'Store Overview';
			update_option( 'wpd_dashboard_config_overview', $config, false );
		}
		update_option( 'wpd_ai_overview_renamed_5_19', 1, false );
	}

	/**
	 * Render the page container. The React app fills it.
	 *
	 * @return void
	 */
	public static function render_page() {

		$report_builder = new WPDAI_Report_Builder();
		$report_builder->enqueue_scripts( 'wpd-store-health' );

		$saved = get_user_meta( get_current_user_id(), self::RANGE_META, true );
		$range = self::sanitize_range( is_array( $saved ) ? $saved : array() );

		WPDAI_Whats_New::render();

		// The setup checklist sits outside the app and opens from the Data confidence chip.
		echo '<div id="wpd-store-health-checklist" class="wpd-store-health-checklist" hidden>';
		WPDAI_Setup_Health::render_dashboard_card();
		echo '</div>';

		printf(
			'<div id="wpd-react-dashboard" data-view="store-health" data-range="%s"></div>',
			esc_attr( wp_json_encode( $range ) )
		);

	}

	/**
	 * AJAX: Store Health data for a period.
	 *
	 * @return void
	 */
	public static function ajax_get_data() {

		if ( ! wpdai_verify_ajax_request() ) {
			return;
		}

		$raw   = isset( $_POST['range'] ) && is_string( $_POST['range'] ) ? json_decode( wp_unslash( $_POST['range'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in sanitize_range().
		$range = self::sanitize_range( is_array( $raw ) ? $raw : array() );
		$force = ! empty( $_POST['force'] );

		update_user_meta( get_current_user_id(), self::RANGE_META, $range );
		wpdai_is_interactive_report_request( true );

		try {
			wp_send_json_success( self::get_data( $range, $force ) );
		} catch ( Throwable $e ) {
			wpdai_write_log( 'Store Health failed: ' . $e->getMessage(), 'error' );
			wp_send_json_error( array( 'message' => __( 'Store Health could not be loaded. Please try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
		}

	}

	/**
	 * Keep only the date fields we use.
	 *
	 * @param array $range Raw range.
	 * @return array{date_preset: string|null, date_from: string|null, date_to: string|null, comparison_date_selection: string|null}
	 */
	public static function sanitize_range( array $range ) {

		$date = function ( $value ) {
			$value = is_string( $value ) ? sanitize_text_field( $value ) : '';
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : null;
		};

		$preset     = isset( $range['date_preset'] ) && is_string( $range['date_preset'] ) ? sanitize_key( $range['date_preset'] ) : '';
		$comparison = isset( $range['comparison_date_selection'] ) && is_string( $range['comparison_date_selection'] ) ? sanitize_key( $range['comparison_date_selection'] ) : '';
		$from       = $date( isset( $range['date_from'] ) ? $range['date_from'] : '' );
		$to         = $date( isset( $range['date_to'] ) ? $range['date_to'] : '' );

		if ( 'custom_range' === $preset || '' === $preset ) {
			if ( ! $from || ! $to ) {
				$preset = 'last_30_days';
				$from   = null;
				$to     = null;
			} else {
				$preset = 'custom_range';
			}
		} else {
			$from = null;
			$to   = null;
		}

		// Health is about change, so there is always a comparison, except over all time.
		if ( 'all_time' === $preset ) {
			$comparison = '';
		} elseif ( '' === $comparison ) {
			$comparison = 'previous_period';
		}

		return array(
			'date_preset'               => $preset,
			'date_from'                 => $from,
			'date_to'                   => $to,
			'comparison_date_selection' => '' === $comparison ? null : $comparison,
		);

	}

	/**
	 * Build (or read from cache) the Store Health data.
	 *
	 * @param array $range Sanitized range.
	 * @param bool  $force Skip the cache.
	 * @return array
	 */
	public static function get_data( array $range, $force = false ) {

		$filters = array( 'date_preset' => 'custom_range' === $range['date_preset'] ? null : $range['date_preset'] );
		if ( 'custom_range' === $range['date_preset'] ) {
			$filters['date_from'] = $range['date_from'];
			$filters['date_to']   = $range['date_to'];
		}
		if ( $range['comparison_date_selection'] ) {
			$filters['comparison_date_selection'] = $range['comparison_date_selection'];
		}
		$filters = WPDAI_Report_Builder::calculate_dates_from_presets( $filters );

		if ( 'all_time' === $range['date_preset'] ) {
			$filters['date_from'] = wpdai_get_site_creation_date( WPD_AI_PHP_ISO_DATE );
			$filters['date_to']   = wp_date( 'Y-m-d' );
		}

		$period = array(
			'date_preset'               => $range['date_preset'],
			'comparison_date_selection' => $range['comparison_date_selection'],
			'date_from'                 => isset( $filters['date_from'] ) ? $filters['date_from'] : wp_date( 'Y-m-d', strtotime( '-29 days' ) ),
			'date_to'                   => isset( $filters['date_to'] ) ? $filters['date_to'] : wp_date( 'Y-m-d' ),
			'comparison_date_from'      => ! empty( $filters['comparison_date_from'] ) ? $filters['comparison_date_from'] : null,
			'comparison_date_to'        => ! empty( $filters['comparison_date_to'] ) ? $filters['comparison_date_to'] : null,
		);

		$cache_key = 'wpd_ai_store_health_' . md5( wp_json_encode( array( self::CACHE_VERSION, $period, WPD_AI_PRO, wpdai_get_module_settings() ) ) );
		if ( ! $force ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$cached['cached']     = true;
				$cached['confidence'] = self::get_confidence(); // Cheap, and changes as the checklist is worked through.
				return $cached;
			}
		}

		$memory = WPDAI_Report_Builder::raise_memory_limit_for_report();

		$entities = self::get_entities();
		wpdai_deferred_orders( -1 );
		$current  = self::fetch( $period['date_from'], $period['date_to'], $entities );
		$previous = $period['comparison_date_from']
			? self::fetch( $period['comparison_date_from'], $period['comparison_date_to'], $entities )
			: array( 'data' => array(), 'errors' => array(), 'incomplete' => false );

		WPDAI_Report_Builder::restore_memory_limit( $memory );

		$context = array(
			'period'   => $period,
			'current'  => $current['data'],
			'previous' => $previous['data'],
			'has_previous' => (bool) $period['comparison_date_from'],
			'inventory' => self::get_inventory_summary(),
		);

		$insights = self::get_insights( $context );
		$areas    = self::get_areas( $context, $insights['items'] );

		$data = array(
			'period'       => $period,
			'generated_at' => time(),
			'generated_label' => wp_date( get_option( 'time_format' ) ),
			'cached'       => false,
			'is_pro'       => (bool) WPD_AI_PRO,
			'kpis'         => self::get_kpis( $context ),
			'insights'     => $insights,
			'waterfall'    => self::get_waterfall( $context ),
			'areas'        => $areas,
			'funnel'       => self::get_funnel( $context ),
			'movers'       => self::get_movers( $context ),
			'confidence'   => self::get_confidence(),
			'links'        => array(
				'email_settings' => admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=email' ),
				'products'       => self::report_url( 'products' ),
			),
			'errors'       => array_values( array_unique( array_merge( $current['errors'], $previous['errors'] ) ) ),
			'incomplete'   => $current['incomplete'] || $previous['incomplete'],
			'calculating'  => null,
		);
		$status              = wpdai_report_calculation_status( $data['errors'] );
		$data['errors']      = $status['errors'];
		$data['calculating'] = $status['calculating'];

		$data = apply_filters( 'wpd_ai_store_health_data', $data, $context );

		// Partial results are not cached, so the next load can complete them.
		if ( ! $data['incomplete'] ) {
			set_transient( $cache_key, $data, self::CACHE_TTL );
		}

		return $data;

	}

	/**
	 * Entities the page reads.
	 *
	 * @return string[]
	 */
	private static function get_entities() {
		$entities = array( 'orders', 'customers', 'products', 'store_profit', 'analytics' );
		if ( WPD_AI_PRO && wpdai_is_module_enabled( 'meta_ads' ) ) {
			$entities[] = 'facebook_campaigns';
		}
		if ( WPD_AI_PRO && wpdai_is_module_enabled( 'google_ads' ) ) {
			$entities[] = 'google_campaigns';
		}
		return apply_filters( 'wpd_ai_store_health_entities', $entities );
	}

	/**
	 * One warehouse run.
	 *
	 * @param string   $from     Date from.
	 * @param string   $to       Date to.
	 * @param string[] $entities Entities.
	 * @return array{data: array, errors: string[], incomplete: bool}
	 */
	private static function fetch( $from, $to, array $entities ) {

		$warehouse = wpdai_data_warehouse(
			array(
				'date_from'        => $from,
				'date_to'          => $to,
				// Only the products table is used (for movers); skip the rest.
				'data_table_limit' => array(
					'orders'             => false,
					'customers'          => false,
					'analytics'          => false,
					'store_profit'       => false,
					'facebook_campaigns' => false,
					'google_campaigns'   => false,
					'products'           => 500,
				),
			)
		);
		$data = $warehouse->fetch_data( $entities );

		$result = array(
			'data'       => is_array( $data ) ? $data : array(),
			'errors'     => array_values( array_filter( array_map( 'strval', (array) $warehouse->get_errors() ) ) ),
			'incomplete' => $warehouse->is_incomplete(),
		);
		unset( $warehouse );

		return $result;

	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * A total from an entity.
	 *
	 * @param array  $data   Warehouse data.
	 * @param string $entity Entity.
	 * @param string $key    Totals key.
	 * @return float
	 */
	private static function total( $data, $entity, $key ) {
		return isset( $data[ $entity ]['totals'][ $key ] ) && is_numeric( $data[ $entity ]['totals'][ $key ] ) ? (float) $data[ $entity ]['totals'][ $key ] : 0.0;
	}

	/**
	 * The P&L statement for a period.
	 *
	 * @param array $data Warehouse data.
	 * @return array
	 */
	private static function pnl( $data ) {
		return isset( $data['store_profit']['categorized_data']['profit_loss_statement_data'] ) && is_array( $data['store_profit']['categorized_data']['profit_loss_statement_data'] )
			? $data['store_profit']['categorized_data']['profit_loss_statement_data']
			: array();
	}

	/**
	 * A P&L line as a float.
	 *
	 * @param array  $pnl P&L.
	 * @param string $key Line.
	 * @return float
	 */
	private static function line( $pnl, $key ) {
		if ( ! isset( $pnl[ $key ] ) ) {
			return 0.0;
		}
		return is_array( $pnl[ $key ] ) ? (float) array_sum( array_map( 'floatval', $pnl[ $key ] ) ) : (float) $pnl[ $key ];
	}

	/**
	 * A by-date series as a plain list of values.
	 *
	 * @param array  $data   Warehouse data.
	 * @param string $entity Entity.
	 * @param string $key    data_by_date key.
	 * @return float[]
	 */
	private static function series( $data, $entity, $key ) {
		if ( ! isset( $data[ $entity ]['data_by_date'][ $key ] ) || ! is_array( $data[ $entity ]['data_by_date'][ $key ] ) ) {
			return array();
		}
		$values = array();
		foreach ( $data[ $entity ]['data_by_date'][ $key ] as $value ) {
			$values[] = is_numeric( $value ) ? (float) $value : 0.0;
		}

		// A sparkline needs shape, not every day: average long series down to 60 points.
		$max = 60;
		if ( count( $values ) > $max ) {
			$size    = count( $values ) / $max;
			$reduced = array();
			for ( $i = 0; $i < $max; $i++ ) {
				$chunk     = array_slice( $values, (int) floor( $i * $size ), max( 1, (int) floor( ( $i + 1 ) * $size ) - (int) floor( $i * $size ) ) );
				$reduced[] = $chunk ? array_sum( $chunk ) / count( $chunk ) : 0.0;
			}
			$values = $reduced;
		}

		return array_map(
			function ( $value ) {
				return round( $value, 2 );
			},
			$values
		);
	}

	/**
	 * Safe division.
	 *
	 * @param float $a Numerator.
	 * @param float $b Denominator.
	 * @return float
	 */
	private static function div( $a, $b ) {
		return 0.0 == $b ? 0.0 : $a / $b;
	}

	/**
	 * Percentage change, or null when there is nothing to compare.
	 *
	 * @param float $current  Current.
	 * @param float $previous Previous.
	 * @return float|null
	 */
	private static function change( $current, $previous ) {
		if ( 0.0 == $previous ) {
			return null;
		}
		return ( $current - $previous ) / abs( $previous ) * 100;
	}

	/**
	 * Money as plain text in the store currency.
	 *
	 * @param float $amount   Amount.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	private static function money( $amount, $decimals = 0 ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'decimals' => $decimals ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * A built-in report URL, or Manage Reports when it is not installed.
	 *
	 * @param string $dashboard_id Report slug.
	 * @return string
	 */
	private static function report_url( $dashboard_id ) {
		if ( get_option( 'wpd_dashboard_config_' . $dashboard_id ) ) {
			return WPDAI_Admin_Menu::get_report_url( $dashboard_id );
		}
		return WPDAI_Admin_Menu::get_report_url( 'manage-reports' );
	}

	/**
	 * A metric for the client.
	 *
	 * @param string     $label    Label.
	 * @param float      $value    Current value.
	 * @param float|null $previous Previous value (null: no comparison).
	 * @param string     $format   money|number|percent|ratio|text.
	 * @param string     $good     up|down|neutral.
	 * @return array
	 */
	private static function metric( $label, $value, $previous, $format = 'number', $good = 'up' ) {
		return array(
			'label'    => $label,
			'value'    => is_numeric( $value ) ? round( (float) $value, 4 ) : $value,
			'previous' => null === $previous ? null : round( (float) $previous, 4 ),
			'format'   => $format,
			'good'     => $good,
		);
	}

	/**
	 * A metric for the client that is also in the metric catalogue: which way is good comes from there,
	 * so Store Health and reports always agree.
	 *
	 * @param string     $id       Catalogue metric ID, e.g. orders.total_order_profit.
	 * @param string     $label    Label.
	 * @param float      $value    Current value.
	 * @param float|null $previous Previous value (null: no comparison).
	 * @param string     $format   money|number|percent|ratio|text.
	 * @return array
	 */
	private static function catalogue_metric( $id, $label, $value, $previous, $format = 'number' ) {
		$metric = WPDAI_Metric_Catalogue::get_metric( $id );
		$good   = $metric && isset( $metric['good'] ) ? $metric['good'] : 'up';
		return array_merge( self::metric( $label, $value, $previous, $format, $good ), array( 'metric' => $id ) );
	}

	/**
	 * Shared figures for one period.
	 *
	 * @param array $data Warehouse data.
	 * @return array<string, float>
	 */
	private static function figures( $data ) {

		$pnl         = self::pnl( $data );
		$net_revenue = self::line( $pnl, 'net_revenue' );
		$orders      = self::total( $data, 'orders', 'total_order_count' );
		$ad_spend    = self::total( $data, 'facebook_campaigns', 'campaign_spend' ) + self::total( $data, 'google_campaigns', 'campaign_spend' );

		return array(
			'net_revenue'     => $net_revenue,
			'gross_revenue'   => self::line( $pnl, 'gross_revenue_including_sales_tax_and_refunds' ),
			'refunds'         => abs( self::line( $pnl, 'refunds' ) ),
			'gross_profit'    => self::line( $pnl, 'gross_profit' ),
			'gross_margin'    => self::div( self::line( $pnl, 'gross_profit' ), $net_revenue ) * 100,
			'net_profit'      => self::line( $pnl, 'net_profit_before_income_tax' ),
			'net_margin'      => self::div( self::line( $pnl, 'net_profit_before_income_tax' ), $net_revenue ) * 100,
			'expenses'        => self::line( $pnl, 'total_operating_expenses' ),
			'orders'          => $orders,
			'aov'             => self::div( $net_revenue, $orders ),
			'ad_spend'        => $ad_spend,
			'new_customers'   => self::total( $data, 'customers', 'new_customer_count' ),
			'sessions'        => self::total( $data, 'analytics', 'sessions' ),
			'conversion_rate' => self::total( $data, 'analytics', 'conversion_rate' ),
			'checkout_errors' => self::total( $data, 'analytics', 'checkout_error_count' ),
		);

	}

	/* ------------------------------------------------------------------
	 * Blocks
	 * ------------------------------------------------------------------ */

	/**
	 * Headline figures.
	 *
	 * @param array $context Context.
	 * @return array
	 */
	private static function get_kpis( array $context ) {

		$cur  = self::figures( $context['current'] );
		$prev = $context['has_previous'] ? self::figures( $context['previous'] ) : null;
		$p    = function ( $key ) use ( $prev ) {
			return null === $prev ? null : $prev[ $key ];
		};
		$data = $context['current'];

		$kpis = array(
			array_merge(
				self::catalogue_metric( 'orders.total_order_revenue_ex_tax', __( 'Net revenue', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['net_revenue'], $p( 'net_revenue' ), 'money' ),
				array( 'key' => 'net_revenue', 'series' => self::series( $data, 'orders', 'revenue_excluding_tax_by_date' ) )
			),
			array_merge(
				self::catalogue_metric( 'orders.total_order_profit', __( 'Gross profit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['gross_profit'], $p( 'gross_profit' ), 'money' ),
				array(
					'key'    => 'gross_profit',
					'series' => self::series( $data, 'orders', 'profit_by_date' ),
					'extra'  => self::catalogue_metric( 'orders.average_order_margin', __( 'margin', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['gross_margin'], $p( 'gross_margin' ), 'percent' ),
				)
			),
			array_merge(
				self::catalogue_metric( 'store_profit.total_store_profit', __( 'Net profit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['net_profit'], $p( 'net_profit' ), 'money' ),
				array(
					'key'       => 'net_profit',
					'sublabel'  => __( 'after expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'highlight' => true,
					'series'    => self::series( $data, 'store_profit', 'store_profit_by_date' ),
				)
			),
			array_merge(
				self::catalogue_metric( 'orders.total_order_count', __( 'Orders', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['orders'], $p( 'orders' ), 'number' ),
				array( 'key' => 'orders', 'series' => self::series( $data, 'orders', 'order_count_by_date' ) )
			),
			array_merge(
				self::catalogue_metric( 'orders.average_order_revenue', __( 'Average order value', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['aov'], $p( 'aov' ), 'money' ),
				array( 'key' => 'aov', 'series' => self::series( $data, 'orders', 'average_order_value_by_date' ) )
			),
		);

		return $kpis;

	}

	/**
	 * Revenue to net profit, using the P&L lines.
	 *
	 * @param array $context Context.
	 * @return array
	 */
	private static function get_waterfall( array $context ) {

		$pnl          = self::pnl( $context['current'] );
		$net_revenue  = self::line( $pnl, 'net_revenue' );
		$gross_profit = self::line( $pnl, 'gross_profit' );
		$net_profit   = self::line( $pnl, 'net_profit_before_income_tax' );
		$cogs         = self::line( $pnl, 'cost_of_goods_sold' );
		$shipping     = self::line( $pnl, 'shipping_expenses' );
		$fees         = self::line( $pnl, 'payment_gateway_costs' );
		$other        = $net_revenue - $gross_profit - $cogs - $shipping - $fees; // Custom order costs and refund adjustments, so the rows always add up.

		$rows = array(
			array( 'key' => 'net_revenue', 'label' => __( 'Net revenue', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => $net_revenue, 'type' => 'total' ),
			array( 'key' => 'cogs', 'label' => __( 'Cost of goods', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => -$cogs, 'type' => 'cost' ),
			array( 'key' => 'shipping', 'label' => __( 'Shipping', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => -$shipping, 'type' => 'cost' ),
			array( 'key' => 'fees', 'label' => __( 'Payment fees', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => -$fees, 'type' => 'cost' ),
		);
		if ( abs( $other ) >= 0.5 ) {
			$rows[] = array( 'key' => 'other_order_costs', 'label' => __( 'Other order costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => -$other, 'type' => 'cost' );
		}
		$rows[] = array( 'key' => 'gross_profit', 'label' => __( 'Gross profit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => $gross_profit, 'type' => 'subtotal' );

		// Operating expenses: the three largest types, then the rest.
		$expenses = isset( $pnl['operating_expense_breakdown'] ) && is_array( $pnl['operating_expense_breakdown'] ) ? array_map( 'floatval', $pnl['operating_expense_breakdown'] ) : array();
		arsort( $expenses );
		$shown = array_slice( $expenses, 0, 3, true );
		$rest  = array_sum( array_slice( $expenses, 3, null, true ) );
		foreach ( $shown as $label => $amount ) {
			$rows[] = array( 'key' => 'expense_' . sanitize_key( $label ), 'label' => (string) $label, 'value' => -$amount, 'type' => 'expense' );
		}
		$unlisted = self::line( $pnl, 'total_operating_expenses' ) - array_sum( $shown );
		if ( abs( $unlisted ) >= 0.5 || $rest ) {
			$rows[] = array( 'key' => 'expense_other', 'label' => empty( $shown ) ? __( 'Expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'Other expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => -$unlisted, 'type' => 'expense' );
		}
		$rows[] = array( 'key' => 'net_profit', 'label' => __( 'Net profit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'value' => $net_profit, 'type' => 'total' );

		// Drop empty cost rows.
		$rows = array_values(
			array_filter(
				$rows,
				function ( $row ) {
					return in_array( $row['type'], array( 'total', 'subtotal' ), true ) || abs( $row['value'] ) >= 0.5;
				}
			)
		);

		$previous_pnl = self::pnl( $context['previous'] );
		$previous_rev = self::line( $previous_pnl, 'net_revenue' );

		return array(
			'rows'               => $rows,
			'kept_per_dollar'    => self::div( $net_profit, $net_revenue ),
			'previous_kept'      => $context['has_previous'] && $previous_rev ? self::div( self::line( $previous_pnl, 'net_profit_before_income_tax' ), $previous_rev ) : null,
			'url'                => self::report_url( 'profit-loss-statement' ),
		);

	}

	/**
	 * Visit-to-order funnel.
	 *
	 * @param array $context Context.
	 * @return array
	 */
	private static function get_funnel( array $context ) {

		$steps = array(
			'sessions'              => __( 'Sessions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'product_page_views'    => __( 'Viewed a product', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'add_to_carts'          => __( 'Added to cart', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'initiate_checkouts'    => __( 'Started checkout', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'transactions_complete' => __( 'Ordered', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		);

		$read = function ( $data ) {
			return isset( $data['analytics']['categorized_data']['conversion_funnel_summary'] ) && is_array( $data['analytics']['categorized_data']['conversion_funnel_summary'] )
				? $data['analytics']['categorized_data']['conversion_funnel_summary']
				: array();
		};
		$cur  = $read( $context['current'] );
		$prev = $read( $context['previous'] );

		$rows = array();
		foreach ( $steps as $key => $label ) {
			$rows[] = array(
				'key'              => $key,
				'label'            => $label,
				'count'            => isset( $cur[ $key ]['count'] ) ? (int) $cur[ $key ]['count'] : 0,
				'percent'          => isset( $cur[ $key ]['percent'] ) ? round( (float) $cur[ $key ]['percent'], 2 ) : 0,
				'previous_count'   => $context['has_previous'] && isset( $prev[ $key ]['count'] ) ? (int) $prev[ $key ]['count'] : null,
				'previous_percent' => $context['has_previous'] && isset( $prev[ $key ]['percent'] ) ? round( (float) $prev[ $key ]['percent'], 2 ) : null,
			);
		}

		return array(
			'steps'   => $rows,
			'enabled' => self::tracking_enabled(),
			'url'     => self::report_url( 'analytics-overview' ),
		);

	}

	/**
	 * Products whose profit changed most.
	 *
	 * @param array $context Context.
	 * @param int   $limit   Rows.
	 * @return array
	 */
	private static function get_movers( array $context, $limit = 5 ) {

		$read = function ( $data ) {
			$rows = isset( $data['products']['data_table']['products'] ) && is_array( $data['products']['data_table']['products'] ) ? $data['products']['data_table']['products'] : array();
			$out  = array();
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || empty( $row['product_id'] ) ) {
					continue;
				}
				$out[ (int) $row['product_id'] ] = $row;
			}
			return $out;
		};

		$cur   = $read( $context['current'] );
		$prev  = $read( $context['previous'] );
		$rows  = array();
		$limit_rows = 500; // Products table limit in fetch(). A full table may leave products out.
		$cur_full   = count( $cur ) >= $limit_rows;
		$prev_full  = count( $prev ) >= $limit_rows;

		foreach ( array_unique( array_merge( array_keys( $cur ), array_keys( $prev ) ) ) as $id ) {
			$c       = isset( $cur[ $id ] ) ? $cur[ $id ] : null;
			$p       = isset( $prev[ $id ] ) ? $prev[ $id ] : null;
			// Missing from a full table means "not in the top rows", not "no sales".
			if ( ( ! $c && $cur_full ) || ( ! $p && $prev_full && $context['has_previous'] ) ) {
				continue;
			}
			$profit  = $c ? (float) $c['total_product_profit'] : 0.0;
			$before  = $p ? (float) $p['total_product_profit'] : 0.0;
			$source  = $c ? $c : $p;
			$rows[]  = array(
				'product_id'      => $id,
				'name'            => isset( $source['product_name'] ) ? wp_strip_all_tags( (string) $source['product_name'] ) : '#' . $id,
				'url'             => get_edit_post_link( ! empty( $source['parent_id'] ) ? (int) $source['parent_id'] : $id, 'raw' ),
				'profit'          => round( $profit, 2 ),
				'previous_profit' => $context['has_previous'] ? round( $before, 2 ) : null,
				'change'          => round( $profit - $before, 2 ),
				'margin'          => $c && isset( $c['average_margin'] ) ? (float) $c['average_margin'] : null,
				'quantity'        => $c ? (float) $c['total_quantity_sold'] : 0,
			);
		}

		if ( $context['has_previous'] ) {
			usort(
				$rows,
				function ( $a, $b ) {
					return abs( $b['change'] ) <=> abs( $a['change'] );
				}
			);
		} else {
			usort(
				$rows,
				function ( $a, $b ) {
					return $b['profit'] <=> $a['profit'];
				}
			);
		}

		return array_slice( array_values( array_filter( $rows, function ( $row ) { return 0.0 != $row['change'] || 0.0 != $row['profit']; } ) ), 0, $limit );

	}

	/**
	 * How many setup checks are done.
	 *
	 * @return array{done: int, total: int}
	 */
	private static function get_confidence() {
		$checks    = WPDAI_Setup_Health::get_checks();
		$dismissed = WPDAI_Setup_Health::get_dismissed();
		$done      = 0;
		foreach ( $checks as $check ) {
			if ( 'good' === $check['status'] || WPDAI_Setup_Health::is_dismissed( $check, $dismissed ) ) {
				$done++;
			}
		}
		return array(
			'done'  => $done,
			'total' => count( $checks ),
		);
	}

	/**
	 * Whether website tracking is on.
	 *
	 * @return bool
	 */
	private static function tracking_enabled() {
		$analytics = function_exists( 'wpdai_get_analytics_settings' ) ? wpdai_get_analytics_settings() : array();
		return ! empty( $analytics['enable_woocommerce_analytics'] );
	}

	/**
	 * Stock Planner summary, when the Inventory module is on.
	 *
	 * @return array|null
	 */
	private static function get_inventory_summary() {
		if ( ! WPD_AI_PRO || ! wpdai_is_module_enabled( 'inventory' ) || ! class_exists( 'WPDAI_Stock_Planner' ) || ! method_exists( 'WPDAI_Stock_Planner', 'get_health_summary' ) ) {
			return null;
		}
		try {
			return WPDAI_Stock_Planner::get_health_summary();
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/* ------------------------------------------------------------------
	 * Needs attention
	 * ------------------------------------------------------------------ */

	/**
	 * Run the rules and rank what they find.
	 *
	 * @param array $context Context.
	 * @return array{items: array, checks: int}
	 */
	private static function get_insights( array $context ) {

		$cur   = self::figures( $context['current'] );
		$prev  = $context['has_previous'] ? self::figures( $context['previous'] ) : null;
		$items = array();
		$checks = 0;

		$add = function ( $item ) use ( &$items ) {
			if ( $item ) {
				$items[] = wp_parse_args(
					$item,
					array(
						'id'           => '',
						'area'         => 'sales',
						'severity'     => 'warning',
						'title'        => '',
						'text'         => '',
						'action_label' => '',
						'action_url'   => '',
						'impact'       => 0,
					)
				);
			}
		};

		// 1. A loss for the period.
		$checks++;
		if ( $cur['net_revenue'] > 0 && $cur['net_profit'] < 0 ) {
			$add(
				array(
					'id'           => 'net_loss',
					'severity'     => 'critical',
					/* translators: %s: amount lost */
					'title'        => sprintf( __( 'You made a loss of %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::money( abs( $cur['net_profit'] ) ) ),
					'text'         => __( 'Costs and expenses were more than revenue this period. The waterfall shows where the money went.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_label' => __( 'Open Profit & Loss', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_url'   => self::report_url( 'profit-loss-statement' ),
					'impact'       => abs( $cur['net_profit'] ),
				)
			);
		}

		// 2. Ad platforms below break-even.
		$platforms = array(
			'facebook_campaigns' => array( 'label' => __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'source' => __( 'reported by Meta', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'report' => 'facebook' ),
			'google_campaigns'   => array( 'label' => __( 'Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'source' => __( 'reported by Google', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'report' => 'google-ads' ),
		);
		$break_even = $cur['gross_margin'] > 0 ? 100 / $cur['gross_margin'] : 0;
		$min_spend  = (float) apply_filters( 'wpd_ai_store_health_min_ad_spend', 50 );
		foreach ( $platforms as $entity => $platform ) {
			if ( ! isset( $context['current'][ $entity ] ) ) {
				continue;
			}
			$checks++;
			$spend = self::total( $context['current'], $entity, 'campaign_spend' );
			if ( $spend < $min_spend || $break_even <= 0 ) {
				continue;
			}
			$tracked = self::total( $context['current'], $entity, 'campaign_order_count' ) > 0;
			$roas    = $tracked ? self::total( $context['current'], $entity, 'campaign_revenue_roas' ) : self::total( $context['current'], $entity, 'campaign_api_roas' );
			if ( $roas >= $break_even ) {
				continue;
			}
			$text = sprintf(
				/* translators: 1: ROAS, 2: where the ROAS comes from, 3: break-even ROAS, 4: gross margin, 5: spend */
				__( 'ROAS %1$s (%2$s) against a break-even of %3$s at your %4$s gross margin. You spent %5$s this period.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				number_format_i18n( $roas, 2 ),
				$tracked ? __( 'tracked orders', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : $platform['source'],
				number_format_i18n( $break_even, 2 ),
				number_format_i18n( $cur['gross_margin'], 1 ) . '%',
				self::money( $spend )
			);
			$add(
				array(
					'id'           => 'ads_below_break_even_' . $entity,
					'area'         => 'marketing',
					'severity'     => $roas < $break_even * 0.75 ? 'critical' : 'warning',
					/* translators: %s: ad platform */
					'title'        => sprintf( __( '%s is spending below break-even', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $platform['label'] ),
					'text'         => $text,
					'action_label' => __( 'View campaigns', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_url'   => self::report_url( $platform['report'] ),
					'impact'       => $spend * ( 1 - $roas / $break_even ),
				)
			);
		}

		// 3. Gross margin fell, and the cost that caused it.
		if ( $prev && $prev['net_revenue'] > 0 && $cur['net_revenue'] > 0 ) {
			$checks++;
			$drop = $cur['gross_margin'] - $prev['gross_margin'];
			if ( $drop <= -2 ) {
				$text  = '';
				$pnl_c = self::pnl( $context['current'] );
				$pnl_p = self::pnl( $context['previous'] );
				$costs = array(
					'cost_of_goods_sold'    => __( 'Cost of goods', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'shipping_expenses'     => __( 'Shipping costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'payment_gateway_costs' => __( 'Payment fees', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'custom_order_cost_data' => __( 'Other order costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				);
				$worst = null;
				foreach ( $costs as $key => $label ) {
					$now    = self::div( self::line( $pnl_c, $key ), $cur['net_revenue'] ) * 100;
					$before = self::div( self::line( $pnl_p, $key ), $prev['net_revenue'] ) * 100;
					if ( null === $worst || ( $now - $before ) > $worst['rise'] ) {
						$worst = array( 'label' => $label, 'now' => $now, 'before' => $before, 'rise' => $now - $before );
					}
				}
				if ( $worst && $worst['rise'] > 0.5 ) {
					/* translators: 1: cost type, 2: old share of revenue, 3: new share of revenue */
					$text = sprintf( __( '%1$s went from %2$s to %3$s of revenue.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $worst['label'], number_format_i18n( $worst['before'], 1 ) . '%', number_format_i18n( $worst['now'], 1 ) . '%' );
				} else {
					$text = __( 'Discounts, product mix or costs have pushed margin down.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
				}
				$add(
					array(
						'id'           => 'margin_drop',
						'severity'     => $drop <= -5 ? 'critical' : 'warning',
						/* translators: %s: percentage points */
						'title'        => sprintf( __( 'Gross margin fell %s points', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), number_format_i18n( abs( $drop ), 1 ) ),
						'text'         => $text,
						'action_label' => __( 'See costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => self::report_url( 'profit-loss-statement' ),
						'impact'       => abs( $drop ) / 100 * $cur['net_revenue'],
					)
				);
			}
		}

		// 4. Revenue fell sharply.
		if ( $prev && $prev['net_revenue'] > 0 ) {
			$checks++;
			$change = self::change( $cur['net_revenue'], $prev['net_revenue'] );
			if ( null !== $change && $change <= -20 ) {
				$orders = self::change( $cur['orders'], $prev['orders'] );
				$aov    = self::change( $cur['aov'], $prev['aov'] );
				$add(
					array(
						'id'           => 'revenue_drop',
						'severity'     => $change <= -40 ? 'critical' : 'warning',
						/* translators: %s: percent */
						'title'        => sprintf( __( 'Revenue is down %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), number_format_i18n( abs( $change ), 1 ) . '%' ),
						'text'         => sprintf(
							/* translators: 1: order count change, 2: average order value change */
							__( 'Orders changed %1$s and average order value changed %2$s on the previous period.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
							null === $orders ? '–' : self::signed_percent( $orders ),
							null === $aov ? '–' : self::signed_percent( $aov )
						),
						'action_label' => __( 'Open sales report', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => self::report_url( 'orders' ),
						'impact'       => $prev['net_revenue'] - $cur['net_revenue'],
					)
				);
			}
		}

		// 5. Products sold below cost.
		$checks++;
		$losers = array();
		$rows   = isset( $context['current']['products']['data_table']['products'] ) && is_array( $context['current']['products']['data_table']['products'] ) ? $context['current']['products']['data_table']['products'] : array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['total_product_profit'] ) && (float) $row['total_product_profit'] < 0 && ! empty( $row['total_quantity_sold'] ) ) {
				$losers[] = $row;
			}
		}
		if ( $losers ) {
			usort( $losers, function ( $a, $b ) { return (float) $a['total_product_profit'] <=> (float) $b['total_product_profit']; } );
			$names = wp_list_pluck( array_slice( $losers, 0, 3 ), 'product_name' );
			$lost  = abs( array_sum( array_map( 'floatval', wp_list_pluck( $losers, 'total_product_profit' ) ) ) );
			$add(
				array(
					'id'           => 'sold_below_cost',
					'area'         => 'products',
					'severity'     => 'warning',
					/* translators: %d: number of products */
					'title'        => sprintf( _n( '%d product sold below cost', '%d products sold below cost', count( $losers ), 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), count( $losers ) ),
					/* translators: 1: product names, 2: amount lost */
					'text'         => sprintf( __( '%1$s. Together they lost %2$s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), implode( ', ', array_map( 'wp_strip_all_tags', $names ) ), self::money( $lost ) ),
					'action_label' => __( 'View products', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_url'   => self::report_url( 'products' ),
					'impact'       => $lost,
				)
			);
		}

		// 6. Stock running out.
		if ( $context['inventory'] ) {
			$checks++;
			$counts  = $context['inventory']['counts'];
			$urgent  = (int) ( $counts['critical'] ?? 0 ) + (int) ( $counts['overdue'] ?? 0 );
			$soon    = (int) ( $counts['due_soon'] ?? 0 );
			if ( $urgent + $soon > 0 ) {
				$names = wp_list_pluck( $context['inventory']['urgent'], 'name' );
				$add(
					array(
						'id'           => 'stock_running_out',
						'area'         => 'inventory',
						'severity'     => $urgent ? 'critical' : 'warning',
						'title'        => $urgent
							/* translators: %d: number of products */
							? sprintf( _n( '%d product needs reordering now', '%d products need reordering now', $urgent, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $urgent )
							/* translators: %d: number of products */
							: sprintf( _n( '%d product is due for reorder soon', '%d products are due for reorder soon', $soon, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $soon ),
						/* translators: %s: product names */
						'text'         => $names ? sprintf( __( '%s. Reorder before your supplier lead time runs out.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), implode( ', ', array_map( 'wp_strip_all_tags', $names ) ) ) : '',
						'action_label' => __( 'Plan stock', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$inventory_slug . '&subpage=stock-planner' ),
						'impact'       => ( $urgent * 2 + $soon ) * max( 1, $cur['aov'] ),
					)
				);
			}
		}

		// 7. Conversion rate fell.
		if ( $prev && $cur['sessions'] >= 500 && $prev['conversion_rate'] > 0 ) {
			$checks++;
			$change = self::change( $cur['conversion_rate'], $prev['conversion_rate'] );
			if ( null !== $change && $change <= -15 ) {
				$add(
					array(
						'id'           => 'conversion_drop',
						'area'         => 'website',
						'severity'     => 'warning',
						/* translators: %s: percent */
						'title'        => sprintf( __( 'Conversion rate is down %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), number_format_i18n( abs( $change ), 0 ) . '%' ),
						/* translators: 1: previous rate, 2: current rate */
						'text'         => sprintf( __( 'From %1$s to %2$s of sessions. The funnel below shows which step slipped.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), number_format_i18n( $prev['conversion_rate'], 2 ) . '%', number_format_i18n( $cur['conversion_rate'], 2 ) . '%' ),
						'action_label' => __( 'Open website report', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => self::report_url( 'analytics-overview' ),
						'impact'       => abs( $change ) / 100 * $cur['net_revenue'],
					)
				);
			}
		}

		// 8. Checkout errors rose.
		if ( self::tracking_enabled() ) {
			$checks++;
			$before = $prev ? $prev['checkout_errors'] : 0;
			$checkouts = self::total( $context['current'], 'analytics', 'initiate_checkouts' );
			// With a comparison: errors rose by half. Without one: more than 2% of checkouts hit an error.
			$rising    = $prev ? $cur['checkout_errors'] >= $before * 1.5 : self::div( $cur['checkout_errors'], $checkouts ) >= 0.02;
			if ( $cur['checkout_errors'] >= 10 && $rising ) {
				$add(
					array(
						'id'           => 'checkout_errors',
						'area'         => 'website',
						'severity'     => 'warning',
						/* translators: %d: number of errors */
						'title'        => sprintf( __( '%d checkout errors', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['checkout_errors'] ),
						'text'         => $prev
							/* translators: %d: previous number of errors */
							? sprintf( __( 'Up from %d in the previous period. Customers who hit an error often leave.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $before )
							: __( 'Customers who hit an error often leave.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_label' => __( 'See errors', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => self::report_url( 'ecommerce-activity' ),
						'impact'       => $cur['checkout_errors'] * max( 1, $cur['aov'] ) * 0.2,
					)
				);
			}
		}

		// 9. Refunds are high.
		if ( $cur['gross_revenue'] > 0 ) {
			$checks++;
			$rate   = $cur['refunds'] / $cur['gross_revenue'] * 100;
			$before = $prev && $prev['gross_revenue'] > 0 ? $prev['refunds'] / $prev['gross_revenue'] * 100 : null;
			if ( $rate >= 5 || ( null !== $before && $rate - $before >= 2 ) ) {
				$add(
					array(
						'id'           => 'refunds_high',
						'severity'     => $rate >= 10 ? 'critical' : 'warning',
						/* translators: %s: refund rate */
						'title'        => sprintf( __( 'Refunds are %s of revenue', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), number_format_i18n( $rate, 1 ) . '%' ),
						'text'         => null !== $before
							/* translators: 1: amount refunded, 2: previous refund rate */
							? sprintf( __( '%1$s refunded, against %2$s of revenue in the previous period.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::money( $cur['refunds'] ), number_format_i18n( $before, 1 ) . '%' )
							/* translators: %s: amount refunded */
							: sprintf( __( '%s refunded this period.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::money( $cur['refunds'] ) ),
						'action_label' => __( 'View refunds', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => self::report_url( 'refunds' ),
						'impact'       => $cur['refunds'],
					)
				);
			}
		}

		// 10. Profit is estimated for products with no cost price.
		$checks++;
		$coverage = WPDAI_Setup_Health::get_cost_coverage();
		if ( is_array( $coverage ) && ! empty( $coverage['missing'] ) ) {
			$add(
				array(
					'id'           => 'missing_costs',
					'area'         => 'products',
					'severity'     => 'info',
					/* translators: %d: number of products */
					'title'        => sprintf( _n( 'Profit is estimated for %d product', 'Profit is estimated for %d products', (int) $coverage['missing'], 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), (int) $coverage['missing'] ),
					/* translators: %d: number of days */
					'text'         => sprintf( __( 'They sold in the last %d days with no cost price. Adding real costs makes every figure here exact.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), (int) $coverage['days'] ),
					'action_label' => __( 'Add costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_url'   => admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$cost_of_goods_slug ),
					'impact'       => 0,
				)
			);
		}

		/**
		 * Filter: wpd_ai_store_health_insights
		 *
		 * Add, change or remove "Needs attention" items. Each item:
		 * id, area (sales|products|customers|marketing|website|inventory), severity (critical|warning|info),
		 * title, text, action_label, action_url, impact (a money value used to rank items of equal severity).
		 *
		 * @param array $items   Items found.
		 * @param array $context period, current and previous warehouse data, inventory summary.
		 */
		$items = apply_filters( 'wpd_ai_store_health_insights', $items, $context );
		$items = array_values( array_filter( (array) $items, function ( $item ) { return is_array( $item ) && ! empty( $item['title'] ); } ) );

		usort(
			$items,
			function ( $a, $b ) {
				$sa = isset( self::$severity_rank[ $a['severity'] ] ) ? self::$severity_rank[ $a['severity'] ] : 0;
				$sb = isset( self::$severity_rank[ $b['severity'] ] ) ? self::$severity_rank[ $b['severity'] ] : 0;
				if ( $sa !== $sb ) {
					return $sb - $sa;
				}
				return (float) $b['impact'] <=> (float) $a['impact'];
			}
		);

		return array(
			'items'  => $items,
			'checks' => (int) apply_filters( 'wpd_ai_store_health_check_count', max( $checks, count( $items ) ), $context ),
		);

	}

	/**
	 * A percent with its sign.
	 *
	 * @param float $value Percent.
	 * @return string
	 */
	private static function signed_percent( $value ) {
		return ( $value > 0 ? '+' : '' ) . number_format_i18n( $value, 1 ) . '%';
	}

	/* ------------------------------------------------------------------
	 * Health by area
	 * ------------------------------------------------------------------ */

	/**
	 * One card per report group, plus Inventory.
	 *
	 * @param array $context  Context.
	 * @param array $insights Ranked insights.
	 * @return array
	 */
	private static function get_areas( array $context, array $insights ) {

		$c    = $context['current'];
		$p    = $context['previous'];
		$has  = $context['has_previous'];
		$cur  = self::figures( $c );
		$prev = $has ? self::figures( $p ) : null;
		$pv   = function ( $value ) use ( $has ) {
			return $has ? $value : null;
		};
		$groups = wpdai_get_report_categories();

		// Share of product revenue from the five best sellers.
		$top_share = function ( $data ) {
			$rows = isset( $data['products']['data_table']['products'] ) && is_array( $data['products']['data_table']['products'] ) ? $data['products']['data_table']['products'] : array();
			$revenue = array_map( function ( $row ) { return is_array( $row ) && isset( $row['total_product_revenue_excluding_tax'] ) ? (float) $row['total_product_revenue_excluding_tax'] : 0; }, $rows );
			rsort( $revenue );
			$total = self::total( $data, 'products', 'total_product_revenue_excluding_tax' );
			return self::div( array_sum( array_slice( $revenue, 0, 5 ) ), $total ) * 100;
		};

		$refund_rate = function ( $figures ) {
			return $figures ? self::div( $figures['refunds'], $figures['gross_revenue'] ) * 100 : null;
		};

		$areas = array();

		$areas['sales'] = array(
			'label'   => isset( $groups['sales'] ) ? $groups['sales'] : __( 'Sales & Profit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'url'     => self::report_url( 'profit-loss-statement' ),
			'metrics' => array(
				self::catalogue_metric( 'store_profit.average_store_margin', __( 'Net margin', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['net_margin'], $prev ? $prev['net_margin'] : null, 'percent' ),
				self::catalogue_metric( 'refunds.refund_percent_of_revenue', __( 'Refund rate', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $refund_rate( $cur ), $refund_rate( $prev ), 'percent' ),
				self::catalogue_metric( 'orders.discounted_order_percent', __( 'Discounted orders', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::total( $c, 'orders', 'discounted_order_percent' ), $pv( self::total( $p, 'orders', 'discounted_order_percent' ) ), 'percent' ),
			),
		);

		$areas['products'] = array(
			'label'   => isset( $groups['products'] ) ? $groups['products'] : __( 'Products', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'url'     => self::report_url( 'products' ),
			'metrics' => array(
				self::catalogue_metric( 'products.total_qty_sold', __( 'Units sold', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::total( $c, 'products', 'total_qty_sold' ), $pv( self::total( $p, 'products', 'total_qty_sold' ) ), 'number' ),
				self::catalogue_metric( 'products.average_product_margin', __( 'Product margin', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::total( $c, 'products', 'average_product_margin' ), $pv( self::total( $p, 'products', 'average_product_margin' ) ), 'percent' ),
				self::metric( __( 'Top 5 share', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $top_share( $c ), $has ? $top_share( $p ) : null, 'percent', 'neutral' ),
			),
		);

		$areas['customers'] = array(
			'label'   => isset( $groups['customers'] ) ? $groups['customers'] : __( 'Customers', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'url'     => self::report_url( 'customers' ),
			'metrics' => array(
				self::catalogue_metric( 'customers.new_customer_count', __( 'New customers', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['new_customers'], $prev ? $prev['new_customers'] : null, 'number' ),
				self::catalogue_metric( 'customers.returning_customer_percentage', __( 'Returning', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::total( $c, 'customers', 'returning_customer_percentage' ), $pv( self::total( $p, 'customers', 'returning_customer_percentage' ) ), 'percent' ),
				self::catalogue_metric( 'customers.average_customer_value_profit', __( 'Profit per customer', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::total( $c, 'customers', 'average_customer_value_profit' ), $pv( self::total( $p, 'customers', 'average_customer_value_profit' ) ), 'money' ),
			),
		);

		// Marketing: Pro only.
		$ads_on = WPD_AI_PRO && ( wpdai_is_module_enabled( 'meta_ads' ) || wpdai_is_module_enabled( 'google_ads' ) );
		$areas['marketing'] = array(
			'label'   => isset( $groups['marketing'] ) ? $groups['marketing'] : __( 'Marketing', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'url'     => self::report_url( wpdai_is_module_enabled( 'meta_ads' ) ? 'facebook' : ( wpdai_is_module_enabled( 'google_ads' ) ? 'google-ads' : 'acquisitions' ) ),
			'locked'  => ! WPD_AI_PRO,
			'metrics' => array(
				self::catalogue_metric( 'facebook_campaigns.campaign_spend', __( 'Ad spend', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['ad_spend'], $prev ? $prev['ad_spend'] : null, 'money' ),
				self::metric( __( 'Blended ROAS', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::div( $cur['net_revenue'], $cur['ad_spend'] ), $prev ? self::div( $prev['net_revenue'], $prev['ad_spend'] ) : null, 'ratio' ),
				self::catalogue_metric( 'facebook_campaigns.cost_per_new_customer', __( 'Cost per new customer', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), self::div( $cur['ad_spend'], $cur['new_customers'] ), $prev ? self::div( $prev['ad_spend'], $prev['new_customers'] ) : null, 'money' ),
			),
		);
		if ( $ads_on && $cur['ad_spend'] <= 0 ) {
			$areas['marketing']['empty'] = __( 'No ad spend recorded this period.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		} elseif ( WPD_AI_PRO && ! $ads_on ) {
			$areas['marketing']['empty'] = __( 'Turn on the Meta Ads or Google Ads module to see ad performance.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
			$areas['marketing']['url']   = admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=integrations' );
			$areas['marketing']['url_label'] = __( 'Open Modules', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		$areas['website'] = array(
			'label'   => isset( $groups['website'] ) ? $groups['website'] : __( 'Website', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'url'     => self::report_url( 'analytics-overview' ),
			'metrics' => array(
				self::catalogue_metric( 'analytics.sessions', __( 'Sessions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['sessions'], $prev ? $prev['sessions'] : null, 'number' ),
				self::catalogue_metric( 'analytics.conversion_rate', __( 'Conversion rate', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['conversion_rate'], $prev ? $prev['conversion_rate'] : null, 'percent' ),
				self::catalogue_metric( 'analytics.checkout_error_count', __( 'Checkout errors', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $cur['checkout_errors'], $prev ? $prev['checkout_errors'] : null, 'number' ),
			),
		);
		if ( ! self::tracking_enabled() ) {
			$areas['website']['empty']     = __( 'Website tracking is off.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
			$areas['website']['url']       = admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=tracking' );
			$areas['website']['url_label'] = __( 'Turn on tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		// Inventory: a snapshot, so no change figures. Locked in free; hidden in Pro when the module is off.
		if ( ! WPD_AI_PRO || $context['inventory'] ) {
			$counts = $context['inventory'] ? $context['inventory']['counts'] : array();
			$areas['inventory'] = array(
				'label'   => __( 'Inventory', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'tag'     => __( 'module', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'url'     => admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$inventory_slug . '&subpage=stock-planner' ),
				'locked'  => ! WPD_AI_PRO,
				'metrics' => array(
					self::metric( __( 'Reorder now', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), (int) ( $counts['critical'] ?? 0 ) + (int) ( $counts['overdue'] ?? 0 ), null, 'number', 'down' ),
					self::metric( __( 'Due soon', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), (int) ( $counts['due_soon'] ?? 0 ), null, 'number', 'down' ),
					self::metric( __( 'Products tracked', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $context['inventory'] ? $context['inventory']['sku_count'] : 0, null, 'number', 'neutral' ),
				),
			);
		}

		// Status and summary line from the insights in each area.
		foreach ( $areas as $key => &$area ) {
			$area['key']      = $key;
			$area['status']   = 'healthy';
			$area['summary']  = '';
			$area['url_label'] = isset( $area['url_label'] ) ? $area['url_label'] : __( 'View reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
			if ( ! empty( $area['locked'] ) ) {
				$area['status']  = 'locked';
				$area['summary'] = __( 'Available in Alpha Insights Pro.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
				continue;
			}
			if ( ! empty( $area['empty'] ) ) {
				$area['status']  = 'none';
				$area['summary'] = $area['empty'];
				continue;
			}
			foreach ( $insights as $insight ) {
				if ( $insight['area'] !== $key || 'info' === $insight['severity'] ) {
					continue;
				}
				$area['status']  = 'critical' === $insight['severity'] ? 'act' : 'watch';
				$area['summary'] = $insight['title'];
				break;
			}
			if ( '' === $area['summary'] ) {
				$area['summary'] = self::area_default_summary( $area, $has );
			}
		}
		unset( $area );

		/**
		 * Filter: wpd_ai_store_health_areas
		 *
		 * Each area: key, label, status (healthy|watch|act|none|locked), summary, url, url_label,
		 * metrics (label, value, previous, format, good), optional tag and locked.
		 *
		 * @param array $areas   Areas keyed by area key.
		 * @param array $context Context.
		 */
		$areas = apply_filters( 'wpd_ai_store_health_areas', $areas, $context, $insights );

		return array_values( $areas );

	}

	/**
	 * A plain summary when nothing is flagged in an area.
	 *
	 * @param array $area Area.
	 * @param bool  $has  Has a comparison period.
	 * @return string
	 */
	private static function area_default_summary( array $area, $has ) {

		$first = $area['metrics'][0];
		if ( ! $has || null === $first['previous'] ) {
			return __( 'Nothing needs your attention here.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		$label = function_exists( 'mb_strtolower' ) ? mb_strtolower( $first['label'] ) : strtolower( $first['label'] );
		if ( 'percent' === $first['format'] ) {
			$diff = $first['value'] - $first['previous'];
			if ( abs( $diff ) < 0.1 ) {
				/* translators: %s: metric name */
				return sprintf( __( '%s is steady.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), ucfirst( $label ) );
			}
			return sprintf(
				/* translators: 1: metric name, 2: up or down, 3: points */
				__( '%1$s %2$s %3$s points.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				ucfirst( $label ),
				$diff > 0 ? __( 'up', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'down', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				number_format_i18n( abs( $diff ), 1 )
			);
		}

		$change = self::change( $first['value'], $first['previous'] );
		if ( null === $change || abs( $change ) < 1 ) {
			/* translators: %s: metric name */
			return sprintf( __( '%s are steady.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), ucfirst( $label ) );
		}
		return sprintf(
			/* translators: 1: metric name, 2: up or down, 3: percent */
			__( '%1$s %2$s %3$s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			ucfirst( $label ),
			$change > 0 ? __( 'up', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'down', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			number_format_i18n( abs( $change ), 0 ) . '%'
		);

	}

}

WPDAI_Store_Health::init();
