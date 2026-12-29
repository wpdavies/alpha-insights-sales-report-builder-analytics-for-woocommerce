<?php
/**
 *
 * Functions related to reporting
 * 
 * @package Alpha Insights
 * @version 5.0.0
 * @since 5.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/*
 * 
 *  Function for retrieving the data warehouse instance
 * 
 *  @param array $args The arguments to pass to the data warehouse constructor
 *  @return WPDAI_Data_Warehouse $data_warehouse The data warehouse instance
 * 
 *  @since 5.0.0
 * 
 *  @author WPDavies
 *  @link https://wpdavies.dev/
 * 
 */
function wpdai_data_warehouse( $args = array() ) {

    return new WPDAI_Data_Warehouse( $args );

}

/**
 * 
 *  Returns an array of all the registered data sources
 * 
 *  @return array $data_sources An array of all the registered data sources
 * 
 *  @since 5.0.0
 * 
 *  @author WPDavies
 *  @link https://wpdavies.dev/
 * 
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_get_registered_data_sources() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

    return WPDAI_Custom_Data_Source_Registry::get_entity_names();

}

/**
 * 
 *  Function for retrieving the IDs of all the default React Reports that come with Alpha Insights
 * 
 *  @return array $report_ids An array of the dashboard_ids of all the default React Reports that come with Alpha Insights
 * 
 *  @since 5.0.0
 * 
 *  @author WPDavies
 *  @link https://wpdavies.dev/
 * 
 */
function wpdai_get_default_react_report_ids() {

    $default_reports = wpdai_get_default_react_reports();
    $report_ids = array();
    foreach ( $default_reports as $report ) {
        $report_ids[] = $report['dashboard_id'] ?? 'unknown';
    }
    return $report_ids;
}

/**
 * 
 *  Function for retrieving all the default React Reports that come with Alpha Insights
 * 
 *  @return array $reports An array of default React reports with some basic meta data about the report. Does not include the configuration data.
 * 
 *  @since 5.0.0
 * 
 *  @author WPDavies
 *  @link https://wpdavies.dev/
 * 
 */
function wpdai_get_default_react_reports() {

    $response = array();

    try {
        // Get the reports directory path
        $reports_dir = WPD_AI_PATH . 'includes/reports/';
        
        if ( ! is_dir( $reports_dir ) ) {
            throw new Exception( 'Reports directory not found' );
        }

        // Get all JSON files in the reports directory
        $json_files = glob( $reports_dir . '*.json' );
        
        if ( empty( $json_files ) ) {
            throw new Exception( 'No default reports found' );
        }

        // Get currently installed reports
        $default_reports = array();

        foreach ( $json_files as $file_path ) {
            $filename = basename( $file_path );
            $slug = str_replace( array( 'dashboard-config-', '.json' ), '', $filename );
            
            // Read and parse the JSON file
            $json_content = file_get_contents( $file_path );
            if ( $json_content === false ) {
                continue;
            }

            $report_data = json_decode( $json_content, true );
            if ( json_last_error() !== JSON_ERROR_NONE ) {
                continue;
            }

            // Get the actual dashboard_id from the JSON file
            $actual_dashboard_id = isset( $report_data['dashboard_id'] ) ? $report_data['dashboard_id'] : $slug;

            if ( ! wpdai_is_default_report_available( $actual_dashboard_id ) ) {
                continue;
            }

            $default_reports[] = array(
                'dashboard_id' => $actual_dashboard_id,
                'name' => isset( $report_data['name'] ) ? $report_data['name'] : ucwords( str_replace( '-', ' ', $actual_dashboard_id ) ),
                'category' => isset( $report_data['report_category'] ) ? $report_data['report_category'] : 'sales_reports',
                'version' => isset( $report_data['version_number'] ) ? $report_data['version_number'] : '1.0',
                'icon' => isset( $report_data['icon'] ) ? $report_data['icon'] : 'bar_chart',
                'color' => isset( $report_data['color'] ) ? $report_data['color'] : 'blue',
                'file_path' => $file_path
            );
        }

    } catch ( Exception $e ) {
        WPDAI_Report_Builder::log_error( $e->getMessage() );
        $default_reports = array();
    }

    return $default_reports;

}

/**
 *
 *  Function for retrieving all installed React reports with their configuration data
 * 
 *  @return array $reports An array of installed React reports with their configuration data
 * 
 *  @since 5.0.0
 * 
 *  @author WPDavies
 *  @link https://wpdavies.dev/
 * 
 */
function wpdai_get_installed_react_reports() {

    $response = array();

    // Get all options that start with wpd_dashboard_config_
    global $wpdb;
    $dashboard_configs = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
            'wpd_dashboard_config_%'
        )
    );

    $reports = array();
    
    if ( $dashboard_configs ) {

        foreach ( $dashboard_configs as $config ) {

            // Parse the config data
            $config_data = maybe_unserialize( $config->option_value );
            
            if ( $config_data && is_array( $config_data ) ) {

                $reports[] = $config_data;
            }
        }
    }

    // Sort reports by menu_order (lowest first)
    usort($reports, function($a, $b) {
        $menu_order_a = isset($a['menu_order']) ? intval($a['menu_order']) : 0;
        $menu_order_b = isset($b['menu_order']) ? intval($b['menu_order']) : 0;
        
        return $menu_order_a - $menu_order_b;
    });

    return $reports;

}

/**
 * 
 * 	Checks if a given UTM key and value pair is valid for reporting
 * 
 * 	@param string $key The UTM key to check
 * 	@param string $value The UTM value to check
 * 	@return bool True if the key and value pair is valid, false otherwise
 * 
 **/
function wpdai_is_valid_reporting_utm_key_value_pair( $key, $value ) {

    // Handle arrays (when query parameter appears multiple times, parse_str returns an array)
    if ( is_array( $value ) ) {
        // For arrays, validate each value - return true if at least one is valid
        foreach ( $value as $single_value ) {
            if ( wpdai_is_valid_reporting_utm_key_value_pair( $key, $single_value ) ) {
                return true;
            }
        }
        return false;
    }

    // Default to true
    $valid = true;

    // Make sure the key is in our allowed keys
    if ( ! wpdai_is_valid_reporting_utm_key( $key ) ) $valid = false;

    // Make sure the value is valid
    if ( ! wpdai_is_valid_reporting_utm_value( $value ) ) $valid = false;

    // Pass through filter before returning
    return apply_filters( 'wpd_ai_is_valid_reporting_utm_key_value_pair', $valid, $key, $value );

}

/**
 * 
 * 	Checks if a given UTM value is valid for reporting
 * 
 * 	@param string $value The UTM value to check
 * 	@return bool True if the value is valid, false otherwise
 * 
 **/
function wpdai_is_valid_reporting_utm_value( $value ) {

    // Default to true
    $valid = true;

    // Ensure value is a string for string operations
    if ( ! is_string( $value ) ) {

        $valid = false;

    } else {

        // Make sure value is not empty
        if ( empty( $value ) ) $valid = false;

        // // Make sure the value is less than 255 characters
        if ( strlen( $value ) > 255 ) $valid = false;

        // // Make sure the value is greater than 1 character
        if ( strlen( $value ) < 2 ) $valid = false;

    }

    // Return filterable results before returning
    return apply_filters( 'wpd_ai_is_valid_reporting_utm_value', $valid, $value );

}

/**
 * 
 * 	Checks if a given UTM key is valid for reporting
 * 
 * 	@param string $key The UTM key to check
 * 	@return bool True if the key is valid, false otherwise
 * 
 **/
function wpdai_is_valid_reporting_utm_key( $key ) {

	$valid_utm_keys = wpdai_get_valid_reporting_utm_keys();

    $is_valid = in_array( $key, $valid_utm_keys );

    return apply_filters( 'wpd_ai_is_valid_reporting_utm_key', $is_valid, $key );

}

/**
 * 
 * 	Returns an array of valid UTM keys for reporting
 * 	These keys are used to filter reports by UTM parameters
 * 
 * 	@return array $valid_utm_keys An array of valid UTM keys
 * 
 **/
function wpdai_get_valid_reporting_utm_keys() {

	$valid_utm_keys = array(
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'utm_id',
        'ref',
        'coupon',
        'source',
        'campaign',
        'content',
        'medium',
        'term',
        's',
        'search',
        'google_cid',
        'meta_cid'
    );

	return apply_filters( 'wpd_ai_valid_reporting_utm_keys', $valid_utm_keys );

}

/**
 * Sanitize and decode JSON config data from POST request
 * 
 * Handles unslashing, URL decoding, HTML entity decoding, and JSON parsing
 * with fallback handling for double-escaped JSON.
 * 
 * @since 5.0.0
 * 
 * @param string|array $raw_data The raw POST data (string or already unslashed)
 * @param bool $url_decode Whether to URL decode the data (default: true for form-urlencoded)
 * @return array|WP_Error Decoded config array on success, WP_Error on failure
 */
function wpdai_sanitize_and_decode_json_config( $raw_data, $url_decode = true ) {
	
	// Handle array input (already processed)
	if ( is_array( $raw_data ) ) {
		return $raw_data;
	}
	
	// Ensure we have a string
	if ( ! is_string( $raw_data ) ) {
		return new WP_Error(
			'invalid_input',
			__( 'Config data must be a string or array.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
		);
	}
	
	// Return empty array if empty
	if ( empty( trim( $raw_data ) ) ) {
		return array();
	}
	
	// Unslash if needed (check if it looks like it needs unslashing)
	$config_json = wp_unslash( $raw_data );
	
	// URL decode if requested (for form-urlencoded POST data)
	if ( $url_decode ) {
		$config_json = urldecode( $config_json );
	}
	
	// Decode HTML entities if present (e.g., &quot; -> ")
	$config_json = html_entity_decode( $config_json, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	
	// First try to decode normally
	$config_data = json_decode( $config_json, true );
	$json_error = json_last_error();
	
	// If that fails, try to decode the escaped JSON (double-encoded case)
	if ( $json_error !== JSON_ERROR_NONE ) {
		$unescaped_json = stripslashes( $config_json );
		$config_data = json_decode( $unescaped_json, true );
		$json_error = json_last_error();
	}
	
	// If still failing, try removing outer quotes
	if ( $json_error !== JSON_ERROR_NONE ) {
		$trimmed_json = trim( $config_json, '"' );
		$trimmed_json = stripslashes( $trimmed_json );
		$config_data = json_decode( $trimmed_json, true );
		$json_error = json_last_error();
	}
	
	// If all attempts failed, return error
	if ( $json_error !== JSON_ERROR_NONE ) {
		return new WP_Error(
			'json_decode_failed',
			sprintf(
				/* translators: %s: JSON error message */
				__( 'Failed to parse JSON configuration: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				esc_html( json_last_error_msg() )
			),
			array(
				'json_error' => $json_error,
				'json_error_msg' => json_last_error_msg(),
				'raw_data_preview' => substr( $raw_data, 0, 200 ),
			)
		);
	}
	
	// Ensure we got an array
	if ( ! is_array( $config_data ) ) {
		return new WP_Error(
			'invalid_config_format',
			__( 'Decoded config must be an array.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
		);
	}
	
	// Sanitize the decoded array if the function exists
	if ( function_exists( 'wpdai_sanitize_json_decoded_array' ) ) {
		$config_data = wpdai_sanitize_json_decoded_array( $config_data );
	}
	
	return $config_data;
	
}

    
/**
 * Get dates from a preset
 * 
 * @param string $preset The preset name
 * @return array|false Array with 'from' and 'to' dates or false if invalid
 */
function wpdai_get_dates_from_preset( $preset ) {
    switch ($preset) {
        case 'today':
            return array(
                'from' => wp_date( 'Y-m-d' ),
                'to' => wp_date( 'Y-m-d' )
            );
        case 'yesterday':
            $yesterday = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-1 day' );
            return array(
                'from' => $yesterday->format( 'Y-m-d' ),
                'to' => $yesterday->format( 'Y-m-d' )
            );
        case 'this_week':
            // Get start of week (Monday) and end of week (Sunday)
            // Use WordPress timezone
            $today = new DateTime('now', wp_timezone());
            $day_of_week = $today->format('w'); // 0 = Sunday, 1 = Monday, etc.
            
            // Calculate days to subtract to get to Monday
            // If today is Sunday (0), go back 6 days to get to Monday
            // If today is Monday (1), go back 0 days
            // If today is Tuesday (2), go back 1 day, etc.
            $days_to_monday = $day_of_week == 0 ? 6 : $day_of_week - 1;
            
            $start_of_week = clone $today;
            $start_of_week->modify("-{$days_to_monday} days");
            
            $end_of_week = clone $start_of_week;
            $end_of_week->modify('+6 days'); // Sunday is 6 days after Monday
            
            return array(
                'from' => $start_of_week->format('Y-m-d'),
                'to' => $end_of_week->format('Y-m-d')
            );
        case 'this_month':
            return array(
                'from' => wp_date( 'Y-m-01' ),
                'to' => wp_date( 'Y-m-t' )
            );
        case 'last_month':
            $last_month = ( new DateTimeImmutable( 'first day of last month', wp_timezone() ) );
            return array(
                'from' => $last_month->format( 'Y-m-01' ),
                'to' => $last_month->format( 'Y-m-t' )
            );
        case 'month_to_date':
            return array(
                'from' => wp_date( 'Y-m-01' ),
                'to' => wp_date( 'Y-m-d' )
            );
        case 'this_year':
            return array(
                'from' => wp_date( 'Y-01-01' ),
                'to' => wp_date( 'Y-12-31' )
            );
        case 'last_year':
            $last_year = ( new DateTimeImmutable( 'first day of january last year', wp_timezone() ) );
            return array(
                'from' => $last_year->format( 'Y-01-01' ),
                'to' => $last_year->format( 'Y-12-31' )
            );
        case 'last_7_days':
            $from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-6 days' );
            return array(
                'from' => $from->format( 'Y-m-d' ),
                'to' => wp_date( 'Y-m-d' )
            );
        case 'last_30_days':
            $from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-29 days' );
            return array(
                'from' => $from->format( 'Y-m-d' ),
                'to' => wp_date( 'Y-m-d' )
            );
        case 'last_90_days':
            $from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-89 days' );
            return array(
                'from' => $from->format( 'Y-m-d' ),
                'to' => wp_date( 'Y-m-d' )
            );
        case 'last_12_months':
            $from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-1 year +1 day' );
            return array(
                'from' => $from->format( 'Y-m-d' ),
                'to' => wp_date( 'Y-m-d' )
            );
        case 'ytd':
            return array(
                'from' => wp_date( 'Y-01-01' ),
                'to' => wp_date( 'Y-m-d' )
            );
        case 'all_time':
            // Use site creation date or fall back to 5 years ago
            $start_date = wpdai_get_site_creation_date( WPD_AI_PHP_ISO_DATE ); // Y-m-d format
            
            // Validate the date
            if ( empty( $start_date ) || null === wpdai_local_date_string_to_utc_timestamp( $start_date, '00:00:00' ) ) {
                // Fall back to 5 years ago in site timezone
                $start_date = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-5 years' )->format( 'Y-m-d' );
            }
            
            return array(
                'from' => $start_date,
                'to' => wp_date( 'Y-m-d' )
            );
        default:
            return false;
    }
}

/**
 * Delete all sessions and events for a given IP address.
 *
 * Removes rows from the session data and WooCommerce events tables where ip_address matches.
 * Use for GDPR/privacy erasure or support (e.g. clearing test or abusive traffic).
 *
 * @param string $ip_address The IP address to delete data for.
 * @return array{ success: bool, sessions_deleted: int, events_deleted: int, message: string } Result with counts and message.
 *
 * @since 5.0.0
 */
function wpdai_delete_sessions_and_events_by_ip_address( $ip_address ) {

	$result = array(
		'success'           => false,
		'sessions_deleted'   => 0,
		'events_deleted'     => 0,
		'message'            => '',
	);

	if ( ! is_string( $ip_address ) || '' === trim( $ip_address ) ) {
		$result['message'] = __( 'Invalid IP address: must be a non-empty string.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		return $result;
	}

	$ip_address = sanitize_text_field( trim( $ip_address ) );
	if ( '' === $ip_address ) {
		$result['message'] = __( 'Invalid IP address after sanitization.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		return $result;
	}

	$db_interactor = new WPDAI_Database_Interactor();
	$events_table  = $db_interactor->events_table;
	$session_table = $db_interactor->session_data_table;

	global $wpdb;

	// Delete events for this IP (table/column names from whitelisted Database_Interactor).
	$events_deleted = $wpdb->delete(
		$events_table,
		array( 'ip_address' => $ip_address ),
		array( '%s' )
	);

	if ( false === $events_deleted ) {
		$result['message'] = __( 'Error deleting events for IP.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		if ( $wpdb->last_error ) {
			wpdai_write_log( 'wpdai_delete_sessions_and_events_by_ip_address events delete: ' . $wpdb->last_error, 'db_error' );
		}
		return $result;
	}

	$result['events_deleted'] = (int) $events_deleted;

	// Delete session data for this IP.
	$sessions_deleted = $wpdb->delete(
		$session_table,
		array( 'ip_address' => $ip_address ),
		array( '%s' )
	);

	if ( false === $sessions_deleted ) {
		$result['message'] = __( 'Events deleted but error deleting sessions for IP.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		if ( $wpdb->last_error ) {
			wpdai_write_log( 'wpdai_delete_sessions_and_events_by_ip_address session delete: ' . $wpdb->last_error, 'db_error' );
		}
		return $result;
	}

	$result['sessions_deleted'] = (int) $sessions_deleted;
	$result['success']          = true;
	$result['message']          = sprintf(
		/* translators: 1: number of sessions, 2: number of events */
		__( 'Deleted %1$d session(s) and %2$d event(s) for IP address.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		$result['sessions_deleted'],
		$result['events_deleted']
	);

	return $result;
}

/**
 * Whether Pro brand reporting payloads should be built.
 *
 * @return bool
 */
function wpdai_is_product_brand_reporting_enabled() {

	return defined( 'WPD_AI_PRO' ) && WPD_AI_PRO;

}

/**
 * Whether the store has at least one product assigned to product_brand or pa_brand.
 *
 * @return bool
 */
function wpdai_site_has_product_brand_data() {

	$taxonomies = function_exists( 'wpdai_get_product_brand_taxonomies' )
		? wpdai_get_product_brand_taxonomies()
		: array();

	if ( empty( $taxonomies ) ) {
		return false;
	}

	foreach ( $taxonomies as $taxonomy ) {
		$term_count = wp_count_terms(
			$taxonomy,
			array(
				'hide_empty' => true,
			)
		);

		if ( ! is_wp_error( $term_count ) && (int) $term_count > 0 ) {
			return true;
		}
	}

	return false;

}

/**
 * Whether Pro supplier reporting payloads should be built.
 *
 * @return bool
 */
function wpdai_is_product_supplier_reporting_enabled() {

	return defined( 'WPD_AI_PRO' ) && WPD_AI_PRO && taxonomy_exists( 'suppliers' );

}

/**
 * Whether the store has at least one supplier term in use.
 *
 * @return bool
 */
function wpdai_site_has_product_supplier_data() {

	if ( ! taxonomy_exists( 'suppliers' ) ) {
		return false;
	}

	$term_count = wp_count_terms(
		'suppliers',
		array(
			'hide_empty' => true,
		)
	);

	return ! is_wp_error( $term_count ) && (int) $term_count > 0;

}

/**
 * Whether a default report can be listed and installed in this build.
 *
 * Brand and Supplier Performance only have data in Pro, so the free build
 * must not offer them in the report library.
 *
 * @param string $dashboard_id Default report dashboard_id.
 * @return bool
 */
function wpdai_is_default_report_available( $dashboard_id ) {

	if ( 'brand-performance' === $dashboard_id ) {
		return wpdai_is_product_brand_reporting_enabled();
	}

	if ( 'supplier-performance' === $dashboard_id ) {
		return wpdai_is_product_supplier_reporting_enabled();
	}

	// Stock comes from the Stock Planner (Inventory module), ad spend from the ad platform modules.
	if ( 'inventory' === $dashboard_id ) {
		return function_exists( 'wpdai_is_module_enabled' ) && wpdai_is_module_enabled( 'inventory' );
	}

	if ( 'marketing-overview' === $dashboard_id ) {
		return function_exists( 'wpdai_is_module_enabled' ) && ( wpdai_is_module_enabled( 'meta_ads' ) || wpdai_is_module_enabled( 'google_ads' ) );
	}

	return true;

}

/**
 * Report categories. Each one is a group under Reports in the menu.
 *
 * @since 6.0.0
 * @return array<string, string> Category key => label.
 */
function wpdai_get_report_categories() {
	return apply_filters(
		'wpd_ai_report_categories',
		array(
			'sales'     => __( 'Sales & Profit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'products'  => __( 'Products', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'customers' => __( 'Customers', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'marketing' => __( 'Marketing', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'website'   => __( 'Website', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		)
	);
}

/**
 * The category key reports fall back to.
 *
 * @since 6.0.0
 * @return string
 */
function wpdai_get_default_report_category() {
	return 'sales';
}

/**
 * Category of each built-in report, used when a report has no category yet
 * or still has a pre-6.0 one (sales_reports, website_traffic).
 *
 * @since 6.0.0
 * @return array<string, string>
 */
function wpdai_get_builtin_report_category_map() {
	return apply_filters(
		'wpd_ai_builtin_report_category_map',
		array(
			'orders'                => 'sales',
			'all-orders'            => 'sales',
			'refunds'               => 'sales',
			'taxes'                 => 'sales',
			'coupons'               => 'sales',
			'profit-loss-statement' => 'sales',
			'overview'              => 'sales',
			'expenses'              => 'sales',
			'products'              => 'products',
			'products-sold'         => 'products',
			'brand-performance'     => 'products',
			'supplier-performance'  => 'products',
			'inventory'             => 'products',
			'customers'             => 'customers',
			'customer-list'         => 'customers',
			'subscriptions'         => 'customers',
			'retention'             => 'customers',
			'marketing-overview'    => 'marketing',
			'acquisitions'          => 'marketing',
			'acquisition-sources'   => 'marketing',
			'campaigns'             => 'marketing',
			'facebook'              => 'marketing',
			'google-ads'            => 'marketing',
			'experiments'           => 'marketing',
			'analytics-overview'    => 'website',
			'realtime-dashboard'    => 'website',
			'ecommerce-activity'    => 'website',
			'website-sessions'      => 'website',
			'form-submissions'      => 'website',
		)
	);
}

/**
 * Turn any stored category value into a current category key.
 *
 * @since 6.0.0
 * @param string $category     Stored category (may be a pre-6.0 value or empty).
 * @param string $dashboard_id Report ID, used for built-in reports with an old category.
 * @return string
 */
function wpdai_normalize_report_category( $category, $dashboard_id = '' ) {

	$categories = wpdai_get_report_categories();
	$category   = is_string( $category ) ? $category : '';

	if ( isset( $categories[ $category ] ) ) {
		return $category;
	}

	$builtin = wpdai_get_builtin_report_category_map();
	if ( $dashboard_id && isset( $builtin[ $dashboard_id ] ) && isset( $categories[ $builtin[ $dashboard_id ] ] ) ) {
		return $builtin[ $dashboard_id ];
	}

	if ( 'website_traffic' === $category ) {
		return 'website';
	}

	return wpdai_get_default_report_category();

}

/**
 * Category of a report config.
 *
 * @since 6.0.0
 * @param array $config Report config.
 * @return string
 */
function wpdai_get_report_category( $config ) {
	return wpdai_normalize_report_category(
		isset( $config['report_category'] ) ? $config['report_category'] : '',
		isset( $config['dashboard_id'] ) ? (string) $config['dashboard_id'] : ''
	);
}

/**
 * Reports shown somewhere other than Reports: the Store Dashboard is the
 * Dashboard page, the Profit & Loss has its own page, the Expense Report sits under Costs and the A/B report under A/B Tests.
 *
 * @since 6.0.0
 * @return string[]
 */
function wpdai_get_reports_shown_elsewhere() {
	return apply_filters( 'wpd_ai_reports_shown_elsewhere', array( 'profit-loss-statement', 'expenses', 'experiments' ) );
}

/**
 * Load translations for a React bundle and the screens it loads on demand.
 *
 * wp_set_script_translations() covers the bundle file only. WordPress.org builds a JSON file for
 * every JavaScript file that holds strings, so the screens split into their own files (the report
 * view and editor) have JSON files of their own that core never loads. This registers each of those
 * files under a handle that is never enqueued, looks up its translations the same way core does
 * (language packs first, then the plugin's languages folder), and passes them to wp.i18n before the
 * bundle runs.
 *
 * @param string $handle Registered handle of the bundle.
 * @param string $bundle Bundle path relative to the plugin root, e.g. assets/js/react-dashboard/dist/react-dashboard.js.
 * @param string $domain Text domain.
 */
function wpdai_set_react_script_translations( $handle, $bundle, $domain ) {
	$languages = WPD_AI_PATH . 'languages';
	wp_set_script_translations( $handle, $domain, $languages );

	if ( 'en_US' === determine_locale() ) {
		return;
	}

	$dir    = dirname( $bundle );
	$prefix = basename( $bundle, '.js' ) . '.';
	$chunks = glob( WPD_AI_PATH . $dir . '/' . $prefix . '*.js' );
	if ( empty( $chunks ) ) {
		return;
	}

	foreach ( $chunks as $chunk ) {
		$file         = basename( $chunk );
		$chunk_handle = $handle . '-i18n-' . substr( md5( $file ), 0, 10 );
		if ( ! wp_script_is( $chunk_handle, 'registered' ) ) {
			wp_register_script( $chunk_handle, WPD_AI_URL_PATH . $dir . '/' . $file, array(), WPD_AI_VER, true );
		}
		$json = load_script_textdomain( $chunk_handle, $domain, $languages );
		if ( ! $json ) {
			continue;
		}
		wp_add_inline_script(
			$handle,
			sprintf(
				'( function( domain, translations ) { var localeData = translations.locale_data[ domain ] || translations.locale_data.messages; localeData[""].domain = domain; wp.i18n.setLocaleData( localeData, domain ); } )( "%s", %s );',
				esc_js( $domain ),
				$json
			),
			'before'
		);
	}
}
