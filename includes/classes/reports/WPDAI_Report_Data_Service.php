<?php
/**
 * Report data: turns a report config into the data its widgets need.
 *
 * Works out the date range and comparison range, which entities and data tables the widgets use, runs the
 * data warehouse and trims the result. Also builds the order cache in batches before first use.
 *
 * Split out of WPDAI_Report_Builder in 6.0.0. WPDAI_Report_Builder keeps a method of the same name for
 * each public method here, so existing callers keep working.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Data_Service {

	/**
	 * Entities that need only order totals from the sales source (see the sales_data_scope warehouse filter).
	 *
	 * @since 5.17.0
	 * @var array<string>
	 */
	const SALES_TOTALS_ONLY_ENTITIES = array( 'store_profit', 'expenses' );

    /**
     * Core method for getting uncached order count
     *
     * @since 4.7.0
     *
     * @return array Response array containing the count of uncached orders
     */
    public static function get_uncached_order_count() {
        // COUNT in SQL: after a cache reset this can be every order in the store
        $uncached_order_count = wpdai_count_orders_without_calculation_cache();

        $response = array(
            'success' => true,
            'data' => array(
                'uncached_order_count' => $uncached_order_count,
            ),
        );

        return $response;
    }

    /**
     * Core method for building order cache in batches
     *
     * @since 4.7.0
     *
     * @param int $batch_size Number of orders to process in each batch
     * @return array Response array with cached order count
     */
    public static function build_order_cache_batch($batch_size = 50) {
        $cached_order_count = wpdai_build_order_cache_in_batch( $batch_size );
        
        $response = array(
            'success' => true,
            'data' => array(
                'cached_order_count' => $cached_order_count,
            ),
        );
        
        return $response;
    }

    /**
     * Core method for marking cache as complete
     *
     * @since 4.7.0
     *
     * @return array Response array indicating cache completion status
     */
    public static function mark_cache_complete() {

        // Update the cache status to complete
        update_option( 'wpd_ai_all_orders_cached', 1 );

        $response = array(
            'success' => true,
            'message' => __( 'Cache status updated to complete.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            'data' => array(
                'cache_is_built' => 1
            )
        );
        
        return $response;
    }

    /**
     * Raise the PHP memory limit to 512M for a report request, when it is lower.
     *
     * Pair with restore_memory_limit(), passing the value this returns.
     *
     * @since 5.18.0
     * @return string|false The memory_limit setting before the change, for restore_memory_limit().
     */
    public static function raise_memory_limit_for_report() {
        $original_setting = ini_get( 'memory_limit' );
        if ( wpdai_get_memory_limit() < 512 ) @ini_set( 'memory_limit', '512M' );
        return $original_setting;
    }

    /**
     * Restore the PHP memory limit saved by raise_memory_limit_for_report().
     *
     * @since 5.18.0
     * @param string|false $original_setting The memory_limit setting to restore.
     * @return void
     */
    public static function restore_memory_limit( $original_setting ) {
        if ( $original_setting ) @ini_set( 'memory_limit', $original_setting );
    }

    /**
     *
     * Get live dashboard data from config
     *
     */
    public static function get_live_dashboard_data_from_config( $config ) {

        try {

            // Set up filters from config
            $filters = array();
            $start_time = microtime(true);
            $memory_start = memory_get_usage(true);
            $memory_used = 0;
            $comparison_data = array();
            $total_db_records = 0;
            $minimize_data = false;

            // Increase memory temporarily if low
            $server_memory_limit = wpdai_get_memory_limit();
            $server_memory_limit_setting = self::raise_memory_limit_for_report();
            
            // Sanitize the filters passed in
            if (isset($config['filters']) && is_array($config['filters'])) {

                // Use filters from config
                $filters = $config['filters'];

                // Safety check all time data
                if ( isset($filters['date_preset']) && $filters['date_preset'] === 'all_time' ) {

                    $remove_filters = array('comparison_date_selection', 'comparison_date_from', 'comparison_date_to');

                    foreach( $remove_filters as $remove_filter ) {
                        if ( isset($filters[$remove_filter]) ) unset($filters[$remove_filter]);
                    }

                }
                
                // Calculate actual dates from presets if they exist
                $filters = self::calculate_dates_from_presets($filters);
                
            } else {
                // No filters provided in config, use default date range
                $from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-29 days' );
                $filters = array(
                    'date_from' => $from->format( 'Y-m-d' ),
                    'date_to' => wp_date( 'Y-m-d' ),
                );
            }

            // Decide what data is required from the report config
            $required_entities = self::get_required_entities( $config );
            $required_data = array_keys($required_entities);

            // Setup data table limits
            $data_table_limit = self::get_data_table_limits_from_config( $config );
            if ( is_array($data_table_limit) && ! empty($data_table_limit) ) {
                foreach( $data_table_limit as $entity => $limit ) {
                    $filters['data_table_limit'][$entity] = $limit;
                }
            }

            // Make sure we are fetching sales data, if any of the below keys are hit
            $sales_data_array_keys = array( 'orders', 'customers', 'products', 'coupons', 'refunds', 'taxes' );
            foreach( $sales_data_array_keys as $sales_data_array_key ) {
                if (in_array($sales_data_array_key, $required_data)) {
                    if ( ! in_array('orders', $required_data) ) $required_data[] = 'orders';
                    break;
                }
            }

            // Reports that only need the P&L / store profit (and expenses) get order totals only from the
            // sales source: no per-customer, product, coupon, tax or acquisition data, and no data tables.
            if ( ! empty( $required_data ) && ! array_diff( $required_data, self::SALES_TOTALS_ONLY_ENTITIES ) ) {
                $filters['sales_data_scope'] = 'totals';
            }

            // Reports that need only session, user and transaction totals from analytics get them from one
            // SQL aggregate instead of a scan of every event.
            if ( isset( $required_entities['analytics'] ) && self::analytics_totals_only( $required_entities['analytics'] ) ) {
                $filters['analytics_data_scope'] = 'totals';
            }

            // Analytics parts the report doesn't show: product rows (lookups and per-product counts) and the
            // sessions table, which otherwise fills its default 500 rows.
            if ( isset( $required_entities['analytics'] ) ) {
                $analytics_groups = (array) ( $required_entities['analytics']['categorized_data'] ?? array() );
                $analytics_tables = (array) ( $required_entities['analytics']['data_table'] ?? array() );
                if ( ! in_array( 'product_summary', $analytics_groups, true ) && ! in_array( 'products', $analytics_tables, true ) ) {
                    $filters['analytics_products'] = 'skip';
                }
                if ( empty( $analytics_tables ) && ! isset( $filters['data_table_limit']['analytics'] ) ) {
                    $filters['data_table_limit']['analytics'] = false;
                }
            }

            // Load the warehouse
            $data_warehouse = wpdai_data_warehouse( $filters );

            // Fetch all required entities via the warehouse's single entry point (delegates to registered data sources).
            $data_warehouse->fetch_data( $required_data );

            // Return data
            $report_data = $data_warehouse->get_data();
            $date_range_container = $data_warehouse->get_data_by_date_range_container();
            $data_warehouse_filter = $data_warehouse->get_filter();
            $total_db_records += $data_warehouse->get_total_db_records();
            $report_errors = $data_warehouse->get_errors();
            $execution_time_report_entities = $data_warehouse->get_execution_time();
            $memory_exhausted = $data_warehouse->is_memory_exhausted();

            // Clear memory
            unset($data_warehouse);

            // Removes any unnecessary data from our data array - skip in build mode
            $report_data = self::minimize_data($report_data, $required_entities);
            $report_data = self::clean_data($report_data, $date_range_container);

            // Fetch comparison data if comparison dates are set and the primary fetch still has memory headroom.
            $comparison_data = array();
            $comparison_data_warehouse_filter = array();
            if (isset($filters['comparison_date_from']) && isset($filters['comparison_date_to'])) {

                if ( $memory_exhausted || wpdai_is_memory_usage_greater_than() ) {
                    $report_errors[] = __( 'Comparison data was skipped because PHP memory is close to its limit. Results cover the selected date range only.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
                } else {

                // Create comparison filters
                $comparison_filters = $filters;
                $comparison_filters['date_from'] = $filters['comparison_date_from'];
                $comparison_filters['date_to'] = $filters['comparison_date_to'];

                // Remove date preset filter in case, because it would call the warehouse incorrectly in comparison data
                if ( isset($comparison_filters['date_preset']) ) unset($comparison_filters['date_preset']);
                
                // Create new data warehouse instance for comparison period
                $comparison_warehouse = wpdai_data_warehouse( $comparison_filters );

                // Fetch all required entities via the warehouse's single entry point.
                $comparison_warehouse->fetch_data( $required_data );

                // Get comparison data
                $comparison_data = $comparison_warehouse->get_data();
                $comparison_date_range_container = $comparison_warehouse->get_data_by_date_range_container();
                $comparison_data_warehouse_filter = $comparison_warehouse->get_filter();
                $total_db_records += $comparison_warehouse->get_total_db_records();
                $execution_time_comparison_report_entities = $comparison_warehouse->get_execution_time();
                $comparison_errors = $comparison_warehouse->get_errors();
                if ( ! empty( $comparison_errors ) ) {
                    $report_errors = array_merge( $report_errors, $comparison_errors );
                }

                // Add comparison execution times if set (sum in full float; rounded to 2 dec in final response).
                // An entity can take time in one period only, so add every entity from both (total stays last).
                $execution_time_total = ( $execution_time_report_entities['total'] ?? 0 ) + ( $execution_time_comparison_report_entities['total'] ?? 0 );
                unset( $execution_time_report_entities['total'] );
                foreach( (array) $execution_time_comparison_report_entities as $execution_time_report_entity => $execution_time_report_entity_value ) {
                    if ( 'total' === $execution_time_report_entity || ! is_numeric( $execution_time_report_entity_value ) ) {
                        continue;
                    }
                    if ( ! isset( $execution_time_report_entities[ $execution_time_report_entity ] ) ) {
                        $execution_time_report_entities[ $execution_time_report_entity ] = 0;
                    }
                    $execution_time_report_entities[ $execution_time_report_entity ] += $execution_time_report_entity_value;
                }
                $execution_time_report_entities['total'] = $execution_time_total;

                // Clear memory
                unset($comparison_warehouse);

                // Minimize and clean comparison data - skip in build mode
                $comparison_data = self::minimize_data($comparison_data, $required_entities);
                $comparison_data = self::clean_data($comparison_data, $comparison_date_range_container);

                }

            }

            // Calculate Performance (execution times rounded to 2 dec in final response).
            $finish_time                = microtime(true);
            $execution_time             = $finish_time - $start_time;
            $memory_end                 = memory_get_usage(true);
            $memory_used                = $memory_end - $memory_start;
            $memory_peak                = memory_get_peak_usage(true);
            $memory_start_mb            = round($memory_start / 1024 / 1024, 4);
            $memory_end_mb              = round($memory_end / 1024 / 1024, 4);
            $memory_used_mb             = round($memory_used / 1024 / 1024, 4);
            $memory_peak_mb             = round($memory_peak / 1024 / 1024, 4);
            $memory_limit               = ini_get('memory_limit');
            $memory_usage_percentage    = wpdai_calculate_percentage( $memory_peak, wpdai_get_memory_limit( true ) );

            // Restore the original memory limit
            self::restore_memory_limit( $server_memory_limit_setting );

            // Return response
            $response = array(
                'success' => true,
                'data' => $report_data,
                'comparison_data' => $comparison_data,
                'config' => $config, // Include the config in the response
                'timestamp' => current_time('timestamp'),
                'filters_applied' => $filters,
                'data_warehouse_filter' => $data_warehouse_filter,
                'comparison_data_warehouse_filter' => $comparison_data_warehouse_filter,
                'formatted_data_keys' => array_keys($report_data),
                'required_entities' => $required_entities,
                'errors' => $report_errors,
                'performance' => array(
                    'execution_time' => round( (float) $execution_time, 2 ),
                    'execution_time_report_entities' => array_map( function ( $v ) {
                        return is_numeric( $v ) ? round( (float) $v, 2 ) : $v;
                    }, $execution_time_report_entities ),
                    'memory_start' => $memory_start_mb,
                    'memory_end' => $memory_end_mb,
                    'memory_used' => $memory_used_mb,
                    'memory_peak' => $memory_peak_mb,
                    'memory_limit' => $memory_limit,
                    'original_memory_limit' => $server_memory_limit,
                    'memory_usage_percentage' => $memory_usage_percentage,
                    'total_db_records' => $total_db_records                
                )
            );

            return $response;

        } catch (Exception $e) {
            // Log the error
            WPDAI_Report_Builder::log_error('WPDAI_Report_Builder: Error in get_live_dashboard_data_from_config: ' . $e->getMessage());
            WPDAI_Report_Builder::log_error('WPDAI_Report_Builder: Error stack trace: ' . $e->getTraceAsString());
            
            // Return error response
            return array(
                'success' => false,
                'error' => 'Failed to fetch dashboard data: ' . $e->getMessage(),
                'config' => $config,
                'timestamp' => current_time('timestamp'),
            );
        }

    }

    /**
     *
     *  Clean data, sets up empty containers if required
     *
     */
    private static function clean_data( $data, $date_range_container ) {

        foreach( $data as $entity_type => $data_types ) {

            foreach( $data_types as $data_type => $metrics ) {

                if ( $data_type === 'data_by_date' ) {

                    foreach( $metrics as $metric => $value ) {

                        // Setup empty date containers
                        if ( ! is_array($value) || empty($value) ) $data[$entity_type][$data_type][$metric] = $date_range_container;

                    }

                } else if ( $data_type === 'categorized_data' ) {

                    foreach( $metrics as $metric => $value ) {

                        // Setup empty date containers
                        if ( ! is_array($value) || empty($value) ) $data[$entity_type][$data_type][$metric] = array( 'no_data_found' => 0 );

                    }   

                }

            }

        }

        return $data;
    }

    /**
     * Whether the report asks analytics for totals only, all of them ones the SQL aggregate counts.
     *
     * @param array $analytics_requirements Required analytics data, keyed by data type.
     * @return bool
     */
    private static function analytics_totals_only( $analytics_requirements ) {

        if ( ! is_array( $analytics_requirements ) || array( 'totals' ) !== array_keys( $analytics_requirements ) ) {
            return false;
        }

        $metrics = (array) $analytics_requirements['totals'];

        return ! empty( $metrics ) && ! array_diff( $metrics, WPDAI_Analytics_Data_Source::TOTALS_SCOPE_METRICS );
    }

    /**
     * 
     *  Return only the required data to the payload (currently only cuts out main entities so that we can hydrate those in request)
     *  This enables us to easily build widgets from the same data entity, rather than constantly re-requesting data from the API
     *  Non build momde can use a more hardcore version, but we need to update it to check for dependant variables, etc etc.
     *
     **/
    private static function minimize_data( $data, $required_entities ) {

        // Not correct format, so we won't process the data.
        if ( ! is_array($required_entities) ) return $data;

        // If empty, return nothing so we trigger our loaders.
        if ( empty($required_entities) ) return array();

        // Empty array
        $cleaned_array = array();

        // Loop through requirements
        foreach( $required_entities as $entity_type => $values ) {

            if ( ! isset($cleaned_array[$entity_type]) ) $cleaned_array[$entity_type] = $data[$entity_type];

            // foreach( $values as $data_type => $metrics ) {

            //     foreach( $metrics as $metric ) {

            //         WPDAI_Report_Builder::log( sprintf( '%s, %s, %s', $entity_type, $data_type, $metric ) );

            //         // Setup entity
            //         if ( ! isset($cleaned_array[$entity_type]) ) $cleaned_array[$entity_type] = array();
            //         if ( ! isset($cleaned_array[$entity_type][$data_type]) ) $cleaned_array[$entity_type][$data_type] = array();
    
            //         // Build new array element
            //         $cleaned_array[$entity_type][$data_type][$metric] = $data[$entity_type][$data_type][$metric];

            //     }

            // }

        }

        // In case we fail
        if ( empty($cleaned_array) || ! is_array($cleaned_array) ) return $data;

        // Return final array
        return $cleaned_array;

    }

    /**
     * Get formula variable paths for a calculated metric
     * This maps calculated metrics to their dependent variables
     * 
     * @param string $entity Entity name (e.g., 'orders', 'google_campaigns')
     * @param string $metric Metric key (e.g., 'campaign_cost_per_click_by_date')
     * @return array|false Array of variable paths or false if not a formula metric
     */
    private static function get_formula_variables( $entity, $metric ) {
        // Define formula-based metrics and their dependencies
        // Format: 'entity' => ['metric_key' => ['variable_path1', 'variable_path2']]
        $formula_map = array(
            'orders' => array(
                'average_order_value_by_date' => array(
                    'orders.data_by_date.revenue_by_date',
                    'orders.data_by_date.order_count_by_date'
                ),
                'average_order_margin_by_date' => array(
                    'orders.data_by_date.profit_by_date',
                    'orders.data_by_date.revenue_excluding_tax_by_date'
                ),
                'order_margin_percentage_by_date' => array(
                    'orders.data_by_date.profit_by_date',
                    'orders.data_by_date.revenue_excluding_tax_by_date'
                ),
                'average_order_item_count_by_date' => array(
                    'orders.data_by_date.product_quantity_by_date',
                    'orders.data_by_date.order_count_by_date'
                ),
                'order_costs_per_order_by_date' => array(
                    'orders.data_by_date.order_costs_by_date',
                    'orders.data_by_date.order_count_by_date'
                ),
                'total_revenue_all_time' => array(
                    'orders.totals.total_revenue'
                ),
                'total_order_margin_percentage' => array(
                    'orders.totals.total_profit',
                    'orders.totals.total_revenue_excluding_tax'
                )
            ),
            'customers' => array(
                'average_order_value_per_customer_by_date' => array(
                    'orders.data_by_date.revenue_by_date',
                    'customers.data_by_date.customer_count_by_date'
                ),
                'customer_lifetime_value' => array(
                    'customers.totals.total_revenue',
                    'customers.totals.total_customers'
                )
            ),
            'analytics' => array(
                'conversion_rate_by_date' => array(
                    'analytics.data_by_date.transactions_by_date',
                    'analytics.data_by_date.sessions_by_date'
                ),
                'percent_sessions_with_add_to_cart_by_date' => array(
                    'analytics.data_by_date.sessions_with_add_to_cart_by_date',
                    'analytics.data_by_date.sessions_by_date'
                ),
                'percent_sessions_with_initiate_checkout_by_date' => array(
                    'analytics.data_by_date.sessions_with_initiate_checkout_by_date',
                    'analytics.data_by_date.sessions_by_date'
                ),
                'percent_sessions_checkout_complete_by_date' => array(
                    'analytics.data_by_date.sessions_with_transaction_by_date',
                    'analytics.data_by_date.sessions_with_initiate_checkout_by_date'
                )
            ),
            'google_campaigns' => array(
                'campaign_cost_per_click_by_date' => array(
                    'google_campaigns.data_by_date.campaign_spend_by_date',
                    'google_campaigns.data_by_date.campaign_clicks_by_date'
                ),
                'campaign_roas_by_date' => array(
                    'orders.data_by_date.revenue_by_date',
                    'google_campaigns.data_by_date.campaign_spend_by_date'
                ),
                'campaign_gross_roas_by_date' => array(
                    'google_campaigns.data_by_date.campaign_order_revenue_by_date',
                    'google_campaigns.data_by_date.campaign_spend_by_date'
                ),
                'campaign_actual_roas_by_date' => array(
                    'google_campaigns.data_by_date.campaign_actual_profit_by_date',
                    'google_campaigns.data_by_date.campaign_spend_by_date'
                ),
                'campaign_cost_per_conversion_by_date' => array(
                    'google_campaigns.data_by_date.campaign_spend_by_date',
                    'google_campaigns.data_by_date.campaign_conversions_by_date'
                ),
                'campaign_cost_per_new_customer_by_date' => array(
                    'google_campaigns.data_by_date.campaign_spend_by_date',
                    'google_campaigns.data_by_date.campaign_new_customer_count_by_date'
                ),
                'campaign_cost_per_order_placed_by_date' => array(
                    'google_campaigns.data_by_date.campaign_spend_by_date',
                    'google_campaigns.data_by_date.campaign_order_count_by_date'
                ),
                'campaign_ctr_by_date' => array(
                    'google_campaigns.data_by_date.campaign_clicks_by_date',
                    'google_campaigns.data_by_date.campaign_impressions_by_date'
                ),
                'campaign_conversion_rate_by_date' => array(
                    'google_campaigns.data_by_date.campaign_order_count_by_date',
                    'google_campaigns.data_by_date.campaign_clicks_by_date'
                )
            ),
            'facebook_campaigns' => array(
                'campaign_cost_per_click_by_date' => array(
                    'facebook_campaigns.data_by_date.campaign_spend_by_date',
                    'facebook_campaigns.data_by_date.campaign_clicks_by_date'
                ),
                'campaign_roas_by_date' => array(
                    'orders.data_by_date.revenue_by_date',
                    'facebook_campaigns.data_by_date.campaign_spend_by_date'
                ),
                'campaign_gross_roas_by_date' => array(
                    'facebook_campaigns.data_by_date.campaign_order_revenue_by_date',
                    'facebook_campaigns.data_by_date.campaign_spend_by_date'
                ),
                'campaign_actual_roas_by_date' => array(
                    'facebook_campaigns.data_by_date.campaign_actual_profit_by_date',
                    'facebook_campaigns.data_by_date.campaign_spend_by_date'
                ),
                'campaign_cost_per_new_customer_by_date' => array(
                    'facebook_campaigns.data_by_date.campaign_spend_by_date',
                    'facebook_campaigns.data_by_date.campaign_new_customer_count_by_date'
                ),
                'campaign_cost_per_order_placed_by_date' => array(
                    'facebook_campaigns.data_by_date.campaign_spend_by_date',
                    'facebook_campaigns.data_by_date.campaign_order_count_by_date'
                ),
                'campaign_ctr_by_date' => array(
                    'facebook_campaigns.data_by_date.campaign_clicks_by_date',
                    'facebook_campaigns.data_by_date.campaign_impressions_by_date'
                ),
                'campaign_conversion_rate_by_date' => array(
                    'facebook_campaigns.data_by_date.campaign_order_count_by_date',
                    'facebook_campaigns.data_by_date.campaign_clicks_by_date'
                )
            ),
            'products' => array(
                'average_product_price_by_date' => array(
                    'products.data_by_date.product_revenue_by_date',
                    'products.data_by_date.product_quantity_by_date'
                ),
                'product_margin_percentage_by_date' => array(
                    'products.data_by_date.product_profit_by_date',
                    'products.data_by_date.product_revenue_excluding_tax_by_date'
                )
            ),
            'store_profit' => array(
                'store_profit_margin_by_date' => array(
                    'store_profit.data_by_date.store_profit_by_date',
                    'orders.data_by_date.revenue_excluding_tax_by_date'
                ),
                'store_roas_by_date' => array(
                    'orders.data_by_date.revenue_by_date',
                    'store_profit.data_by_date.total_ad_spend_by_date'
                )
            )
        );
        
        // Check if this entity and metric has formula dependencies
        if ( isset( $formula_map[ $entity ] ) && isset( $formula_map[ $entity ][ $metric ] ) ) {
            return $formula_map[ $entity ][ $metric ];
        }
        
        return false;
    }

    /**
     *
     * Get the data table limits from the config
     * Scans rows to see if there are any data tables with a limit set, this si found with the max_records field
     * Max records will be null to use default or if unset, 0 for unlimited, or a specific number if set
     * 
     * @param array $config The config array
     * @return array The data table limits -> Returns an array with the entity name as the key and the limit as the value
     *
     */
    private static function get_data_table_limits_from_config( $config ) {

        $data_table_limits = array();

        // Entities whose table rows other widgets read (cards, lists, charts and simple tables add up or count them)
        $table_read_elsewhere = array();

        foreach( $config['rows'] as $row ) {

            foreach( $row['columns'] as $column_properties ) {

                $widgets = $column_properties['widgets'];

                if ( ! is_array($widgets) || empty($widgets) ) continue;

                foreach( $widgets as $widget ) {

                    if ( ! isset($widget['config']) ) continue;

                    // Other widgets reading a data table
                    if ( ! isset( $widget['type'] ) || $widget['type'] !== 'data_table' ) {
                        $metric_paths = array();
                        if ( ! empty( $widget['config']['metric'] ) && is_string( $widget['config']['metric'] ) ) {
                            $metric_paths[] = $widget['config']['metric'];
                        }
                        if ( isset( $widget['config']['metrics'] ) && is_array( $widget['config']['metrics'] ) ) {
                            foreach ( $widget['config']['metrics'] as $metric_config ) {
                                if ( is_array( $metric_config ) && ! empty( $metric_config['metric'] ) && is_string( $metric_config['metric'] ) ) {
                                    $metric_paths[] = $metric_config['metric'];
                                }
                            }
                        }
                        foreach ( $metric_paths as $metric_path ) {
                            $entity_info = self::parse_metric_path( $metric_path );
                            if ( $entity_info && 'data_table' === $entity_info['data_type'] ) {
                                $table_read_elsewhere[ $entity_info['entity'] ] = true;
                            }
                        }
                        continue;
                    }

                    // Widget's config
                    $widget = $widget['config'];

                    // If max records is set, add it to the data table limits
                    if ( isset($widget['max_records']) ) {
                        $entity_info = self::parse_metric_path( $widget['metric'] );
                        if ( $entity_info && is_numeric($widget['max_records']) ) {
                            $entity = $entity_info['entity'];
                            $limit  = (int) $widget['max_records'];

                            // Several tables on one entity: fetch enough rows for the largest (0 is no limit)
                            if ( isset( $data_table_limits[ $entity ] ) ) {
                                $limit = ( 0 === $data_table_limits[ $entity ] || 0 === $limit ) ? 0 : max( $data_table_limits[ $entity ], $limit );
                            }

                            $data_table_limits[ $entity ] = $limit;
                        }
                    }
                }
            }
        }

        // Products have always returned every product sold, and other widgets rely on that. Only a
        // report whose product rows are read by data tables alone gets a limited products table.
        if ( isset( $table_read_elsewhere['products'] ) ) {
            unset( $data_table_limits['products'] );
        }

        return $data_table_limits;

    }

    /**
     *
     * Optimize data fetch, only calls the data that is required by this report
     *
     */
    private static function get_required_entities( $config ) {
        
        // Check that the report config is valid
        if ( ! is_array( $config ) || empty( $config ) ) {
            return array();
        }
        
        $required_entities = array();
        
        // Check if widgets exist in config
        if ( ! isset( $config['rows'] ) || ! is_array( $config['rows'] ) ) {
            return $required_entities;
        }
        
        // Loop through each widget
        foreach ( $config['rows'] as $row ) {
            foreach( $row['columns'] as $column_properties ) {
                $widgets = $column_properties['widgets'] ?? array();
                if ( ! is_array($widgets) || empty($widgets) ) continue;
                foreach( $widgets as $widget ) {
                    if ( ! isset($widget['config']) ) continue;
                    $widget = $widget['config'];

                    // Handle single metric configuration
                    if ( isset( $widget['metric'] ) && ! empty( $widget['metric'] ) ) {
                        $entity_info = self::parse_metric_path( $widget['metric'] );
                        if ( $entity_info ) {
                            // Check if this is a formula-based metric
                            $formula_variables = self::get_formula_variables( $entity_info['entity'], $entity_info['metric'] );
                            
                            if ( $formula_variables !== false ) {
                                // This is a calculated metric - add its dependencies instead
                                foreach ( $formula_variables as $variable_path ) {
                                    $variable_entity_info = self::parse_metric_path( $variable_path );
                                    if ( $variable_entity_info ) {
                                        self::add_entity_to_required( $required_entities, $variable_entity_info );
                                    }
                                }
                            } else {
                                // Regular metric - add it directly
                                self::add_entity_to_required( $required_entities, $entity_info );
                            }
                        }
                    }
                    
                    // Handle multiple metrics configuration
                    if ( isset( $widget['metrics'] ) && is_array( $widget['metrics'] ) ) {
                        foreach ( $widget['metrics'] as $metric_config ) {
                            if ( isset( $metric_config['metric'] ) && ! empty( $metric_config['metric'] ) ) {
                                $entity_info = self::parse_metric_path( $metric_config['metric'] );
                                if ( $entity_info ) {
                                    // Check if this is a formula-based metric
                                    $formula_variables = self::get_formula_variables( $entity_info['entity'], $entity_info['metric'] );
                                    
                                    if ( $formula_variables !== false ) {
                                        // This is a calculated metric - add its dependencies instead
                                        foreach ( $formula_variables as $variable_path ) {
                                            $variable_entity_info = self::parse_metric_path( $variable_path );
                                            if ( $variable_entity_info ) {
                                                self::add_entity_to_required( $required_entities, $variable_entity_info );
                                            }
                                        }
                                    } else {
                                        // Regular metric - add it directly
                                        self::add_entity_to_required( $required_entities, $entity_info );
                                    }
                                }
                            }
                        }
                    }
                    
                }
            }
        }
        
        return $required_entities;
    }

    /**
     * Calculate actual dates from presets
     * 
     * @param array $filters The filters array that may contain presets
     * @return array The filters with calculated dates
     */
    public static function calculate_dates_from_presets( $filters ) {
        $calculated_filters = $filters;
        
        // Handle date preset
        if (isset($filters['date_preset']) && !empty($filters['date_preset'])) {
            $date_dates = self::get_dates_from_preset($filters['date_preset']);
            if ($date_dates) {
                $calculated_filters['date_from'] = $date_dates['from'];
                $calculated_filters['date_to'] = $date_dates['to'];
            }
        }
        
        // Handle comparison preset
        if (isset($filters['comparison_date_selection']) && !empty($filters['comparison_date_selection'])) {
            $comparison_dates = self::get_comparison_dates_from_preset($filters['comparison_date_selection'], $calculated_filters['date_from'], $calculated_filters['date_to']);
            if ($comparison_dates) {
                $calculated_filters['comparison_date_from'] = $comparison_dates['from'];
                $calculated_filters['comparison_date_to'] = $comparison_dates['to'];
            }
        }
        
        return $calculated_filters;
    }

    /**
     * Get dates from a preset
     * 
     * @param string $preset The preset name
     * @return array|false Array with 'from' and 'to' dates or false if invalid
     */
    private static function get_dates_from_preset( $preset ) {

        return wpdai_get_dates_from_preset( $preset );

    }

    /**
      * Get comparison dates from preset
      * 
      * @param string $preset The comparison preset name
      * @param string $date_from The main date from
      * @param string $date_to The main date to
      * @return array|false Array with 'from' and 'to' dates or false if invalid
      */
     private static function get_comparison_dates_from_preset( $preset, $date_from, $date_to ) {
         if (empty($date_from) || empty($date_to)) {
             return false;
         }
         
         $from_date = new DateTime($date_from, wp_timezone());
         $to_date = new DateTime($date_to, wp_timezone());
         
         switch ($preset) {
             case 'previous_period':
                 // Check if the main period is a month-based, week-based, or month-to-date preset
                 $is_month_based = self::is_month_based_period($date_from, $date_to);
                 $is_week_based = self::is_week_based_period($date_from, $date_to);
                 $is_month_to_date = self::is_month_to_date_period($date_from, $date_to);
                 
                 if ($is_month_based) {
                     // For month-based periods, get the same period in the previous month
                     $comparison_from = clone $from_date;
                     $comparison_from->modify('-1 month');
                     
                     $comparison_to = clone $comparison_from;
                     $comparison_to->modify('last day of this month');
                     
                     return array(
                         'from' => $comparison_from->format('Y-m-d'),
                         'to' => $comparison_to->format('Y-m-d')
                     );
                 } else if ($is_month_to_date) {
                     // For month-to-date periods, get the same period in the previous month
                     $comparison_from = clone $from_date;
                     $comparison_from->modify('-1 month');
                     
                     // Get the equivalent date in the previous month, but don't exceed the last day of that month
                     $target_day = $to_date->format('j'); // Day of month without leading zeros
                     $last_day_of_prev_month = $comparison_from->format('t'); // Number of days in the previous month
                     $comparison_day = min($target_day, $last_day_of_prev_month);
                     
                     $comparison_to = clone $comparison_from;
                     $comparison_to->setDate($comparison_from->format('Y'), $comparison_from->format('n'), $comparison_day);
                     
                     return array(
                         'from' => $comparison_from->format('Y-m-d'),
                         'to' => $comparison_to->format('Y-m-d')
                     );
                 } else if ($is_week_based) {
                     // For week-based periods, get the same Monday-Sunday period in the previous week
                     $comparison_from = clone $from_date;
                     $comparison_from->modify('-7 days');
                     
                     $comparison_to = clone $to_date;
                     $comparison_to->modify('-7 days');
                     
                     return array(
                         'from' => $comparison_from->format('Y-m-d'),
                         'to' => $comparison_to->format('Y-m-d')
                     );
                 } else {
                    // For day-based periods, use the same number of days
                    $date_range = $from_date->diff($to_date)->days + 1;
                    
                    // Special handling for single-day periods (like "Today")
                    if ($date_range === 1) {
                        // For single day, compare to the previous day
                        $comparison_from = clone $from_date;
                        $comparison_from->modify('-1 day');
                        $comparison_to = clone $from_date;
                        $comparison_to->modify('-1 day');
                        
                        return array(
                            'from' => $comparison_from->format('Y-m-d'),
                            'to' => $comparison_to->format('Y-m-d')
                        );
                    }
                    
                    $comparison_from = clone $from_date;
                    $comparison_from->modify("-{$date_range} days");
                    $comparison_to = clone $comparison_from;
                    $comparison_to->modify("+{$date_range} days -1 day");
                    
                    return array(
                        'from' => $comparison_from->format('Y-m-d'),
                        'to' => $comparison_to->format('Y-m-d')
                    );
                }
                 
             case 'previous_year':
                 // Same period last year
                 $comparison_from = clone $from_date;
                 $comparison_from->modify('-1 year');
                 $comparison_to = clone $to_date;
                 $comparison_to->modify('-1 year');
                 
                 return array(
                     'from' => $comparison_from->format('Y-m-d'),
                     'to' => $comparison_to->format('Y-m-d')
                 );
             default:
                 return false;
         }
     }

     /**
      * Check if a date range represents a month-based period
      * 
      * @param string $date_from The start date
      * @param string $date_to The end date
      * @return bool True if it's a month-based period
      */
     private static function is_month_based_period( $date_from, $date_to ) {
         $from_date = new DateTime($date_from, wp_timezone());
         $to_date = new DateTime($date_to, wp_timezone());
         
         // Check if it's from the first day to the last day of the same month
         $first_day_of_month = clone $from_date;
         $first_day_of_month->modify('first day of this month');
         
         $last_day_of_month = clone $from_date;
         $last_day_of_month->modify('last day of this month');
         
         return $from_date->format('Y-m-d') === $first_day_of_month->format('Y-m-d') &&
                $to_date->format('Y-m-d') === $last_day_of_month->format('Y-m-d');
     }

     /**
      * Check if a date range represents a week-based period (Monday to Sunday)
      * 
      * @param string $date_from The start date
      * @param string $date_to The end date
      * @return bool True if it's a week-based period
      */
     private static function is_week_based_period( $date_from, $date_to ) {
         $from_date = new DateTime($date_from, wp_timezone());
         $to_date = new DateTime($date_to, wp_timezone());
         
         $from_day = $from_date->format('w'); // 0 = Sunday, 1 = Monday, etc.
         $to_day = $to_date->format('w');
         $days_diff = $from_date->diff($to_date)->days;
         
         // Check if it's exactly 6 days (Monday to Sunday) and starts on Monday
         return $from_day == 1 && $to_day == 0 && $days_diff == 6;
     }

     /**
      * Check if a date range represents a month-to-date period (1st of month to current date)
      * 
      * @param string $date_from The start date
      * @param string $date_to The end date
      * @return bool True if it's a month-to-date period
      */
     private static function is_month_to_date_period( $date_from, $date_to ) {
         $from_date = new DateTime($date_from, wp_timezone());
         $to_date = new DateTime($date_to, wp_timezone());
         
         $from_day = $from_date->format('j'); // Day of month without leading zeros
         $from_month = $from_date->format('n'); // Month without leading zeros
         $from_year = $from_date->format('Y');
         $to_month = $to_date->format('n');
         $to_year = $to_date->format('Y');
         
         // Check if it starts on the 1st of the month and ends on a date in the same month
         // and the end date is not the last day of the month
         $is_first_day = $from_day == 1;
         $is_same_month = $from_month == $to_month && $from_year == $to_year;
         
         // Get the last day of the month
         $last_day_of_month = $to_date->format('t'); // Number of days in the month
         $is_not_last_day = $to_date->format('j') != $last_day_of_month;
         
         return $is_first_day && $is_same_month && $is_not_last_day;
     }

    /**
     * Parse a metric path to extract entity, data type, and metric information
     * 
     * @param string $metric_path The metric path (e.g., "orders.data_by_date.revenue_by_date")
     * @return array|false Array with entity, data_type, and metric keys, or false if invalid
     */
    private static function parse_metric_path( $metric_path ) {
        if ( empty( $metric_path ) ) {
            return false;
        }
        
        // Handle unified dot notation format: "entity.data_type.metric"
        if ( strpos( $metric_path, '.' ) !== false ) {
            $parts = explode( '.', $metric_path );
            if ( count( $parts ) >= 3 ) {
                return array(
                    'entity' => $parts[0],
                    'data_type' => $parts[1],
                    'metric' => $parts[2]
                );
            }
        }
        
        // Handle legacy format: "entity:metric"
        if ( strpos( $metric_path, ':' ) !== false ) {
            $parts = explode( ':', $metric_path );
            if ( count( $parts ) >= 2 ) {
                return array(
                    'entity' => $parts[0],
                    'data_type' => 'data_by_date', // Default for legacy format
                    'metric' => $parts[1]
                );
            }
        }
        
        // Handle simple metric name (fallback)
        return array(
            'entity' => 'orders', // Default entity
            'data_type' => 'data_by_date', // Default data type
            'metric' => $metric_path
        );
    }

    /**
     * Add entity information to the required entities array
     * 
     * @param array &$required_entities Reference to the required entities array
     * @param array $entity_info Array with entity, data_type, and metric information
     */
    private static function add_entity_to_required( &$required_entities, $entity_info ) {
        $entity = $entity_info['entity'];
        $data_type = $entity_info['data_type'];
        $metric = $entity_info['metric'];
        
        // Initialize entity if it doesn't exist
        if ( ! isset( $required_entities[ $entity ] ) ) {
            $required_entities[ $entity ] = array();
        }
        
        // Initialize data type if it doesn't exist
        if ( ! isset( $required_entities[ $entity ][ $data_type ] ) ) {
            $required_entities[ $entity ][ $data_type ] = array();
        }
        
        // Add metric if it's not already included
        if ( ! in_array( $metric, $required_entities[ $entity ][ $data_type ] ) ) {
            $required_entities[ $entity ][ $data_type ][] = $metric;
        }
    }

}
