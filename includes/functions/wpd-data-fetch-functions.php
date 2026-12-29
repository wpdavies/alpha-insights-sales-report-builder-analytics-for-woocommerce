<?php
/**
 *
 * Data Fetch Related Functions
 * Typically used to fetch specific or small groups of analytics / calculations or data from the DB
 *
 * @package Alpha Insights
 * @version 5.0.0
 * @since 3.2.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 * Read a data-fetch cache value from object cache, then transient.
 *
 * @param string $cache_key   Cache key.
 * @param string $cache_group Object cache group.
 * @param int    $expiration  TTL used when promoting a transient into object cache.
 * @return mixed|null Cached value, or null on miss.
 */
function wpdai_get_data_fetch_cache( $cache_key, $cache_group = 'wpd_ai_fetch', $expiration = 0 ) {
	$found  = false;
	$cached = wp_cache_get( $cache_key, $cache_group, false, $found );
	if ( true === $found ) {
		return $cached;
	}

	$cached = get_transient( $cache_key );
	if ( false === $cached ) {
		return null;
	}

	if ( $expiration > 0 ) {
		wp_cache_set( $cache_key, $cached, $cache_group, $expiration );
	} else {
		wp_cache_set( $cache_key, $cached, $cache_group );
	}

	return $cached;
}

/**
 * Store a data-fetch cache value in object cache and a transient.
 *
 * @param string $cache_key   Cache key.
 * @param mixed  $value       Value to store.
 * @param int    $expiration  TTL in seconds.
 * @param string $cache_group Object cache group.
 * @return void
 */
function wpdai_set_data_fetch_cache( $cache_key, $value, $expiration, $cache_group = 'wpd_ai_fetch' ) {
	wp_cache_set( $cache_key, $value, $cache_group, $expiration );
	set_transient( $cache_key, $value, $expiration );
}


/**
 * 
 * 	Calculates whether this order is the first order for a particular customer
 * 	Will check the order's date created and search backward to see if any other orders have been placed by this email address (so that we are checking guests too)
 * 
 * 	@author Christopher Davies -> WP Davies
 * 	@link https://wpdavies.dev/woocommerce-new-vs-returning-customers/
 *  @param WC_Order|int $order Order object or order_id
 * 	@param bool $use_cache, Defaults to True, will check transients, if not set we will force a recalculation
 *  @return bool $bool True if this is this customer's first order, false if they've ordered prior to this order date
 * 
 **/
function wpdai_customers_first_order( $order, $use_cache = true ) {
	
	// Check if we've passed an Order ID
	if ( is_int($order) && $order > 0 ) {
		$order = wc_get_order( $order );
	}

	// Safety check
	if ( ! is_a( $order, 'WC_Order' ) ) return false;

	// Transient Management
	$transient_key = '_wpd_customer_first_order_id_' . $order->get_id();
	if ( $use_cache ) {

		$cached_result 	= get_transient( $transient_key );
		if ( is_numeric( $cached_result ) ) return (bool) (int) $cached_result;

	}

	// Date created
	$date_created =  $order->get_date_created();
	if ( is_a($date_created, 'WC_DateTime') ) {
		$date_created = $date_created->getTimestamp(); // Must use gettimestamp not getoffsettimestamp
	} else {
		return false; // Can't check a date?
	}

	// Unique Identifier
	$billing_email = $order->get_billing_email();

	// New customer if they haven't got a billing email?
	if ( empty($billing_email) ) {
		return true;
	}

	// Search for orders with the same billing address that are older than this order
	$args = array(
		'limit' 		=> 1,
		'billing_email' => $billing_email,
		'date_created' 	=> '<' . $date_created, // This must be in UTC -> causing issues when we compare against offset timestamp
		'return' 		=> 'ids',
		'status' 		=> wpdai_paid_order_statuses()
	);

	// Search for orders
	$orders = wc_get_orders( $args );

	// Store result as var so we can update transients
	$result = false;

	if ( empty($orders) ) {
		$result = true; // No orders found, this must be the first
	}

	//  30 Days
	$expiration = 86400 * 30;

	// Update transient (30 days). Store as 1 or 0. Only when caching is on, as the key is set above.
	if ( $use_cache ) {
		set_transient( $transient_key, (int) $result, $expiration );
	}

	// Return result
	return $result;

}

/**
 * 
 * 	Calculates whether this order is the first order for a particular customer
 * 	Will check the order's date created and search backward to see if any other orders have been placed by this email address (so that we are checking guests too)
 * 
 *  @param string $email_address The email address to check for orders
 *  @return int Count of orders found from the email address
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 *
 **/
function wpdai_customer_order_ids_by_email_address( string $email_address ) {

	// Safety check
	if ( empty($email_address) || ! is_string($email_address) ) return 0;

	$email_address = sanitize_email( $email_address );
	if ( '' === $email_address ) {
		return 0;
	}

	$expiration  = 15 * MINUTE_IN_SECONDS;
	$cache_key   = '_wpd_ai_order_ids_email_' . md5( strtolower( $email_address ) );
	$cache_group = 'wpd_ai_customers';
	$cached      = wpdai_get_data_fetch_cache( $cache_key, $cache_group, $expiration );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$args = array(
		'limit' 		=> -1,
		'billing_email' => $email_address,
		'status' 		=> wpdai_paid_order_statuses(),
		'return' 		=> 'ids',
	);

	$orders = wc_get_orders( $args );
	if ( ! is_array( $orders ) ) {
		$orders = array();
	}

	wpdai_set_data_fetch_cache( $cache_key, $orders, $expiration, $cache_group );

	return $orders;

}

/**
 * 
 * 	Calculates whether this order is the first order for a particular customer
 * 	Will check the order's date created and search backward to see if any other orders have been placed by this email address (so that we are checking guests too)
 * 
 *  @param string $email_address The email address to check for orders
 *  @return int Count of orders found from the email address
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 *
 **/
function wpdai_customer_order_count_by_email_address( string $email_address ) {

	// Safety check
	if ( empty($email_address) || ! is_string($email_address) ) return 0;

	$orders = wpdai_customer_order_ids_by_email_address( $email_address );

	if ( is_array($orders) && ! empty($orders) ) {
		return count($orders);
	} else {
		return 0;
	}

}

/**
 * 
 * 	Get total lifetime value of a customer by their User ID
 * 
 * 	Will check the orders from the user_id and merge that with a check on the email address
 *  in case they checked out as a guest
 * 
 *  @param int $user_id The User ID
 *  @return float The total revenue reported from WooCommerce against the User ID
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 * 
 **/
function wpdai_customer_lifetime_value_by_email_address( string $email_address ) {

	$lifetime_value = (float) 0;
	$customer_order_ids = wpdai_customer_order_ids_by_email_address( $email_address );

	if ( is_array($customer_order_ids) && ! empty($customer_order_ids) ) {

		foreach( $customer_order_ids as $order_id ) {

			$order = wc_get_order( $order_id );

			if ( ! is_a($order, 'WC_Order') ) continue; 

			$order_revenue = $order->get_total();
			$lifetime_value += $order_revenue;

		}

		return $lifetime_value;

	} else {

		return $lifetime_value;

	}

}

/**
 * 
 * 	Get total lifetime value of a customer by their User ID
 * 
 * 	Will check the orders from the user_id and merge that with a check on the email address
 *  in case they checked out as a guest
 * 
 *  @param int $user_id The User ID
 *  @return float The total revenue reported from WooCommerce against the User ID
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 * 
 **/
function wpdai_customer_average_order_value_by_email_address( string $email_address) {

	$order_count = wpdai_customer_order_count_by_email_address( $email_address );
	$lifetime_value = wpdai_customer_lifetime_value_by_email_address( $email_address );

	$aov = wpdai_divide( $lifetime_value, $order_count );
	return $aov;

}

/**
 * 
 * 	Get all order_ids found under the User ID
 * 
 * 	Will check the orders from the user_id and merge that with a check on the email address
 *  in case they checked out as a guest
 * 
 *  @param int $user_id The User ID
 *  @return array Array of Order Ids, empty array if nothing found
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 * 
 **/
function wpdai_customer_order_ids_by_user_id( int $user_id ) {

	// Safety check
	if ( ! is_numeric($user_id) || $user_id === 0 ) return 0;

	// Get orders by user_id
	$args = array(
		'limit' 		=> -1,
		'customer_id' 	=> $user_id,
		'return' 		=> 'ids',
		'type' 			=> array( 'shop_order' ),
		'status' 		=> wpdai_paid_order_statuses()
	);

	$orders = wc_get_orders( $args );

	if ( is_array($orders) && ! empty($orders) ) {

		$user_id_orders = $orders;

	} else {

		$user_id_orders = array();

	}

	// // Now search by their email address in case they checkout out as a guest
	// $user = get_userdata( $user_id );
	// if ( is_a( $user, 'WP_User' ) ) {

	// 	$email_address = $user->user_email;

	// 	if ( is_string($email_address) && ! empty($email_address) ) {

	// 		// Get orders by email address
	// 		$args = array(
	// 			'limit' 		=> -1,
	// 			'billing_email' => $email_address,
	// 			'return' 		=> 'ids',
	// 			'type' 			=> array( 'shop_order' ),
	// 			'status' 		=> wpdai_paid_order_statuses()
	// 		);
	// 		$orders = wc_get_orders( $args );
	// 		if ( is_array($orders) && ! empty($orders) ) {
	// 			$email_address_orders = $orders;
	// 		} else {
	// 			$email_address_orders = array();
	// 		}

	// 		// Now merge the two for unique id's, and return the results.
	// 		$merged_order_ids = array_unique( array_merge( $email_address_orders, $user_id_orders ) );

	// 		// Return unique merged count
	// 		return $merged_order_ids;

	// 	} else {

	// 		// Return user id orders, email address check failed
	// 		return $user_id_orders;

	// 	}

	// } else {

	// 	// Return user id orders, user check failed
	// 	return $user_id_orders;

	// }

	return $user_id_orders;

}

/**
 * 
 * 	Get total order count by User ID
 * 
 * 	Will check the orders from the user_id and merge that with a check on the email address
 *  in case they checked out as a guest
 * 
 *  @param int $user_id The User ID
 *  @return int Count of orders, returns 0 if we found nothing
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 * 
 **/
function wpdai_customer_order_count_by_user_id( int $user_id ) {

	$customer_order_ids = wpdai_customer_order_ids_by_user_id( $user_id );

	if ( is_array($customer_order_ids) && ! empty($customer_order_ids) ) {

		return count($customer_order_ids);

	} else {

		return 0;

	}

}

/**
 * 
 * 	Get total lifetime value of a customer by their User ID
 * 
 * 	Will check the orders from the user_id and merge that with a check on the email address
 *  in case they checked out as a guest
 * 
 *  @param int $user_id The User ID
 *  @return float The total revenue reported from WooCommerce against the User ID
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 * 
 **/
function wpdai_customer_lifetime_value_by_user_id( int $user_id ) {

	$lifetime_value = (float) 0;
	$customer_order_ids = wpdai_customer_order_ids_by_user_id( $user_id );

	if ( is_array($customer_order_ids) && ! empty($customer_order_ids) ) {

		foreach( $customer_order_ids as $order_id ) {

			$order = wc_get_order( $order_id );

			if ( ! is_a($order, 'WC_Order') ) continue; 

			$order_revenue = $order->get_total();
			$lifetime_value += $order_revenue;

		}

		return $lifetime_value;

	} else {

		return $lifetime_value;

	}

}

/**
 * 
 * 	Fetches all standard customer statistics relating to transactional data
 * 
 * 	@return array An array of data
 * 
 **/
function wpdai_get_customer_transaction_statistics_by_user_id( $user_id ) {

	// Defaults
	$customer_behaviour = array(
		'order_count' => 0,
		'lifetime_value' => 0,
		'average_order_value' => 0,
		'order_ids' => 0
	);

	// Safety Check
	if ( ! is_numeric($user_id) || $user_id < 1 ) return $customer_behaviour;

	$lifetime_value 		= 0;
	$order_count 			= 0;
	$average_order_value 	= 0;
	$customer_order_ids 	= wpdai_customer_order_ids_by_user_id( $user_id );

	if ( is_array($customer_order_ids) && ! empty($customer_order_ids) ) {

		foreach( $customer_order_ids as $order_id ) {

			$order = wc_get_order( $order_id );

			if ( ! is_a($order, 'WC_Order') ) continue; 

			$order_revenue = $order->get_total();
			$lifetime_value += $order_revenue;

		}

		// Calcs
		$order_count = count( $customer_order_ids );
		$average_order_value = wpdai_divide( $lifetime_value, $order_count );

		// Update values
		$customer_behaviour['order_count'] = $order_count;
		$customer_behaviour['lifetime_value'] = $lifetime_value;
		$customer_behaviour['average_order_value'] = $average_order_value;
		$customer_behaviour['order_ids'] = $customer_order_ids;

	}

	return $customer_behaviour;

}

/**
 * 
 * 	Get total lifetime value of a customer by their User ID
 * 
 * 	Will check the orders from the user_id and merge that with a check on the email address
 *  in case they checked out as a guest
 * 
 *  @param int $user_id The User ID
 *  @return float The total revenue reported from WooCommerce against the User ID
 *  @author WP Davies - Christopher Davies
 *  @since 2.0.50
 * 
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_customer_average_order_value_by_user_id( int $user_id ) {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	$order_count = wpdai_customer_order_count_by_user_id( $user_id );
	$lifetime_value = wpdai_customer_lifetime_value_by_user_id( $user_id );

	$aov = wpdai_divide( $lifetime_value, $order_count );
	return $aov;

}

/**
 * 
 * Fetch all data from a session using a session id
 * 
 * @param string $session_id
 * @return array with key value pairs e.g. page_views, etc etc or empty array if no data found
 * 
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_fetch_session_data( $session_id ) {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	// Safety check
	if ( ! is_string($session_id) || empty($session_id) ) return array();

	$filter = array(
		'date_preset' => 'all_time',
		'data_filters' => array(
			'website_traffic' => array(
				'session_id' => array( $session_id )
			)
		)
	);
	$wpd_data = wpdai_data_warehouse( $filter );
	$wpd_data->fetch_data( array( 'analytics' ) );
	$session_tables = $wpd_data->get_data('analytics', 'data_table');

	// Sanity check
	if ( ! is_array($session_tables) || ! isset($session_tables['sessions']) || ! is_array($session_tables['sessions']) ) return array();

	// Otherwise return the results
	$session = reset( $session_tables['sessions'] );
	return $session;

}

/**
 * 
 * Get the total count of sessions by User ID
 * 
 * @param int $user_id The user id to check in the analytics DB
 * @return int|false Count of sessions found for User ID or false on error
 * 
 */
function wpdai_get_session_count_by_user_id( $user_id ) {

	// Safety check
	if ( ! is_numeric($user_id) || empty($user_id) ) return false;

	$user_id     = absint( $user_id );
	$expiration  = 15 * MINUTE_IN_SECONDS;
	$cache_key   = '_wpd_ai_session_count_user_' . $user_id;
	$cache_group = 'wpd_ai_sessions';
	$cached      = wpdai_get_data_fetch_cache( $cache_key, $cache_group, $expiration );
	if ( is_numeric( $cached ) ) {
		return (int) $cached;
	}

	$session_data = wpdai_count_sessions_from_session_table( 'user_id', $user_id );

	if ( is_numeric( $session_data ) ) {
		wpdai_set_data_fetch_cache( $cache_key, (int) $session_data, $expiration, $cache_group );
		return (int) $session_data;
	}

	return $session_data;

}

/**
 * 
 * Get the total count of sessions by Ip Address
 * 
 * @param string $ip_address The IP Address to check in the analytics DB
 * @return int|false Count of sessions found for Ip Address or false on error
 * 
 */
function wpdai_get_session_count_by_ip_address( $ip_address ) {

	// Safety check
	if ( ! is_string($ip_address) || empty($ip_address) ) return false;

	$ip_address  = sanitize_text_field( $ip_address );
	$expiration  = 15 * MINUTE_IN_SECONDS;
	$cache_key   = '_wpd_ai_session_count_ip_' . md5( $ip_address );
	$cache_group = 'wpd_ai_sessions';
	$cached      = wpdai_get_data_fetch_cache( $cache_key, $cache_group, $expiration );
	if ( is_numeric( $cached ) ) {
		return (int) $cached;
	}

	$session_data = wpdai_count_sessions_from_session_table( 'ip_address', $ip_address );

	if ( is_numeric( $session_data ) ) {
		wpdai_set_data_fetch_cache( $cache_key, (int) $session_data, $expiration, $cache_group );
		return (int) $session_data;
	}

	return $session_data;

}

/**
 * Count sessions that have events for a session-table column value.
 *
 * @param string     $column Column name (user_id or ip_address).
 * @param int|string $value  Column value.
 * @return int|false
 */
function wpdai_count_sessions_from_session_table( $column, $value ) {

	global $wpdb;

	$allowed_columns = array( 'user_id', 'ip_address' );
	if ( ! in_array( $column, $allowed_columns, true ) ) {
		return false;
	}

	$db_interactor      = new WPDAI_Database_Interactor();
	$session_data_table = $db_interactor->session_data_table;
	$events_table       = $db_interactor->events_table;

	if ( ! in_array( $session_data_table, $db_interactor->get_managed_tables(), true ) || ! in_array( $events_table, $db_interactor->get_managed_tables(), true ) ) {
		return false;
	}

	$engaged_sql = '';
	if ( function_exists( 'wpdai_get_analytics_settings' ) ) {
		$settings = wpdai_get_analytics_settings();
		if ( ! empty( $settings['only_track_engaged_sessions'] ) ) {
			$engaged_sql = ' AND ( s.engaged_session = 1 OR s.date_created_gmt != s.date_updated_gmt )';
		}
	}

	$value_placeholder = ( 'user_id' === $column ) ? '%d' : '%s';

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names are allow-listed.
	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*)
			FROM {$session_data_table} s
			WHERE s.{$column} = {$value_placeholder}
			AND EXISTS (
				SELECT 1 FROM {$events_table} e WHERE e.session_id = s.session_id
			)
			{$engaged_sql}",
			$value
		)
	);

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error counting sessions from session table.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		return false;
	}

	return is_numeric( $count ) ? (int) $count : false;
}

/**
 * Fetch the visitor IP stored on an analytics session.
 *
 * @param string $session_id Analytics session ID.
 * @return string
 */
function wpdai_get_session_ip_address_by_session_id( $session_id ) {
	if ( ! is_string( $session_id ) || '' === trim( $session_id ) ) {
		return '';
	}

	$session_id    = sanitize_text_field( $session_id );
	$cache_key     = '_wpd_ai_session_ip_' . md5( $session_id );
	$cache_group   = 'wpd_ai_sessions';
	$cached_ip     = wp_cache_get( $cache_key, $cache_group );

	if ( false === $cached_ip ) {
		$cached_ip = get_transient( $cache_key );
		if ( is_string( $cached_ip ) && '' !== $cached_ip ) {
			wp_cache_set( $cache_key, $cached_ip, $cache_group, DAY_IN_SECONDS );
		}
	}

	if ( is_string( $cached_ip ) && '' !== $cached_ip && '0' !== $cached_ip ) {
		return sanitize_text_field( $cached_ip );
	}

	global $wpdb;

	$db_interactor = new WPDAI_Database_Interactor();
	$table_name    = $db_interactor->session_data_table;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is validated via Database Interactor whitelist.
	$ip_address = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT ip_address FROM {$table_name} WHERE session_id = %s LIMIT 1",
			$session_id
		)
	);

	if ( ! is_string( $ip_address ) ) {
		return '';
	}

	$ip_address = sanitize_text_field( $ip_address );
	if ( '' === $ip_address || '0' === $ip_address ) {
		return '';
	}

	wp_cache_set( $cache_key, $ip_address, $cache_group, DAY_IN_SECONDS );
	set_transient( $cache_key, $ip_address, DAY_IN_SECONDS );

	return $ip_address;
}

/**
 * Resolve the analytics visitor IP for an order.
 *
 * Prefers the IP on the attributed analytics session. Falls back to WooCommerce's
 * customer IP when no session is linked or the session has no IP.
 *
 * @param WC_Order $order Order object.
 * @return string
 */
function wpdai_get_analytics_ip_address_from_order( $order ) {
	$ip_address = '';

	if ( is_a( $order, 'WC_Order' ) ) {
		$session_id = $order->get_meta( '_wpd_ai_session_id' );
		if ( is_string( $session_id ) && '' !== $session_id ) {
			$ip_address = wpdai_get_session_ip_address_by_session_id( $session_id );
		}

		if ( '' === $ip_address ) {
			$ip_address = (string) $order->get_customer_ip_address();
		}
	}

	return sanitize_text_field( $ip_address );
}

/**
 * Event types included in the order browsing-history timeline.
 *
 * @return array<int, string>
 */
function wpdai_get_browsing_history_event_types() {
	$types = array(
		'page_view',
		'product_click',
		'add_to_cart',
		'remove_from_cart',
		'viewed_cart_page',
		'init_checkout',
		'viewed_checkout_page',
		'checkout_error',
		'transaction',
		'product_purchase',
		'form_submit',
		'log_in',
		'log_out',
	);

	/**
	 * Filter event types shown in the order browsing history modal.
	 *
	 * @param array<int, string> $types Event type slugs.
	 */
	return (array) apply_filters( 'wpd_ai_order_browsing_history_event_types', $types );
}

/**
 * Human-readable label for an analytics event type.
 *
 * @param string $event_type Event type slug.
 * @return string
 */
function wpdai_get_browsing_history_event_label( $event_type ) {
	$event_type = sanitize_key( (string) $event_type );
	$labels     = array(
		'page_view'             => __( 'Page view', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'product_click'         => __( 'Product click', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'add_to_cart'           => __( 'Add to cart', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'remove_from_cart'      => __( 'Removed from cart', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'viewed_cart_page'      => __( 'Viewed cart', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'init_checkout'         => __( 'Started checkout', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'viewed_checkout_page'  => __( 'Viewed checkout', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'checkout_error'        => __( 'Checkout error', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'transaction'           => __( 'Purchase', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'product_purchase'      => __( 'Product purchased', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'form_submit'           => __( 'Form submit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'log_in'                => __( 'Logged in', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		'log_out'               => __( 'Logged out', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
	);

	if ( isset( $labels[ $event_type ] ) ) {
		return $labels[ $event_type ];
	}

	$fallback = str_replace( '_', ' ', $event_type );
	return $fallback ? ucwords( $fallback ) : __( 'Event', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
}

/**
 * Format a GMT datetime for display in the site timezone.
 *
 * @param string $gmt_datetime MySQL GMT datetime.
 * @return string
 */
function wpdai_format_browsing_history_datetime( $gmt_datetime ) {
	if ( ! is_string( $gmt_datetime ) || '' === trim( $gmt_datetime ) ) {
		return '';
	}

	$timestamp = strtotime( $gmt_datetime . ' UTC' );
	if ( ! $timestamp ) {
		return '';
	}

	$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	if ( function_exists( 'wp_date' ) ) {
		return wp_date( $format, $timestamp );
	}

	return date_i18n( $format, $timestamp );
}

/**
 * Compact duration between two GMT datetimes.
 *
 * @param string $start_gmt Start datetime.
 * @param string $end_gmt   End datetime.
 * @return string
 */
function wpdai_format_browsing_history_duration( $start_gmt, $end_gmt ) {
	$start = strtotime( (string) $start_gmt . ' UTC' );
	$end   = strtotime( (string) $end_gmt . ' UTC' );

	if ( ! $start || ! $end || $end < $start ) {
		return '';
	}

	$seconds = $end - $start;
	if ( $seconds < 60 ) {
		/* translators: %d: seconds */
		return sprintf( _n( '%d sec', '%d secs', $seconds, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $seconds );
	}

	$minutes = (int) floor( $seconds / 60 );
	if ( $minutes < 60 ) {
		/* translators: %d: minutes */
		return sprintf( _n( '%d min', '%d mins', $minutes, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $minutes );
	}

	$hours            = (int) floor( $minutes / 60 );
	$remaining_minutes = $minutes % 60;
	if ( $remaining_minutes < 1 ) {
		/* translators: %d: hours */
		return sprintf( _n( '%d hr', '%d hrs', $hours, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $hours );
	}

	/* translators: 1: hours, 2: minutes */
	return sprintf( __( '%1$d hr %2$d min', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $hours, $remaining_minutes );
}

/**
 * Display path for a stored URL.
 *
 * @param string $url Full URL.
 * @return string
 */
function wpdai_get_browsing_history_url_path( $url ) {
	if ( ! is_string( $url ) || '' === $url ) {
		return '';
	}

	$parsed = wp_parse_url( $url );
	if ( ! is_array( $parsed ) ) {
		return $url;
	}

	$path = isset( $parsed['path'] ) && '' !== $parsed['path'] ? $parsed['path'] : '/';
	if ( ! empty( $parsed['query'] ) ) {
		$path .= '?' . $parsed['query'];
	}

	return $path;
}

/**
 * Load session + event browsing history for an order's visitor IP.
 *
 * @param int $order_id Order ID.
 * @return array<string, mixed>|\WP_Error
 */
function wpdai_get_order_browsing_history( $order_id ) {
	$order_id = absint( $order_id );
	if ( $order_id < 1 ) {
		return new WP_Error( 'invalid_order', __( 'Invalid order.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	$order = wc_get_order( $order_id );
	if ( ! is_a( $order, 'WC_Order' ) ) {
		return new WP_Error( 'invalid_order', __( 'Order not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	$ip_address          = wpdai_get_analytics_ip_address_from_order( $order );
	$order_session_id    = sanitize_text_field( (string) $order->get_meta( '_wpd_ai_session_id' ) );
	$session_limit       = (int) apply_filters( 'wpd_ai_order_browsing_history_session_limit', 80 );
	$session_limit       = max( 1, min( 200, $session_limit ) );

	global $wpdb;
	$db_interactor = new WPDAI_Database_Interactor();
	$session_table = $db_interactor->session_data_table;
	$events_table  = $db_interactor->events_table;

	$managed_tables = $db_interactor->get_managed_tables();
	if ( ! in_array( $session_table, $managed_tables, true ) || ! in_array( $events_table, $managed_tables, true ) ) {
		return new WP_Error( 'invalid_table', __( 'Analytics tables are not available.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	$sessions = array();

	if ( '' !== $ip_address ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is validated via Database Interactor whitelist.
		$ip_sessions = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT session_id, landing_page, referral_url, date_created_gmt, date_updated_gmt, device_category, operating_system, browser, additional_data
				FROM {$session_table}
				WHERE ip_address = %s
				ORDER BY date_created_gmt DESC
				LIMIT %d",
				$ip_address,
				$session_limit
			),
			ARRAY_A
		);

		if ( is_array( $ip_sessions ) ) {
			$sessions = $ip_sessions;
		}
	}

	if ( '' !== $order_session_id ) {
		$found_order_session = false;
		foreach ( $sessions as $session_row ) {
			if ( isset( $session_row['session_id'] ) && $session_row['session_id'] === $order_session_id ) {
				$found_order_session = true;
				break;
			}
		}

		if ( ! $found_order_session ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is validated via Database Interactor whitelist.
			$order_session = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT session_id, landing_page, referral_url, date_created_gmt, date_updated_gmt, device_category, operating_system, browser, additional_data
					FROM {$session_table}
					WHERE session_id = %s
					LIMIT 1",
					$order_session_id
				),
				ARRAY_A
			);

			if ( is_array( $order_session ) ) {
				array_unshift( $sessions, $order_session );
			}
		}
	}

	if ( empty( $sessions ) ) {
		return array(
			'sessions'      => array(),
			'session_count' => 0,
			'ip_address'    => $ip_address,
		);
	}

	$session_ids = array();
	foreach ( $sessions as $session_row ) {
		if ( ! empty( $session_row['session_id'] ) ) {
			$session_ids[] = (string) $session_row['session_id'];
		}
	}
	$session_ids = array_values( array_unique( $session_ids ) );

	$event_types = wpdai_get_browsing_history_event_types();
	$events_by_session = array();

	if ( ! empty( $session_ids ) && ! empty( $event_types ) ) {
		$session_placeholders = implode( ',', array_fill( 0, count( $session_ids ), '%s' ) );
		$event_placeholders   = implode( ',', array_fill( 0, count( $event_types ), '%s' ) );
		$query_args           = array_merge( $session_ids, $event_types );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name is validated; placeholders are generated from counted arrays.
		$event_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT session_id, page_href, event_type, object_type, object_id, product_id, date_created_gmt
				FROM {$events_table}
				WHERE session_id IN ({$session_placeholders})
				AND event_type IN ({$event_placeholders})
				ORDER BY date_created_gmt ASC",
				$query_args
			),
			ARRAY_A
		);

		if ( is_array( $event_rows ) ) {
			foreach ( $event_rows as $event_row ) {
				$event_session_id = isset( $event_row['session_id'] ) ? (string) $event_row['session_id'] : '';
				if ( '' === $event_session_id ) {
					continue;
				}

				$page_href = isset( $event_row['page_href'] ) ? (string) $event_row['page_href'] : '';
				$events_by_session[ $event_session_id ][] = array(
					'time'        => wpdai_format_browsing_history_datetime( $event_row['date_created_gmt'] ?? '' ),
					'type'        => sanitize_key( $event_row['event_type'] ?? '' ),
					'type_label'  => wpdai_get_browsing_history_event_label( $event_row['event_type'] ?? '' ),
					'url'         => esc_url_raw( $page_href ),
					'path'        => wpdai_get_browsing_history_url_path( $page_href ),
					'object_type' => sanitize_key( $event_row['object_type'] ?? '' ),
				);
			}
		}
	}

	$formatted = array();
	foreach ( $sessions as $session_row ) {
		$session_id   = isset( $session_row['session_id'] ) ? (string) $session_row['session_id'] : '';
		$landing_page = isset( $session_row['landing_page'] ) ? (string) $session_row['landing_page'] : '';
		$referral_url = isset( $session_row['referral_url'] ) ? (string) $session_row['referral_url'] : '';
		$query_params = function_exists( 'wpdai_get_query_params' ) ? wpdai_get_query_params( $landing_page ) : array();
		$user_agent   = class_exists( 'WPDAI_Traffic_Type_Detection' )
			? WPDAI_Traffic_Type_Detection::user_agent_from_additional_data( $session_row['additional_data'] ?? '' )
			: '';
		$traffic      = function_exists( 'wpdai_get_traffic_type' ) ? wpdai_get_traffic_type( $referral_url, $query_params, $user_agent ) : '';
		$page_views   = isset( $events_by_session[ $session_id ] ) ? $events_by_session[ $session_id ] : array();

		$device_bits = array_filter(
			array(
				isset( $session_row['device_category'] ) ? $session_row['device_category'] : '',
				isset( $session_row['browser'] ) ? $session_row['browser'] : '',
				isset( $session_row['operating_system'] ) ? $session_row['operating_system'] : '',
			)
		);

		$has_order = ( $session_id === $order_session_id && '' !== $order_session_id );
		if ( ! $has_order ) {
			foreach ( $page_views as $event ) {
				if ( isset( $event['type'] ) && in_array( $event['type'], array( 'transaction', 'product_purchase' ), true ) ) {
					$has_order = true;
					break;
				}
			}
		}

		$formatted[] = array(
			'session_id'        => $session_id,
			'is_order_session'  => ( $session_id === $order_session_id && '' !== $order_session_id ),
			'has_order'         => $has_order,
			'started_at'        => wpdai_format_browsing_history_datetime( $session_row['date_created_gmt'] ?? '' ),
			'ended_at'          => wpdai_format_browsing_history_datetime( $session_row['date_updated_gmt'] ?? '' ),
			'duration'          => wpdai_format_browsing_history_duration( $session_row['date_created_gmt'] ?? '', $session_row['date_updated_gmt'] ?? '' ),
			'traffic_source'    => is_string( $traffic ) ? $traffic : '',
			'landing_page'      => esc_url_raw( $landing_page ),
			'landing_page_path' => wpdai_get_browsing_history_url_path( $landing_page ),
			'referral'          => $referral_url,
			'device'            => implode( ' · ', $device_bits ),
			'page_view_count'   => count( $page_views ),
			'page_views'        => $page_views,
			'_sort'             => isset( $session_row['date_created_gmt'] ) ? (string) $session_row['date_created_gmt'] : '',
		);
	}

	usort(
		$formatted,
		function( $a, $b ) {
			return strcmp( $b['_sort'], $a['_sort'] );
		}
	);

	foreach ( $formatted as &$formatted_session ) {
		unset( $formatted_session['_sort'] );
	}
	unset( $formatted_session );

	return array(
		'sessions'      => $formatted,
		'session_count' => count( $formatted ),
		'ip_address'    => $ip_address,
	);
}

/**
 * First tagged page URL from a session's stored events.
 *
 * @param string $session_id Session ID.
 * @return string
 */
function wpdai_get_first_tagged_event_landing_page( $session_id ) {
	global $wpdb;

	$session_id = is_string( $session_id ) ? $session_id : '';
	if ( '' === $session_id || ! class_exists( 'WPDAI_Database_Interactor' ) ) {
		return '';
	}

	$db_interactor  = new WPDAI_Database_Interactor();
	$events_table   = $db_interactor->events_table;
	$managed_tables = $db_interactor->get_managed_tables();
	if ( ! in_array( $events_table, $managed_tables, true ) ) {
		return '';
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is validated via Database Interactor whitelist.
	$urls = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT page_href FROM {$events_table} WHERE session_id = %s AND page_href <> '' ORDER BY date_created_gmt ASC, ID ASC",
			$session_id
		)
	);

	if ( ! is_array( $urls ) ) {
		return '';
	}

	foreach ( $urls as $url ) {
		$url = is_string( $url ) ? htmlspecialchars_decode( $url ) : '';
		if ( '' === $url ) {
			continue;
		}
		if ( function_exists( 'wpdai_landing_page_looks_correct' ) && wpdai_landing_page_looks_correct( $url ) ) {
			return esc_url_raw( $url );
		}
	}

	return '';
}

/**
 * Resolve the landing page and referral that should be copied onto an order.
 *
 * Uses the stored session values when they look correct. Otherwise prefers the
 * first tagged event URL and writes that back onto the session.
 *
 * @param string $session_id Session ID.
 * @return array<string, string>|\WP_Error
 */
function wpdai_resolve_session_attribution_for_order( $session_id ) {
	global $wpdb;

	$session_id = is_string( $session_id ) ? $session_id : '';
	if ( '' === $session_id || ! class_exists( 'WPDAI_Database_Interactor' ) ) {
		return new WP_Error( 'invalid_session', __( 'Session not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	$db_interactor  = new WPDAI_Database_Interactor();
	$session_table  = $db_interactor->session_data_table;
	$managed_tables = $db_interactor->get_managed_tables();
	if ( ! in_array( $session_table, $managed_tables, true ) ) {
		return new WP_Error( 'invalid_table', __( 'Analytics tables are not available.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is validated via Database Interactor whitelist.
	$session = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT session_id, landing_page, referral_url, additional_data FROM {$session_table} WHERE session_id = %s LIMIT 1",
			$session_id
		),
		ARRAY_A
	);

	if ( ! is_array( $session ) ) {
		return new WP_Error( 'invalid_session', __( 'Session not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	$landing_page = isset( $session['landing_page'] ) ? (string) $session['landing_page'] : '';
	$referral_url = isset( $session['referral_url'] ) ? (string) $session['referral_url'] : '';
	$session_fixed = false;

	if ( ! function_exists( 'wpdai_landing_page_looks_correct' ) || ! wpdai_landing_page_looks_correct( $landing_page ) ) {
		$event_landing = wpdai_get_first_tagged_event_landing_page( $session_id );
		if ( '' !== $event_landing ) {
			$landing_page  = $event_landing;
			$session_fixed = true;
		}
	}

	if ( $session_fixed ) {
		$wpdb->update(
			$session_table,
			array( 'landing_page' => $landing_page ),
			array( 'session_id' => $session_id ),
			array( '%s' ),
			array( '%s' )
		);
	}

	return array(
		'session_id'     => $session_id,
		'landing_page'   => $landing_page,
		'referral_url'   => $referral_url,
		'session_fixed'  => $session_fixed,
		'additional_data'=> isset( $session['additional_data'] ) ? $session['additional_data'] : '',
	);
}

/**
 * Copy a session's landing page and referral onto an order.
 *
 * @param int    $order_id   Order ID.
 * @param string $session_id Session ID.
 * @return array<string, mixed>|\WP_Error
 */
function wpdai_assign_order_attribution_from_session( $order_id, $session_id ) {
	$order_id   = absint( $order_id );
	$session_id = is_string( $session_id ) ? $session_id : '';

	if ( $order_id < 1 || '' === $session_id ) {
		return new WP_Error( 'invalid_request', __( 'Order or session is missing.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	$order = wc_get_order( $order_id );
	if ( ! is_a( $order, 'WC_Order' ) ) {
		return new WP_Error( 'invalid_order', __( 'Order not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
	}

	$resolved = wpdai_resolve_session_attribution_for_order( $session_id );
	if ( is_wp_error( $resolved ) ) {
		return $resolved;
	}

	$landing_page = isset( $resolved['landing_page'] ) ? (string) $resolved['landing_page'] : '';
	$referral_url = isset( $resolved['referral_url'] ) ? (string) $resolved['referral_url'] : '';

	$order->update_meta_data( '_wpd_ai_landing_page', $landing_page );
	$order->update_meta_data( '_wpd_ai_referral_source', $referral_url );
	$order->update_meta_data( '_wpd_ai_session_id', $session_id );

	$query_params = function_exists( 'wpdai_get_query_params' ) ? wpdai_get_query_params( $landing_page ) : array();
	if ( isset( $query_params['google_cid'] ) && is_numeric( $query_params['google_cid'] ) ) {
		$order->update_meta_data( '_wpd_ai_google_campaign_id', trim( (string) $query_params['google_cid'] ) );
	}
	if ( isset( $query_params['meta_cid'] ) && is_numeric( $query_params['meta_cid'] ) ) {
		$order->update_meta_data( '_wpd_ai_meta_campaign_id', trim( (string) $query_params['meta_cid'] ) );
	}

	$order->save_meta_data();

	if ( function_exists( 'wpdai_delete_order_cache_by_order_id' ) ) {
		wpdai_delete_order_cache_by_order_id( $order_id );
	}

	$user_agent = class_exists( 'WPDAI_Traffic_Type_Detection' )
		? WPDAI_Traffic_Type_Detection::user_agent_from_additional_data( $resolved['additional_data'] ?? '' )
		: (string) $order->get_customer_user_agent();
	$traffic    = function_exists( 'wpdai_get_traffic_type' ) ? wpdai_get_traffic_type( $referral_url, $query_params, $user_agent ) : '';

	$param_items = array();
	if ( is_array( $query_params ) ) {
		foreach ( $query_params as $param_key => $param_value ) {
			if ( is_array( $param_value ) ) {
				$param_value = wp_json_encode( $param_value );
			}
			$param_items[] = array(
				'key'   => (string) $param_key,
				'value' => (string) $param_value,
			);
		}
	}

	return array(
		'session_id'           => $session_id,
		'landing_page'         => $landing_page,
		'landing_page_display' => function_exists( 'wpdai_strip_query_parameters_from_url' ) ? wpdai_strip_query_parameters_from_url( $landing_page ) : $landing_page,
		'landing_page_path'    => function_exists( 'wpdai_get_browsing_history_url_path' ) ? wpdai_get_browsing_history_url_path( $landing_page ) : $landing_page,
		'referral'             => $referral_url,
		'traffic_source'       => is_string( $traffic ) ? $traffic : '',
		'query_params'         => $param_items,
		'session_fixed'        => ! empty( $resolved['session_fixed'] ),
		'message'              => ! empty( $resolved['session_fixed'] )
			? __( 'Order attribution updated from this session. The session landing page was also corrected from its event log.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
			: __( 'Order attribution updated from this session.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
	);
}

/**
 * 
 * 	Fetches single product stat
 * 
 * 	@param string $product_stat
 * 	@param int $product_id
 * 
 * 	@return int The Result, default null on nothing
 * 
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_get_product_statistic( $event_type, $product_id ) {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	// Convert non-standard event
	if ( $event_type === 'product_page_view' ) $event_type = 'page_view';

	$filter = array(
		'date_preset' => 'all_time',
		'data_filters' => array(
			'website_traffic' => array(
				'product_id' => array( $product_id ),
				'event_type' => array( $event_type )
			)
		)
	);
	$wpd_data = wpdai_data_warehouse( $filter );
	return $wpd_data->get_analytics_event_count();

}

/**
 * All-time product event counts for a batch of products, in one grouped query.
 *
 * Replaces four COUNT(*) queries per product. Uses the idx_product_event
 * (product_id, event_type) index. Honours the "only track engaged sessions"
 * setting the same way get_analytics_where_clause() does.
 *
 * @param int[] $product_ids Product or variation IDs.
 * @return array<int, array<string, int>>|false Counts keyed by product ID then event type, false on DB error.
 */
function wpdai_get_product_event_counts( $product_ids ) {

	global $wpdb;

	$event_types = array( 'page_view', 'product_click', 'add_to_cart', 'product_purchase' );
	$product_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
	$counts      = array();

	foreach ( $product_ids as $product_id ) {
		$counts[ $product_id ] = array_fill_keys( $event_types, 0 );
	}

	if ( empty( $product_ids ) ) {
		return $counts;
	}

	$wpd_db             = new WPDAI_Database_Interactor();
	$events_table       = $wpd_db->events_table;
	$session_data_table = $wpd_db->session_data_table;
	$analytics_settings = wpdai_get_analytics_settings();
	$engaged_clause     = '';

	if ( ! empty( $analytics_settings['only_track_engaged_sessions'] ) ) {
		// Correlated EXISTS uses the sessions.session_id index per row, instead of
		// materialising every engaged session in the table for each count.
		$engaged_clause = " AND EXISTS (
			SELECT 1 FROM `{$session_data_table}` AS sessions
			WHERE sessions.session_id = events.session_id
			AND ( sessions.engaged_session = 1 OR sessions.date_created_gmt != sessions.date_updated_gmt )
		)";
	}

	$id_placeholders   = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
	$type_placeholders = implode( ',', array_fill( 0, count( $event_types ), '%s' ) );

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from trusted source, values prepared.
	$sql = $wpdb->prepare(
		"SELECT events.product_id, events.event_type, COUNT(*) AS event_count
		FROM `{$events_table}` AS events
		WHERE events.product_id IN ({$id_placeholders})
		AND events.event_type IN ({$type_placeholders})
		{$engaged_clause}
		GROUP BY events.product_id, events.event_type",
		array_merge( $product_ids, $event_types )
	);

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
	$rows = $wpdb->get_results( $sql, ARRAY_A );

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error fetching product event counts, dumping the error and query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return false;
	}

	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			$product_id = (int) $row['product_id'];
			if ( isset( $counts[ $product_id ][ $row['event_type'] ] ) ) {
				$counts[ $product_id ][ $row['event_type'] ] = (int) $row['event_count'];
			}
		}
	}

	return $counts;

}

/**
 *
 * 	Fetches product analytics directly from DB, used for calculating actuals
 * 
 * 	@param int $product_id
 *  @param int $variation_id (Optional)
 * 	@param bool $cache, whether to check against transients & product meta or not
 * 	@param array|null $event_counts Optional pre-fetched counts from wpdai_get_product_event_counts() for this product
 * 	@param array|null $sales_data Optional pre-fetched sales data from wpdai_collect_product_sales_data_for_product_ids() for this product
 * 	@return array
 * 
 */
function wpdai_fetch_product_analytics_by_product_id( $product_id = 0, $cache = true, $event_counts = null, $sales_data = null ) {

	// Safety check
	if ( ! is_numeric($product_id) || $product_id < 1 ) {
		return false;
	}

	// Key used for transient fetching
	$transient_key 	= '_wpd_product_statistics_' . $product_id;
	$transient_expiry = 60 * 60; // 1 hour

	// Transient Management
	if ( $cache ) {

		// Check transients first. Either cache only counts if it was built in the current product cache generation.
		$cached_result 	= get_transient( $transient_key );
		if ( wpdai_is_product_cache_current( $cached_result ) ) return $cached_result;

		// Otherwise check post meta
		$post_meta = get_post_meta( $product_id, '_wpd_ai_product_analytics', true );
		if ( wpdai_is_product_cache_current( $post_meta ) ) return $post_meta;
		
	}

	$previous_analytics = get_post_meta( $product_id, '_wpd_ai_product_analytics', true );

	// One grouped query for all four event types. Skipped when tracking is off and we
	// already have stored counts, since the events table can't have changed.
	if ( ! is_array( $event_counts ) && ( wpdai_is_analytics_enabled() || ! is_array( $previous_analytics ) ) ) {
		$batch_counts = wpdai_get_product_event_counts( array( $product_id ) );
		if ( is_array( $batch_counts ) && isset( $batch_counts[ (int) $product_id ] ) ) {
			$event_counts = $batch_counts[ (int) $product_id ];
		}
	}

	// Tracking off or the query failed: keep the last stored counts rather than zeroing them.
	if ( ! is_array( $event_counts ) ) {
		$previous     = is_array( $previous_analytics ) ? $previous_analytics : array();
		$event_counts = array(
			'page_view'        => isset( $previous['product_page_views'] ) ? $previous['product_page_views'] : 0,
			'product_click'    => isset( $previous['product_cat_page_clicks'] ) ? $previous['product_cat_page_clicks'] : 0,
			'add_to_cart'      => isset( $previous['product_add_to_carts'] ) ? $previous['product_add_to_carts'] : 0,
			'product_purchase' => isset( $previous['product_purchases'] ) ? $previous['product_purchases'] : 0,
		);
	}

	// Sales data may have been collected for a batch of products already
	if ( ! is_array( $sales_data ) ) {
		$sales_data = wpdai_collect_product_sales_data_db_direct( $product_id );
	}
	$product_page_views 			= isset( $event_counts['page_view'] ) ? (int) $event_counts['page_view'] : 0;
	$product_cat_page_clicks 		= isset( $event_counts['product_click'] ) ? (int) $event_counts['product_click'] : 0;
	$product_add_to_carts 			= isset( $event_counts['add_to_cart'] ) ? (int) $event_counts['add_to_cart'] : 0;
	$product_purchases_wpd_ai 		= isset( $event_counts['product_purchase'] ) ? (int) $event_counts['product_purchase'] : 0;
	$product_qty_purchased_wpd_ai 	= (int) 0;
	$wc_total_qty_purchased 		= (int) $sales_data['total_qty_sold'];
	$total_revenue_pre_discount 	= (float) $sales_data['total_revenue_pre_discount'];
	$total_revenue_post_discount	= (float) $sales_data['total_revenue_post_discount'];
	$average_price_pre_discount		= (float) $sales_data['average_price_pre_discount'];
	$average_price_post_discount	= (float) $sales_data['average_price_post_discount'];
	$total_profit					= (float) $sales_data['total_profit'];

	$product_analytics = array(

		'product_id' 								=> $product_id,
		'product_page_views' 						=> $product_page_views,
		'product_cat_page_clicks' 					=> $product_cat_page_clicks,
		'product_add_to_carts' 						=> $product_add_to_carts,
		'product_purchases' 						=> $product_purchases_wpd_ai,
		'product_qty_purchased' 					=> $product_qty_purchased_wpd_ai,
		'page_view_to_atc_conversion_rate' 			=> wpdai_calculate_percentage( $product_add_to_carts, $product_page_views, 2 ),
		'page_view_to_purchase_conversion_rate' 	=> wpdai_calculate_percentage( $product_purchases_wpd_ai, $product_page_views, 2 ),
		'atc_to_purchase_conversion_rate' 			=> wpdai_calculate_percentage( $product_purchases_wpd_ai, $product_add_to_carts, 2 ),
		'wc_total_qty_purchased' 					=> $wc_total_qty_purchased,
        'total_revenue_pre_discount' 				=> $total_revenue_pre_discount,
        'total_revenue_post_discount' 				=> $total_revenue_post_discount,
        'average_price_pre_discount' 				=> $average_price_pre_discount,
        'average_price_post_discount' 				=> $average_price_post_discount,
		'total_profit' 								=> $total_profit,
		WPD_AI_PRODUCT_CACHE_GENERATION_KEY 		=> wpdai_get_product_cache_generation(),

	);

	// Save these values to the product -> we will update these twice daily in Cron
	update_post_meta( $product_id, '_wpd_ai_product_analytics', $product_analytics );

	// Set last updated
	update_post_meta( $product_id, '_wpd_ai_last_updated', current_time('timestamp', true) ); // Saved in GMT timestamp

	// Save these values for one hour
	set_transient( $transient_key, $product_analytics, $transient_expiry );

	// Return the raw results
	return $product_analytics;

}

/**
 * 
 * Fetches some product sales data
 * 
 * @param int $product_id
 * @return array $product_data
 * 
 */
function wpdai_collect_product_sales_data_db_direct( $product_id ) {

	$product_id = absint( $product_id );
	$sales_data = wpdai_collect_product_sales_data_for_product_ids( array( $product_id ) );

	return $sales_data[ $product_id ];

}

/**
 *
 * Fetches product sales data for many products in one pass over the order line items.
 *
 * Order item meta has no index on meta_value, so finding one product's line items means reading
 * every _product_id row. Doing that once per product made the analytics collector and the products
 * list run one full scan per product, which takes seconds each on a store with 100k orders. This
 * reads them once for the whole set and groups the totals by product.
 *
 * @param array $product_ids Product IDs.
 * @return array Sales data keyed by product ID; every ID passed in is present.
 *
 */
function wpdai_collect_product_sales_data_for_product_ids( $product_ids ) {

	$empty = array(
		'total_qty_sold'              => 0,
		'total_revenue_pre_discount'  => 0,
		'total_revenue_post_discount' => 0,
		'average_price_pre_discount'  => 0,
		'average_price_post_discount' => 0,
		'total_revenue'               => 0,
		'total_profit'                => 0,
		'unit_cost_price'             => 0,
	);

	$product_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
	$results     = array_fill_keys( $product_ids, $empty );

	if ( empty( $product_ids ) ) {
		return $results;
	}

	global $wpdb;

	// Table names are constructed from trusted $wpdb->prefix + known strings
	// WordPress.org compliance: validate table name patterns rather than using esc_sql()
	$item_meta_table   = $wpdb->prefix . 'woocommerce_order_itemmeta';
	$order_item_table  = $wpdb->prefix . 'woocommerce_order_items';
	$posts_table       = $wpdb->posts; // Use wpdb property directly for standard tables
	$hpos_orders_table = $wpdb->prefix . 'wc_orders';

	// Validate table name patterns (WordPress.org prefers validation over esc_sql)
	$table_name_pattern = '/^' . preg_quote( $wpdb->prefix, '/' ) . '[a-z0-9_]+$/i';
	foreach ( array( $item_meta_table, $order_item_table, $hpos_orders_table ) as $table ) {
		if ( ! preg_match( $table_name_pattern, $table ) ) {
			wpdai_write_log( sprintf( __( 'Invalid table name pattern: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), esc_html( $table ) ), 'db_error' );
			return $results;
		}
	}

	if ( wpdai_is_hpos_enabled() ) {
		$orders_join = "INNER JOIN `{$hpos_orders_table}` AS orders ON orders.id = order_items.order_id AND orders.status IN ('wc-completed', 'wc-processing')";
	} else {
		$orders_join = "INNER JOIN {$posts_table} AS orders ON orders.ID = order_items.order_id AND orders.post_status IN ('wc-completed', 'wc-processing')";
	}

	// Sums per product and meta key
	$totals = array();

	foreach ( array_chunk( $product_ids, 500 ) as $chunk ) {

		$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table names are validated above; placeholders are built for the chunk.
		// STRAIGHT_JOIN: start from the _product_id rows. Left to itself MySQL may start from every line
		// item and look up its meta, which took more than twice as long at 300k line items.
		$sql_query = $wpdb->prepare(
			"SELECT STRAIGHT_JOIN product_meta.meta_value AS product_id, item_meta.meta_key AS meta_key, SUM( item_meta.meta_value ) AS total
			FROM `{$item_meta_table}` AS product_meta
			INNER JOIN `{$order_item_table}` AS order_items ON order_items.order_item_id = product_meta.order_item_id AND order_items.order_item_type = 'line_item'
			{$orders_join}
			INNER JOIN `{$item_meta_table}` AS item_meta ON item_meta.order_item_id = product_meta.order_item_id AND item_meta.meta_key IN ('_qty', '_line_total', '_line_subtotal')
			WHERE product_meta.meta_key = '_product_id'
			AND product_meta.meta_value IN ( {$placeholders} )
			GROUP BY product_meta.meta_value, item_meta.meta_key",
			array_map( 'strval', $chunk )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$rows = $wpdb->get_results( $sql_query, ARRAY_A );

		// DB Error
		if ( $wpdb->last_error ) {
			wpdai_write_log( $wpdb->last_error, 'db_error' );
			continue;
		}

		foreach ( (array) $rows as $row ) {
			$totals[ absint( $row['product_id'] ) ][ $row['meta_key'] ] = (float) $row['total'];
		}

	}

	foreach ( $totals as $product_id => $product_totals ) {

		if ( ! isset( $results[ $product_id ] ) ) {
			continue;
		}

		$product_data = $empty;

		$product_data['total_qty_sold']              = isset( $product_totals['_qty'] ) ? $product_totals['_qty'] : 0;
		$product_data['total_revenue_pre_discount']  = isset( $product_totals['_line_subtotal'] ) ? $product_totals['_line_subtotal'] : 0;
		$product_data['total_revenue_post_discount'] = isset( $product_totals['_line_total'] ) ? $product_totals['_line_total'] : 0;

		if ( $product_data['total_revenue_pre_discount'] && $product_data['total_qty_sold'] ) {
			$product_data['average_price_pre_discount'] = wpdai_divide( $product_data['total_revenue_pre_discount'], $product_data['total_qty_sold'], 2 );
		}

		if ( $product_data['total_revenue_post_discount'] && $product_data['total_qty_sold'] ) {
			$product_data['average_price_post_discount'] = wpdai_divide( $product_data['total_revenue_post_discount'], $product_data['total_qty_sold'], 2 );
		}

		// And a few calculations
		$total_revenue   = (float) $product_data['total_revenue_post_discount'];
		$unit_cost_price = wpdai_get_cost_price_by_product_id( $product_id );
		$total_cost      = $unit_cost_price * $product_data['total_qty_sold'];

		$product_data['total_revenue']   = $total_revenue;
		$product_data['total_profit']    = (float) $total_revenue - $total_cost;
		$product_data['unit_cost_price'] = $unit_cost_price;

		$results[ $product_id ] = $product_data;

	}

	return $results;

}

/**
 *
 * Make sure these products have current analytics, building any that are missing or out of date
 * together: one pass over the order line items and one event count query for the whole set.
 *
 * The products list shows analytics columns for every row. Without this, each stale row built its
 * own analytics while the page rendered, one full line item scan per row.
 *
 * @param array $product_ids Product IDs.
 * @return int Number of products whose analytics were rebuilt.
 *
 */
function wpdai_prime_product_analytics( $product_ids ) {

	$product_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );

	if ( empty( $product_ids ) ) {
		return 0;
	}

	update_meta_cache( 'post', $product_ids );

	$stale_ids = array();
	foreach ( $product_ids as $product_id ) {
		if ( wpdai_is_product_cache_current( get_transient( '_wpd_product_statistics_' . $product_id ) ) ) {
			continue;
		}
		if ( wpdai_is_product_cache_current( get_post_meta( $product_id, '_wpd_ai_product_analytics', true ) ) ) {
			continue;
		}
		$stale_ids[] = $product_id;
	}

	if ( empty( $stale_ids ) ) {
		return 0;
	}

	$sales_data   = wpdai_collect_product_sales_data_for_product_ids( $stale_ids );
	$event_counts = wpdai_is_analytics_enabled() ? wpdai_get_product_event_counts( $stale_ids ) : false;

	foreach ( $stale_ids as $product_id ) {
		$product_event_counts = ( is_array( $event_counts ) && isset( $event_counts[ $product_id ] ) ) ? $event_counts[ $product_id ] : null;
		wpdai_fetch_product_analytics_by_product_id( $product_id, false, $product_event_counts, $sales_data[ $product_id ] );
	}

	return count( $stale_ids );

}

/**
 * 
 * 	Fetches array of useful information by User ID
 * 
 * 	@return array|false $customer_analytics An array of data relating to this customer's behaviour, returns false if a bad user_id has been passed in
 * 
 **/
function wpdai_fetch_customer_analytics_by_user_id( $user_id, $cache = true ) {

	// Safety Check for correct data
	if ( ! is_numeric($user_id) || $user_id < 1  ) return false;

	// Set transient keys
	$transient_key 	= '_wpd_user_analytics_' . $user_id;
	$transient_expiry = 60 * 60; // 1 hour

	// Transient Management
	if ( $cache ) {

		// Check transients first
		$cached_result 	= get_transient( $transient_key );
		if ( is_array( $cached_result ) ) return $cached_result;

		// Otherwise check post meta
		$post_meta = get_user_meta( $user_id, '_wpd_user_analytics', true );
		if ( is_array( $post_meta ) ) return $post_meta;
		
	}

	// Check for user
	$user = get_userdata( $user_id );

	// Make sure this user exists
	if ( ! is_a( $user, 'WP_User' ) ) return false;

	// Core data
	$user_id 					= $user->ID;
	$first_name 				= $user->user_firstname;
	$last_name 					= $user->user_lastname;
	$email_address 				= $user->user_email;
	$registration_date 			= strtotime( get_date_from_gmt( $user->user_registered ) );
	$registration_date_pretty 	= ( is_numeric($registration_date) && $registration_date > 0 ) ? gmdate( WPD_AI_PHP_PRETTY_DATETIME, $registration_date ) : null;
	$full_name 					= $first_name . ' ' . $last_name;
	$roles 						= $user->roles;

	// Registration Data
	$registration_session_landing_page 	= (string) get_user_meta( $user_id, '_wpd_ai_landing_page', true );
	$registration_session_referral_url 	= (string) get_user_meta( $user_id, '_wpd_ai_referral_source', true );
	$registration_url 					= (string) get_user_meta( $user_id, '_wpd_ai_registration_url_current', true );
	$registration_url_referral 			= (string) get_user_meta( $user_id, '_wpd_ai_registration_url_referral', true );
	$last_login_date 		 			= get_user_meta( $user_id, '_wpd_ai_last_login_unix', true );
	$last_login_date_pretty 			= ( is_numeric($last_login_date) && $last_login_date > 0 ) ? get_date_from_gmt( gmdate( WPD_AI_PHP_ISO_DATETIME, $last_login_date ), WPD_AI_PHP_PRETTY_DATETIME) : null;

	// Calculate session source
	$query_params 						= wpdai_get_query_params( $registration_session_landing_page );
	$traffic_source 					= wpdai_get_traffic_type( $registration_session_referral_url, $query_params );

	// Expensive analytics calculations
	$session_count 						= wpdai_get_session_count_by_user_id( $user_id );
	$transactional_data 				= wpdai_get_customer_transaction_statistics_by_user_id( $user_id );
	$order_count 						= $transactional_data['order_count'];
	$lifetime_value 					= $transactional_data['lifetime_value'];
	$average_order_value 				= $transactional_data['average_order_value'];
	$order_ids 							= $transactional_data['order_ids'];
	$conversion_rate 					= wpdai_calculate_percentage( $order_count, $session_count );

	// Build Payload
	$customer_analytics = array(

		'user_id' 					=> $user_id,
		'first_name' 				=> $last_name,
		'last_name' 				=> $first_name,
		'display_name' 				=> $full_name,
		'email_address' 			=> $email_address,
		'registration_date_unix' 	=> $registration_date,
		'registration_date_pretty' 	=> $registration_date_pretty,
		'last_login_date_unix' 		=> $last_login_date,
		'last_login_date_pretty' 	=> $last_login_date_pretty,
		'registration_url' 			=> $registration_url, 					// The actual sign up url
		'registration_referral_url' => $registration_url_referral, 			// The page before signing up
		'landing_page_url' 			=> $registration_session_landing_page, 	// The landing page of the session
		'referral_source' 			=> $traffic_source, 					// The referral source for the actual session
		'total_session_count' 		=> $session_count,
		'total_order_count' 		=> $order_count,
		'lifetime_value' 			=> $lifetime_value,
		'average_order_value' 		=> $average_order_value,
		'conversion_rate' 			=> $conversion_rate,
		'order_ids' 				=> $order_ids,
		'user_roles' 				=> $roles,

	);

	// Save these values to the product -> we will update these twice daily in Cron
	update_user_meta( $user_id, '_wpd_user_analytics', $customer_analytics );

	// Set last updated
	update_user_meta( $user_id, '_wpd_ai_last_updated', current_time('timestamp', true) ); // Saved in GMT timestamp

	// Save these values for one hour
	set_transient( $transient_key, $customer_analytics, $transient_expiry );

	// Return Results
	return $customer_analytics;

}

/**
 * Get all WooCommerce order IDs that contain certain product IDs.
 *
 * Works with both HPOS (High Performance Order Storage) and legacy (posts) systems.
 *
 * @param array $product_ids Array of product IDs to match.
 * @return array Array of matching order IDs.
 */
function wpdai_get_order_ids_by_product_ids( $product_ids = [] ) {
	
    if ( empty( $product_ids ) || ! is_array( $product_ids ) ) {
        return [];
    }

    global $wpdb;

    // Detect if HPOS is enabled
    $is_hpos_enabled = wpdai_is_hpos_enabled();

    if ( $is_hpos_enabled ) {
        // ✅ HPOS query
        $order_itemmeta_table = $wpdb->prefix . 'woocommerce_order_itemmeta';
        $order_items_table    = $wpdb->prefix . 'woocommerce_order_items';
        $orders_table         = $wpdb->prefix . 'wc_orders';

        $placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );

        $query = $wpdb->prepare(
            "
            SELECT DISTINCT o.id
            FROM $orders_table o
            INNER JOIN $order_items_table oi ON o.id = oi.order_id
            INNER JOIN $order_itemmeta_table oim ON oi.order_item_id = oim.order_item_id
            WHERE (oim.meta_key = '_product_id' OR oim.meta_key = '_variation_id')
            AND oim.meta_value IN ($placeholders)
            ",
            $product_ids
        );

        $order_ids = $wpdb->get_col( $query );

    } else {
        // ✅ Legacy query (posts-based)
        $posts_table           = $wpdb->posts;
        $order_items_table     = $wpdb->prefix . 'woocommerce_order_items';
        $order_itemmeta_table  = $wpdb->prefix . 'woocommerce_order_itemmeta';

        $placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );

        $query = $wpdb->prepare(
            "
            SELECT DISTINCT p.ID
            FROM $posts_table p
            INNER JOIN $order_items_table oi ON p.ID = oi.order_id
            INNER JOIN $order_itemmeta_table oim ON oi.order_item_id = oim.order_item_id
            WHERE p.post_type = 'shop_order'
            AND (oim.meta_key = '_product_id' OR oim.meta_key = '_variation_id')
            AND oim.meta_value IN ($placeholders)
            ",
            $product_ids
        );

        $order_ids = $wpdb->get_col( $query );
    }

    return array_map( 'intval', $order_ids );
	
}

/**
 *
 *	Get all post meta keys
 *
 */
function wpdai_product_meta_keys() {

	global $wpdb;
	$query = "
		SELECT DISTINCT($wpdb->postmeta.meta_key) 
		FROM $wpdb->posts 
		LEFT JOIN $wpdb->postmeta 
		ON $wpdb->posts.ID = $wpdb->postmeta.post_id 
		WHERE $wpdb->posts.post_type IN ('product', 'product_variation')
	";
	$meta_keys = $wpdb->get_col( $query );
	set_transient('wpdai_product_meta_keys', $meta_keys, 60*60*24); # create 1 Day Expiration
	return $meta_keys;

}

/**
 *
 *	Collect product IDS from SQL Query
 *
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_get_product_meta_keys() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	$cache = get_transient('wpdai_product_meta_keys');
	$meta_keys = $cache ? $cache : wpdai_product_meta_keys();
	return $meta_keys;

}


/**
 * 
 * 	Grabs the last N product ID's that need an update 
 * 
 * 	@return array An array of product ID's that are next in line for updating
 * 
 **/
function wpdai_query_product_ids_for_analytics_collector( $limit = 25 ) {

	$product_ids = array();

	// For values that haven't been checked yet
	$args = array(

		'posts_per_page' 	=> $limit,
		'post_type' 		=> array( 'product', 'product_variation' ),
		'post_status'    	=> 'publish',
		'fields' 			=> 'ids',
		// No row count and a primary key sort: the default post_date sort and found rows took
		// 18 s at 100k products, against 0.04 s for this.
		'no_found_rows' 	=> true,
		'orderby' 			=> 'ID',
		'order' 			=> 'ASC',
		'meta_query' 		=> array(
			array(
				'key' => '_wpd_ai_last_updated',
				'compare' => 'NOT EXISTS'
			)
		),

	);

	// Make query
	$query 					= new WP_Query( $args );
	$product_ids 			= (array) $query->posts;	

	// Reset post data
	wp_reset_postdata();

	// Return unchecked results if they're available
	if ( ! empty($product_ids) ) return $product_ids; 

	// Otherwise pull the oldest data
	$args = array(

		'post_type' 		=> array( 'product', 'product_variation' ),
		'post_status'    	=> 'publish',
		'fields' 			=> 'ids',
		'meta_key' 			=> '_wpd_ai_last_updated',
		'orderby' 			=> 'meta_value_num',
		'order' 			=> 'asc',
		'posts_per_page' 	=> $limit,
		'no_found_rows' 	=> true,

	);

	// Make query
	$query 					= new WP_Query( $args );
	$product_ids 			= (array) $query->posts;	

	// Reset post data
	wp_reset_postdata();

	// Return results
	return $product_ids;

}

/**
 *
 *	Collect array of User ID's
 *
 * 	@return array|bool Returns an array of results if succesful, returns false on failure
 *
 */
function wpdai_query_user_ids_for_analytics_collector( $limit = 25 ) {

	$user_ids = array();

	// For values that haven't been checked yet
	$args = array(

		'number' 			=> $limit,
		'fields' 			=> 'ID',
		'meta_query' 		=> array(
			array(
				'key' => '_wpd_ai_last_updated',
				'compare' => 'NOT EXISTS'
			)
		),

	);

	// Make query
	$user_query 			= new WP_User_Query( $args );
	$user_ids 				= (array) $user_query->get_results();

	// Return untouched results if they are set
	if ( is_array($user_ids) && ! empty($user_ids) ) return $user_ids;

	// For values that haven't been checked yet
	$args = array(

		'number' 			=> $limit,
		'fields' 			=> 'ID',
		'meta_key' 			=> '_wpd_ai_last_updated',
		'orderby' 			=> 'meta_value_num',
		'order' 			=> 'asc',

	);

	// Make query
	$user_query 			= new WP_User_Query( $args );
	$user_ids 				= (array) $user_query->get_results();

	return $user_ids;

}

/**
 *
 *	Collect array of User ID's
 *
 * 	@return array|bool Returns an array of results if succesful, returns false on failure
 *
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_collect_user_ids() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	// DB Global
	global $wpdb;

	// Query
	$sql_query = "SELECT {$wpdb->users}.ID FROM {$wpdb->users} ORDER BY {$wpdb->users}.ID DESC";

	// Query Results
	$user_ids = $wpdb->get_col($sql_query);

	// DB Error
	if ( $wpdb->last_error  ) {
		wpdai_write_log( 'Error capturing list of users from DB, dumping the error and query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		return false;
	}

	// Return results
	return $user_ids;

}

/**
 * 
 * 	Get all Alpha Insights Options
 * 	Fetches all wpd_ai keys from the wp_options table
 * 
 * 	@return array An array of option keys
 * 
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_fetch_all_option_keys() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	global $wpdb;

	// Sanitize query
	$sql_query = $wpdb->prepare( "SELECT DISTINCT option_name FROM $wpdb->options WHERE option_name LIKE %s", '%wpd_ai_%' );

	// Execute query
	$result = $wpdb->get_col( $sql_query );

	// Return results
	return $result;

}


/**
 *
 *	Gets all published product IDs and returns as an array of product ids
 *  Must use WP_Query so that we can fetch product_variations
 * 
 * 	@param bool $product_variations Set true to include variations, false to remove
 *
 * 	@return array An array of product ids
 *
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_get_all_product_ids( $include_variations = true ) {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	// Args
	$args = array(

		'post_type' 		=> array( 'product', 'product_variation' ),
		'post_status'    	=> 'publish',
		'fields' 			=> 'ids',
		'posts_per_page' 	=> -1,

	);

	// Remove variations
	if ( ! $include_variations ) $args['post_type'] = array( 'product' );

	// Make the query
	$query 					= new WP_Query( $args );
	$product_ids 			= (array) $query->posts;	
	
	// Rest post data
	wp_reset_postdata();

	// Return results
	return $product_ids;

}

/**
 * Get all WooCommerce order IDs safely + cached for 30 minutes.
 *
 * @return array
 */
function wpdai_get_all_order_ids() {

    $transient_key = 'wpd_all_order_ids';
    $lock_key      = 'wpd_all_order_ids_lock';

    // --- 1. Use cached value if available ---
    $cached = get_transient( $transient_key );
    if ( $cached !== false && is_array( $cached ) ) {
        return $cached;
    }

    // --- 2. Prevent concurrent builds ---
    if ( get_transient( $lock_key ) ) {
        // Another process is building — avoid double-load.
        // Return empty array or last known cached value.
        return is_array( $cached ) ? $cached : [];
    }

    // Set a short-lived lock (2 minutes)
    set_transient( $lock_key, true, 120 );

    // --- 3. Safe batch processing ---
    $page        = 1;
    $chunk_size  = 2000;
    $ids         = [];

    try {

        do {
            $query = wc_get_orders([
                'limit'   => $chunk_size,
                'paged'   => $page,
                'return'  => 'ids',
                'orderby' => 'date',
                'order'   => 'DESC',
                'status'  => 'any',
            ]);

            // Safety check: If result is WP_Error → abort
            if ( $query instanceof WP_Error ) {
                wpdai_write_log( 'WPD: Failed to fetch order IDs: ' . $query->get_error_message(), 'db_error' );
                break;
            }

            // Safety check: Prevent runaway loops or huge stores
            if ( $page > 10000 ) { 
                // 10000 pages × 2000 per page = 20M orders — we bail safely
                wpdai_write_log( 'WPD: Page limit exceeded while fetching orders.', 'db_error' );
                break;
            }

            if ( !empty( $query ) ) {
                $ids = array_merge( $ids, $query );
            }

            $page++;

        } while ( ! empty( $query ) );

    } catch ( Exception $e ) {
        wpdai_write_log( 'WPD: Exception while fetching order IDs: ' . $e->getMessage(), 'db_error' );
    }

    // Remove lock
    delete_transient( $lock_key );

    // --- 4. Cache results (30 minutes) ---
    if ( ! empty( $ids ) ) {
        set_transient( $transient_key, $ids, MINUTE_IN_SECONDS * 30 );
    }

    return (array) $ids;
	
}

/**
 * 
 * 	Fetches all orders, will only include shop_order
 * 
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_get_all_order_ids_legacy() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	// Legacy Fetch All
	$args = array(
		'limit' 		=> -1,
		'return' 		=> 'ids',
		'orderby' 		=> 'date',
		'order' 		=> 'DESC',
		'status' 		=> 'any',
		'type' 			=> array('shop_order')
	);

	// Get the orders
	$orders = wc_get_orders( $args );

	// Return the results
	return (array) $orders;

}

/**
 * 
 * 	Fetches a count of all orders under shop_order (no refunds or other custom objects)
 * 	Default status will be wc_get_order_statuses()
 * 	Relies on wpdai_get_all_order_ids()
 * 
 * 	@return int $order_count A count of all orders found
 * 
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_get_store_order_count() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	// Fetch all order IDs
	$order_ids = wpdai_get_all_order_ids();

	if ( is_array($order_ids) ) {

		return count( $order_ids );

	} else {

		return 0;

	}

}

/**
 * 
 * 	Will search DB for the oldest user registration date and oldest order date, 
 * 	compares them and uses whichever is older as the site creation date.
 * 	Returns this date in specified format (defaults to Y-m-d H:i:s) or false on failure
 * 	Will save this value in the wp_options table for quick use in the future.
 * 
 * 	@param string $date_format the date format, gets washed against date() function
 * 	@return bool|string Returns false on failure, Y-m-d H:i:s on success in local time as default or timestamp as specified
 * 
 **/
function wpdai_get_site_creation_date( $date_format = null ) {

	// Set ISO DateTime format as default date
	if ( is_null($date_format) ) $date_format = WPD_AI_PHP_ISO_DATETIME;

	// Get stored value
	$site_creation_date = get_option( 'wpd_ai_site_creation_date', null );

	// Return the stored value in the desired format if found
	if ( $site_creation_date !== null && is_numeric($site_creation_date) ) {
		return wp_date( $date_format, (int) $site_creation_date );
	}

	// Load global var
	global $wpdb;	

	// Get the earliest user directly via DB
	// Use wpdb property directly for standard WordPress tables (WordPress.org compliant)
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Using wpdb property for standard table name.
	$first_user_registration_date = $wpdb->get_var( "SELECT user_registered FROM {$wpdb->users} ORDER BY user_registered ASC LIMIT 1" );

	// DB Error for user query
	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error finding earliest user from DB, dumping the error & query.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		wpdai_write_log( $wpdb->last_query, 'db_error' );
		// Continue to check orders even if user query fails
		$first_user_registration_date = null;
	}

	// Get the earliest order date using WooCommerce API (supports both posts table and HPOS)
	$first_order_date = null;
	
	// Check if WooCommerce is active
	if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' ) ) {
		// Get the oldest order using WooCommerce API (works with both posts table and HPOS)
		$oldest_orders = wc_get_orders( array(
			'limit'   => 1,
			'orderby' => 'date',
			'order'   => 'ASC',
			'status'  => 'any', // Include all order statuses including trashed
			'type'    => array( 'shop_order' ), // Only get actual orders, not refunds
		) );
		
		// Get the date from the order object if found
		if ( ! empty( $oldest_orders ) && is_array( $oldest_orders ) ) {
			$oldest_order = reset( $oldest_orders ); // Get first (and only) order
			if ( is_a( $oldest_order, 'WC_Order' ) ) {
				$order_date_created = $oldest_order->get_date_created();
				if ( is_a( $order_date_created, 'WC_DateTime' ) ) {
					$order_timestamp = wpdai_wc_datetime_to_utc_timestamp( $order_date_created );
					
					if ( null !== $order_timestamp && $order_timestamp > 0 ) {
						$first_order_date = $order_timestamp;
					}
				}
			}
		}
	}

	// Convert dates to timestamps for comparison
	$user_timestamp = null;
	$order_timestamp = null;

	// Process user registration date
	if ( $first_user_registration_date !== null && is_string( $first_user_registration_date ) && ! empty( $first_user_registration_date ) ) {
		$user_timestamp = wpdai_gmt_date_string_to_utc_timestamp( $first_user_registration_date );
	}

	// Process order date
	if ( $first_order_date !== null ) {
		if ( is_numeric( $first_order_date ) ) {
			$order_timestamp = (int) $first_order_date;
		} elseif ( is_string( $first_order_date ) && ! empty( $first_order_date ) ) {
			$order_timestamp = wpdai_gmt_date_string_to_utc_timestamp( $first_order_date );
		}
	}

	// Determine which date is older (or use the only available one)
	if ( $user_timestamp !== null && $order_timestamp !== null ) {
		// Both dates available, use the older one
		$site_creation_date = min( $user_timestamp, $order_timestamp );
	} elseif ( $user_timestamp !== null ) {
		// Only user date available
		$site_creation_date = $user_timestamp;
	} elseif ( $order_timestamp !== null ) {
		// Only order date available
		$site_creation_date = $order_timestamp;
	} else {
		// Neither date available
		wpdai_write_log( 'Error: Could not find earliest user registration date or order date from DB.', 'db_error' );
		return false;
	}

	// Validate timestamp
	if ( ! is_numeric($site_creation_date) || $site_creation_date <= 0 ) {
		wpdai_write_log( 'Error: Invalid site creation date timestamp calculated.', 'db_error' );
		return false;
	}

	// Stored in wp_options table in local timestamp
	update_option( 'wpd_ai_site_creation_date', $site_creation_date );

	// Returns registration date formatted to user's spec
	return wp_date( $date_format, (int) $site_creation_date );

}