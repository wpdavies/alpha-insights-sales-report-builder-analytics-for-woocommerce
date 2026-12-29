<?php
/**
 *
 * Recurring functions that are run by WPDAI_Action_Scheduler and functions that will trigger these one off events
 *
 * @package Alpha Insights
 * @version 4.4.0
 * @since 4.4.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 * 
 *  Will fetch for the most recent N orders that don't have a cache and build that cache
 *
 *  Runs from the 5 minute schedule and from follow-up runs (WPD_AI_ORDER_CACHE_FOLLOWUP_HOOK). A lock
 *  keeps two runs from building the same orders at once.
 * 
 *  @return bool|int Will return false on failure, true if cache is complete and order count representing number of updates
 * 
 **/
function wpdai_fetch_and_store_last_n_uncached_orders_cron() {

    $lock_key = 'wpd_ai_order_cache_collector_lock';

    if ( get_transient( $lock_key ) ) {
        wpdai_write_log( 'Skipped wpd_schedule_order_calculation_cache_collector: a previous run is still in progress.', 'cache' );
        return false;
    }

    set_transient( $lock_key, time(), 5 * MINUTE_IN_SECONDS );

    $result = wpdai_build_order_calculation_cache_batch();

    delete_transient( $lock_key );

    return $result;

}

/**
 *
 *  One time-budgeted run of the order cache collector. Use wpdai_fetch_and_store_last_n_uncached_orders_cron(),
 *  which holds the lock.
 *
 *  @return bool|int Will return false on failure, true if cache is complete and order count representing number of updates
 *
 **/
function wpdai_build_order_calculation_cache_batch( $args = array() ) {

    $args = wp_parse_args( $args, array( 'time_budget' => null, 'max_per_run' => null, 'force' => false, 'followup' => true ) );

    // Start timer
	$start = microtime( true );
    $memory_usage = 0;

    wpdai_write_log( 'Executing wpd_schedule_order_calculation_cache_collector', 'cron' );
    wpdai_write_log( 'Executing wpd_schedule_order_calculation_cache_collector', 'cache' );

    // Check if cache is complete
    $order_cache_complete = get_option( 'wpd_ai_all_orders_cached', 0 );
    if ( $order_cache_complete == 1 && empty( $args['force'] ) ) {

        wpdai_write_log( 'Order cache has already been determined as complete, not continuing.', 'cron' );
        wpdai_write_log( 'Completed wpd_schedule_order_calculation_cache_collector.', 'cron' );
        wpdai_write_log( 'Order cache has already been determined as complete, not continuing.', 'cache' );
        wpdai_write_log( 'Completed wpd_schedule_order_calculation_cache_collector.', 'cache' );

        return true; 

    }

    /**
     * Work through batches until the time or memory budget runs out, rather than a fixed count.
     * A fixed 250 orders every 5 minutes takes about 33 hours to rebuild 100,000 orders after a cache reset;
     * a budget keeps each run short and safe while getting through far more on a fast server.
     */
    $batch_size     = (int) apply_filters( 'wpd_ai_order_cache_collector_batch_size', 250 );
    $time_budget    = null !== $args['time_budget'] ? (float) $args['time_budget'] : (float) apply_filters( 'wpd_ai_order_cache_collector_time_budget', 20 ); // Seconds
    $max_per_run    = null !== $args['max_per_run'] ? (int) $args['max_per_run'] : (int) apply_filters( 'wpd_ai_order_cache_collector_max_per_run', 2500 );
    $batch_size     = $batch_size > 0 ? $batch_size : 250;
    $time_budget    = $time_budget > 0 ? $time_budget : 20;
    $max_per_run    = $max_per_run > 0 ? $max_per_run : 2500;
    $processed      = 0;
    $found_any      = false;
    $stop_reason    = '';
    $attempted      = array();

    wpdai_write_log( 'Building the order cache in batches of ' . $batch_size . ' for up to ' . $time_budget . ' seconds.', 'cache' );

    while ( '' === $stop_reason ) {

        if ( $processed >= $max_per_run ) {
            $stop_reason = 'max_per_run';
            break;
        }

        $order_ids_without_cache = wpdai_get_order_ids_without_calculation_cache( min( $batch_size, $max_per_run - $processed ) );

        // Safety Check
        if ( ! is_array( $order_ids_without_cache ) ) {

            wpdai_write_log( 'Couldnt produce an array when searching for orders without cache, execution stopping.', 'cron' );
            wpdai_write_log( 'Couldnt produce an array when searching for orders without cache, execution stopping.', 'cache' );

            return false;
        }

        if ( empty( $order_ids_without_cache ) ) {
            $stop_reason = 'complete';
            break;
        }

        $found_any = true;

        // Orders that could not be cached come back in every batch: stop rather than retry them all run
        $order_ids_without_cache = array_diff( $order_ids_without_cache, array_keys( $attempted ) );
        if ( empty( $order_ids_without_cache ) ) {
            $stop_reason = 'no_progress';
            break;
        }

        foreach ( $order_ids_without_cache as $order_id ) {

            wpdai_calculate_cost_profit_by_order( $order_id, true );
            $attempted[ (int) $order_id ] = true;
            $processed++;

            // Check the budgets after every order, so one slow batch cannot run past the request limits
            if ( ( microtime( true ) - $start ) >= $time_budget ) {
                $stop_reason = 'time_budget';
                break;
            }

            if ( 0 === $processed % 25 ) {

                if ( wpdai_get_peak_memory_usage() > $memory_usage ) $memory_usage = wpdai_get_peak_memory_usage();

                if ( wpdai_is_memory_usage_greater_than( 60 ) ) {
                    $stop_reason = 'memory_budget';
                    break;
                }

            }

        }

        // Release the order objects WooCommerce keeps in memory for this request
        wpdai_flush_runtime_cache();

    }

    // Log the memory usage
    if ( wpdai_get_peak_memory_usage() > $memory_usage ) $memory_usage = wpdai_get_peak_memory_usage();

    // If we've got some, report them
    if ( $found_any ) {

        $finish             = microtime( true );
        $total_time_elapsed = round( $finish - $start, 2 );

        wpdai_write_log( 'Completed wpd_schedule_order_calculation_cache_collector. Cached ' . $processed . ' orders (stopped: ' . $stop_reason . '). Process took ' . $total_time_elapsed . ' seconds and ' . $memory_usage . ' memory usage.', 'cron' );
        wpdai_write_log( 'Completed wpd_schedule_order_calculation_cache_collector. Cached ' . $processed . ' orders (stopped: ' . $stop_reason . '). Process took ' . $total_time_elapsed . ' seconds and ' . $memory_usage . ' memory usage.', 'cache' );

        // Orders still waiting: book the next run rather than wait for the 5 minute schedule
        if ( ! empty( $args['followup'] ) && in_array( $stop_reason, array( 'time_budget', 'max_per_run', 'memory_budget' ), true ) && function_exists( 'wpdai_schedule_order_cache_followup' ) ) {
            wpdai_schedule_order_cache_followup();
        }

        // Reached the end in this run
        if ( 'complete' === $stop_reason ) {
            update_option( 'wpd_ai_all_orders_cached', 1 );
            delete_transient( '_wpd_updating_all_orders_cache' );
        }

        return $processed;

    } else {

        wpdai_write_log( 'Count of orders was 0, so we must be finished processing the order cache, updating the database to complete.', 'cron' );
        wpdai_write_log( 'Completed wpd_schedule_order_calculation_cache_collector.', 'cron' );
        wpdai_write_log( 'Count of orders was 0, so we must be finished processing the order cache, updating the database to complete.', 'cache' );
        wpdai_write_log( 'Completed wpd_schedule_order_calculation_cache_collector.', 'cache' );

        $finish             = microtime( true );
        $total_time_elapsed = round( $finish - $start, 2 );

        // Log the memory usage
        if ( wpdai_get_peak_memory_usage() > $memory_usage ) $memory_usage = wpdai_get_peak_memory_usage();

        // Set order cache as complete
        $order_cache_complete = update_option( 'wpd_ai_all_orders_cached', 1 );

        // Delete the transient if it happens to exist
        delete_transient('_wpd_updating_all_orders_cache');

        // Return success
        return true;

    }

}

/**
 * 
 *  Hourly cron schedule to update customer analytics in batches
 * 
 *  Will fetch info like total sales etc etc
 * 
 **/
function wpdai_collect_customer_statistics_cron() {

    wpdai_write_log( 'Executing wpd_schedule_customer_analytics_collector', 'cron' );

    // Start timer
	$start = microtime( true );
    $memory_usage = 0;

    // List of user Id's
    $user_ids =  wpdai_query_user_ids_for_analytics_collector( 25 ); // Process 25 users at a time
    
    // Log start
	wpdai_write_log( 'Executing Customer Analytics cache builder on ' . count( $user_ids ) . ' users', 'cache' );
	wpdai_write_log( 'Executing Customer Analytics cache builder on ' . count( $user_ids ) . ' users', 'cron' );

    // Safety check the data
    if ( is_array($user_ids) && ! empty($user_ids) ) {

        $user_count = count( $user_ids );
        $i = 1;

        // Entry logging
        wpdai_write_log( 'We have an array of User IDs, ' . $user_count . ' users found.', 'cron' );
        wpdai_write_log( 'Looping through User IDs to fetch customer analytics.', 'cron' );

        // Loop through users
        foreach( $user_ids as $user_id ) {

            // False = force refresh data collection and update transients and meta
            $user_analytics = wpdai_fetch_customer_analytics_by_user_id( $user_id, false );

            // Log iteration
            wpdai_write_log( '(' . $i . '/' . $user_count . ') Calculating analytics for user id: ' . $user_id . '.', 'cron' );

            if ( is_array($user_analytics) && ! empty( $user_analytics ) ) {

                wpdai_write_log( 'Update succesful.', 'cron' );
    
            }

            // Log the memory usage
            if ( wpdai_get_peak_memory_usage() > $memory_usage ) $memory_usage = wpdai_get_peak_memory_usage();

            // Iterator
            $i++;

        }

    } else {

        wpdai_write_log( 'We couldnt find a good data collection, the format wasnt an array or it was empty. Couldnt find user IDs? Check debug.log.', 'cron' );

    }

    $finish             = microtime( true );
	$total_time_elapsed = round( $finish - $start, 2 );

    wpdai_write_log( 'Completed wpd_schedule_customer_analytics_collector. Process took ' . $total_time_elapsed . ' seconds and ' . $memory_usage . ' memory usage.', 'cron' );
    wpdai_write_log( 'Completed wpd_schedule_customer_analytics_collector. Process took ' . $total_time_elapsed . ' seconds and ' . $memory_usage . ' memory usage.', 'cache' );

}

/**
 * 
 *  Scheduled update of product analytics (sales totals and tracked events), oldest first.
 *
 *  Built for large stores:
 *  - Sales totals for the whole batch come from one pass over the order line items, and event
 *    counts from one grouped query. Each product used to scan every line item on its own, which at
 *    100k orders made one run of 150 products take about half an hour and hold a PHP worker.
 *  - The run stops after a time budget; products it doesn't reach are first in line next time.
 *  - A lock stops a second run starting while one is still going.
 *
 *  Filters: wpd_ai_product_analytics_collector_batch_size (default 500),
 *  wpd_ai_product_analytics_collector_time_budget (seconds, default 20).
 * 
 **/
function wpdai_collect_product_statistics_cron() {

    // Start timer
	$start          = microtime( true );

    $lock_key = 'wpd_ai_product_analytics_collector_lock';
    if ( get_transient( $lock_key ) ) {
        wpdai_write_log( 'Skipped wpd_schedule_product_analytics_collector: a previous run is still in progress.', 'cron' );
        return;
    }
    set_transient( $lock_key, time(), 10 * MINUTE_IN_SECONDS );

    $batch_size  = max( 1, (int) apply_filters( 'wpd_ai_product_analytics_collector_batch_size', 500 ) );
    $time_budget = max( 1, (float) apply_filters( 'wpd_ai_product_analytics_collector_time_budget', 20 ) );

    wpdai_write_log( 'Executing wpd_schedule_product_analytics_collector for up to ' . $batch_size . ' products.', 'cron' );

    // Products with no analytics first, then the oldest
    $product_ids = array_values( array_filter( array_map( 'absint', (array) wpdai_query_product_ids_for_analytics_collector( $batch_size ) ) ) );
    $updated     = 0;
    $stop_reason = 'complete';

    if ( ! empty( $product_ids ) ) {

        // One grouped query for the whole batch instead of four per product.
        // With tracking off, each product keeps its stored counts instead.
        $event_counts = wpdai_is_analytics_enabled() ? wpdai_get_product_event_counts( $product_ids ) : false;

        // Sales totals for the whole batch in one pass over the order line items
        $sales_data = wpdai_collect_product_sales_data_for_product_ids( $product_ids );

        update_meta_cache( 'post', $product_ids );

        foreach ( $product_ids as $product_id ) {

            if ( ( microtime( true ) - $start ) >= $time_budget ) {
                $stop_reason = 'time_budget';
                break;
            }

            if ( wpdai_is_memory_usage_greater_than( 60 ) ) {
                $stop_reason = 'memory';
                break;
            }

            $product_event_counts = ( is_array( $event_counts ) && isset( $event_counts[ $product_id ] ) ) ? $event_counts[ $product_id ] : null;
            $product_sales_data   = isset( $sales_data[ $product_id ] ) ? $sales_data[ $product_id ] : null;

            // False = force refresh data collection and update transients and meta
            $product_analytics = wpdai_fetch_product_analytics_by_product_id( $product_id, false, $product_event_counts, $product_sales_data );

            if ( is_array( $product_analytics ) && ! empty( $product_analytics ) ) {
                $updated++;
            }

        }

    } else {

        wpdai_write_log( 'No products found for the product analytics collector.', 'cron' );
        
    }

    delete_transient( $lock_key );

    $total_time_elapsed = round( microtime( true ) - $start, 2 );
    $message            = 'Completed wpd_schedule_product_analytics_collector. Updated ' . $updated . ' of ' . count( $product_ids ) . ' products (stopped: ' . $stop_reason . '). Process took ' . $total_time_elapsed . ' seconds and ' . wpdai_get_peak_memory_usage() . ' memory usage.';

    wpdai_write_log( $message, 'cron' );
    wpdai_write_log( $message, 'cache' );

}

/**
 * 
 *  Check DB upgrade once daily 
 * 
 **/
function wpdai_schedule_database_upgrade_function() {

    if ( defined( 'WPD_AI_DB_VERSION' ) ) {
        $installed_db_version = get_option( 'wpd_ai_db_version', '' );
        if ( is_string( $installed_db_version ) && $installed_db_version !== '' && version_compare( $installed_db_version, WPD_AI_DB_VERSION, '>=' ) ) {
            return;
        }
    }

    wpdai_write_log( 'Executing wpd_schedule_database_upgrade', 'cron' );

    if ( ! class_exists('WPDAI_Database_Interactor') ) {
        require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Database_Interactor.php');
    }

    $db_interactor = new WPDAI_Database_Interactor();

    if ( is_object( $db_interactor ) && method_exists( $db_interactor, 'create_update_tables_columns' ) ) {

        $db_interactor->create_update_tables_columns();

    }

    wpdai_write_log( 'Completed wpd_schedule_database_upgrade', 'cron' );

}

/**
 * 
 *  Daily task runner
 * 
 *  Runs a task once day that just checks for tasks that have not been run before
 * 
 *  This is for once off tasks, usually minor migration related things
 * 
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_schedule_daily_task_runner_once_off_function() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

    // Run the task runner class
    $task_runner = new WPDAI_Task_Runner();

    // Run incomplete tasks
    $task_runner->run_incomplete_tasks();

}

/**
 * 
 *  Gets rid of bot traffic, crawlers, and other dodgy looking data 
 * 
 **/
function wpdai_schedule_analytics_db_cleanup_function() {

    $days = 2;
    
    wpdai_write_log( 'Executing wpd_schedule_analytics_db_cleanup for the past ' . $days . ' days', 'cron' );

    // Clean up data from the last N days
    wpdai_cleanup_analytics_data( $days );

    wpdai_write_log( 'wpd_schedule_analytics_db_cleanup', 'cron' );


}

/**
 * 
 * 	Analytics Database Cleanup
 * 	
 * 	This function will scan the two analytics tables and remove anything that looks like spam, bots, crawlers or incomplete data.
 *  Will default to the last 30 days of data and can be overriden, typically used in the daily cron schedule to keep the DB clean
 * 
 * 	@param int $days_ago Number of days back to fetch through the database
 *  @return mixed Will return bool TRUE on succesful execution, otherwise will return a string with DB error if an error was triggered in execution
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 *  
 **/
function wpdai_cleanup_analytics_data( $days_ago = 30 ) {

	global $wpdb;

	// Collect Vars
	$wpd_db = new WPDAI_Database_Interactor();
	$woo_events_table = $wpd_db->events_table;
	$session_data_table = $wpd_db->session_data_table;

	if ( ! in_array( $woo_events_table, $wpd_db->get_managed_tables(), true ) || ! in_array( $session_data_table, $wpd_db->get_managed_tables(), true ) ) {
		return false;
	}

	if ( ! $days_ago ) $days_ago = 30;

	$days_ago_string = '-' . strval($days_ago) . ' days';

	wpdai_write_log( 'Cleaning up analytics data in the last ' . $days_ago_string, 'db_cleanup' );

	// Number of days to check
	$start_date = gmdate("Y-m-d H:i:s", strtotime($days_ago_string));

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is validated via Database Interactor whitelist.
	$session_count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$session_data_table} WHERE date_created_gmt >= %s",
			$start_date
		)
	);

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error capturing analytics data from DB, dumping the error and query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return $wpdb->last_error;
	}

	if ( $session_count < 1 ) {
		wpdai_write_log( 'Didnt find any data to cleanup, check the db_error log to see if there was an issue capturing data. ', 'db_cleanup' );
	} else {
		wpdai_write_log( 'Found ' . $session_count . ' sessions that we will check for bots, crawlers and incomplete data. ', 'db_cleanup' );
	}

	$junk_where = 's.date_created_gmt >= %s AND ( s.landing_page IS NULL OR s.landing_page = %s OR s.additional_data LIKE %s OR s.additional_data LIKE %s )';

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are validated via Database Interactor whitelist.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE e FROM {$woo_events_table} e
			INNER JOIN {$session_data_table} s ON s.session_id = e.session_id
			WHERE {$junk_where}",
			$start_date,
			'',
			'%bot%',
			'%crawler%'
		)
	);

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error capturing analytics data from DB, dumping the error and query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return $wpdb->last_error;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are validated via Database Interactor whitelist.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE s FROM {$session_data_table} s
			WHERE {$junk_where}",
			$start_date,
			'',
			'%bot%',
			'%crawler%'
		)
	);

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error capturing analytics data from DB, dumping the error and query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return $wpdb->last_error;
	}

	$sessions_deleted = (int) $wpdb->rows_affected;

	// Logging sessions deleted
	if ( $sessions_deleted > 0 ) {
		wpdai_write_log( $sessions_deleted . ' Sessions were deleted from your database.', 'db_cleanup' );
	} else {
		wpdai_write_log( 'No sessions were deleted from your database, everything looks clean.', 'db_cleanup' );
	}

	wpdai_write_log( 'Now we\'ll just remove any sessions or events that don\'t have corresponding data in the other table.', 'db_cleanup' );

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are validated via Database Interactor whitelist.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE e FROM {$woo_events_table} e
			LEFT JOIN {$session_data_table} s ON s.session_id = e.session_id
			WHERE s.session_id IS NULL
			AND e.date_created_gmt >= %s",
			$start_date
		)
	);

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error capturing analytics data from DB, dumping the error and query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return $wpdb->last_error;
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are validated via Database Interactor whitelist.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE s FROM {$session_data_table} s
			LEFT JOIN {$woo_events_table} e ON e.session_id = s.session_id
			WHERE e.session_id IS NULL
			AND s.date_created_gmt >= %s",
			$start_date
		)
	);

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error capturing analytics data from DB, dumping the error and query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return $wpdb->last_error;
	}

	wpdai_write_log( 'Cleanup complete, your analytics database has now been cleaned.', 'db_cleanup' );

	return true;

}

/**
 * Delete export and temporary files older than the given age: CSV/ZIP and PDF exports, and the
 * CSV exporter's temporary files. Empty PDF folders are removed too. index.php and .htaccess stay.
 *
 * @since 6.0.0
 * @param int $max_age Seconds.
 * @return int Number of files deleted.
 */
function wpdai_delete_old_export_files( $max_age = DAY_IN_SECONDS ) {

    $cutoff  = time() - max( 0, (int) $max_age );
    $deleted = 0;
    $keep    = array( 'index.php', '.htaccess' );
    $roots   = array(
        WPD_AI_UPLOADS_FOLDER_SYSTEM . 'exports/csv_files',
        WPD_AI_UPLOADS_FOLDER_SYSTEM . 'exports/pdf_files',
        WPD_AI_UPLOADS_FOLDER_SYSTEM . 'tmp',
    );

    foreach ( $roots as $root ) {

        if ( ! is_dir( $root ) ) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ( $iterator as $item ) {
            $path = $item->getPathname();
            if ( $item->isDir() ) {
                if ( $item->getMTime() < $cutoff ) {
                    @rmdir( $path ); // phpcs:ignore -- Only removes empty folders; a new one may be in use.
                }
                continue;
            }
            if ( in_array( $item->getFilename(), $keep, true ) && dirname( $path ) === $root ) {
                continue;
            }
            if ( $item->getMTime() < $cutoff ) {
                wp_delete_file( $path );
                $deleted++;
            }
        }
    }

    return $deleted;

}

/**
 * 
 *  Deletes any log files that are larger than 10mb - daily
 * 
 **/
function wpdai_schedule_log_cleanup_function() {

    // Log init
    wpdai_write_log( 'Executing wpd_schedule_log_cleanup', 'cron' );

    // Cleanup all logs larger than 10mb
    $deletion_count = wpdai_delete_large_logs( 10 );

    // Log count
    wpdai_write_log( $deletion_count . ' Log files were deleted.', 'cron' );

    // Exports are served by link: don't leave them there.
    $export_count = wpdai_delete_old_export_files( DAY_IN_SECONDS );
    wpdai_write_log( $export_count . ' old export files were deleted.', 'cron' );

    // Log completion
    wpdai_write_log( 'Completed wpd_schedule_log_cleanup', 'cron' );

}

function wpdai_schedule_emails_function() {

	/**
	 *
	 *	Only take this seriously if we're at the 8th hour
	 *
	 */
	$site_time_hour     = (int) wpdai_site_date_time( 'H' );
	$site_day_of_week 	= wpdai_site_date_time( 'D' );
	$site_day_of_month 	= (int) wpdai_site_date_time( 'j' );
	$email_settings 	= get_option( 'wpd_ai_email_settings' );

    // Check if we've sent emails
    $daily_emails_sent      = get_option( 'wpd_ai_daily_emails_sent' ); // Check from date
    $weekly_emails_sent     = get_option( 'wpd_ai_weekly_emails_sent' ); // Check from date
    $monthly_emails_sent    = get_option( 'wpd_ai_monthly_emails_sent' ); // Check from date

    /**
     *
     *  Fix critical error
     *	Make convert_to_screen() available for WP_List class
     *
     */
    if ( ! function_exists('convert_to_screen') ) {
        require_once( ABSPATH . 'wp-admin/includes/admin.php' );
    }
    if ( ! class_exists( 'WP_List_Table' ) ) {
        require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
    }

    /**
     *
     *	Daily Emails
     *
     */
	$daily_from_date 	= wpdai_site_date_time( WPD_AI_PHP_ISO_DATE, 'yesterday' );
	$daily_to_date 		= wpdai_site_date_time( WPD_AI_PHP_ISO_DATE, 'yesterday' );

    // Only send once
    if ( $daily_emails_sent != $daily_from_date ) {

    	// Send profit report
    	if ( isset( $email_settings['profit-report']['frequency']['daily'] ) && $email_settings['profit-report']['frequency']['daily'] ) {

    		wpdai_email( 'wpd_profit_report', false, array(

    			'from_date' => $daily_from_date,
    			'to_date' 	=> $daily_to_date,
    			/* translators: %s: Plugin or site name */
    			'subject' 	=> sprintf( __( 'Your Daily Profit Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

    			)

    		);

    	}

    	// Send inventory report
    	// if ( $email_settings['inventory-report']['frequency']['daily'] ) {

    	// 	wpdai_email( 'wpd_inventory_report', false, array(

    	// 		'from_date' => $daily_from_date,
    	// 		'to_date' 	=> $daily_to_date,
    	// 		'subject' 	=> sprintf( __( 'Your Daily Inventory Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

    	// 		) 
    	// 	);

    	// }

    	// Send expense report
    	if ( isset( $email_settings['expense-report']['frequency']['daily'] ) && $email_settings['expense-report']['frequency']['daily'] ) {

    		wpdai_email( 'wpd_expense_report', false, array(

    			'from_date' => $daily_from_date,
    			'to_date' 	=> $daily_to_date,
    			/* translators: %s: Plugin or site name */
    			'subject' 	=> sprintf( __( 'Your Daily Expense Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

    			) 
    		);

    	}

        // Save the day weve sent
        update_option( 'wpd_ai_daily_emails_sent', $daily_from_date );

    }

    /**
     *
     *	Weekly Email
     *
     */
    if ( $site_day_of_week === 'Mon' ) {

    	$weekly_from_date 	= wpdai_site_date_time( WPD_AI_PHP_ISO_DATE, 'Monday last week' );
		$weekly_to_date 	= wpdai_site_date_time( WPD_AI_PHP_ISO_DATE, 'Sunday last week' );

        // Only send once
        if (  $weekly_emails_sent != $weekly_from_date ) {

        	// Send profit report
        	if ( isset( $email_settings['profit-report']['frequency']['weekly'] ) && $email_settings['profit-report']['frequency']['weekly'] ) {

        		wpdai_email( 'wpd_profit_report', false, array(

        			'from_date' => $weekly_from_date,
        			'to_date' 	=> $weekly_to_date,
        			/* translators: %s: Plugin or site name */
        			'subject' 	=> sprintf( __( 'Your Weekly Profit Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

        			) 
        		);

        	}

        	// Send inventory report
        	// if ( $email_settings['inventory-report']['frequency']['weekly'] ) {

        	// 	wpdai_email( 'wpd_inventory_report', false, array(

        	// 		'from_date' => $weekly_from_date,
        	// 		'to_date' 	=> $weekly_to_date,
        	// 		'subject' 	=> sprintf( __( 'Your Weekly Inventory Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

        	// 		) 
        	// 	);

        	// }

        	// Send expense report
        	if ( isset( $email_settings['expense-report']['frequency']['weekly'] ) && $email_settings['expense-report']['frequency']['weekly'] ) {

        		wpdai_email( 'wpd_expense_report', false, array(

        			'from_date' => $weekly_from_date,
        			'to_date' 	=> $weekly_to_date,
        			/* translators: %s: Plugin or site name */
        			'subject' 	=> sprintf( __( 'Your Weekly Expense Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

        			) 
        		);

        	}

            // Save the day weve sent
            update_option( 'wpd_ai_weekly_emails_sent', $weekly_from_date );

        }

    } 

    /**
     *
     *	Monthly Email
     *
     */
    if ( $site_day_of_month === 1 ) {

		$monthly_from_date 	= wpdai_site_date_time( WPD_AI_PHP_ISO_DATE, 'first day of last month' );
		$monthly_to_date 	= wpdai_site_date_time( WPD_AI_PHP_ISO_DATE, 'last day of last month' );

        // Only send once
        if ( $monthly_emails_sent != $monthly_from_date ) {

        	// Send profit report
        	if ( isset( $email_settings['profit-report']['frequency']['monthly'] ) && $email_settings['profit-report']['frequency']['monthly'] ) {

        		wpdai_email( 'wpd_profit_report', false, array(

        			'from_date' => $monthly_from_date,
        			'to_date' 	=> $monthly_to_date,
        			/* translators: %s: Plugin or site name */
        			'subject' 	=> sprintf( __( 'Your Monthly Profit Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

        			) 
        		);

        	}

        	// Send expense report
        	if ( isset( $email_settings['expense-report']['frequency']['monthly'] ) && $email_settings['expense-report']['frequency']['monthly'] ) {

        		wpdai_email( 'wpd_expense_report', false, array(

        			'from_date' => $monthly_from_date,
        			'to_date' 	=> $monthly_to_date,
        			/* translators: %s: Plugin or site name */
        			'subject' 	=> sprintf( __( 'Your Monthly Expense Report From %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'Alpha Insights' ),

        			) 
        		);

        	}

            // Save the day weve sent
            update_option( 'wpd_ai_monthly_emails_sent', $monthly_from_date );

        }

    }

}

/**
 * 
 * 	Enriches DB table for page_view events that don't have an object ID or type
 * 
 * 	@return bool|int Returns false on failure, or count of updates on success.
 * 
 **/
function wpdai_set_post_id_post_type_on_null_events_analytics_table() {

	// Load vars
	global $wpdb;
	$wpd_db 			= new WPDAI_Database_Interactor();
	$woo_events_table 	= $wpd_db->events_table;
	$count_of_updates 	= 0;
	$limit 				= 5000; // Roughly 10s
	
	// Prepare query
	$sql_query = 
		"SELECT ID, page_href, object_type, object_id
		FROM {$woo_events_table}
		WHERE 1=1
		AND object_id = 0
		AND event_type = 'page_view'
		AND object_type = ''
		ORDER BY date_created_gmt DESC
		LIMIT $limit";

	// Fetch Results
	$results = $wpdb->get_results( $sql_query, 'ARRAY_A' );

	// DB Error
	if ( $wpdb->last_error  ) {
		wpdai_write_log( 'Error updating the post ID\'s for null values in the analytics table.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return false;
	}

	// If we've got results
	if ( is_array($results) && ! empty($results) ) {
		
		foreach( $results as $page_view ) {

			// Fetch the data
			$row_id 	= $page_view['ID'];
			$page_href 	= sanitize_url( $page_view['page_href'] );
			$post_id 	= url_to_postid($page_href);

			// We've found the object
			if ( $post_id ) {

				// Get the post type
				$post_type = get_post_type($post_id);

				// Update table row
				$update = $wpdb->update( 
					$woo_events_table, 
					array( 'object_id' => $post_id, 'object_type' => $post_type ),
					array( 'ID' => $row_id ),
				);

				// Iterate success counter
				if ( $update ) $count_of_updates++;

			}

		}

	}

	// Return count of updates
	return $count_of_updates;

}