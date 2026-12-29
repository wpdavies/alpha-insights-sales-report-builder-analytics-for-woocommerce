<?php
/**
 *
 * Cache Related Functions
 *
 * @package Alpha Insights
 * @version 3.2.0
 * @since 3.2.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 * Keep order calculations and custom product cost options in memory for the current request only.
 *
 * Order calculations are stored in their own table, and changing cost settings rebuilds them by
 * emptying that table. In a persistent object cache (Redis, Memcached) these entries outlived the
 * table, so reports kept the old figures, such as a custom cost that had been deleted, and the
 * background rebuild never replaced them.
 *
 * @since 5.17.1
 */
if ( function_exists( 'wp_cache_add_non_persistent_groups' ) ) {
	// The product cost price cache is a per-request memo (see wpdai_get_cost_price_by_product_id). Kept out of
	// persistent object caches so a store-wide cache reset never needs a delete per product.
	wp_cache_add_non_persistent_groups( array( '_wpd_ai_order_cache', '_wpd_ai_custom_product_costs', '_wpd_ai_product_cost_price' ) );
}

/**
 * Option holding the product cache generation.
 *
 * @since 5.18.3
 */
if ( ! defined( 'WPD_AI_PRODUCT_CACHE_GENERATION_OPTION' ) ) {
	define( 'WPD_AI_PRODUCT_CACHE_GENERATION_OPTION', 'wpd_ai_product_cache_generation' );
}

/**
 * Key stamped into cached product arrays (data store and analytics) with the generation they were built in.
 *
 * @since 5.18.3
 */
if ( ! defined( 'WPD_AI_PRODUCT_CACHE_GENERATION_KEY' ) ) {
	define( 'WPD_AI_PRODUCT_CACHE_GENERATION_KEY', '_cache_generation' );
}

/**
 * Above this many products, a cost change resets the caches store-wide instead of product by product.
 *
 * Product-by-product work grows with the number of products and with the orders that contain them,
 * so a large import or migration would otherwise run past the request time limit.
 *
 * @since 5.18.3
 * @return int
 */
function wpdai_bulk_cache_reset_threshold() {
	$threshold = (int) apply_filters( 'wpd_ai_bulk_cache_reset_threshold', 200 );
	return $threshold > 0 ? $threshold : 200;
}

/**
 * Release this request's in-memory object cache between batches of a long-running loop.
 *
 * Only clears the request's own copy: persistent object caches (Redis, Memcached) keep their data.
 * Skipped when the object cache does not support a runtime-only flush.
 *
 * @since 5.18.3
 * @return bool True when flushed.
 */
function wpdai_flush_runtime_cache() {

	if ( ! function_exists( 'wp_cache_supports' ) || ! function_exists( 'wp_cache_flush_runtime' ) ) {
		return false;
	}

	if ( ! wp_cache_supports( 'flush_runtime' ) ) {
		return false;
	}

	return (bool) wp_cache_flush_runtime();

}

/**
 * Current product cache generation.
 *
 * Product caches (_wpd_ai_product_data_store, _wpd_ai_product_analytics and the product statistics transient)
 * carry the generation they were built in. Rows from another generation are treated as missing and rebuilt
 * on read, so resetting every product cache is one option update rather than a loop over the catalog.
 * Rows written before generations existed have none, and count as generation 0.
 *
 * @since 5.18.3
 * @return int
 */
function wpdai_get_product_cache_generation() {
	return (int) get_option( WPD_AI_PRODUCT_CACHE_GENERATION_OPTION, 0 );
}

/**
 * Whether a cached product array belongs to the current generation.
 *
 * @since 5.18.3
 * @param mixed $cached Cached product array.
 * @return bool
 */
function wpdai_is_product_cache_current( $cached ) {

	if ( ! is_array( $cached ) || empty( $cached ) ) {
		return false;
	}

	$generation = isset( $cached[ WPD_AI_PRODUCT_CACHE_GENERATION_KEY ] ) ? (int) $cached[ WPD_AI_PRODUCT_CACHE_GENERATION_KEY ] : 0;

	return $generation === wpdai_get_product_cache_generation();

}

/**
 * Invalidate every product cache in constant time by moving to a new generation.
 *
 * @since 5.18.3
 * @return int The new generation.
 */
function wpdai_invalidate_all_product_cache() {

	// Two concurrent resets may both write the same value; either way every older row is stale.
	$generation = wpdai_get_product_cache_generation() + 1;
	update_option( WPD_AI_PRODUCT_CACHE_GENERATION_OPTION, $generation, true );

	return $generation;

}

/**
 *
 * 	Deletes all stored caches
 * 
 **/
function wpdai_delete_all_data_caches() {

	wpdai_delete_all_order_data_cache();
	wpdai_delete_all_product_cache();

	return true;

}

/**
 *
 * 	Invalidates the product cache for all products and variations, including the product statistics cache.
 *
 * 	Runs in constant time whatever the catalog size: it moves the product cache to a new generation
 * 	(see wpdai_get_product_cache_generation) and each product is rebuilt the next time it is read.
 * 	It used to delete the cache product by product, which on stores with tens of thousands of products
 * 	ran past the request time and memory limits.
 *
 * 	@return array success and message
 *
 **/
function wpdai_delete_all_product_cache() {

	wpdai_write_log( 'Attempting to delete all product cache', 'cache' );

	$generation = wpdai_invalidate_all_product_cache();

	$response = array(
		'success' => true,
		'message' => __( 'The product cache has been reset. Each product will be rebuilt the next time it is used in a report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
	);

	wpdai_write_log( 'Product cache delete complete, product cache generation is now ' . $generation . '.', 'cache' );

	return $response;

}

/**
 *
 *	Delete product data cache by product ID
 *
 */
function wpdai_delete_product_cache_by_product_id( $product_id ) {

	$product_id = absint( $product_id );
	if ( $product_id < 1 ) {
		return false;
	}

	wpdai_clear_product_cost_object_cache( $product_id );

	// Deletes the transient used for analytics reporting
	delete_transient( '_wpd_product_statistics_' . $product_id );
	wp_cache_delete( '_wpd_product_statistics_' . $product_id, 'wpd_ai_fetch' );

	// Deletes the data storage cache
	delete_post_meta( $product_id, '_wpd_ai_product_data_store' );
	$delete_cache = delete_post_meta( $product_id, '_wpd_ai_product_analytics' );

	return $delete_cache;

}

/**
 * Drop the in-memory / persistent object cache for a product cost.
 *
 * @param int $product_id Product or variation ID.
 * @return bool
 */
function wpdai_clear_product_cost_object_cache( $product_id ) {
	$product_id = absint( $product_id );
	if ( $product_id < 1 ) {
		return false;
	}

	wp_cache_delete( $product_id, '_wpd_ai_product_cost_price' );

	if ( function_exists( 'clean_post_cache' ) ) {
		clean_post_cache( $product_id );
	}

	if ( function_exists( 'wc_delete_product_transients' ) ) {
		wc_delete_product_transients( $product_id );
	}

	return true;
}

/**
 * Clear product and related order caches after a cost of goods change.
 *
 * Finding the orders that contain the products scans every order line item (2-3 seconds on 100k orders
 * whatever the number of products), so callers working through a large change in batches pass
 * $force_store_wide to reset store-wide in constant time on every batch instead.
 *
 * @param int|array<int, int> $product_ids      Product or variation IDs.
 * @param bool                $force_store_wide Reset the product and order caches store-wide. Since 5.18.3.
 * @return bool
 */
function wpdai_clear_caches_after_product_cost_change( $product_ids, $force_store_wide = false ) {
	if ( ! is_array( $product_ids ) ) {
		$product_ids = array( $product_ids );
	}

	$product_ids = array_values(
		array_unique(
			array_filter(
				array_map( 'absint', $product_ids )
			)
		)
	);

	if ( empty( $product_ids ) ) {
		return false;
	}

	/**
	 * Fires when product costs change, before their caches are cleared.
	 *
	 * @since 5.18.3
	 * @param array<int,int> $product_ids Product or variation IDs.
	 */
	do_action( 'wpd_ai_product_costs_changed', $product_ids );

	/**
	 * Large changes (an import, a migration, a bulk edit): reset store-wide in constant time.
	 * Product caches rebuild on read, and the order cache rebuilds in the background collector.
	 * Clearing product by product here would look up and delete every order containing every product.
	 */
	if ( $force_store_wide || count( $product_ids ) > wpdai_bulk_cache_reset_threshold() ) {

		wpdai_write_log( 'Cost change on ' . count( $product_ids ) . ' products, resetting the product and order caches store-wide.', 'cache' );

		foreach ( $product_ids as $product_id ) {
			wp_cache_delete( $product_id, '_wpd_ai_product_cost_price' );
		}

		wpdai_delete_all_product_cache();
		wpdai_delete_all_order_data_cache();

		return true;

	}

	foreach ( $product_ids as $product_id ) {
		wpdai_delete_product_cache_by_product_id( $product_id );
		wpdai_update_product_cache_by_product_id( $product_id );
	}

	wpdai_delete_order_cache_by_product_ids( $product_ids );

	return true;
}

/**
 *
 *	Store prodct cache
 *
 */
function wpdai_update_product_cache_by_product_id( $product_id ) {

	$product_data_collection 	= wpdai_product_data_collection( $product_id );
	$product_data_collection[ WPD_AI_PRODUCT_CACHE_GENERATION_KEY ] = wpdai_get_product_cache_generation();
	$product_data_store 		= update_post_meta( $product_id, '_wpd_ai_product_data_store', $product_data_collection );

	return array(

		'success' => $product_data_store,
		'data' => $product_data_collection

	);

}

/**
 *
 *	Delete order data cache from custom cache table
 *
 * 	Deletes the meta cache for a given order / order_id
 *	@param WC_Order|int Accepts a WC_Order or order_id
 *	@return bool True on success, false on failure (if we couldn't find an order)
 *
 */
function wpdai_delete_order_cache_by_order_id( $order_id ) {

	// Safety check our order ID
	if ( ! is_numeric($order_id) || $order_id < 1 ) {
		return false;
	}


	// Load the DB Interactor
	$db_interactor = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	// Load WPDB
	global $wpdb;

	// Sanitize query
	$sql_query = $wpdb->prepare( "DELETE FROM $order_calculations_table WHERE order_id = %d", $order_id );

	// Fetch result
	$result = $wpdb->query( $sql_query );

	wp_cache_delete( $order_id, '_wpd_ai_order_cache' );

	// Check for DB errors
	if ( $wpdb->last_error ) {

		$result = $wpdb->last_error;
		wpdai_write_log( 'Error deleting the order cache for order id: ' . $order_id, 'db_error' );
		wpdai_write_log( $result, 'db_error' );
		return false;

	}
	
	// On Success
	return true;

}

/**
 *
 *	Delete order data cache from custom cache table for multiple orders
 *
 * 	Deletes the meta cache for an array of order IDs
 *	@param array $order_ids Array of order IDs to delete cache for
 *	@return int|bool Number of rows deleted on success, false on failure, true if no rows were deleted
 *	@since 4.9.0
 *
 */
function wpdai_delete_order_cache_by_order_ids( $order_ids ) {

	// Safety check - must be an array
	if ( ! is_array( $order_ids ) || empty( $order_ids ) ) {
		return false;
	}

	// Sanitize all order IDs - convert to integers and filter out invalid values
	$sanitized_ids = array_filter( array_map( 'absint', $order_ids ), function( $id ) {
		return $id > 0;
	});

	// If no valid IDs after sanitization, return false
	if ( empty( $sanitized_ids ) ) {
		return false;
	}

	$sanitized_ids = array_values( array_unique( $sanitized_ids ) );

	// Load the DB Interactor
	$db_interactor = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	// Load WPDB
	global $wpdb;

	// Delete in chunks, so a popular product in tens of thousands of orders never builds one giant IN() list
	$result = 0;
	foreach ( array_chunk( $sanitized_ids, 1000 ) as $id_chunk ) {

		$placeholders = implode( ', ', array_fill( 0, count( $id_chunk ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the Database Interactor.
		$sql_query = $wpdb->prepare( "DELETE FROM $order_calculations_table WHERE order_id IN ($placeholders)", $id_chunk );

		$chunk_result = $wpdb->query( $sql_query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.

		if ( function_exists( 'wpdai_delete_order_calculations_in_object_cache' ) ) {
			wpdai_delete_order_calculations_in_object_cache( $id_chunk );
		}

		// Check for DB errors
		if ( $wpdb->last_error ) {

			$error = $wpdb->last_error;
			wpdai_write_log( 'Error deleting order cache for ' . count( $sanitized_ids ) . ' order IDs', 'db_error' );
			wpdai_write_log( $error, 'db_error' );
			return false;

		}

		$result += (int) $chunk_result;

	}

	// Return true, if no rows were deleted
	if ( $result === 0 ) return true;

	// If we've deleted records, invalidate the cache
	if ( $result > 0 ) {

		// Invalidate the cache
		delete_option( 'wpd_ai_all_orders_cached' );
		delete_transient( 'wpd_ai_order_calculation_backlog' );

	}
	
	// On Success - return count of deleted rows
	return (int) $result;

}

/**
 *
 *	Delete order data cache from custom cache table by product IDs
 *
 * 	Gets all orders that contain the given product IDs and deletes their cache
 *	@param array $product_ids Array of product IDs
 *	@return int|bool Number of cache rows deleted on success, false on failure, true if no rows were found/deleted
 *	@since 4.9.0
 *
 */
function wpdai_delete_order_cache_by_product_ids( $product_ids ) {

	wpdai_write_log( 'Attempting to delete order cache by product IDs', 'cache' );

	// Safety check - must be an array
	if ( ! is_array( $product_ids ) || empty( $product_ids ) ) {
		wpdai_write_log( 'Product IDs not an array or empty', 'cache' );
		return false;
	}
	wpdai_write_log( 'Product IDs (' . count( $product_ids ) . '): ' . implode( ', ', array_slice( $product_ids, 0, 50 ) ) . ( count( $product_ids ) > 50 ? ', ...' : '' ), 'cache' );

	// Get all order IDs that contain these products
	$order_ids = wpdai_get_order_ids_by_product_ids( $product_ids );

	// Counts only: a popular product can be in tens of thousands of orders
	wpdai_write_log( 'Order IDs found: ' . count( (array) $order_ids ), 'cache' );

	// If no orders found with these products, return true (nothing to delete, but not an error)
	if ( empty( $order_ids ) ) {
		wpdai_write_log( 'No order IDs found, returning true', 'cache' );
		return true;
	}

	// Delete cache for all related orders
	$deleted_records = wpdai_delete_order_cache_by_order_ids( $order_ids );
	wpdai_write_log( 'Deleted ' . $deleted_records . ' cache records', 'cache' );
	return $deleted_records;

}

/**
 * 
 * 	Build order cache in batches
 * 	@param int $batch_size The number of orders to build cache for
 * 	@return int|bool The number of orders built, false on failure
 * 
 **/
function wpdai_build_order_cache_in_batch( $batch_size = 500 ) {

	$orders = wpdai_get_order_ids_without_calculation_cache($batch_size);

	$i = 0;
	if ( is_array($orders) ) {

		// Check for 0 if complete
		if ( count($orders) === 0 ) {
			update_option( 'wpd_ai_all_orders_cached', 1 );
			return 0;
		}

		foreach( $orders as $order ) {
			wpdai_calculate_cost_profit_by_order( $order );
			$i++;
		}

		return $i;

	} else {

		return false;
		
	}

}

/**
 * 
 * 	Deletes All order cache calculations from the custom cache table
 * 
 * 	@return bool|int Will return false on failure, number of records deleted on success
 * 
 **/
function wpdai_delete_all_order_data_cache() {

	$start = microtime( true );

	// Log
	wpdai_write_log( 'Executing WC Orders cache delete on orders from custom table.', 'cache' );

	// Load the DB Interactor
	$db_interactor = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	// Load WPDB
	global $wpdb;

	// Fetch result
	$result = $wpdb->query( "TRUNCATE $order_calculations_table" );

	// Check for DB errors
	if ( $wpdb->last_error ) {

		$result = $wpdb->last_error;
		wpdai_write_log( 'Error deleting the order meta cache', 'db_error' );
		wpdai_write_log( $result, 'db_error' );
		return false;

	}

	$order_count = 0;

	$finish = microtime( true );
	$total_time_elapsed = $finish - $start;
	$memory_usage = wpdai_get_peak_memory_usage();

	wpdai_write_log( 'Execution of WC Orders cache delete succesfully completed. Process took ' . $total_time_elapsed . ' seconds and ' . $memory_usage . ' memory usage.', 'cache' );

	delete_option( 'wpd_ai_all_orders_cached' );
	delete_transient( 'wpd_ai_order_calculation_backlog' );

	return true;

}

/**
 * 
 * 	Clears all order object cache data for given Order Object
 * 
 * 	@param WC_Order|WC_Order_Refund $order
 * 	
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_clear_wc_order_object_cache( $order ) {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	if ( ! method_exists($order, 'get_id') ) {
		return false;
	}

	clean_post_cache( $order->get_id() );
	wc_delete_shop_order_transients( $order );
	wp_cache_delete( 'order-items-' . $order->get_id(), 'orders' );
	return true;

}

/**
 * 
 *	Deletes all order meta overrides
 * 
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_delete_order_meta_overrides( $order_id ) {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	$order = wc_get_order( $order_id );

	if ( ! is_a($order, 'WC_Order') ) return false;

	$order->delete_meta_data( '_wpd_ai_total_shipping_cost' );
	$order->delete_meta_data( '_wpd_ai_total_payment_gateway_cost' );
	$order->delete_meta_data( '_wpd_ai_total_product_cost' );

	// Save changes
	$order->save_meta_data();
	
	return true;
}

/**
 *
 *	Collect WC product data to store in array format
 *
 * 	@see Used for WPD Product Cache - stored in meta
 *
 */
function wpdai_product_data_collection( $active_product_id ) {

	// Get product object
	$product = wc_get_product( $active_product_id );

	if ( ! is_object($product) ) {
		return array(

			'product_name' 						=> 'Unknown',
			'product_sku' 						=> 'N/A',
			'product_date_created'				=> null, // UTC unix timestamp
			'product_date_created_local'        => null,
			'product_status' 					=> null,
			'product_link' 						=> null,
			'product_stock_qty' 				=> null,
			'product_stock_status' 				=> null,
			'product_type' 						=> null,
			'product_rrp' 						=> null,
			'product_cost_price' 				=> null,
			'product_image' 					=> null,
			'parent_id' 						=> null,
			'product_category' 					=> null,
			'product_tags' 						=> null,
			'product_brand' 					=> null,
			'product_supplier' 					=> null,
			'variation_attributes' 				=> null,
			'combine_variations_product_image' 	=> null,
			'combine_variations_product_name' 	=> null,
			'combine_variations_product_sku' 	=> null,
	
		);
	}

	$product_name 							= $product->get_name();
	$product_status 						= $product->get_status();
	$product_sku 							= $product->get_sku();
	// Store UTC timestamp and site-local datetime string for display/export.
	$product_date_created_obj 				= $product->get_date_created();
	$product_date_created 					= null;
	$product_date_created_local             = null;
	if ( is_a( $product_date_created_obj, 'WC_DateTime' ) ) {
		$product_date_created = wpdai_wc_datetime_to_utc_timestamp( $product_date_created_obj );
		if ( null !== $product_date_created ) {
			$product_date_created_local = wpdai_format_utc_timestamp_local( $product_date_created );
		}
	}
	$product_link 							= get_permalink( $active_product_id );
	$product_stock_qty 						= $product->get_stock_quantity();
	$product_stock_status 					= $product->get_stock_status();
	$product_type 							= $product->get_type();
	$product_rrp 							= (float) $product->get_regular_price();
	$product_cost_price 					= wpdai_get_cost_price_by_product_id( $active_product_id );
	$parent_id 								= '';
	$combine_variations_product_image 	   	= '';
	$combine_variations_product_name 	   	= '';
	$combine_variations_product_sku 	   	= '';
	$variation_data 						= [];
	$image_src 								= wp_get_attachment_image_src( $product->get_image_id(), 'thumbnail' );
	$product_image 							= ( is_array($image_src) && isset($image_src[0]) ) ? $image_src[0] : null;

	// Fallback image
	if ( ! $product_image ) {
		$product_image = WPD_AI_URL_PATH . 'assets/img/' . 'no_image.png';
	}

	/**
	 * 
	 *	If is product variation, we'll have to check parent ID
	 *
	 */
	if ( $product->get_parent_id() ) {

		$parent_id 			= $product->get_parent_id();
		$product_category	= get_the_terms( $parent_id, 'product_cat' );
		$product_tags 		= get_the_terms( $parent_id, 'product_tag' );
		$parent_product	   	= wc_get_product( $parent_id );

		if ( is_a( $parent_product, 'WC_Product' ) ) {

			$combine_variations_product_image 	   	= get_the_post_thumbnail_url( $parent_id, 'thumbnail' );
			$combine_variations_product_name 	   	= $parent_product->get_name();
			$combine_variations_product_sku 	   	= $parent_product->get_sku();

		}

		// Get variation labels
		$attributes = $product->get_attributes();

		if ( is_array($attributes) && ! empty($attributes) ) {

			foreach ( $attributes as $taxonomy => $term_slug ) {

				if ( taxonomy_exists( $taxonomy ) ) {
					// Get readable label (e.g. "Color")
					$label = wc_attribute_label( $taxonomy );
	
					// Get term name (e.g. "Red" instead of "red")
					$term = get_term_by( 'slug', $term_slug, $taxonomy );
					$value =  $term ? $term->name : $term_slug;
	
				} else {
					// Custom (non-global) attribute
					$label = ucfirst( str_replace( '-', ' ', $taxonomy ) );
					$value = ucfirst( str_replace( '-', ' ', $term_slug ) );
				}
	
				$variation_data[$label] = $value;
	
			}

		}


	} else {

		$product_category	= get_the_terms( $active_product_id, 'product_cat' );
		$product_tags 		= get_the_terms( $active_product_id, 'product_tag' );						

	}

	// store the results
	$product_data_collection = array(

		'product_name' 						=> $product_name,
		'product_status' 					=> $product_status,
		'product_date_created'				=> $product_date_created,
		'product_date_created_local'        => $product_date_created_local,
		'product_sku' 						=> $product_sku,
		'product_link' 						=> $product_link,
		'product_stock_qty' 				=> $product_stock_qty,
		'product_stock_status' 				=> $product_stock_status,
		'product_type' 						=> $product_type,
		'product_rrp' 						=> $product_rrp,
		'product_cost_price' 				=> $product_cost_price,
		'product_image' 					=> $product_image,
		'parent_id' 						=> $parent_id,
		'product_category' 					=> $product_category,
		'product_tags' 						=> $product_tags,
		'product_brand' 					=> wpdai_get_product_brand_terms( $active_product_id ),
		'product_brand_resolution' 			=> 'native_then_attribute',
		'product_supplier' 					=> wpdai_get_product_supplier_terms( $active_product_id ),
		'variation_attributes' 				=> $variation_data,
		'combine_variations_product_image' 	=> $combine_variations_product_image,
		'combine_variations_product_name' 	=> $combine_variations_product_name,
		'combine_variations_product_sku' 	=> $combine_variations_product_sku,

	);

	return $product_data_collection;

}

/**
 * Brand taxonomies used for reporting: native Brands and the Brand attribute.
 *
 * @return array<int,string>
 */
function wpdai_get_product_brand_taxonomies() {

	$taxonomies = array();

	if ( taxonomy_exists( 'product_brand' ) ) {
		$taxonomies[] = 'product_brand';
	}

	if ( taxonomy_exists( 'pa_brand' ) ) {
		$taxonomies[] = 'pa_brand';
	}

	return $taxonomies;

}

/**
 * Get brand terms for a product.
 *
 * Native product_brand takes precedence. pa_brand is used only when the
 * product has no product_brand terms. Variations resolve from the parent,
 * matching product_cat; a set variation-level pa_brand slug is used first.
 *
 * @param int $product_id Product or variation ID.
 * @return array<int,WP_Term> Brand terms, or an empty array.
 */
function wpdai_get_product_brand_terms( $product_id ) {

	$product_id = absint( $product_id );
	$taxonomies = wpdai_get_product_brand_taxonomies();
	if ( $product_id <= 0 || empty( $taxonomies ) ) {
		return array();
	}

	$product   = wc_get_product( $product_id );
	$lookup_id = $product_id;
	if ( is_a( $product, 'WC_Product' ) && $product->get_parent_id() ) {
		$lookup_id = absint( $product->get_parent_id() );
	}

	foreach ( $taxonomies as $taxonomy ) {
		$terms = wpdai_get_product_terms_for_brand_taxonomy( $lookup_id, $taxonomy, $product );
		if ( ! empty( $terms ) ) {
			return array_values( $terms );
		}
	}

	return array();

}

/**
 * Terms for one brand taxonomy, including variation-level pa_brand attributes.
 *
 * @param int              $lookup_id Parent ID for variations, otherwise the product ID.
 * @param string           $taxonomy  product_brand or pa_brand.
 * @param WC_Product|false $product   Product object when available.
 * @return array<int,WP_Term>
 */
function wpdai_get_product_terms_for_brand_taxonomy( $lookup_id, $taxonomy, $product = false ) {

	if ( is_a( $product, 'WC_Product' ) && $product->get_parent_id() && 0 === strpos( $taxonomy, 'pa_' ) ) {
		$attributes = $product->get_attributes();
		if ( is_array( $attributes ) && ! empty( $attributes[ $taxonomy ] ) ) {
			$slug = $attributes[ $taxonomy ];
			if ( is_string( $slug ) && '' !== $slug ) {
				$term = get_term_by( 'slug', sanitize_title( $slug ), $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					return array( $term );
				}
			}
		}
	}

	$terms = get_the_terms( $lookup_id, $taxonomy );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return array();
	}

	return array_values( $terms );

}

/**
 * Expand selected brand term IDs so a name matches both product_brand and pa_brand.
 *
 * @param array<int,int|string>|int $term_ids Selected term IDs.
 * @return array<int,int>
 */
function wpdai_expand_product_brand_filter_term_ids( $term_ids ) {

	if ( ! is_array( $term_ids ) ) {
		$term_ids = array( $term_ids );
	}

	$expanded = array();
	$names    = array();

	foreach ( $term_ids as $term_id ) {
		$term_id = absint( $term_id );
		if ( $term_id <= 0 ) {
			continue;
		}

		$expanded[] = $term_id;
		$term       = get_term( $term_id );
		if ( $term && ! is_wp_error( $term ) && '' !== $term->name ) {
			$names[] = $term->name;
		}
	}

	$names = array_unique( $names );
	foreach ( wpdai_get_product_brand_taxonomies() as $taxonomy ) {
		foreach ( $names as $name ) {
			$match = get_term_by( 'name', $name, $taxonomy );
			if ( $match && ! is_wp_error( $match ) ) {
				$expanded[] = (int) $match->term_id;
			}
		}
	}

	return array_values( array_unique( $expanded ) );

}

/**
 * Get supplier terms for a product.
 *
 * Variations resolve from the parent, matching product categories.
 *
 * @param int $product_id Product or variation ID.
 * @return array<int,WP_Term> Supplier terms, or an empty array.
 */
function wpdai_get_product_supplier_terms( $product_id ) {

	$product_id = absint( $product_id );
	if ( $product_id <= 0 || ! taxonomy_exists( 'suppliers' ) ) {
		return array();
	}

	$product   = wc_get_product( $product_id );
	$lookup_id = $product_id;
	if ( is_a( $product, 'WC_Product' ) && $product->get_parent_id() ) {
		$lookup_id = absint( $product->get_parent_id() );
	}

	$terms = get_the_terms( $lookup_id, 'suppliers' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return array();
	}

	return array_values( $terms );

}

/**
 * Drop product cache when a product's supplier terms change.
 *
 * @param int    $object_id Object ID.
 * @param mixed  $terms     Term slugs or IDs.
 * @param mixed  $tt_ids    Term taxonomy IDs.
 * @param string $taxonomy  Taxonomy slug.
 * @return void
 */
function wpdai_clear_product_cache_on_supplier_assignment( $object_id, $terms, $tt_ids, $taxonomy ) {

	unset( $terms, $tt_ids );

	if ( 'suppliers' !== $taxonomy ) {
		return;
	}

	$object_id = absint( $object_id );
	if ( $object_id < 1 || 'product' !== get_post_type( $object_id ) ) {
		return;
	}

	wpdai_delete_product_cache_by_product_id( $object_id );

	$product = wc_get_product( $object_id );
	if ( ! is_a( $product, 'WC_Product' ) || ! $product->is_type( 'variable' ) ) {
		return;
	}

	foreach ( $product->get_children() as $child_id ) {
		wpdai_delete_product_cache_by_product_id( $child_id );
	}

}

add_action( 'set_object_terms', 'wpdai_clear_product_cache_on_supplier_assignment', 10, 4 );

/**
 * 
 * 	Deletes saved Meta Data against the order line items
 * 
 * 	This query will hit the database directly based on 
 *  '_wpd_ai_product_cogs' & '_wpd_ai_product_cogs_currency'
 * 
 * 	@return int|bool The number of records deleted, false on failure
 * 
 **/
function wpdai_delete_all_order_line_item_meta_cogs() {

	// Default count
	$result = 0;

	// Call the database directly
	global $wpdb;

	// Meta table name
	$order_item_meta_table = $wpdb->prefix . 'woocommerce_order_itemmeta';

	// Sanitize the query
	$query = $wpdb->prepare( "DELETE FROM $order_item_meta_table WHERE meta_key = %s OR meta_key = %s", '_wpd_ai_product_cogs', '_wpd_ai_product_cogs_currency' );

	// Execute the query & transform if required
	$result = $wpdb->query( $query );

	// Ran into an error
	if ( $wpdb->last_error ) {

		// Log the error
		wpdai_write_log( 'Error trying to delete all line item COGS data.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );

		// Return fail
		return false;

	}

	// Return the count of effected rows
	return $result;

}

/**
 * 
 * 	Deletes all order meta overrides saved to an order object
 * 	Will scan the postmeta table and the HPOS meta table
 * 	Searches for '_wpd_ai_total_shipping_cost', '_wpd_ai_total_payment_gateway_cost', '_wpd_ai_total_product_cost'
 * 
 * 	@return int|bool The number of records deleted, false on failure
 * 
 **/
function wpdai_delete_all_order_meta_overrides() {

	// Default count
	$result = 0;

	// Call the database directly
	global $wpdb;

	// Meta table names
	$wp_posts_meta_table = $wpdb->prefix . 'postmeta';
	$wc_orders_meta_table = $wpdb->prefix . 'wc_orders_meta';

	// Sanitize the query
	$query = $wpdb->prepare(
		"DELETE FROM $wp_posts_meta_table WHERE meta_key = %s OR meta_key = %s OR meta_key = %s", 
		'_wpd_ai_total_shipping_cost', 
		'_wpd_ai_total_payment_gateway_cost',
		'_wpd_ai_total_product_cost',
	);

	// Execute the query & transform if required
	$post_meta_delete_count = $wpdb->query( $query );

	// Ran into an error
	if ( $wpdb->last_error ) {

		// Log the error
		wpdai_write_log( 'Error trying to delete all order meta overrides from the posts table.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );

		// Return a fail
		return false;

	}

	// Add to the total
	if ( is_numeric($post_meta_delete_count) ) $result += $post_meta_delete_count; 

	// Now process the WC meta table
	if ( wpdai_is_hpos_enabled() ) {

		// Sanitize the query
		$query = $wpdb->prepare(
			"DELETE FROM $wc_orders_meta_table WHERE meta_key = %s OR meta_key = %s OR meta_key = %s", 
			'_wpd_ai_total_shipping_cost', 
			'_wpd_ai_total_payment_gateway_cost',
			'_wpd_ai_total_product_cost',
		);

		// Execute the query & transform if required
		$wc_orders_meta_delete_count = $wpdb->query( $query );

		// Ran into an error
		if ( $wpdb->last_error ) {

			// Log the error
			wpdai_write_log( 'Error trying to delete all order meta overrides from the WC order meta table.', 'db_error' );
			wpdai_write_log( $wpdb->last_error, 'db_error' );

			// Return a fail
			return false;

		}

		// Add to the total
		if ( is_numeric($post_meta_delete_count) ) $result += $wc_orders_meta_delete_count; 

	}

	// Return the count of effected rows
	return $result;

}

/**
 * 
 * 	Stores the order calculation in custom WP Table
 * 
 * 	@param int The Order ID
 * 	@param array Expects the order calculation as part of wpdai_calculate_cost_profit_by_order
 * 
 * 	@return bool|int Returns false on failure, or the number of updated rows if correct
 * 
 **/
function wpdai_set_order_calculations_cache( $order_id, $order_calculation ) {

	// Check the order id
	if ( ! is_numeric($order_id) ) return false;

	$order_id = intval( $order_id );

	// Check if we've got the right data
	if ( ! is_array($order_calculation) || ! isset($order_calculation['order_id']) ) return false;

	// Load DB Interactor
	$db_interactor = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	// Set last updated to GMT timestamp
	$last_updated_gmt = current_time( WPD_AI_PHP_ISO_DATETIME, true );

	// Insert or update row
	$updated_rows = $db_interactor->insert_update_row(

		// Table Name
		$order_calculations_table, 

		// Data
		array(
			'order_id' => $order_id, 
			'order_calculation' => serialize( $order_calculation ),
			'calculation_last_updated_gmt' => $last_updated_gmt
		),
		
		// Where Condition
		array( 'order_id' => $order_id )

	);

	// Failure
	if ( $updated_rows === false ) {
		return false;
	}
	
	// Store in memory
	wp_cache_set( $order_id, $order_calculation, '_wpd_ai_order_cache' );

	// Count of updated / inserted rows
	return $updated_rows;

}

/**
 * 
 * 	Fetches the order calculation cache from the WP Object Cache, if set
 * 	Otherwise will query the custom calculations cache DB table directly
 * 
 * 	@param int $order_id The order id to query
 * 	@return bool|array Will return false on failure, otherwise the array for the order calculation
 * 
 **/
function wpdai_get_order_calculation_cache( $order_id ) {

	// Safety Check
	if ( ! is_numeric($order_id) ) return false;

	// Check the cache
	$cached_result = wp_cache_get( $order_id, '_wpd_ai_order_cache' );

	// Return the results in the cache
	if ( $cached_result !== false ) {
		
		// Format into array
		$result = maybe_unserialize($cached_result);

		// If format looks good, return the result
		if ( is_array($result) && ! empty($result) ) return $result;

	}

	// Load the DB Interactor
	$db_interactor = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	// Load WPDB
	global $wpdb;

	// Sanitize query
	$sql_query = $wpdb->prepare( "SELECT order_calculation FROM $order_calculations_table WHERE order_id = %d", $order_id );

	// Fetch result
	$result = $wpdb->get_var( $sql_query );

	// Check for DB errors
	if ( $wpdb->last_error ) {

		$result = $wpdb->last_error;
		wpdai_write_log( 'Error pulling the order meta for order id' . $order_id, 'db_error' );
		wpdai_write_log( $result, 'db_error' );
		return false;

	}

	// Something has gone wrong
	if ( is_null($result) ) return false;

	// Format into array
	$result = maybe_unserialize($result);

	// If not correct, something has gone wrong.
	if ( ! is_array($result) ) return false;

	// Save in cache if we got it
	wp_cache_set( $order_id, $result, '_wpd_ai_order_cache' );

	// Return format
	return $result;

}

/**
 * 
 * 	Returns an array of Order ID's that do not have a cache stored in the custom calculations table
 * 	If a limit is supplied, it will return the most recent n results
 * 	This is the old version, which checks against order meta. Have moved to custom table
 * 
 * 	@param $limit The number of results to return, will default to all
 * 	@return array An array of order IDs, empty if none found
 * 
 **/
function wpdai_get_order_ids_without_calculation_cache( $limit = -1 ) {

	global $wpdb;

	$db_interactor            = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;
	$limit                    = is_numeric( $limit ) ? (int) $limit : -1;

	if ( ! in_array( $order_calculations_table, $db_interactor->get_managed_tables(), true ) ) {
		return array();
	}

	$limit_sql = ( $limit > 0 ) ? $wpdb->prepare( ' LIMIT %d', $limit ) : '';

	if ( function_exists( 'wpdai_is_hpos_enabled' ) && wpdai_is_hpos_enabled() ) {
		$orders_table = $wpdb->prefix . 'wc_orders';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are trusted; limit is prepared.
		$sql = "SELECT o.id
			FROM {$orders_table} o
			LEFT JOIN {$order_calculations_table} c ON c.order_id = o.id
			WHERE c.order_id IS NULL
			AND o.type = 'shop_order'
			ORDER BY o.date_created_gmt DESC{$limit_sql}";
	} else {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are trusted; limit is prepared.
		$sql = "SELECT p.ID
			FROM {$wpdb->posts} p
			LEFT JOIN {$order_calculations_table} c ON c.order_id = p.ID
			WHERE c.order_id IS NULL
			AND p.post_type = 'shop_order'
			ORDER BY p.post_date_gmt DESC{$limit_sql}";
	}

	$order_ids = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL assembled above with prepared limit.

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error finding orders without calculation cache.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		return array();
	}

	return array_map( 'absint', array_filter( (array) $order_ids ) );

}

/**
 * Action Scheduler hook for an extra order cache collector run, on top of the 5 minute schedule.
 */
if ( ! defined( 'WPD_AI_ORDER_CACHE_FOLLOWUP_HOOK' ) ) {
	define( 'WPD_AI_ORDER_CACHE_FOLLOWUP_HOOK', 'wpd_ai_order_cache_collector_followup' );
}

/**
 * Schedule an extra order cache collector run, unless one is already waiting.
 *
 * The collector runs every 5 minutes for about 20 seconds. After a cache reset on a large store that
 * is about 6,000 orders an hour. While a backlog remains, each run books the next one a minute after
 * it finishes, which fills the cache several times faster while using a PHP worker for only about a
 * quarter of the time. Reports that had to leave orders out also book one straight away.
 *
 * Filter wpd_ai_order_cache_collector_followup_delay (seconds, default 60). Return a negative number
 * to turn follow-up runs off.
 *
 * @param int|null $delay Seconds from now. Null uses the filtered default.
 * @return bool True when a run was scheduled.
 */
function wpdai_schedule_order_cache_followup( $delay = null ) {

	if ( ! function_exists( 'as_schedule_single_action' ) || ! function_exists( 'as_get_scheduled_actions' ) ) {
		return false;
	}

	if ( null === $delay ) {
		$delay = (int) apply_filters( 'wpd_ai_order_cache_collector_followup_delay', 60 );
	}

	if ( $delay < 0 ) {
		return false;
	}

	// Pending only: the run that is booking its successor is itself still running
	$pending = as_get_scheduled_actions(
		array(
			'hook'     => WPD_AI_ORDER_CACHE_FOLLOWUP_HOOK,
			'status'   => ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 1,
		),
		'ids'
	);

	if ( ! empty( $pending ) ) {
		return false;
	}

	as_schedule_single_action( time() + (int) $delay, WPD_AI_ORDER_CACHE_FOLLOWUP_HOOK, array(), 'WP Davies' );

	return true;

}

/**
 * Whether a report has spent its time on calculating orders inline.
 *
 * Reports calculate any order missing from the order cache as they go, about 20–40 ms each. Right
 * after a cache reset on a large store, a wide date range can hold thousands of them, which would run
 * past the host's request limit (60 seconds on WP Engine) and fail. Once this returns true, reports
 * use the orders that are cached and leave the rest to the background collector.
 *
 * Measured from the start of the request, so a comparison range shares the same budget.
 * Filter wpd_ai_report_order_calculation_time_budget (seconds, default 25).
 *
 * @return bool
 */
function wpdai_report_order_calculation_budget_reached() {

	$budget = (float) apply_filters( 'wpd_ai_report_order_calculation_time_budget', 25 );

	// A person looking at a report or the Dashboard sees the calculation banner, which works through the
	// backlog in short batches and refreshes the figures. With a big backlog, show what is ready rather than
	// keep them waiting the full budget for figures that will still be partial.
	if ( wpdai_is_interactive_report_request() && wpdai_get_order_calculation_backlog() >= (int) apply_filters( 'wpd_ai_report_order_calculation_backlog_threshold', 500 ) ) {
		$budget = min( $budget, (float) apply_filters( 'wpd_ai_report_order_calculation_time_budget_backlog', 4 ) );
	}

	if ( $budget <= 0 ) {
		return false;
	}

	$request_start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : 0;

	if ( $request_start <= 0 ) {
		return false;
	}

	return ( microtime( true ) - $request_start ) > $budget;

}

/**
 * Whether this order's calculation is loaded in memory.
 *
 * After wpdai_setup_order_calculations_in_object_cache() has loaded a batch, an order that is not in
 * memory has no stored calculation.
 *
 * @param int $order_id Order ID.
 * @return bool
 */
function wpdai_is_order_calculation_loaded( $order_id ) {
	return false !== wp_cache_get( (int) $order_id, '_wpd_ai_order_cache' );
}

/**
 * Count the orders that have no calculation cache yet, without loading their IDs.
 *
 * @since 5.18.3
 * @return int
 */
function wpdai_count_orders_without_calculation_cache() {

	global $wpdb;

	$db_interactor            = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	if ( ! in_array( $order_calculations_table, $db_interactor->get_managed_tables(), true ) ) {
		return 0;
	}

	if ( function_exists( 'wpdai_is_hpos_enabled' ) && wpdai_is_hpos_enabled() ) {
		$orders_table = $wpdb->prefix . 'wc_orders';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are trusted.
		$sql = "SELECT COUNT(*)
			FROM {$orders_table} o
			LEFT JOIN {$order_calculations_table} c ON c.order_id = o.id
			WHERE c.order_id IS NULL
			AND o.type = 'shop_order'";
	} else {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are trusted.
		$sql = "SELECT COUNT(*)
			FROM {$wpdb->posts} p
			LEFT JOIN {$order_calculations_table} c ON c.order_id = p.ID
			WHERE c.order_id IS NULL
			AND p.post_type = 'shop_order'";
	}

	$count = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- No user input.

	if ( $wpdb->last_error ) {
		wpdai_write_log( 'Error counting orders without calculation cache.', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );
		return 0;
	}

	return (int) $count;

}

/**
 *
 * 	Returns an array of Order ID's that do not have a cache stored
 *
 * 	@return array|bool An array of order IDs, empty if none found, false on failure
 * 
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_get_order_ids_with_calculation_cache() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	// Load WPDB
	global $wpdb;

	// Load the DB Interactor
	$db_interactor = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	// Sanitize query
	$sql_query = $wpdb->prepare( "SELECT order_id FROM $order_calculations_table" );

	// Fetch result
	$result = $wpdb->get_col( $sql_query );

	// Check for DB errors
	if ( $wpdb->last_error ) {

		wpdai_write_log( 'Error getting the list of order IDs with a calculation cache', 'db_error' );
		wpdai_write_log( $wpdb->last_error, 'db_error' );

		return false;

	}

	// Return the result
	return $result;

}

/**
 * 
 * 	This function will call all order calculations set in custom calculations table
 * 	in a single SQL Query, and store them in the object cache with key $order_id, $group = _wpd_ai_order_cache
 * 
 *  @param array An array of order IDs, if none passed in we'll search for all of them
 * 	@return int|bool Will return the count of orders stored in cache, or false on failure
 * 
 **/
function wpdai_setup_order_calculations_in_object_cache( $order_ids = array() ) {

	// return true;

	// Object cache: https://developer.wordpress.org/reference/classes/wp_object_cache/

	// Load WPDB
	global $wpdb;

	// Load the DB Interactor
	$db_interactor = new WPDAI_Database_Interactor();
	$order_calculations_table = $db_interactor->order_calculations_table;

	/**
	 * Only ever load the orders asked for. Loading the whole table (every serialized order calculation)
	 * into memory exhausts PHP memory on large stores, so an empty list loads nothing.
	 */
	if ( ! is_array( $order_ids ) || empty( $order_ids ) ) {
		return 0;
	}

	$cached_count = 0;

	$order_ids = array_values( array_filter( array_map( 'absint', $order_ids ) ) );

	foreach ( array_chunk( $order_ids, 2500 ) as $id_chunk ) {

		// Convert array into comma seperated values
		$in_statement = $db_interactor->convert_array_to_in_statement_int( $id_chunk );

		if ( '' === (string) $in_statement ) {
			continue;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is trusted, IDs are cast to int.
		$result = $wpdb->get_results( "SELECT order_id, order_calculation FROM $order_calculations_table WHERE order_id IN ($in_statement)", ARRAY_A );

		// Check for DB errors
		if ( $wpdb->last_error ) {

			wpdai_write_log( 'Error setting order calculations in the object cache.', 'db_error' );
			wpdai_write_log( $wpdb->last_error, 'db_error' );

			return false;

		}

		// Fact check the format
		if ( ! is_array( $result ) ) {
			return false;
		}

		// Set in the object cache
		foreach ( $result as $row ) {
			wp_cache_set( $row['order_id'], $row['order_calculation'], '_wpd_ai_order_cache' );
		}

		$cached_count += count( $result );

	}

	// Return the count of records cached
	return $cached_count;

}

/**
 * 
 * 	This function will call all order calculations set in custom calculations table
 * 	in a single SQL Query, and store them in the object cache with key $order_id, $group = _wpd_ai_order_cache
 * 
 *  @param array An array of order IDs, if none passed in we'll search for all of them
 * 	@return int|bool Will return the count of orders stored in cache, or false on failure
 * 
 **/
function wpdai_delete_order_calculations_in_object_cache( $order_ids = array() ) {

	// Safety check
	if ( ! is_array($order_ids) || empty($order_ids) ) return false;

	// Set in the object cache
	foreach( $order_ids as $order_id ) wp_cache_delete( $order_id, '_wpd_ai_order_cache' );

	// Return the count of records cached
	return count( $order_ids );

}

/**
 * Mark this request as a person viewing a report or the Dashboard, who sees the order calculation banner.
 * Live share visitors, emails and AI tools are not interactive.
 *
 * @since 6.0.0
 * @param bool|null $set True to mark the request. Null to read.
 * @return bool
 */
function wpdai_is_interactive_report_request( $set = null ) {
	static $interactive = false;
	if ( null !== $set ) {
		$interactive = (bool) $set;
	}
	return $interactive;
}

/**
 * Orders with no calculation yet, counted at most once a minute.
 *
 * @since 6.0.0
 * @return int
 */
function wpdai_get_order_calculation_backlog() {
	$backlog = get_transient( 'wpd_ai_order_calculation_backlog' );
	if ( false === $backlog ) {
		$backlog = wpdai_count_orders_without_calculation_cache();
		set_transient( 'wpd_ai_order_calculation_backlog', $backlog, MINUTE_IN_SECONDS );
	}
	return (int) $backlog;
}

/**
 * Orders the current report left out because they were not calculated yet, and the message it gave.
 *
 * The sales data source records them; the report and Dashboard responses swap that message for the
 * calculation banner. Reset before each report build.
 *
 * @since 6.0.0
 * @param int|null    $count   Orders to add, null to read, -1 to reset.
 * @param string|null $message The message given for them.
 * @return array{count: int, messages: string[]}
 */
function wpdai_deferred_orders( $count = null, $message = null ) {
	static $deferred = array( 'count' => 0, 'messages' => array() );
	if ( -1 === $count ) {
		$deferred = array( 'count' => 0, 'messages' => array() );
	} elseif ( null !== $count ) {
		$deferred['count'] += (int) $count;
		if ( is_string( $message ) && '' !== $message ) {
			$deferred['messages'][] = $message;
		}
	}
	return $deferred;
}

/**
 * Every order the calculation covers (the same orders wpdai_count_orders_without_calculation_cache counts).
 *
 * @since 6.0.0
 * @return int
 */
function wpdai_count_orders_for_calculation() {
	global $wpdb;
	if ( function_exists( 'wpdai_is_hpos_enabled' ) && wpdai_is_hpos_enabled() ) {
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE type = 'shop_order'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return (int) $count;
}

/**
 * How far the order calculation has got: for the banner on reports and the Dashboard.
 *
 * The time left comes from how fast the remaining count fell over the last few minutes, from samples kept
 * in the option wpd_ai_order_calculation_progress (one at most every 10 seconds).
 *
 * @since 6.0.0
 * @return array{total: int, calculated: int, remaining: int, percent: float, eta_seconds: int|null}
 */
function wpdai_get_order_calculation_progress() {

	$remaining = wpdai_count_orders_without_calculation_cache();
	$total     = max( $remaining, wpdai_count_orders_for_calculation() );
	$now       = time();

	set_transient( 'wpd_ai_order_calculation_backlog', $remaining, MINUTE_IN_SECONDS );

	$samples = get_option( 'wpd_ai_order_calculation_progress', array() );
	$samples = is_array( $samples ) ? $samples : array();

	if ( 0 === $remaining ) {
		if ( $samples ) {
			delete_option( 'wpd_ai_order_calculation_progress' );
		}
	} else {
		$last = end( $samples );
		// More left than last time: costs changed and the calculations were cleared. Start again.
		if ( $last && $remaining > (int) $last[1] ) {
			$samples = array();
			$last    = false;
		}
		if ( ! $last || $now - (int) $last[0] >= 10 ) {
			$samples[] = array( $now, $remaining );
			// Keep the last 10 minutes.
			$samples = array_values( array_filter( $samples, function ( $sample ) use ( $now ) {
				return $now - (int) $sample[0] <= 10 * MINUTE_IN_SECONDS;
			} ) );
			update_option( 'wpd_ai_order_calculation_progress', $samples, false );
		}
	}

	$eta = null;
	if ( $remaining > 0 && count( $samples ) >= 2 ) {
		$first   = reset( $samples );
		$elapsed = $now - (int) $first[0];
		$done    = (int) $first[1] - $remaining;
		if ( $elapsed >= 15 && $done > 0 ) {
			$eta = (int) ceil( $remaining / ( $done / $elapsed ) );
		}
	}

	return array(
		'total'       => $total,
		'calculated'  => $total - $remaining,
		'remaining'   => $remaining,
		'percent'     => $total > 0 ? round( ( $total - $remaining ) / $total * 100, 1 ) : 100.0,
		'eta_seconds' => $eta,
	);

}

/**
 * The calculation banner's progress, when the report just built left orders out and the viewer can run
 * calculations. Also takes the "orders left out" message out of the errors, since the banner says it.
 *
 * @since 6.0.0
 * @param string[] $errors Errors from the report build.
 * @return array{errors: string[], calculating: array|null}
 */
function wpdai_report_calculation_status( array $errors ) {
	$deferred = wpdai_deferred_orders();
	if ( $deferred['count'] <= 0 || ! wpdai_is_interactive_report_request() || ! function_exists( 'wpdai_is_user_authorized_to_use_alpha_insights' ) || ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
		return array( 'errors' => $errors, 'calculating' => null );
	}
	$progress            = wpdai_get_order_calculation_progress();
	$progress['skipped'] = $deferred['count'];
	return array(
		'errors'      => array_values( array_diff( $errors, $deferred['messages'] ) ),
		'calculating' => $progress['remaining'] > 0 ? $progress : null,
	);
}

/**
 * AJAX: calculate a batch of orders while a report or the Dashboard is open, then return the progress.
 *
 * Shares the background collector's lock, so the two never work at the same time. Each call works for a few
 * seconds (filter wpd_ai_order_calculation_ajax_time_budget, default 8), newest orders first.
 *
 * @since 6.0.0
 * @return void
 */
function wpdai_ajax_calculate_orders() {

	if ( ! wpdai_verify_ajax_request() ) {
		return;
	}

	// peek: report progress only, for a page that is about to load figures. Calculates nothing.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by wpdai_verify_ajax_request().
	$peek     = ! empty( $_POST['peek'] );
	$worked   = 0;
	$lock_key = 'wpd_ai_order_cache_collector_lock';

	if ( $peek && 0 === wpdai_get_order_calculation_backlog() ) {
		wp_send_json_success( array( 'total' => 0, 'calculated' => 0, 'remaining' => 0, 'percent' => 100, 'eta_seconds' => 0, 'worked' => 0 ) );
	}

	if ( ! $peek && ! get_transient( $lock_key ) ) {
		set_transient( $lock_key, time(), MINUTE_IN_SECONDS );
		$budget = (float) apply_filters( 'wpd_ai_order_calculation_ajax_time_budget', 8 );
		$result = wpdai_build_order_calculation_cache_batch(
			array(
				'time_budget' => $budget > 0 ? $budget : 8,
				'max_per_run' => 2500,
				'force'       => true,
				'followup'    => false,
			)
		);
		delete_transient( $lock_key );
		$worked = is_int( $result ) ? $result : 0;
	}

	$progress           = wpdai_get_order_calculation_progress();
	$progress['worked'] = $worked;

	if ( 0 === $progress['remaining'] ) {
		update_option( 'wpd_ai_all_orders_cached', 1 );
	}

	wp_send_json_success( $progress );

}
add_action( 'wp_ajax_wpd_ai_calculate_orders', 'wpdai_ajax_calculate_orders' );
