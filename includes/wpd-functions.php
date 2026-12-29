<?php
/**
 *
 * Core functions for Alpha Insights
 *
 * @package Alpha Insights
 * @since 1.0.0
 * @version 5.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 *
 *	HTML container for small processing notifications	
 *
 */
add_action( 'admin_footer', 'wpdai_admin_notification_pop' );
function wpdai_admin_notification_pop() {

	if ( ! is_wpdai_page() ) return; ?>
	<div class="wpd-notification-pop" id="wpd-notification-pop">
		<div class="wpd-exit-notification-pop"><span class="dashicons dashicons-no-alt"></span></div>
		<table>
			<tbody>
				<tr>
					<td class="wpd-notification-pop-icon"><?php wpdai_preloader( 40 ); ?></td>
					<td>
						<div class="wpd-notification-pop-title"><?php esc_html_e( 'Processing', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?>...</div>
						<div class="wpd-meta wpd-notification-pop-subtitle"><?php esc_html_e( 'We are working on it!', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></div>
					</td>
				</tr>
			</tbody>
		</table>
	</div>
	<?php

}

/**
 * 
 * 	Get the logo icon URL
 * 
 * 	@return string The logo icon URL
 *  @since 1.0.0
 *  @version 5.0.0
 * 
 */
function wpdai_get_logo_icon_url() {

	return esc_url( WPD_AI_URL_PATH . 'assets/img/Alpha-Insights-Icon-Large.png' );

}

/**
 * Add Documentation Modal HTML
 */
add_action('admin_footer', 'wpdai_documentation_modal_html');
function wpdai_documentation_modal_html() {
	
	if ( ! is_wpdai_page() ) {
		return;
	}
		
	?>
	<div id="wpd-docs-modal-overlay" class="wpd-docs-modal-overlay">
		<div class="wpd-docs-modal">
		<!-- Left Side - Brand Panel -->
		<div class="wpd-docs-modal-brand">
			<!-- Support Card with Branding -->
			<div class="wpd-docs-support-card">
				<!-- Branding Section -->
				<div class="wpd-docs-brand-logo-container">
					<div class="wpd-docs-brand-logo-row">
						<img src="<?php echo esc_url( wpdai_get_logo_icon_url() ); ?>" alt="Alpha Insights Icon" class="wpd-docs-brand-logo-icon" />
						<div class="wpd-docs-brand-logo-text">
							<div class="wpd-docs-brand-title"><?php esc_html_e('Alpha Insights', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></div>
							<div class="wpd-docs-brand-subtitle"><?php esc_html_e('Intelligent Profit Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></div>
						</div>
					</div>
				</div>
				
				<?php $is_pro = defined('WPD_AI_PRO') && WPD_AI_PRO; ?>
				<?php if ( $is_pro ) : ?>
				<!-- Separator -->
				<div class="wpd-docs-support-separator"></div>
				
				<!-- Support Options -->
				<div class="wpd-docs-support-items">
					<div class="wpd-docs-support-item">
						<div class="wpd-docs-support-icon">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
								<polyline points="14 2 14 8 20 8"></polyline>
								<line x1="16" y1="13" x2="8" y2="13"></line>
								<line x1="16" y1="17" x2="8" y2="17"></line>
								<polyline points="10 9 9 9 8 9"></polyline>
							</svg>
						</div>
						<div class="wpd-docs-support-content">
							<a href="<?php echo esc_url( wpdai_wpdavies_url( '/my-account/my-tickets/', 'Alpha Insights Help Modal - Open A Support Ticket' ) ); ?>" target="_blank" class="wpd-docs-support-link">
								<h4 class="wpd-docs-support-title"><?php esc_html_e('Open A Support Ticket', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></h4>
								<p class="wpd-docs-support-text"><?php esc_html_e('Get personalized help from our support team', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></p>
							</a>
						</div>
					</div>
					
					<div class="wpd-docs-support-item">
						<div class="wpd-docs-support-icon">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
								<polyline points="22,6 12,13 2,6"></polyline>
							</svg>
						</div>
						<div class="wpd-docs-support-content">
							<a href="mailto:support@wpdavies.dev" class="wpd-docs-support-link">
								<h4 class="wpd-docs-support-title"><?php esc_html_e('Email Us', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></h4>
								<p class="wpd-docs-support-text">support@wpdavies.dev</p>
							</a>
						</div>
					</div>
				</div>
				<?php else : ?>
				<!-- Separator -->
				<div class="wpd-docs-support-separator"></div>
				
				<!-- Upgrade CTA for Free Version -->
				<div class="wpd-docs-upgrade-cta">
					<div class="wpd-docs-upgrade-icon">
						<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"></path>
						</svg>
					</div>
					<div class="wpd-docs-upgrade-content">
						<h4 class="wpd-docs-upgrade-title"><?php esc_html_e('Upgrade to Pro', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></h4>
						<p class="wpd-docs-upgrade-text"><?php esc_html_e('Unlock advanced features, priority support, and more', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></p>
						<a href="<?php echo esc_url( wpdai_wpdavies_url( '/plugins/alpha-insights/pricing/', 'Alpha Insights Help Modal - Upgrade to Pro' ) ); ?>" target="_blank" class="wpd-docs-upgrade-button">
							<?php esc_html_e('Upgrade Now', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?>
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
								<polyline points="15 3 21 3 21 9"></polyline>
								<line x1="10" y1="14" x2="21" y2="3"></line>
							</svg>
						</a>
					</div>
				</div>
				<?php endif; ?>
			</div>
		</div>
			
			<!-- Right Side - Documentation Content -->
			<div class="wpd-docs-modal-content">
				<!-- Header -->
				<div class="wpd-docs-modal-header">
					<h2 class="wpd-docs-modal-title"><?php esc_html_e('Documentation', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></h2>
					<button type="button" class="wpd-docs-modal-close" aria-label="<?php esc_attr_e('Close', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?>">
						&times;
					</button>
				</div>
				
				<!-- Search Bar -->
				<div class="wpd-docs-search-container">
					<input 
						type="text" 
						class="wpd-docs-search-input" 
						placeholder="<?php esc_attr_e('Search documentation...', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?>"
						id="wpd-docs-search"
					/>
				</div>
				
				<!-- Main Content Area -->
				<div class="wpd-docs-modal-body">
					<!-- Sidebar Navigation -->
					<div class="wpd-docs-sidebar">
						<nav class="wpd-docs-sidebar-nav" id="wpd-docs-nav">
							<!-- Navigation will be populated via JavaScript -->
						</nav>
					</div>
					
					<!-- Content Viewer -->
					<div class="wpd-docs-viewer">
						<div class="wpd-docs-loading">
							<div class="wpd-docs-loading-spinner"></div>
							<p><?php esc_html_e('Loading documentation...', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'); ?></p>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 *
 *	Order hooks correctly for admin notice
 *	You must add your hooks before the do_action
 *
 */
add_action( 'admin_notices', 'wpdai_setup_notice_hook' );
function wpdai_setup_notice_hook() {

	add_action( 'wpd_before_content', 'wpdai_output_notices' );

}

/**
 *
 *	Calculate the profit of an order by order_id or order object.
 *
 * 	Will return an associative array with detailed calculations for this order.
 * 	By default, will try fetch the values from our calculation cache, unless the $update_values parameter is set to true, which will refresh the cache.
 *	
 *	@param int|WC_order 	$order_id / $order			The order_id or order object
 *	@param bool 			$update_values 				(Default False) True to fore a recalculation and save the values to database
 *
 *  @since 1.0.0
 *  @version 4.4.20
 * 	@return array|bool Wil return an associative array for of the calculation values saved for this order or false on failure
 *
 */
if ( ! defined( 'WPD_AI_ORDER_CALCULATION_REQUEST_CACHE_SIZE' ) ) {
	/**
	 * Most order calculations wpdai_calculate_cost_profit_by_order() keeps in memory per request.
	 *
	 * @since 5.17.0
	 */
	define( 'WPD_AI_ORDER_CALCULATION_REQUEST_CACHE_SIZE', 200 );
}

function wpdai_calculate_cost_profit_by_order( $order_id_or_object = null, $update_values = false, $ignore_refunds = false ) {

	static $request_cache = array();

	$order_id = 0;
	if ( is_a( $order_id_or_object, 'WC_Order' ) ) {
		$order_id = (int) $order_id_or_object->get_id();
	} elseif ( is_numeric( $order_id_or_object ) && $order_id_or_object > 0 ) {
		$order_id = (int) $order_id_or_object;
	}

	// An order saved earlier in this request waits for its recalculation until shutdown (see
	// WPDAI_Core::queue_order_recalculation()). Reading it first runs that now; recalculating it
	// anyway makes the queued one unnecessary.
	if ( $order_id > 0 && class_exists( 'WPDAI_Core', false ) ) {
		if ( $update_values && ! $ignore_refunds ) {
			WPDAI_Core::forget_order_recalculation( $order_id );
		} else {
			WPDAI_Core::flush_order_recalculation( $order_id );
		}
	}

	$cache_key = $order_id . ':' . ( $update_values ? '1' : '0' ) . ':' . ( $ignore_refunds ? '1' : '0' );

	// A no-refund calculation is never saved, so it is safe to reuse within the request even when forced.
	if ( $order_id > 0 && ( ! $update_values || $ignore_refunds ) && isset( $request_cache[ $cache_key ] ) ) {
		return $request_cache[ $cache_key ];
	}

	$order_calculator = new WPDAI_Order_Calculator( $order_id_or_object, $update_values, $ignore_refunds );
	$result           = $order_calculator->get_results();

	if ( $order_id > 0 && false !== $result ) {
		// A forced recalculation is read back under the normal key; its own key is never looked up.
		$store_key = ( $update_values && ! $ignore_refunds ) ? $order_id . ':0:0' : $cache_key;
		unset( $request_cache[ $store_key ] ); // Re-adding moves it to the newest position
		$request_cache[ $store_key ] = $result;

		// Keep only the most recent calculations. Reports load thousands of orders in batches and
		// release each batch; an unbounded copy here kept every order in memory (~20 KB each).
		while ( count( $request_cache ) > WPD_AI_ORDER_CALCULATION_REQUEST_CACHE_SIZE ) {
			unset( $request_cache[ array_key_first( $request_cache ) ] );
		}
	}

	return $result;

}

/**
 *
 *	Product ID of one entry in an order calculation's product_data
 *
 *	product_data holds one entry per line item, keyed by order item ID, so a product sold on two lines
 *	(e.g. alone and inside a bundle) keeps both. Calculations stored before this were keyed by product ID.
 *	Both carry 'product_id' (the variation ID for variations), so read it from the entry, not the key.
 *
 *	@param int|string $line_key Array key of the entry.
 *	@param array $line_data The entry.
 *
 *	@return int Product ID, or variation ID for variations.
 *
 */
function wpdai_get_line_item_product_id( $line_key, $line_data ) {

	if ( is_array( $line_data ) && isset( $line_data['product_id'] ) && is_numeric( $line_data['product_id'] ) ) {
		return (int) $line_data['product_id'];
	}

	return (int) $line_key;

}

/**
 *
 *	Whether an order line item is a child of a bundle (an item the bundle line contains)
 *
 *	Detects WPC Product Bundles (_woosb_parent_id) and WooCommerce Product Bundles (_bundled_by).
 *
 *	@param WC_Order_Item_Product $item The line item.
 *	@param WC_Order|null $order The order, if already loaded.
 *
 *	@return bool
 *
 */
function wpdai_is_bundle_child_order_item( $item, $order = null ) {

	if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) return false;

	$is_bundle_child = ( $item->get_meta( '_woosb_parent_id' ) || $item->get_meta( '_bundled_by' ) );

	if ( null === $order ) $order = $item->get_order();

	/**
	 *
	 *  Filters whether an order line item is a child of a bundle, for bundle plugins Alpha Insights does not detect.
	 *
	 *  Bundle children are left out of product events (add to cart, remove from cart, product purchase), because
	 *  the bundle line already carries them. A bundle child with a $0 line total gets no RRP, so it adds nothing
	 *  to revenue at RRP or to discounts. Children of WPC Product Bundles and WooCommerce Product Bundles are detected by default.
	 *
	 *  @param bool $is_bundle_child Whether the line item is a bundle child.
	 *  @param WC_Order_Item_Product $item The line item.
	 *  @param WC_Order|false $order The order.
	 *
	 *  @return bool True if the line item is a bundle child.
	 *
	 **/
	return (bool) apply_filters( 'wpd_ai_is_bundle_child_line_item', $is_bundle_child, $item, $order );

}

/**
 *
 *	Whether a cart item is a child of a bundle, added to the cart by the bundle plugin along with its bundle
 *
 *	Detects WPC Product Bundles (woosb_parent_id) and WooCommerce Product Bundles (bundled_by).
 *
 *	@param array $cart_item_data Cart item, or the cart item data passed to woocommerce_add_to_cart.
 *
 *	@return bool
 *
 */
function wpdai_is_bundle_child_cart_item( $cart_item_data ) {

	$is_bundle_child = is_array( $cart_item_data ) && ( ! empty( $cart_item_data['woosb_parent_id'] ) || ! empty( $cart_item_data['bundled_by'] ) );

	/**
	 *
	 *  Filters whether a cart item is a child of a bundle, for bundle plugins Alpha Insights does not detect.
	 *
	 *  Bundle children are not tracked as add to cart or remove from cart events, and send no Google Ads add to cart
	 *  conversion, because the bundle itself is tracked. Children of WPC Product Bundles and WooCommerce Product Bundles are detected by default.
	 *
	 *  @param bool $is_bundle_child Whether the cart item is a bundle child.
	 *  @param array $cart_item_data The cart item data.
	 *
	 *  @return bool True if the cart item is a bundle child.
	 *
	 **/
	return (bool) apply_filters( 'wpd_ai_is_bundle_child_cart_item', $is_bundle_child, $cart_item_data );

}

/**
 *
 *	Whether a product is a bundle (WPC Product Bundles or WooCommerce Product Bundles)
 *
 *	Reads the product type from the product_type taxonomy, so a bundle is still recognised if its
 *	bundle plugin has been deactivated and its orders are recalculated.
 *
 *	@param int $product_id Product ID.
 *
 *	@return bool
 *
 */
function wpdai_is_bundle_product_id( $product_id ) {

	$product_id = absint( $product_id );
	if ( ! $product_id ) return false;

	$product_type    = class_exists( 'WC_Product_Factory' ) ? WC_Product_Factory::get_product_type( $product_id ) : false;
	$is_bundle       = in_array( $product_type, array( 'woosb', 'bundle' ), true );

	/**
	 *
	 *  Filters whether a product is a bundle, for bundle plugins Alpha Insights does not detect.
	 *
	 *  A bundle's cost of goods is the sum of its items unless a cost is set on the bundle itself.
	 *
	 *  @param bool $is_bundle Whether the product is a bundle.
	 *  @param int $product_id Product ID.
	 *
	 *  @return bool
	 *
	 **/
	return (bool) apply_filters( 'wpd_ai_is_bundle_product', $is_bundle, $product_id );

}

/**
 *
 *	Cost of goods of a bundle's items, per bundle
 *
 *	The sum of each item's cost price times its quantity in the bundle. Used when no cost is set on the bundle itself.
 *	Returns null when the items are chosen by the customer (optional items), because the cost depends on the choice.
 *
 *	@param WC_Product $product The bundle.
 *
 *	@return float|null
 *
 */
function wpdai_get_bundle_contents_cost( $product ) {

	if ( ! is_a( $product, 'WC_Product' ) ) return null;

	$contents = array(); // product ID => quantity

	// WPC Product Bundles
	if ( $product->is_type( 'woosb' ) && is_callable( array( $product, 'get_items' ) ) ) {

		if ( is_callable( array( $product, 'has_optional' ) ) && $product->has_optional() ) return null;

		foreach ( (array) $product->get_items() as $bundled_item ) {
			if ( ! is_array( $bundled_item ) || empty( $bundled_item['id'] ) ) continue;
			$contents[] = array( (int) $bundled_item['id'], isset( $bundled_item['qty'] ) ? (float) $bundled_item['qty'] : 1 );
		}

	}

	// WooCommerce Product Bundles
	if ( $product->is_type( 'bundle' ) && is_callable( array( $product, 'get_bundled_items' ) ) ) {

		foreach ( (array) $product->get_bundled_items() as $bundled_item ) {
			if ( ! is_object( $bundled_item ) || ! is_callable( array( $bundled_item, 'get_product_id' ) ) ) continue;
			if ( is_callable( array( $bundled_item, 'is_optional' ) ) && $bundled_item->is_optional() ) return null;
			$quantity   = is_callable( array( $bundled_item, 'get_quantity' ) ) ? (float) $bundled_item->get_quantity() : 1;
			$contents[] = array( (int) $bundled_item->get_product_id(), $quantity );
		}

	}

	if ( empty( $contents ) ) return null;

	$contents_cost = 0;
	foreach ( $contents as $bundled_item ) {
		$contents_cost += (float) wpdai_get_cost_price_by_product_id( $bundled_item[0] ) * $bundled_item[1];
	}

	return $contents_cost;

}

/**
 * Load everything wpdai_get_cost_price_by_product_id() reads for many products at once: the posts, their
 * parents (variations fall back to the parent's cost), post meta and product type terms.
 *
 * Without it each product costs a few queries; for a catalog of thousands (inventory value) that was
 * about 11,000 queries and 10+ seconds, against a dozen queries this way.
 *
 * @since 6.0.0
 * @param int[] $product_ids Product and variation IDs.
 * @return void
 */
function wpdai_prime_product_cost_data( $product_ids ) {

	global $wpdb;

	$product_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
	if ( empty( $product_ids ) ) {
		return;
	}

	$parent_ids = array();
	foreach ( array_chunk( $product_ids, 1000 ) as $chunk ) {
		$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$parents = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE ID IN ( {$placeholders} ) AND post_parent > 0", $chunk ) );
		foreach ( (array) $parents as $parent_id ) {
			$parent_ids[] = (int) $parent_id;
		}
	}

	$all_ids = array_values( array_unique( array_merge( $product_ids, $parent_ids ) ) );

	foreach ( array_chunk( $all_ids, 1000 ) as $chunk ) {
		_prime_post_caches( $chunk, false, false );
		update_meta_cache( 'post', $chunk );
		update_object_term_cache( $chunk, array( 'product', 'product_variation' ) );
	}

}

/**
 *
 *	Get product cost price by product ID
 *  This function will fetch the product cost price from the database, if not found it will apply some default logic
 *  Bundles use the cost set on the bundle itself, otherwise 0, so their items carry the cost (see wpdai_get_bundle_contents_cost)
 *  
 *  Calculation Cost Price Hierarchy: 
 *  1. Object Cache for this product ID (_wpd_ai_product_cost_price) -> Means this function has already ran in this request, so we can return the value immediately
 *  2. Post Meta for this product ID (_wpd_ai_product_cost)
 *  3. WC Native COGS meta: _cogs_total_value -> WooCommerce 10.0+
 *  4. If a variation, will check parent product for cost price (if a variation): _wpd_ai_product_cost & _cogs_total_value
 *  5. Default Cost Price (General Settings) e.g. 30% of RRP
 * 
 *  Can be filtered using (float) apply_filters( 'wpd_ai_cost_price_per_unit', $cost_price_per_unit, $product_id );
 * 
 *  @param int $product_id The product ID
 *  @return float|false The cost price as a float or false if no cost price is found
 *  @since 1.0.0
 *  @version 5.0.0
 *
 */
function wpdai_get_cost_price_by_product_id( $product_id ) {

	// Safety Check
	$product_id = absint( $product_id );
	if ( ! $product_id ) {
		return false;
	}

	/**
	 *  Check the object cache for a value
	 *  This function has already ran in this request, so we can return the value immediately
	 */ 
	$result = wp_cache_get( $product_id, '_wpd_ai_product_cost_price' );
	if ( is_numeric( $result ) ) return (float) $result;

	/**
	 *  If not found, check the post meta for a value
	 *  This is our primary cost price
	 */
	$cost_price_per_unit = get_post_meta( $product_id, '_wpd_ai_product_cost', true );
	$cost_price_per_unit = wc_format_decimal( $cost_price_per_unit );
	if ( is_numeric( $cost_price_per_unit ) ) $cost_price_per_unit = wpdai_float( $cost_price_per_unit );

	/**
	 *	If cost price doesnt exist, use our default checking function
	 * 	Default cost price will check the following hierarchy
	 * 	1. WC Native COGS meta: _cogs_total_value
	 * 	2. Parent Variable Product meta (if a variation): _wpd_ai_product_cost & _cogs_total_value
	 * 	3. Default Cost Price (General Settings)
	 */
	if ( ! is_numeric($cost_price_per_unit)  ) {
		$cost_price_per_unit = wpdai_get_default_cost_price_by_product_id( $product_id ); // This will check WC and then our general settings
	}

	/**
	 *	Bundles (WPC Product Bundles, WooCommerce Product Bundles)
	 * 	A cost set on the bundle itself is the cost of the whole bundle: the order calculation then counts its items at 0.
	 * 	Without one, the bundle costs 0 and its items carry their own costs, so the bundle costs the sum of its items.
	 * 	Defaults (WC native COGS, % of price) never apply to a bundle, they would double count its items.
	 */
	if ( wpdai_is_bundle_product_id( $product_id ) ) {
		$bundle_cost_meta    = wc_format_decimal( get_post_meta( $product_id, '_wpd_ai_product_cost', true ) );
		$cost_price_per_unit = ( is_numeric( $bundle_cost_meta ) ) ? wpdai_float( $bundle_cost_meta ) : 0;
	}

	/**
	 *  Allow filtering the cost price
	 *  This is useful for customizing the cost price for a product
	 */
	$cost_price_per_unit = (float) apply_filters( 'wpd_ai_cost_price_per_unit', $cost_price_per_unit, $product_id );

	// Save to cache
	wp_cache_set( $product_id, $cost_price_per_unit, '_wpd_ai_product_cost_price' );

	// Return the result
	return (float) $cost_price_per_unit;

}

/**
 * 
 * 	Gets the usable default cost price by product / variation
 *  A bundle's default is the sum of its products' costs (wpdai_get_bundle_contents_cost), for display: orders cost bundles through their items
 *  Will check the following hierarchy:
 * 	1. Default product cost meta keys via wpd_ai_default_product_cost_price_meta_keys (Woo native, common plugins)
 * 	2. Parent Variable Product meta (if a variation): _wpd_ai_product_cost & same default meta keys
 * 	3. Default Cost Price (General Settings) e.g. 30% of RRP
 *  
 *  @param int $product_id The product ID
 *  @return float The default cost price, will revert to 0 by default
 *  @since 1.0.0
 *  @version 5.0.0
 *
 **/
function wpdai_get_default_cost_price_by_product_id( $product_id ) {

	$cost_price_per_unit = 0;

	// A bundle without a cost of its own costs the sum of its items (0 when the customer chooses them)
	if ( wpdai_is_bundle_product_id( $product_id ) ) {
		return (float) wpdai_get_bundle_contents_cost( wc_get_product( $product_id ) );
	}

	/**
	 * 
	 * 	Allow setting a default custom cost price meta key
	 * 
	 * 	@since 5.0.0
	 * 	@version 5.0.0
	 * 	@return array The custom COGS meta keys
	 */
	$custom_cogs_meta_keys = apply_filters( 
		'wpd_ai_default_product_cost_price_meta_keys', 
		array(
			'_cogs_total_value', 	// Default Woo Native
			'_wc_cog_cost', 		// Official WooCommerce Cost of Goods (WooCommerce Cost of Goods)
			'_alg_wc_cog_cost', 	// WP Factory WooCommerce Cost of Goods (WooCommerce Cost of Goods)
			'_purchase_price', 		// Atum Stock Central
			'_cost_of_goods' 		// Generic check
		) 
	);
	// Loop through custom meta key fallbacks 
	if ( ! empty( $custom_cogs_meta_keys ) && is_array( $custom_cogs_meta_keys ) ) {
		foreach ( $custom_cogs_meta_keys as $custom_cogs_meta_key ) {
			$custom_cost_price_per_unit = get_post_meta( $product_id, $custom_cogs_meta_key, true );
			if ( is_numeric( $custom_cost_price_per_unit ) ) {
				$cost_price_per_unit = wpdai_float( $custom_cost_price_per_unit );
				return $cost_price_per_unit;
			}
		}
	}

	/**
	 *	If variation doesnt have a cost price set, lets check the parent
	 *  This is the fallback method of getting the cost price
	 */
	if ( get_post_type( $product_id ) == 'product_variation' ) {
		// Get parent product ID
		$parent_id 			 = wp_get_post_parent_id( $product_id );
		// Get parent product cost price
		$cost_price_per_unit = get_post_meta( $parent_id, '_wpd_ai_product_cost', true );
		if ( is_numeric( $cost_price_per_unit ) ) {
			$cost_price_per_unit = wpdai_float( $cost_price_per_unit );
			return $cost_price_per_unit;
		}
		// Check parent against the same default meta keys
		if ( ! empty( $custom_cogs_meta_keys ) && is_array( $custom_cogs_meta_keys ) ) {
			foreach ( $custom_cogs_meta_keys as $custom_cogs_meta_key ) {
				$custom_cost_price_per_unit = get_post_meta( $parent_id, $custom_cogs_meta_key, true );
				if ( is_numeric( $custom_cost_price_per_unit ) ) {
					$cost_price_per_unit = wpdai_float( $custom_cost_price_per_unit );
					return $cost_price_per_unit;
				}
			}
		}
	}

	/**
	 *  If cost price is still empty, use our default setting
	 *  This is the fallback method of getting the cost price
	 */
	$cost_price_per_unit = wpdai_get_default_cost_price_from_general_settings( $product_id );
	if ( is_numeric( $cost_price_per_unit ) ) {
		return $cost_price_per_unit;
	}

	// If cost price is still empty, return 0
	return 0;

}

/**
 *
 *	Selling or regular price with sales tax removed.
 *
 *	Product profit uses this figure. WooCommerce stores the price as entered, so when
 *	prices are entered inclusive of tax, get_price() includes tax. Order reports already
 *	subtract tax. This keeps catalogue profit on the same net price. Non-taxable products,
 *	and stores that enter prices exclusive of tax, get the stored price unchanged.
 *	A missing product returns 0. If tax cannot be removed, the entered price is returned instead.
 *
 *	@param WC_Product|int $product Product object or ID.
 *	@param string         $which   'active' for the current selling price, 'regular' for the regular price.
 *	@return float
 *
 */
function wpdai_get_product_price_excluding_tax( $product, $which = 'active' ) {

	$raw_price = 0.0;

	try {

		if ( is_numeric( $product ) ) {
			if ( ! function_exists( 'wc_get_product' ) ) {
				return 0.0;
			}
			$product = wc_get_product( absint( $product ) );
		}

		if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) ) {
			return 0.0;
		}

		$raw_price = ( 'regular' === $which ) ? $product->get_regular_price() : $product->get_price();

		if ( ! is_scalar( $raw_price ) || ! is_numeric( $raw_price ) ) {
			return 0.0;
		}

		$raw_price = (float) $raw_price;

		if ( $raw_price <= 0 ) {
			return 0.0;
		}

		// wc_get_price_excluding_tax() calls these. Missing any of them would fatal inside WooCommerce.
		if ( ! function_exists( 'wc_get_price_excluding_tax' ) || ! function_exists( 'wc_prices_include_tax' ) || ! class_exists( 'WC_Tax' ) ) {
			return $raw_price;
		}

		$excluding_tax = wc_get_price_excluding_tax(
			$product,
			array(
				'qty'   => 1,
				'price' => $raw_price,
			)
		);

		if ( ! is_scalar( $excluding_tax ) || ! is_numeric( $excluding_tax ) ) {
			return $raw_price;
		}

		return (float) $excluding_tax;

	} catch ( \Throwable $exception ) {
		if ( ! is_scalar( $raw_price ) || ! is_numeric( $raw_price ) ) {
			return 0.0;
		}
		return (float) $raw_price;
	}

}

/**
 *
 *	Get default cost price by product ID only using the default fallback values set in general settings, e.g. 30% of RRP
 *  Will return 0 if no default cost price is set in general settings or if the product price is not set
 * 
 *  @param int $product_id The product ID
 *  @return float The default cost price
 *  @since 1.0.0
 *  @version 5.0.0
 *
 */
function wpdai_get_default_cost_price_from_general_settings( $product_id ) {

    $default_cost_prices = get_option( 'wpd_ai_cost_defaults', [] );
    $default_percent = isset( $default_cost_prices['default_product_cost_percent'] ) ? (float) $default_cost_prices['default_product_cost_percent'] : 0;

    if ( $default_percent <= 0 ) {
        return 0;
    }

    // Try to get the regular price from post meta
    $price = get_post_meta( $product_id, '_regular_price', true );

    if ( ! $price ) {
        // If not found, load the WC_Product object
        $product = wc_get_product( $product_id );

        if ( ! $product ) {
            return 0;
        }

        // Determine price based on product type
        if ( $product instanceof WC_Product_Variable ) {
            $price = (float) $product->get_variation_regular_price( 'max', true );
        } else {
            $price = (float) $product->get_regular_price();
        }

        // If still no price, return 0
        if ( ! $price ) {
            return 0;
        }
    }

    // Calculate default cost
    return $price * ( $default_percent / 100 );
}

/**
 *
 *	Checks if this is an Alpha Insights page
 *  Will return true if the current page is an Alpha Insights page, false otherwise
 * 
 *  @return bool True if the current page is an Alpha Insights page, false otherwise
 *  @since 1.0.0
 *  @version 5.0.0
 *
 */
function is_wpdai_page() {

	// No public pages
	if ( ! is_admin() ) return false;

	$screen = get_current_screen();
	
	// Safety check: get_current_screen() can return null
	if ( ! is_object($screen) ) return false;

	$page 				= ( isset($_GET['page']) ) ? sanitize_text_field( $_GET['page'] ) : null;
	$post_type 			= ( isset($_GET['post_type']) ) ? sanitize_text_field( $_GET['post_type'] ) : null;
	$taxonomy 			= ( isset($_GET['taxonomy']) ) ? sanitize_text_field( $_GET['taxonomy'] ) : null;
	$screen_post_type 	= ( property_exists($screen, 'post_type') ) ? $screen->post_type : null;
	$bool 				= false;

	if ( 
			( isset($screen->parent_base) && $screen->parent_base == 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) 
			|| $page == 'alpha-insights-sales-report-builder-analytics-for-woocommerce' 
			|| $page == 'wpd-expense-reports' 
			|| $post_type == 'expense'
			|| $post_type == 'facebook_campaign'
			|| $post_type == 'google_ad_campaign'				
			|| $screen_post_type == 'expense'
			|| $screen_post_type == 'facebook_campaign'
			|| $screen_post_type == 'google_ad_campaign'
			|| $taxonomy == 'expense_category'
			|| $taxonomy == 'suppliers'
			|| $page == WPDAI_Admin_Menu::$dashboard_slug
			|| $page == WPDAI_Admin_Menu::$sales_report_slug
			|| $page == WPDAI_Admin_Menu::$inventory_slug
			|| $page == WPDAI_Admin_Menu::$website_traffic_slug
			|| $page == WPDAI_Admin_Menu::$experiments_slug
			|| $page == WPDAI_Admin_Menu::$profit_loss_statement_slug
			|| $page == WPDAI_Admin_Menu::$manage_expenses_slug
			|| $page == WPDAI_Admin_Menu::$advertising_slug
			|| $page == WPDAI_Admin_Menu::$cost_of_goods_slug
			|| $page == WPDAI_Admin_Menu::$settings_slug
			|| $page == WPDAI_Admin_Menu::$about_help_slug
			|| $page == WPDAI_Admin_Menu::$getting_started_slug
		) {

		$bool = true;

	}

	return apply_filters( 'wpd_ai_is_wpd_page', $bool );

}

/**
 *
 *	Get Admin Menu Item URL
 *
 */
function wpdai_admin_page_url( $target ) {

	if ( $target === 'inventory-management' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$cost_of_goods_slug;

	} elseif( $target === 'settings' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug;

	} elseif( $target === 'settings-emails' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=email';

	} elseif( $target === 'settings-facebook' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=facebook';

	} elseif( $target === 'settings-google-ads' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=google-ads';

	} elseif( $target === 'settings-ai' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=ai';

	} elseif( $target === 'settings-integrations' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=integrations';

	} elseif( $target === 'settings-emails-preview-profit-report' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=email&email_preview=profit-report';

	} elseif( $target === 'settings-emails-preview-expense-report' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=email&email_preview=expense-report';

	} elseif( $target === 'settings-emails-preview-inventory-report' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=email&email_preview=inventory-report';

	} elseif( $target === 'settings' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug;

	} elseif( $target === 'settings-bulk-import' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$cost_of_goods_slug;

	} elseif( $target === 'settings-product-cogs' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$cost_of_goods_slug;

	} elseif( $target === 'settings-license' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=license';

	} elseif( $target === 'reports' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$sales_report_slug;

	} elseif( $target === 'reports-orders' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$sales_report_slug . '&subpage=orders';

	} elseif( $target === 'dashboard' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$dashboard_slug;

	} elseif( $target === 'settings-costs' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=costs';

	} elseif( $target === 'settings-tracking' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=tracking';

	} elseif( $target === 'settings-tools' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=debug';

	} elseif( $target === 'reports-products' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$sales_report_slug . '&subpage=products';

	} elseif( $target === 'reports-customers' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$sales_report_slug . '&subpage=customers';

	} elseif( $target === 'reports-expenses' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$expense_reports_slug;

	} elseif( $target === 'purchasing' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$inventory_slug . '&subpage=purchasing';

	} elseif( $target === 'stock-planner' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$inventory_slug . '&subpage=stock-planner';

	} elseif( $target === 'pl-statement' ) {

		return WPDAI_Admin_Menu::get_profit_loss_url();

	} elseif( $target === 'facebook-report' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$sales_report_slug . '&subpage=facebook';

	} elseif( $target === 'google-report' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$sales_report_slug . '&subpage=google-ads';

	} elseif( $target === 'add-expense-type' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$manage_expenses_slug . '&subpage=manage-expense-taxonomies';

	} elseif( $target === 'manage-suppliers' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$manage_expenses_slug . '&subpage=manage-expense-taxonomies';

	} elseif( $target === 'cost-of-goods-manager' ) {

		return admin_url( 'admin.php') . '?page=' . WPDAI_Admin_Menu::$cost_of_goods_slug;

	} else {

		return '#';

	}

}

/**
 *
 *	Get traffic source type
 *
 *	@param string               $url          Referral URL.
 *	@param array<string, mixed> $query_params Landing-page query params.
 *	@param string               $user_agent   Optional visitor user agent.
 *	@return string Traffic source label.
 */
function wpdai_get_traffic_type( $url, $query_params = array(), $user_agent = '' ) {

	$traffic_class = new WPDAI_Traffic_Type_Detection( $url, $query_params, $user_agent );
	$traffic_source_type = $traffic_class->determine_traffic_source();

	return $traffic_source_type;

}

/**
 *
 *	Margin calculation
 *
 */
function wpdai_calculate_percentage( $original, $total, $round = 2 ) {

	// Definitely going to be 0 if any value is 0
	if ( ! $original || ! $total ) {

		return 0;

	}

	if ( ! $round ) {

		$result = ($original / $total) * 100;

	} else {

		$result = round( ($original / $total) * 100, $round);

	}

	// Converted two negatives into a negative
	if ( $original < 0 && $total < 0  ) {
		$result = $result * -1;
	}

	if ( $result < 0 ) {

		$result = 0;

	}

	return $result;

}

/**
 *
 *	Divide calculation (prevents NaN)
 *
 */
function wpdai_divide( $n1, $n2, $round = false ) {

	if ( ! $n1 || ! $n2 ) {

		return 0;

	} else {

		if ( $round && is_numeric($round) ) {

			return round( $n1 / $n2, $round );

		} else {

			if ( $n1 == 0 || $n2 == 0 ) {

				return 0;

			}

			return $n1 / $n2;

		}

	}

}

/**
 *
 *	Calculate margin
 *
 */
function wpdai_calculate_margin( $num_profit, $num_total, $negative_margin = true ) {

	$result = 0;
	$result = (float) round( wpdai_divide($num_profit, $num_total) * 100, 2 );

	if ( $negative_margin === false && $result < 0 ) {

		$result = 0;

	}

	return $result;

}

/**
 *
 *	Sort multi level associative array
 *	
 *	@param $array (array) The array
 *	@param $key (string) 'Key to sort by'
 *
 */
function wpdai_sort_multi_level_array( $array, $key, $desc = true ) {

	if ( ! is_array($array) ) {

		return $array;
	
	}

	( $desc === true ) ? $order = SORT_DESC : $order = SORT_ASC;
	
	try {

		array_multisort( array_column( $array, $key ), $order, $array );

	} catch( Error $e ) {

		return $array;

	}

	return $array;

}

/**
 *
 *	Parse User Agent
 *
 */
function wpdai_parse_user_agent( $user_agent ) {

	$ua_parser 	= new WPDAI_User_Agent_Classification( $user_agent );
	if ( ! is_object($ua_parser) ) return false;
	$results 	= $ua_parser->getInfo();
	return $results;

}

/**
 *
 *	Check if this option is selected and return html
 *
 */
function wpdai_selected_option( $current_option, $current_value ) {

	if ( $current_option == $current_value ) {

		return 'selected="selected"';

	} else {

		return '';

	}

}

/**
 *
 *	Preloaer
 *
 */
function wpdai_preloader( $width = 30, $visible = true, $return = false ) {

	$style = 'width: ' . $width . 'px;';
	$style .= 'height: ' . $width . 'px;';
	
	if ( ! $visible ) {

		$style .= 'display:none;';

	}

	$result = '<div class="wpd-preloader" style="' . $style . '"><img src="' . WPD_AI_URL_PATH . '/assets/img/wpd-preloader.svg"></div>';

	if ( $return ) {
		return $result;
	} else {
		echo wp_kses_post( $result );
	}

}

/**
 *
 *	Success
 *
 */
function wpdai_success( $width = 30, $visible =  true, $return = false ) {

	$style = 'width: ' . $width . 'px;';
	$style .= 'height: ' . $width . 'px;';

	if ( ! $visible ) {

		$style .= 'display:none;';

	}

	$result = '<div class="wpd-success" style="' . $style . '"><span class="dashicons dashicons-yes" style="line-height: ' . $width . 'px; font-size: ' . $width / 2 . 'px;"></span></div>';

	if ( $return ) {
		return $result;
	} else {
		echo wp_kses_post( $result );
	}

}

/**
 *
 *	Failure
 *
 */
function wpdai_failure( $width = 30, $visible =  true, $return = false  ) {

	$style = 'width: ' . $width . 'px;';
	$style .= 'height: ' . $width . 'px;';

	if ( ! $visible ) {

		$style .= 'display:none;';

	}

	$result = '<div class="wpd-failure" style="' . $style . '"><span class="dashicons dashicons-no" style="line-height: ' . $width . 'px; font-size: ' . $width / 2 . 'px;"></span></div>';

	if ( $return ) {
		return $result;
	} else {
		echo wp_kses_post( $result );
	}

}

/**
 *
 *	Return an array of paid order status keys as defined by the user
 *	Defaults to wc-completed & wc-processing, wc-refunded is forced to deal with order reporting
 *
 *	@return array $statuses An array of status keys to be used in profit calculations
 *
 */
function wpdai_paid_order_statuses() {

	// User settings
	$status = get_option( 'wpd_ai_order_status' );
	
	// Defaults
	if ( ! $status || empty($status) || ! is_array($status) ) {
		
		$status = array( 'wc-completed', 'wc-processing', 'wc-refunded' );
		
	}
	
	// Force the refund status into the array for order calculations
	if ( ! in_array('wc-refunded', $status) ) {

		array_push( $status, 'wc-refunded' );

	}
	
	return $status;

}

/**
 *
 *	Function to register a WP Davies Notice
 *
 */
function wpdai_notice( $string ) {

	$_POST['wpd-notice'][] = $string;

}


/**
 *
 *	Loop & Output notices
 *
 */
function wpdai_output_notices() {

	if ( isset( $_POST['wpd-notice'] ) && ! empty( $_POST['wpd-notice'] ) ) {

		if ( is_array($_POST['wpd-notice']) ) {

			foreach( $_POST['wpd-notice'] as $message ) {

				wpdai_admin_notice( sanitize_text_field( $message ) );

			}

		} else {

			wpdai_admin_notice( sanitize_text_field( $_POST['wpd-notice'] ) );

		}

	}

}

/**
 *
 *	Output admin notice as function
 *	To be hooked onto @hook wpd_before_content
 *
 *	@param string The message to display
 *	@param string Message type -> success(blue), error(red), warning(amber)
 *
 */
function wpdai_admin_notice( $string, $status = 'success' ) {

	echo '<div class="wpd-notice notice notice-' . esc_attr( $status ) . ' is-dismissible"><p>' . esc_html( $string ) . '</p></div>';

}

/**
 *
 *	Checkbox
 *
 */
function wpdai_checkbox( $name, $value = null, $label = null ) {

	if ( $value == true || $value == 1 ) {
		$checked = 'checked="checked"';
	} else {
		$checked = null;
	}

	?>
		<div class="wpd-checkbox-container">
			<label for="<?php echo esc_attr( $name ); ?>" class="wpd-checkbox-label">
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" id="<?php echo esc_attr( $name ); ?>" class="wpd-input wpd-checkbox" <?php echo esc_attr( $checked ); ?>>
				<span class="checkbox-custom rectangular"></span>
			</label>
			<span class="wpd-checkbox-text"><?php echo esc_html( $label ); ?></span>
		</div>
	<?php

}

/**
 *
 *	Write log
 *
 */
function wpdai_write_log( $data, $log = 'default' ) {

	$log_directory = wpdai_debug_log_directory();

	if ( $log === 'webhook' ) {

		$filepath 	= $log_directory . 'wpd_webhook_log.txt';

	} elseif ( $log === 'email' ) {

		$filepath 	= $log_directory . 'wpdai_email_log.txt';

	} elseif ( $log === 'default' ) {

		$filepath 	= $log_directory . 'wpd_general_log.txt';

	} elseif ( $log === 'facebook' ) {

		$filepath 	= $log_directory . 'wpd_facebook_log.txt';

	} else {

		$filepath 	= $log_directory . 'wpd_' . sanitize_file_name( $log ) . '_log.txt';

	}

	$time_stamp = current_time('Y-m-d h:i:sa') . ': ';

	if ( is_array( $data ) || is_object( $data ) ) {

		file_put_contents( $filepath, $time_stamp . print_r( $data, true ), FILE_APPEND );

	} else {

		file_put_contents( $filepath, $time_stamp . trim( $data ) . PHP_EOL, FILE_APPEND );

	}

}

/**
 *
 *	Status circle
 *	@return string HTML status circle
 * 	@var $status = success, error, neutral
 */
function wpdai_status_circle($status = "neutral") {

	$color = '#eaeaea'; // grey

	if ( $status == 'success' ) {
		$color = '#6ae56a'; // green
	}

	if ( $status == 'error' ) {
		$color = 'red'; // red
	}

	$html = ' <span class="wpd-status-circle" style="width: 10px; height: 10px; border-radius: 100px; background-color: ' . $color . '; display:inline-block;"></span>';

	return $html;
}

/**
 *
 *	Collect list of available roles
 *
 */
function wpdai_get_available_store_roles( $return_keys = true ) {

	global $wp_roles;

	$roles = $wp_roles->roles;

	if ( $return_keys ) {
		return array_keys($roles);
	}

	return $roles;

}

/**
 * 
 *	Get Product COGS range for products with children
 *	@param int|WC_Product $product Accepts a WC_Product object or the product/post_id
 *	@return false|array Returns false if we couldnt find a product | return range with ['min'] and ['max']
 *	in array format regardles of whether it's a simple product or a variable/grouped product.
 * 
 **/
function wpdai_get_min_max_product_cogs_range( $product ) {

	// If product_id has been passed lets get an object
	if ( is_numeric($product) ) {
		$product = wc_get_product( $product );
	}

	// Safety check
	if ( ! is_a($product, 'WC_Product') ) return false;

	// If it has children, return a range
	if ( $product->has_child() ) {

		$variation_ids = $product->get_children();

		if ( ! empty($variation_ids) && is_array($variation_ids) ) {
			
			$cost_price = array();

			// Variations
			foreach( $variation_ids as $product_id ) {
				$cost_price[] = wpdai_get_cost_price_by_product_id( $product_id );
			}
	
			$min_cost_price = min( $cost_price );
			$max_cost_price = max( $cost_price );
	
			return array(
				'min' => $min_cost_price,
				'max' => $max_cost_price
			);
	
		} else {

			$cost_price = wpdai_get_cost_price_by_product_id( $product->get_id() );

			return array(
				'min' => $cost_price,
				'max' => $cost_price
			);

		}

	} else {

		// Not a variable product
		return false;

	}

}

/**
 * 
 *	Get Product Margin range for products with children
 *	@param int|WC_Product $product Accepts a WC_Product object or the product/post_id
 *	@return false|array Returns false if we couldnt find a product | return range with ['min'] and ['max']
 *	in array format regardles of whether it's a simple product or a variable/grouped product.
 * 
 **/
function wpdai_get_min_max_product_margin_range( $product ) {

	// If product_id has been passed lets get an object
	if ( is_numeric($product) && $product > 0  ) {
		$product = wc_get_product( $product );
	}

	// Safety check
	if ( ! is_a($product, 'WC_Product') ) return false;

	// If it has children, return a range
	if ( $product->has_child() ) {

		$variation_ids = $product->get_children();

		if ( ! empty($variation_ids) && is_array($variation_ids) ) {
			
			$margin_array = array();
			$cost_price = array();
			$rrp_price = array();

			// Variations
			foreach( $variation_ids as $product_id ) {

				$cost_price = wpdai_get_cost_price_by_product_id( $product_id );

				// Skip variation IDs whose product has been deleted.
				$product = wc_get_product( $product_id );
				if ( ! is_a( $product, 'WC_Product' ) ) {
					continue;
				}

				$rrp_price = wpdai_get_product_price_excluding_tax( $product, 'regular' );

				// Create array of margin calculations
				$profit = $rrp_price - $cost_price;
				$margin = wpdai_calculate_margin( $profit, $rrp_price );
				$margin_array[] = $margin;

			}

			if ( empty( $margin_array ) ) {
				return false;
			}

			$min_margin = min( $margin_array );
			$max_margin = max( $margin_array );
			
			return array(
				'min' => $min_margin,
				'max' => $max_margin
			);

		} else {

			$margin = wpdai_calculate_margin_by_product( $product );

			return array(
				'min' => $margin,
				'max' => $margin
			);

		}

	} else {

		// Not a variable product
		return false;

	}

}

/**
 * 
 *	Calculate product margin as a % returned as a float by product ID or object. 
 *	Will only do calculation on products that have no children, otherwise will return false.
 *
 *	@param int|WC_Product $product Accepts a WC_Product object or the product/post_id
 * 	@return float Returns the margin percentage as a float or false if we couldnt find a 
 * 	product object or the product has a child
 * 
 **/
function wpdai_calculate_margin_by_product( $product ) {

	// If product_id has been passed lets get an object
	if ( is_numeric($product) && $product > 0 ) {
		$product = wc_get_product( $product );
	}

	// Safety check
	if ( ! is_a($product, 'WC_Product') ) return false;

	if ( $product->has_child() ) {

		return false;

	} else {

		$rrp 				= wpdai_get_product_price_excluding_tax( $product, 'regular' );
		$cogs 				= (float) wpdai_get_cost_price_by_product_id( $product->get_id() );
		$profit 			= $rrp - $cogs;
		$margin_percentage 	= wpdai_calculate_margin( $profit, $rrp );
	
		return (float) $margin_percentage;

	}

}

/**
 * 
 * 	Checks for truthy / falsey statements and returns a bool
 * 	Mostly checks for string or integer representations of a bool
 * 
 * 	@param string|int|bool Variable to check
 * 	@param bool Default return if we can't work it out
 * 
 **/
function wpdai_convert_to_bool( $bool_check, bool $default ) {

	// Already boolean, return that
	if ( is_bool($bool_check) ) {
		return $bool_check;
	}

	// Check for truthy's
	if ( $bool_check === 'true' || $bool_check === 1 || $bool_check === '1' ) {
		return true;
	}

	// Check for falseys
	if ( $bool_check === 'false' || $bool_check === 0 || $bool_check === '0' ) {
		return false;
	}

	// Couldnt make an accurate guess, return the default
	return $default;

}

/**
 * 
 * 	Returns an associative array of countries as provided by WooCommerce
 * 
 * 	@return array List of countries with the country code as the key & the country name as the value
 * 
 **/
function wpdai_get_list_of_available_countries() {

	global $woocommerce;
	$countries_obj  = new WC_Countries();
	$countries   	= $countries_obj->__get('countries');

	return $countries;

}

/**
 * 
 * 	Gets data for an attachment by ID
 * 	Will return an associative array including thumbnail_url, file_url, file_name & meta_data containing size information
 * 
 * 	@return array|false Associative array or false if a non-numeric value was passed into this function
 * 
 **/
function wpdai_get_attachment_data_by_id( $attachment_id ) {

	// Safety Check
	if ( ! is_numeric($attachment_id) ) {
		return false;
	}

	// Double check thumbnail
	$thumbnail_url = wp_get_attachment_image_url( $attachment_id );
	if ( ! $thumbnail_url ) {
		$thumbnail_url = wp_get_attachment_image_url( $attachment_id, 'thumbnail', true );
	}
	
	// Collect results
	$results = array(
		'attachment_id' => $attachment_id,
		'thumbnail_url' => $thumbnail_url,
		'file_url' => wp_get_attachment_url($attachment_id),
		'file_name' => basename( get_attached_file($attachment_id) ),
		'meta_data' => wp_get_attachment_metadata( $attachment_id )
	);

	// Return
	return $results;

}

/**
 * Track a custom event from PHP (backend).
 * Core params (session_id, ip_address, user_id, page_href) are set automatically from the current
 * session when not provided; pass them in $args only when you need to override (e.g. server-side
 * or headless context). Use in hooks, shortcodes, or templates to record custom events.
 *
 * @param string $event_type Required. The event type name (e.g. 'newsletter_signup', 'video_play', 'custom_conversion').
 * @param array  $args       Optional. Event data. Omitted keys use session/defaults.
 *                           - session_id (string): Override session ID (normally from current session).
 *                           - ip_address (string): Override IP (normally from current request).
 *                           - user_id (int): Override user ID (normally current user).
 *                           - page_href (string): Override page URL (normally current page).
 *                           - object_id (int): WordPress post/page/object ID.
 *                           - object_type (string): Post type (e.g. 'post', 'page', 'product').
 *                           - event_quantity (int): Quantity, default 1.
 *                           - event_value (float): Monetary value, default 0.
 *                           - product_id (int): Product ID for product-related events.
 *                           - variation_id (int): Variation ID for variable products.
 *                           - additional_data (array): Extra key-value data, stored as JSON.
 * @return array Result from insert_event: 'success' (bool), 'message' (string), 'code' (string), 'rows_inserted' (int).
 */
function wpdai_track_custom_event( $event_type, $args = array() ) {
	if ( empty( $event_type ) || ! is_string( $event_type ) ) {
		return array(
			'success'        => false,
			'message'        => __( 'Event type is required and must be a non-empty string.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'code'           => 'invalid_event_type',
			'rows_inserted'  => 0,
		);
	}

	$data = array(
		'event_type' => sanitize_text_field( $event_type ),
	);

	// Core params: set automatically from session when not provided; allow override.
	if ( isset( $args['session_id'] ) && is_string( $args['session_id'] ) ) {
		$data['session_id'] = sanitize_text_field( $args['session_id'] );
	}
	if ( isset( $args['ip_address'] ) && is_string( $args['ip_address'] ) ) {
		$data['ip_address'] = sanitize_text_field( $args['ip_address'] );
	}
	if ( isset( $args['user_id'] ) ) {
		$data['user_id'] = (int) $args['user_id'];
	}
	if ( isset( $args['page_href'] ) && is_string( $args['page_href'] ) ) {
		$data['page_href'] = esc_url_raw( $args['page_href'] );
	}
	if ( isset( $args['event_quantity'] ) ) {
		$data['event_quantity'] = (int) $args['event_quantity'];
	}
	if ( isset( $args['event_value'] ) ) {
		$data['event_value'] = (float) $args['event_value'];
	}
	if ( isset( $args['object_id'] ) ) {
		$data['object_id'] = (int) $args['object_id'];
	}
	if ( isset( $args['object_type'] ) ) {
		$data['object_type'] = sanitize_text_field( $args['object_type'] );
	}
	if ( isset( $args['product_id'] ) ) {
		$data['product_id'] = (int) $args['product_id'];
	}
	if ( isset( $args['variation_id'] ) ) {
		$data['variation_id'] = (int) $args['variation_id'];
	}
	if ( isset( $args['additional_data'] ) && is_array( $args['additional_data'] ) ) {
		$data['additional_data'] = $args['additional_data'];
	}

	return wpdai_get_event_tracking_instance()->insert_event( $data );
}


/**
 * 
 * 	Returns a list of available payment gateways with id, title, description and enabled status
 *  Only returns gateways that are enabled
 * 
 * 	@return array List of payment gateways with id, title, description and enabled status
 * 
 **/
function wpdai_get_available_payment_gateways() {

	// Get payment gateways
	$payment_gateways = WC()->payment_gateways->payment_gateways();

	// Collect results
	$gateways_data = array(
		'default' => array(
			'id' => 'default',
			'title' => 'Default',
			'description' => 'Default payment gateway cost',
			'enabled' => true,
		),
	);

	// Loop through payment gateways
	if ( ! empty($payment_gateways) && is_array($payment_gateways) ) {

		foreach ( $payment_gateways as $gateway_id => $gateway ) {

			// Safety check we are actually using a WC_Payment_Gateway object
			if ( ! is_a($gateway, 'WC_Payment_Gateway') ) {
				continue;
			}

			if ( ! $gateway->enabled || $gateway->enabled === 'no' ) {
				continue;
			}

			$gateways_data[$gateway->id] = array(
				'id'    => $gateway->id,
				'title' => $gateway->get_method_title(),
				'description' => $gateway->get_method_description(),
				'enabled' => $gateway->enabled,
				'automatic_fees' => wpdai_get_payment_gateway_fee_plugin( $gateway ),
			);
		}
	}

	return $gateways_data;

}

/**
 * The payment plugin that records its real fee on each order, for a gateway whose fees Alpha Insights reads
 * automatically (WPDAI_Order_Calculator::calculate_payment_gateway_fees, filter wpd_ai_payment_gateway_fee_meta_keys).
 *
 * Matched by the plugin folder the gateway class lives in, then by gateway ID.
 *
 * @since 6.0.0
 * @param WC_Payment_Gateway $gateway Gateway.
 * @return string Plugin name, or '' when its fees are not read automatically.
 */
function wpdai_get_payment_gateway_fee_plugin( $gateway ) {

	// Plugin folder => name. Each of these saves the fee in a meta key the order calculator reads.
	$plugins = array(
		'woocommerce-gateway-stripe'  => 'WooCommerce Stripe Gateway',      // _stripe_fee
		'woo-stripe-payment'          => 'Payment Plugins for Stripe',      // _stripe_fee
		'woocommerce-paypal-payments' => 'WooCommerce PayPal Payments',     // PayPal Transaction Fee
		'pymntpl-paypal-woocommerce'  => 'Payment Plugins for PayPal',      // _paypal_fee
		'woocommerce-payments'        => 'WooPayments',                     // _wcpay_transaction_fee
	);

	// Gateway ID (or ID prefix) => name, for gateways not matched by folder.
	$ids = array(
		'paypal'               => 'WooCommerce PayPal Standard',            // PayPal Transaction Fee, from PayPal IPN
		'woocommerce_payments' => 'WooPayments',
		'hitpay'               => 'HitPay',                                 // HitPay_fees
	);

	$name = '';

	if ( is_object( $gateway ) ) {
		try {
			$file = wp_normalize_path( (string) ( new ReflectionClass( $gateway ) )->getFileName() );
			$root = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
			if ( 0 === strpos( $file, $root ) ) {
				$folder = strtok( substr( $file, strlen( $root ) ), '/' );
				if ( isset( $plugins[ $folder ] ) ) {
					$name = $plugins[ $folder ];
				}
			}
		} catch ( ReflectionException $e ) {
			$name = '';
		}

		if ( '' === $name && isset( $gateway->id ) ) {
			foreach ( $ids as $id => $label ) {
				if ( $gateway->id === $id || 0 === strpos( (string) $gateway->id, $id . '_' ) ) {
					$name = $label;
					break;
				}
			}
		}
	}

	/**
	 * Filters the plugin named as recording this gateway's fees on each order. Return '' when its fees are
	 * not read automatically. Pair with wpd_ai_payment_gateway_fee_meta_keys when adding a gateway.
	 *
	 * @since 6.0.0
	 * @param string             $name    Plugin name, or ''.
	 * @param WC_Payment_Gateway $gateway Gateway.
	 */
	return (string) apply_filters( 'wpd_ai_payment_gateway_fee_plugin', $name, $gateway );

}

/**
 * 
 * 	Returns a list of available shipping methods with id, title, description and enabled status
 *  Only returns methods that are enabled
 * 
 * 	@return array List of shipping methods with id, title, description and enabled status
 * 
 **/
function wpdai_get_available_shipping_methods() {

	$methods_data = array(
		'default' => array(
			'id'          => 'default',
			'instance_id' => 0,
			'title'       => 'Default',
			'description' => 'Default shipping cost',
			'zone'        => 'Default',
			'enabled'     => true,
		),
	);

	$zones = WC_Shipping_Zones::get_zones();

	// Add "locations not covered by other zones"
	$zones[] = array(
		'zone_name'        => __( 'Rest of the world', 'woocommerce' ),
		'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods(),
	);

	foreach ( $zones as $zone ) {
		foreach ( $zone['shipping_methods'] as $method ) {

			if ( $method->enabled !== 'yes' ) {
				continue;
			}

			// Validate instance_id before use
			$instance_id = isset( $method->instance_id ) ? (int) $method->instance_id : 0;
			$zone_name = isset( $zone['zone_name'] ) ? $zone['zone_name'] : __( 'Unknown Zone', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );

			$methods_data[ 'instance_' . $instance_id ] = array(
				'id'          => $method->id,
				'instance_id' => $instance_id,
				'title'       => $method->title . ' - ' . $zone_name,
				'description' => $method->get_method_description(),
				'zone'        => $zone_name,
				'enabled'     => true,
			);
		}
	}

	return $methods_data;

}

/**
 * 
 * 	Checks if the current user is authorized to view Alpha Insights
 * 
 * 	@return bool
 * 
 * 	@since 5.0.0
 * 	@version 5.0.0
 * 	@author WPDavies
 * 	@link https://wpdavies.dev/
 * 
 **/
function wpdai_is_user_authorized_to_use_alpha_insights() {
	
	// Get authorized roles from settings (should return an array of role slugs)
	$authorized_roles = (array) wpdai_get_authorized_user_roles_settings();
	
	// Get current user
	$current_user = wp_get_current_user();
	
	// Ensure we have a valid user
	if ( ! $current_user || empty( $current_user->roles ) ) {
		return false;
	}

	// Check if at least one of the user's roles is authorized
	foreach ( $current_user->roles as $role ) {
		if ( in_array( $role, $authorized_roles, true ) ) {
			return true;
		}
	}

	// Default to false
	return false;

}

/**
 * 
 * 	Get or generate a site-level public event token.
 * 	This token is used to protect public, unauthenticated REST endpoints
 * 	(e.g. front-end analytics) from blind CSRF attacks while remaining
 * 	cache-safe and not user/session bound.
 * 
 * 	@return string The token
 * 
 */
function wpdai_get_analytics_event_tracking_token() {

	$option_name = 'wpd_ai_analytics_event_tracking_token';

	$token = get_option( $option_name, '' );

	if ( empty( $token ) ) {
		$token = wp_generate_password( 32, false );
		update_option( $option_name, $token );
	}

	return $token;

}

/**
 * 
 *  Calculate the difference in gross profit after refunds have been applied, compared to before refunds have been applied
 * 
 *  @param int $order_id The order ID
 *  @return float The difference in gross profit
 * 
 * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
 */
function wpdai_calculate_gross_profit_difference_after_refunds( $order_id ) {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	$order_data_post_refunds = wpdai_calculate_cost_profit_by_order( $order_id, false );
	$order_data_pre_refunds = wpdai_calculate_cost_profit_by_order( $order_id, true, true );

	// Must have valid data
	if ( ! is_array($order_data_post_refunds) || ! is_array($order_data_pre_refunds) ) {
		return 0;
	}

	// Calculate the difference in gross profit
	$gp_before_refunds = $order_data_pre_refunds['total_order_profit'];
	$gp_after_refunds = $order_data_post_refunds['total_order_profit'];
	$gp_difference = $gp_after_refunds - $gp_before_refunds;

	return $gp_difference;

}


/**
 * Generates a URL back to WP Davies with standardized UTM parameters.
 *
 * @param string $relative_url Optional. Path relative to wpdavies.dev, with leading slash (e.g. '/plugins/alpha-insights/pricing'). A missing leading slash is added automatically.
 * @param string $campaign     Optional. UTM campaign name (e.g. 'Alpha Insights Help Modal').
 * @param string $medium       Optional. UTM medium (e.g. 'plugin', 'documentation'). Default 'plugin'.
 * @param string $content      Optional. UTM content for A/B or link differentiation.
 * @return string Full URL with UTM query args, safe for use with esc_url().
 */
function wpdai_wpdavies_url( $relative_url = '', $campaign = '', $medium = 'plugin', $content = '' ) {

	$base = 'https://wpdavies.dev';

	if ( is_string( $relative_url ) && $relative_url !== '' ) {
		$path = trim( sanitize_text_field( $relative_url ) );
		$path = ltrim( $path, '/' );
		$path = $path !== '' ? '/' . $path : '/';
	} else {
		$path = '/';
	}

	$base .= $path;

	$utm = array(
		'utm_source' => 'Alpha Insights Plugin',
	);

	if ( defined( 'WPD_AI_PRO' ) && WPD_AI_PRO ) {
		$utm['utm_source'] = 'Alpha Insights Plugin Pro';
	}

	if ( is_string( $campaign ) && $campaign !== '' ) {
		$utm['utm_campaign'] = sanitize_text_field( $campaign );
	}

	if ( is_string( $medium ) && $medium !== '' ) {
		$utm['utm_medium'] = sanitize_text_field( $medium );
	}

	if ( is_string( $content ) && $content !== '' ) {
		$utm['utm_content'] = sanitize_text_field( $content );
	}

	$url = add_query_arg( $utm, $base );

	return esc_url_raw( $url );

}

/**
 * Get hierarchical display name for an expense category term.
 *
 * Child categories are shown as "Parent › Child" so their hierarchy is clear.
 *
 * @since 5.0.0
 *
 * @param WP_Term|object|null $term Expense category term.
 * @return string
 */
function wpdai_get_expense_category_display_name( $term ) {
	if ( empty( $term ) || is_wp_error( $term ) ) {
		return '';
	}

	$name = $term->name;

	if ( ! empty( $term->parent ) ) {
		$parent = get_term( (int) $term->parent, 'expense_category' );

		if ( $parent && ! is_wp_error( $parent ) ) {
			/* translators: %1$s: parent category name, %2$s: child category name */
			return sprintf( __( '%1$s › %2$s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $parent->name, $name );
		}
	}

	return $name;
}

/**
 * Check whether an expense is marked as record keeping only.
 *
 * Record keeping expenses are stored for documentation but excluded from P&L calculations.
 *
 * @since 5.0.0
 *
 * @param int $post_id Expense post ID.
 * @return bool
 */
function wpdai_is_expense_record_keeping_only( $post_id ) {
	return get_post_meta( (int) $post_id, '_wpd_record_keeping_only', true ) === '1';
}

/**
 * Check whether an expense should appear on the Purchasing reorder list.
 *
 * Missing meta is treated as visible so existing repurchase URLs stay on the list.
 *
 * @since 5.9.2
 *
 * @param int $post_id Expense post ID.
 * @return bool
 */
function wpdai_is_expense_on_purchasing_list( $post_id ) {
	return get_post_meta( (int) $post_id, '_wpd_on_purchasing_list', true ) !== '0';
}