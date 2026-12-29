<?php
/**
 * Class WPDAI_Order_Calculator
 *
 * Handles the calculation of costs, profits, and other metrics for WooCommerce orders.
 *
 * @package Alpha Insights
 * @version 1.0.0
 * @since 4.4.2
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined('ABSPATH') || exit;

class WPDAI_Order_Calculator {

    /**
     * 
     *  The Order Object or order ID as passed in by the user
     * 
     *  @var bool
     * 
     **/
    private bool $force_recalculation = false;

    /**
     * 
     *  The Order Object
     * 
     *  @var WC_Order
     * 
     **/
    private $order;
    
    /**
     * 
     *  The Order ID
     * 
     *  @var int
     * 
     **/
    private int $order_id = 0;
    
    /**
     * 
     *  Default Cost Data
     * 
     *  @var array
     * 
     **/
    private $cost_defaults = array();

    /**
     * 
     *  Payment Gateway Costs
     * 
     *  @var array
     * 
     **/
    private $payment_gateway_cost_settings = array();

    /**
     * 
     *  Shipping Costs
     * 
     *  @var array
     * 
     **/
    private $shipping_cost_settings = array();
    
    /**
     * 
     *  The data results
     * 
     *  @var array
     * 
     **/
    private $results = array();
    
    /**
     * 
     *  Exchange rate for this order
     * 
     *  @var float
     * 
     **/
    private $exchange_rate = 1;
    
    /**
     * 
     *  Store Currency
     * 
     *  @var string
     * 
     **/
    private $store_currency;

    /**
     * 
     *  Order Currency
     * 
     *  @var string
     * 
     **/
    private $order_currency;

    /**
     * 
     *  Multi Currency Order
     * 
     *  @var bool|int
     *  
     **/
    private $multi_currency_order;

    /**
     * 
     *  Refund Order ID
     *  Used to store the original refund order id if a refund has been passed in
     * 
     *  @var int
     * 
     **/
    private $refund_order_id = 0;

    /**
     *
     *  Bundle child order item ID => bundle order item ID, built on first use
     *
     *  @var array|null
     *
     **/
    private $bundle_parent_item_ids = null;

    /**
     * 
     *  Ignore Refunds
     * 
     *  @var bool
     * 
     **/
    private $ignore_refunds = false;

    /**
     * 
     *  Result keys whose refund impact is stored in refund_adjustments['totals']
     * 
     *  @var array
     * 
     **/
    const REFUND_ADJUSTMENT_KEYS = array(
        'total_order_revenue',
        'total_order_revenue_excluding_tax',
        'total_order_tax',
        'total_order_cost',
        'total_order_profit',
        'total_product_cost_of_goods',
        'total_product_custom_costs',
        'total_product_cost',
        'total_shipping_cost',
        'payment_gateway_cost',
        'total_custom_order_costs',
    );

    /**
     * 
     *  Format version of the stored refund_adjustments array
     * 
     *  @var int
     * 
     **/
    const REFUND_ADJUSTMENTS_VERSION = 1;

    /**
     * 
     *  Order meta holding each refund's recorded change (refund ID => change)
     * 
     *  @var string
     * 
     **/
    const REFUND_CHANGES_META_KEY = '_wpd_ai_refund_changes';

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
     **/
    public function __construct( $order_id_or_object = null, $force_recalculation = false, $ignore_refunds = false ) {
        
        // Capture order id or object where stored
        $this->initialize_parameters( $order_id_or_object, $force_recalculation, $ignore_refunds );

        // Pefrm calculation method
        $this->calculate();

    }

    /**
     * 
     *  Confirm order_id from passed in parameter
     * 
     */
    private function initialize_parameters( $order_id_or_object, $force_recalculation, $ignore_refunds ) {

        $this->force_recalculation = $force_recalculation;
        $this->ignore_refunds = $ignore_refunds;

        // Force a recaculation if we're ignoring refunds, it also won't save the calculations to the database
        if ( $this->ignore_refunds ) $this->force_recalculation = true;

        if (is_a($order_id_or_object, 'WC_Order')) {

            $this->order = $order_id_or_object;
            $this->order_id = $this->order->get_id();

        } elseif( is_numeric($order_id_or_object) && $order_id_or_object > 0 ) {

            $this->order_id = (int) $order_id_or_object;

        }

    }

    /**
     * 
     *  Main calculation method
     * 
     */
    private function calculate() {

        // Get the cached value if it exists
        if ( $this->force_recalculation === false ) {

            // Get cache from object if set, otherwise call the DB directly
            $order_calculations = wpdai_get_order_calculation_cache( $this->order_id );

            // Fact check the data
            if ( is_array($order_calculations) && ! empty($order_calculations) ) {

                // Store the results
                $this->results = $order_calculations;

                // Return the results
                return $this->results;

            }

        }

        // Sets up order object if it doesn't exist & converts class types if required
        if ( $this->setup_order_object() === false ) return false;

        // Sets up default calculation data
        $this->setup_initial_data();

        // Deal with shipping costs
        $this->calculate_shipping_costs();

        // Deal with payment gateway costs
        $this->calculate_payment_gateway_fees();

        // Calculate tax data
        $this->calculate_tax_data();

        // Calculate coupon data
        $this->calculate_coupon_data();

        // Calculate Custom Order Costs
        $this->calculate_custom_order_costs();

        // Calculate subscription data
        $this->calculate_subscription_data();

        // Calculate product data
        $this->calculate_product_data();

        // Final Calculations
        $this->calculate_profit();

        /**
         *
         * 	Filters all the calculation values after the function is complete but before it has been returned or saved to meta
         *
         *  @param array $results The current order calculation object as an associate array
         *  @param WC_Order $order WooCommerce Order Object
         *
         * 	@return array $results
         *
         **/
        $this->results = apply_filters( 'wpd_ai_calculate_cost_profit_by_order', $this->results, $this->order );

        // Store what this order's refunds changed, so reports can apply it on each refund's date
        $this->calculate_refund_adjustments();
        
        // Save calculations to data store
        $this->save_calculations();
        
        // Return Results
        return $this->results;

    }

    /**
     * 
     *  If we've not got an order object, lets set it up
     * 
     *  @return bool True if we've found an order object, false on failure
     * 
     **/
    private function setup_order_object() {

        // Setup the order object if it's not setup
        if ( ! is_a( $this->order, 'WC_Order' ) ) $this->order = wc_get_order( $this->order_id );

        // Convert Refund Order To It's Original Order
        if ( is_a( $this->order, 'WC_Order_Refund' ) ) {

            $this->refund_order_id 	    = $this->order_id;
            $this->order_id 			= $this->order->get_parent_id();
            $this->order 				= wc_get_order( $this->order_id );

        }

        // Return result
        return ( is_a($this->order, 'WC_Order') ) ? true : false;

    }

    /**
     * 
     *  Setup initial order data
     * 
     */
    private function setup_initial_data() {

        // Load Props
        $this->order_currency                       = $this->order->get_currency();
        $this->store_currency                       = wpdai_get_store_currency();
        $this->multi_currency_order                 = ( $this->order_currency !== $this->store_currency ) ? 1 : 0;
        $this->cost_defaults                        = get_option( 'wpd_ai_cost_defaults' );
        $this->payment_gateway_cost_settings        = wpdai_get_payment_gateway_cost_settings();
        $this->shipping_cost_settings               = wpdai_get_shipping_cost_settings();
        // wpdai_get_order_currency_conversion_rate() returns array( exchange_rate, rate_key_used ). Use the numeric
        // rate so the order's saved rate meta is honoured, matching the refunds_internal source. Same currency = 1.
        $this->exchange_rate                        = 1.0;
        if ( $this->multi_currency_order ) {
            $rate_result         = wpdai_get_order_currency_conversion_rate( $this->order );
            $this->exchange_rate = ( isset( $rate_result['exchange_rate'] ) && is_numeric( $rate_result['exchange_rate'] ) && $rate_result['exchange_rate'] > 0 ) ? (float) $rate_result['exchange_rate'] : 1.0;
        }

        // Basic Vars
        $total_order_revenue            = (float) $this->order->get_total(); // Does not include refunded amount
        $total_order_refund_amount      = (float) $this->order->get_total_refunded();
        $total_order_tax                = (float) $this->order->get_total_tax(); // Does not include refunded amount
        $total_order_tax_refunded       = ( is_a($this->order, 'WC_Subscription') ) ? 0 : abs( (float) $this->order->get_total_tax_refunded() ); // Used for tax exemption
        $total_shipping_charged         = (float) $this->order->get_shipping_total();
        $total_coupon_discounts         = (float) $this->order->get_discount_total() + (float) $this->order->get_discount_tax();
        $any_refund_has_been_applied    = ( $total_order_refund_amount > 0 || $total_order_tax_refunded > 0 ) ? true : false;

        // Ignore refunds if set
        if ( $this->ignore_refunds ) {

            $total_order_refund_amount = 0;
            $total_order_tax_refunded = 0;

        }

        // Convert currencies if multi currency
        if ( $this->multi_currency_order ) {

            $total_order_revenue        = $this->convert_currency( $total_order_revenue );
            $total_order_tax            = $this->convert_currency( $total_order_tax );
            $total_order_refund_amount  = $this->convert_currency( $total_order_refund_amount );
            $total_order_tax_refunded   = $this->convert_currency( $total_order_tax_refunded );
            $total_shipping_charged     = $this->convert_currency( $total_shipping_charged );
            $total_coupon_discounts     = $this->convert_currency( $total_coupon_discounts );

        }

        // Store original amounts to use a pre-refund data
        $original_total_order_revenue_excluding_tax = $total_order_revenue - $total_order_tax;
        
        // A few calculations
        $total_order_revenue            = $total_order_revenue - $total_order_refund_amount;
        $total_order_tax                = $total_order_tax - $total_order_tax_refunded;
        $date_paid_payload              = wpdai_datetime_payload_from_wc( $this->order->get_date_paid() );
        $date_created_payload           = wpdai_datetime_payload_from_wc( $this->order->get_date_created() );
        $date_paid                      = $date_paid_payload['utc'];
        $date_paid_local                = $date_paid_payload['local'];
        $date_created                   = $date_created_payload['utc'];
        $date_created_local             = $date_created_payload['local'];
        $new_customer 					= ( wpdai_customers_first_order( $this->order ) ) ? 'new' : 'returning';
        $registered_user                = ( is_numeric($this->order->get_user_id()) && $this->order->get_user_id() > 0 ) ? 1 : 0;
        $partial_refund                 = ( $total_order_refund_amount > 0 ) ? 1 : 0;
        $full_refund                    = 0;

        // Landing page / referral data
        $landing_page                   = ( ! empty($this->order->get_meta( '_wpd_ai_landing_page' )) ) ? $this->order->get_meta( '_wpd_ai_landing_page' ) : $this->order->get_meta('_wc_order_attribution_session_entry');
        $referrer_url                   = ( ! empty($this->order->get_meta( '_wpd_ai_referral_source' )) ) ? $this->order->get_meta( '_wpd_ai_referral_source' ) : $this->order->get_meta('_wc_order_attribution_referrer');
        $created_via                    = $this->order->get_created_via();
        
        // User Agent Data
        $user_agent                     = $this->order->get_customer_user_agent();
        $user_agent_data                = ( ! empty($user_agent) ) ? wpdai_parse_user_agent( $user_agent ) : array();
        $device_type                    = ( isset( $user_agent_data['device_category'] ) ) ? $user_agent_data['device_category'] : 'Unknown';
        $device_browser                 = ( isset( $user_agent_data['browser'] ) ) ? $user_agent_data['browser'] : 'Unknown';

        // Traffic Source Data
        $query_params 				    = wpdai_get_query_params( $landing_page );
		$traffic_source 			    = ( $created_via === 'admin' ) ? 'Admin' : wpdai_get_traffic_type( $referrer_url, $query_params, $user_agent );
        $campaign_name 			        = '';
        $meta_campaign_id 				= $this->order->get_meta( '_wpd_ai_meta_campaign_id' );
        $google_campaign_id 			= $this->order->get_meta( '_wpd_ai_google_campaign_id' );

        if ( isset($meta_campaign_id) && ! empty($meta_campaign_id) && function_exists('wpdai_get_facebook_campaign_name_by_id') ) {
            $campaign_name = wpdai_get_facebook_campaign_name_by_id( $meta_campaign_id );
        } else if ( isset($google_campaign_id) && ! empty($google_campaign_id) && function_exists('wpdai_get_google_campaign_name_by_id') ) {
            $campaign_name = wpdai_get_google_campaign_name_by_id( $google_campaign_id );
        } else {
            $campaign_name = ( isset($query_params['utm_campaign']) && ! empty($query_params['utm_campaign']) ) ? $query_params['utm_campaign'] : '';
        }

        // If we have a fully refunded order
        if ( ( $total_order_refund_amount == ( $total_order_revenue + $total_order_refund_amount ) && $any_refund_has_been_applied ) || $this->order->get_status() == 'refunded' ) {

            $full_refund            = 1;
            $partial_refund         = 0;

        }

        // Ensure refund calculation doesn't proceed if we're calculating non-refunded orders
        if ( $this->ignore_refunds ) {
            $full_refund = $partial_refund = 0;
        }

        // Calculate shipping instance ID for this order, for now assume only one shipping instance, collect the first one grabbed
        $shipping_items = $this->order->get_items('shipping');
        $shipping_instance_ids = array();
        $shipping_method_names = array();
        if ( ! empty($shipping_items) && is_array($shipping_items) ) {
            foreach( $shipping_items as $shipping_item ) {
                if ( is_a($shipping_item, 'WC_Order_Item_Shipping') ) {
                    $shipping_instance_ids[] = (int) $shipping_item->get_instance_id();

                    $shipping_method_name = $shipping_item->get_name();
                    if ( ! is_string( $shipping_method_name ) || '' === trim( $shipping_method_name ) ) {
                        $shipping_method_name = $shipping_item->get_method_title();
                    }

                    $shipping_method_name = trim( wp_strip_all_tags( html_entity_decode( (string) $shipping_method_name, ENT_QUOTES, 'UTF-8' ) ) );
                    if ( '' !== $shipping_method_name ) {
                        $shipping_method_names[] = $shipping_method_name;
                    }
                }
            }
        }
        $shipping_method_name = implode( ', ', array_unique( $shipping_method_names ) );

        // Default Results
        $this->results = array(

            // ID
            'order_id' 								        => $this->order_id,
    
            // Main Calculations
            'total_order_revenue_inc_tax_and_refunds'       => $total_order_revenue + $total_order_refund_amount, // Original amount including taxes & refunds
            'total_order_revenue_ex_tax_before_refunds'     => $original_total_order_revenue_excluding_tax, // Original amount excluding taxes & refunds
            'total_order_revenue' 					        => $total_order_revenue, // Amount paid, including tax
            'total_order_revenue_excluding_tax' 	        => $total_order_revenue - $total_order_tax,
            'total_order_cost' 						        => 0, // Does not include tax
            'total_order_tax' 						        => $total_order_tax, // All tax paid on this order
            'total_order_profit'					        => 0, // Total order revenue, minus order costs & tax
            'total_order_margin' 					        => 0, // The bottomline profit compared to total revenue
            'total_shipping_charged' 				        => $total_shipping_charged, // Contributes to total order tax

            // Order Costs
            'total_shipping_cost' 					        => 0,
            'payment_gateway_cost' 					        => 0,
            'total_custom_order_costs' 				        => 0,
            'custom_order_cost_data' 				        => array(),
            'total_product_custom_costs' 			        => 0,
            'custom_product_cost_data' 				        => array(),

            // Product Data
            'total_product_revenue_at_rrp' 			        => 0,
            'total_product_revenue' 				        => 0,
            'total_product_revenue_ex_tax' 				    => 0,
            'total_qty_sold' 						        => 0,
            'total_product_profit' 					        => 0,
            'total_skus_sold' 						        => 0,
            'total_product_cost_of_goods' 					=> 0,
            'total_product_cost' 					        => 0,
            'product_data' 							        => array(),
    
            // Discount Data - Coupons
            'total_order_revenue_before_coupons' 	        => $total_coupon_discounts + $total_order_revenue,
            'total_coupon_discounts' 				        => $total_coupon_discounts, // Coupon Discount Amount
            'total_coupon_discount_percent' 		        => wpdai_calculate_percentage( $total_coupon_discounts, ( $total_coupon_discounts + $total_order_revenue ) ), // Coupon Discount Percent
            'coupons_used' 							        => array(),

            // Discount Data - Product Discounts
            'total_order_revenue_before_product_discounts' 	=> 0,
            'total_product_discounts' 				        => 0, // Product Discount Amount
            'total_product_discount_percent' 		        => 0, // Product Discounts As Percentage

            // Discount Data - All
            'total_order_revenue_before_discounts' 	        => 0,
            'total_order_discounts' 				        => 0, // Coupons & Product Discounts
            'total_order_discount_percent' 			        => 0, // Coupons & Product Discounts
    
            // Order Meta
            'cache_version' 						        => WPD_AI_CACHE_UPDATE_REQUIRED_VER,
            'class_type' 							        => get_class( $this->order ),
            'created_via' 							        => $created_via,
            'order_type' 							        => $this->order->get_type(),
            'order_status' 							        => $this->order->get_status(),
            'date_paid' 							        => $date_paid,
            'date_paid_local' 						        => $date_paid_local,
            'date_created' 							        => $date_created,
            'date_created_local' 						        => $date_created_local,
            'is_paid' 								        => $this->order->is_paid(),
            'payment_gateway' 						        => $this->order->get_payment_method(),
            'landing_page_url' 						        => $landing_page,
            'referral_source_url' 					        => $referrer_url,
            'user_agent' 							        => $user_agent,
            'device_type' 							        => $device_type,
            'device_browser' 						        => $device_browser,
            'campaign_name'                                 => $campaign_name, // New
            'traffic_source'                                => $traffic_source, // New

            // Currency Data
            'order_currency' 						        => $this->order_currency,
            'store_currency'                                => $this->store_currency,
            'exchange_rate'                                 => $this->exchange_rate,
            'multi_currency_order'                          => $this->multi_currency_order,
    
            // Subscription Data
            'is_parent_subscription'				        => 0,
            'is_renewal_subscription_order' 		        => 0,
            'parent_subscription_ids' 				        => array(),
            'renewal_subscription_ids' 				        => array(),
    
            // Customer Data
            'is_registered_user' 					        => $registered_user,
            'new_returning_customer' 				        => $new_customer,
            'customer_id' 							        => $this->order->get_customer_id(),
            'user_id' 								        => $this->order->get_user_id(),
            'billing_email' 						        => $this->order->get_billing_email(),
            'billing_phone' 						        => $this->order->get_billing_phone(),
            'billing_first_name' 					        => $this->order->get_billing_first_name(),
            'billing_last_name' 					        => $this->order->get_billing_last_name(),
            'billing_country' 						        => $this->order->get_billing_country(),
            'billing_state' 						        => $this->order->get_billing_state(),
            'billing_postcode' 						        => $this->order->get_billing_postcode(),
            'billing_company' 						        => $this->order->get_billing_company(),
    
            // Refund Data
            'refund_order_id' 						        => $this->refund_order_id,
            'total_refund_amount' 					        => $total_order_refund_amount,
            'total_order_revenue_before_refunds' 	        => $total_order_revenue + $total_order_refund_amount,
            'total_refund_quantity' 				        => 0,
            'total_refund_sku_count'				        => 0,
            'full_refund' 							        => $full_refund,
            'partial_refund' 						        => $partial_refund,
            'refund_data' 							        => array(),

            // Shipping Data
            'shipping_instance_ids' 					    => $shipping_instance_ids,
            'shipping_method_name'                          => $shipping_method_name,
    
            // Tax Data
            'tax_data' 								        => array(),

            // Fee Data
            'fee_data'                                      => array() // To Do
    
        );

    }

    /**
     * 
     *  Calculate shipping costs for order
     * 
     **/
    private function calculate_shipping_costs() {

        // Default Options
        $shipping_cost_multiplier_order_revenue 	= (float) wpdai_divide( $this->shipping_cost_settings['default']['percent_of_order_value'], 100 );
        $shipping_cost_multiplier_shipping_charged 	= (float) wpdai_divide( $this->shipping_cost_settings['default']['percent_of_shipping_charged'], 100 );
        $shipping_cost_fee 							= (float) $this->shipping_cost_settings['default']['static_fee'];

        $shipping_instance_ids = $this->results['shipping_instance_ids'];
        if ( is_array($shipping_instance_ids) && ! empty($shipping_instance_ids) ) {
            foreach( $shipping_instance_ids as $shipping_instance_id ) {
                // Allow instance_id 0 (valid for "Rest of the world" zone) and positive integers
                if ( is_numeric($shipping_instance_id) && $shipping_instance_id >= 0 ) {
                    // Look for the correct settings if available
                    $shipping_instance_key = 'instance_' . $shipping_instance_id;
                    if ( isset($this->shipping_cost_settings[$shipping_instance_key]) && is_array($this->shipping_cost_settings[$shipping_instance_key]) ) {
                        $shipping_cost_multiplier_order_revenue 	= (float) wpdai_divide( $this->shipping_cost_settings[$shipping_instance_key]['percent_of_order_value'] ?? 0, 100 );
                        $shipping_cost_multiplier_shipping_charged 	= (float) wpdai_divide( $this->shipping_cost_settings[$shipping_instance_key]['percent_of_shipping_charged'] ?? 0, 100 );
                        $shipping_cost_fee 							= (float) ( $this->shipping_cost_settings[$shipping_instance_key]['static_fee'] ?? 0 );
                    }
                }
            }
        }

        // Calculate Default Value
        $order_revenue_multiplier                   = $this->results['total_order_revenue_inc_tax_and_refunds'] * $shipping_cost_multiplier_order_revenue; // Include tax and refunds, so the default works for refunded orders
        $shipping_charge_multiplier                 = $this->results['total_shipping_charged'] * $shipping_cost_multiplier_shipping_charged;
        $shipping_cost 					            = $order_revenue_multiplier + $shipping_charge_multiplier + $shipping_cost_fee;

        /**
         * 
         * 	Filters the default shipping cost of an order (this is an expense, not the amount charged to the customer)
         * 
         * 	@param float The current shipping cost assigned to this order
         *  @param WC_Order The order object
         * 
         * 	@return float The updated shipping cost
         * 
         **/
        $shipping_cost = (float) apply_filters( 'wpd_ai_order_shipping_cost_default_value', $shipping_cost, $this->order );

        // Use saved value if set
        $meta_shipping_cost = $this->order->get_meta( '_wpd_ai_total_shipping_cost' );
        if ( is_numeric($meta_shipping_cost) ) $shipping_cost = $meta_shipping_cost;

        // Store in main var
        $this->results['total_shipping_cost'] = (float) $shipping_cost;

    }

    /**
     * 
     *  Calculate payment gateway fees
     * 
     **/
    private function calculate_payment_gateway_fees() {

        // Get settings
        $current_payment_gateway = $this->results['payment_gateway'];
        $payment_gateway_cost_settings = $this->payment_gateway_cost_settings;
        $payment_gateway_cost = 0;
        $payment_gateway_fee_meta_keys = array( '_stripe_fee', '_paypal_fee', 'PayPal Transaction Fee', 'HitPay_fees', '_wcpay_transaction_fee' );
        $payment_gateway_fee_meta_keys = apply_filters( 'wpd_ai_payment_gateway_fee_meta_keys', $payment_gateway_fee_meta_keys );

        // Default Payment Gateway Cost
        $payment_gateway_cost_multiplier 	= (float) wpdai_divide( $payment_gateway_cost_settings['default']['percent_of_sales'], 100 ); // As a percentage
        $payment_gateway_cost_fee 			= (float) $payment_gateway_cost_settings['default']['static_fee'];

        // If we've got a matching gateway cost in the settings, use it
        if ( isset($payment_gateway_cost_settings[$current_payment_gateway]) ) {
            $payment_gateway_cost_multiplier 	= (float) wpdai_divide( $payment_gateway_cost_settings[$current_payment_gateway]['percent_of_sales'], 100 );
            $payment_gateway_cost_fee 			= (float) $payment_gateway_cost_settings[$current_payment_gateway]['static_fee'];
        }

        // Calculate cost, check against the revenue including tax and refunds in case we want to keep the cost the same for refunded orders
        $revenue_base = (float) $this->results['total_order_revenue_inc_tax_and_refunds'];

        if ( $revenue_base <= 0 ) {
            // Zero-revenue orders should not incur default gateway fees (no static fee on free orders).
            $payment_gateway_cost = 0;
        } else {
            $payment_gateway_cost = ( $revenue_base * $payment_gateway_cost_multiplier ) + $payment_gateway_cost_fee;
        }

        // Check if we have pre-defined fee keys stored in meta
        foreach( $payment_gateway_fee_meta_keys as $meta_key ) {

            // Try find stored meta value
            $stored_fee = $this->order->get_meta( $meta_key );

            if ( is_numeric($stored_fee) ) {

                $payment_gateway_cost = (float) $stored_fee;
                break;

            }

        }
    
        /**
         * 
         * 	Filters the default payment gateway cost of an order
         * 
         * 	@param float The current payment gateway cost assigned to this order
         *  @param WC_Order The order object
         * 
         * 	@return float The updated payment gateway cost
         * 
         **/
        $payment_gateway_cost = (float) apply_filters( 'wpd_ai_order_payment_gateway_cost_default_value', $payment_gateway_cost, $this->order );

        // Saved Value
        $meta_payment_gateway_cost = $this->order->get_meta( '_wpd_ai_total_payment_gateway_cost' );
        if ( is_numeric($meta_payment_gateway_cost) ) $payment_gateway_cost = (float) $meta_payment_gateway_cost;

        // Store in main var
        $this->results['payment_gateway_cost'] = (float) $payment_gateway_cost;

    }

    /**
     * 
     *  Calculates tax data for use in reporting
     * 
     **/
    private function calculate_tax_data() {

        $tax_breakdown  = array();
        $tax_items      = $this->order->get_items('tax');
    
        if ( ! empty($tax_items) && is_array($tax_items) ) {

            foreach ($tax_items as $tax_item) {

                // Ensure we have a WC_Order_Item_Tax object
                if ( ! ( $tax_item instanceof WC_Order_Item_Tax ) ) continue; 
    
                // Get rate id
                $rate_id = $tax_item->get_rate_id();

                // Not relevant if no rate id set
                if ( empty($rate_id) ) continue;
    
                // Get initial tax amounts
                $tax_total      = (float) $tax_item->get_tax_total();
                $shipping_tax   = (float) $tax_item->get_shipping_tax_total();
    
                // Get refunded amounts
                $refunded_tax = 0;

                // If it's a fully refunded order, assume 100% refund on taxes
                if ( $this->results['full_refund'] ) {

                    $refunded_tax = $tax_total + $shipping_tax;

                } else {

                    // Calculate tax refunds on partial refunds
                    foreach ($this->order->get_refunds() as $refund) {

                        foreach ($refund->get_items('tax') as $refund_tax_item) {
    
                            if ( $refund_tax_item->get_rate_id() === $rate_id ) {
    
                                $refunded_tax += abs((float)$refund_tax_item->get_tax_total());
                                $refunded_tax += abs((float)$refund_tax_item->get_shipping_tax_total());
    
                            }
    
                        }
    
                    }

                }

                // Convert currencies if multi currency
                if ( $this->multi_currency_order ) {

                    $tax_total      = $this->convert_currency( $tax_total );
                    $shipping_tax   = $this->convert_currency( $shipping_tax );
                    $refunded_tax   = $this->convert_currency( $refunded_tax );

                } 
                
                // Calculate final tax amount after refunds
                $tax_amount = ($tax_total + $shipping_tax) - $refunded_tax;
                
                // Skip if no tax was collected after refunds
                // if ( $tax_amount <= 0 ) continue;
                // Note: the parts above are already converted, so $tax_amount is in store currency.

                // Get rate details
                $rate_details   = WC_Tax::_get_tax_rate($rate_id);
                $rate_name      = ! empty($rate_details['tax_rate_name']) ? $rate_details['tax_rate_name'] : 'Tax';
                $rate_percent   = ! empty($rate_details['tax_rate']) ? (float)$rate_details['tax_rate'] : 0;
                
                $tax_breakdown[$rate_id] = array(

                    'name'              => $rate_name,
                    'rate'              => $rate_percent,
                    'amount'            => $tax_amount,
                    'original_amount'   => $tax_total + $shipping_tax,
                    'refunded_amount'   => $refunded_tax

                );

            }

        }

        // Tax with no WooCommerce tax line (some imported, POS and marketplace orders): keep it as its own
        // line, so the breakdown by rate still adds up to the tax collected.
        if ( empty( $tax_breakdown ) && (float) $this->order->get_total_tax() > 0 ) {

            $tax_total    = (float) $this->order->get_total_tax();
            $refunded_tax = $this->results['full_refund'] ? $tax_total : abs( (float) $this->order->get_total_tax_refunded() );

            if ( $this->multi_currency_order ) {
                $tax_total    = $this->convert_currency( $tax_total );
                $refunded_tax = $this->convert_currency( $refunded_tax );
            }

            $tax_breakdown['unassigned'] = array(
                'name'            => __( 'Tax (no rate recorded)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                'rate'            => 0,
                'amount'          => $tax_total - $refunded_tax,
                'original_amount' => $tax_total,
                'refunded_amount' => $refunded_tax,
            );

        }

        // Store results
        $this->results['tax_data'] = $tax_breakdown;

    }

    /**
     * 
     *  Calculates Coupon Data
     * 
     * 	WC_Order_Item_Coupon
	 * 	@see https://woocommerce.github.io/code-reference/classes/WC-Order-Item-Coupon.html
     * 
     **/
    private function calculate_coupon_data() {

        $coupon_data = array();
        $coupon_items = $this->order->get_coupons();

        // Count number of orders with coupons
        if ( is_array($coupon_items) && count($coupon_items) > 0 ) {
    
            // Loop through coupons
            foreach( $coupon_items as $coupon ) {
    
                if ( ! is_a($coupon, 'WC_Order_Item_Coupon') ) continue;
    
                $coupon_item_id         = $coupon->get_id();
                $coupon_discount_amount = (float) $coupon->get_discount();
                $coupon_discount_tax    = (float) $coupon->get_discount_tax();

                // Multi Currency Order
                if ( $this->multi_currency_order ) {
                    $coupon_discount_amount = $this->convert_currency( $coupon_discount_amount );
                    $coupon_discount_tax    = $this->convert_currency( $coupon_discount_tax );
                }
    
                $coupon_data[$coupon_item_id]['coupon_code'] 				= $coupon->get_code();
                $coupon_data[$coupon_item_id]['coupon_name'] 				= $coupon->get_name();
                $coupon_data[$coupon_item_id]['discount_amount_ex_tax'] 	= $coupon_discount_amount; // Store currency
                $coupon_data[$coupon_item_id]['discount_amount_tax_only'] 	= $coupon_discount_tax;    // Store currency
                $coupon_data[$coupon_item_id]['discount_amount'] 			= $coupon_data[$coupon_item_id]['discount_amount_ex_tax'] + $coupon_data[$coupon_item_id]['discount_amount_tax_only'];
                $coupon_data[$coupon_item_id]['quantity_applied'] 			= $coupon->get_quantity();
    
            }
    
        }

        // Store results
        $this->results['coupons_used'] = $coupon_data;

    }

    /**
     * 
     *  Deals with custom order costs
     * 
     **/
    private function calculate_custom_order_costs() {

        // Load options
        $total_custom_order_costs   = 0;
        $custom_order_cost_array    = array();
        $custom_order_costs         = wpdai_get_custom_order_cost_options();

        foreach( $custom_order_costs as $cost_slug => $cost_data ) {

            // Default calculation
            $default_cost_percent_of_order  = (float) $cost_data['percent_of_order_value'];
            $default_static_fee             = (float) $cost_data['static_fee'];
            $custom_cost_value              = ( $this->results['total_order_revenue'] * wpdai_divide( $default_cost_percent_of_order, 100 ) ) + $default_static_fee;
    
            /**
             * 
             * 	Allow filtering of the custom order cost value, takes preference over the default settings but is overriden by the stored meta value.
             * 
             * 	@param float The current custom order cost value assigned to this order
             * 	@param string The unique slug for this custom order cost
             *  @param WC_Order The order object
             * 
             * 	@return float The updated payment gateway cost
             * 
             **/
            $custom_cost_value = (float) apply_filters( 'wpd_ai_custom_order_cost_default_value', $custom_cost_value, $cost_slug, $this->order );

            // Check stored meta, this will override all others
            $custom_cost_meta_key = '_wpd_ai_custom_order_cost_' . $cost_slug;
            $custom_cost_meta_value = $this->order->get_meta( $custom_cost_meta_key );
            if ( is_numeric($custom_cost_meta_value) ) $custom_cost_value = (float) $custom_cost_meta_value;
            
            // Make additions
            $total_custom_order_costs += $custom_cost_value;
            $custom_order_cost_array[$cost_slug] = $custom_cost_value;
    
        }

        // Store results
        $this->results['total_custom_order_costs']  = $total_custom_order_costs;
        $this->results['custom_order_cost_data']    = $custom_order_cost_array;

    }

    /**
     * 
     *  Calculate subscription data
     * 
     **/
    private function calculate_subscription_data() {

        if ( wpdai_is_wc_subscriptions_active() ) {

            // Defaults
            $is_subscription_parent_order   = 0;
            $is_subscription_renewal_order  = 0;
            $renewal_subscription_ids       = array();
            $parent_subscription_ids        = array();

            // Subscriptions linked to this order (parent, renewal, switch, resubscribe), as IDs only:
            // loading each subscription object costs far more than the ID, which is all that is kept
            if ( function_exists( 'wcs_get_subscription_ids_for_order' ) ) {

                foreach ( wcs_get_subscription_ids_for_order( $this->order, 'any' ) as $subscription_id ) {
                    $subscription_id = (int) $subscription_id;
                    if ( $subscription_id > 0 && ! in_array( $subscription_id, $parent_subscription_ids, true ) && wcs_is_subscription( $subscription_id ) ) {
                        $parent_subscription_ids[] = $subscription_id;
                    }
                }

                $parent_subscription_objects = array();

            } else {

                // Older WooCommerce Subscriptions
                $parent_subscription_objects = wcs_get_subscriptions_for_order( $this->order, array( 'order_type' => 'any' ) );

            }

            // Loop through available parent subscription ids
            if ( is_array($parent_subscription_objects) ) {
    
                foreach( $parent_subscription_objects as $parent_subscription ) {
    
                    // Safety Check
                    if ( ! is_a($parent_subscription, 'WC_Subscription') ) continue;
    
                    // Collect subscription IDs
                    $parent_subscription_ids[] = $parent_subscription->get_id();
                    
                    // Force recalculate parent subscriptions while we're at it
                    // wpdai_calculate_cost_profit_by_order( $parent_subscription->get_id(), true );
    
                }
    
            }
    
            // Check if this is a renewal order based in it having parent subscriptions
            $is_subscription_renewal_order = (is_array($parent_subscription_ids) && count($parent_subscription_ids) > 0) ? 1 : 0;
    
            // Deal with an actual subscription parent object
            if ( is_a($this->order,'WC_Subscription') ) {
    
                $is_subscription_parent_order = 1;
                $renewal_subscription_ids = $this->order->get_related_orders();
    
            }

            // Save Results
            $this->results['is_parent_subscription']        = $is_subscription_parent_order;
            $this->results['is_renewal_subscription_order'] = $is_subscription_renewal_order;
            $this->results['parent_subscription_ids']       = $parent_subscription_ids;
            $this->results['renewal_subscription_ids']      = $renewal_subscription_ids;
    
        }

    }

    /**
     * 
     *  Calculations for product data
     * 
     **/
    private function calculate_product_data() {

        // Global Defaults
        $total_product_revenue 					= 0;
        $total_product_revenue_ex_tax 			= 0;
        $total_qty_sold 						= 0;
        $total_skus_sold                        = 0;
        $total_product_custom_costs             = 0;
        $total_quantity_refunded 			    = 0;
        $total_product_cost 	                = 0;
        $total_product_revenue_at_rrp 	        = 0;
        $total_product_discounts                = 0;
        $total_product_profit                   = 0;
        $refunded_sku_count                     = 0;
        $cost_price_refund_exemption            = 0;
        $total_product_cogs                     = 0;
        $product_data                           = array();
        $custom_product_cost_data               = array();
        $refunded_skus                          = array();
        $refund_data                            = array();

        if ( count( $this->order->get_items() ) > 0 ) {

            foreach ( $this->order->get_items() as $item_id => $item ) {

                // Safety Check
                if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) continue;

                // Default Line Item Vars
                $qty_refunded                               = 0;
                $total_line_item_custom_product_cost        = 0;
                $line_item_custom_product_cost_data         = array();

                // Collect Line Item Product Data
                $product_id 								= (int) $item->get_product_id();
                $variation_id 								= (int) $item->get_variation_id();
                $quantity 									= (float) $item->get_quantity();
                $line_item_total_before_discounts_ex_tax    = round( $item->get_subtotal(), 2); // Does not Include Discounts
                $line_item_total_after_discounts_ex_tax 	= round( $item->get_total(), 2); // Includes Discounts
                $line_item_tax_before_discounts 			= round( $item->get_subtotal_tax(), 2);
                $line_item_tax_after_discounts 				= round( $item->get_total_tax(), 2);
                $active_product_id                          = ( is_numeric($variation_id) && $variation_id > 0 ) ? (int) $variation_id : (int) $product_id;
                $cost_price_per_unit                        = $this->get_line_item_cost_per_unit( $item );
                $product_object                             = wc_get_product( $active_product_id );

                // A bundle with a cost of its own carries the cost of everything in it, so its items cost nothing here.
                // A bundle without one costs 0, and its items carry their own costs (the sum of its items).
                $bundle_parent_item_id = $this->get_bundle_parent_item_id( $item );
                if ( $bundle_parent_item_id ) {
                    $bundle_parent_item = $this->order->get_item( $bundle_parent_item_id );
                    if ( $bundle_parent_item && $this->get_line_item_cost_per_unit( $bundle_parent_item ) > 0 ) {
                        $cost_price_per_unit = 0;
                    }
                }

                // Convert prices if multi
                if ( $this->multi_currency_order ) {

                    $line_item_total_before_discounts_ex_tax    = $this->convert_currency( $line_item_total_before_discounts_ex_tax );
                    $line_item_total_after_discounts_ex_tax     = $this->convert_currency( $line_item_total_after_discounts_ex_tax );
                    $line_item_tax_before_discounts             = $this->convert_currency( $line_item_tax_before_discounts );
                    $line_item_tax_after_discounts              = $this->convert_currency( $line_item_tax_after_discounts );
    
                }

                // Custom product costs
                $this->calculate_custom_product_costs(
                    $active_product_id, 
                    $item,
                    $quantity,
                    $line_item_custom_product_cost_data, 
                    $total_line_item_custom_product_cost,
                    $total_product_custom_costs,
                    $custom_product_cost_data
                );

                // Line Item Totals
                $custom_product_costs_per_unit              = wpdai_divide( $total_line_item_custom_product_cost, $quantity );
                $line_item_total_before_discounts_inc_tax 	= round( $line_item_total_before_discounts_ex_tax + $line_item_tax_before_discounts, 2);
                $line_item_total_after_discounts_inc_tax 	= round( $line_item_total_after_discounts_ex_tax + $line_item_tax_after_discounts, 2);
                $total_cost_per_unit                        = $cost_price_per_unit + $custom_product_costs_per_unit;
                $total_line_item_cost_price                 = $total_cost_per_unit * $quantity;
                $total_line_item_product_cogs               = $cost_price_per_unit * $quantity;

                // Per Unit
                $sell_price_per_unit_including_tax 			= wpdai_divide( $line_item_total_after_discounts_inc_tax, $quantity );
                $sell_price_per_unit_excluding_tax 			= wpdai_divide( $line_item_total_after_discounts_ex_tax, $quantity );
                $tax_per_unit                               = $sell_price_per_unit_including_tax - $sell_price_per_unit_excluding_tax;
                $line_item_tax                              = $tax_per_unit * $quantity;
        
                // Order Totals (qty stays gross, refunded qty is tracked separately; revenue is summed after refunds below)
                $total_qty_sold 						    += $quantity;
                $total_skus_sold++;

                // This needs to happen before we adjust for refunds
                // Coupon discounts must be the difference between the amount paid and the pre-discount amount
                $product_coupon_discount_amount = $line_item_total_before_discounts_inc_tax - $line_item_total_after_discounts_inc_tax;
                if ( $product_coupon_discount_amount < 0.01 ) $product_coupon_discount_amount = 0; 
                $product_coupon_discount_percentage = wpdai_calculate_percentage( $product_coupon_discount_amount, $line_item_total_before_discounts_inc_tax );
        
                // Refund adjustments
                if ( $this->results['total_refund_amount'] > 0 ) {
    
                    // If the entire order has been refunded, assume all qty's have been refunded
                    $qty_refunded = $this->get_qty_refunded_for_line_item( $item, $quantity );
                    $quantity -= $qty_refunded;

                    // Setup product specific calculations
                    if ( is_numeric( $qty_refunded ) && $qty_refunded > 0 ) {

                        // Mark this as partial refund, can be adjusted later to full if required
                        $refunded_skus[] 					= $active_product_id;
                        $refund_data[$item_id]    = array();

                        // Adjust costs for this partial refund
                        $cost_price_refund_exemption 		= $qty_refunded * $cost_price_per_unit;
                        $total_line_item_product_cogs       -= $cost_price_refund_exemption;
                        $total_line_item_cost_price         -= $cost_price_refund_exemption;
                        $total_quantity_refunded 			+= $qty_refunded;
                        $custom_product_costs_per_unit      = wpdai_divide( $total_line_item_custom_product_cost, $quantity );
                        $total_cost_per_unit                = $cost_price_per_unit + $custom_product_costs_per_unit;

                        // Adjust actual tax amount
                        $line_item_tax                      = $tax_per_unit * $quantity;

                        // Adjust revenues and costs for this refund
                        $line_item_total_after_discounts_inc_tax -= ( $sell_price_per_unit_including_tax * $qty_refunded);
                        $line_item_total_after_discounts_ex_tax -= ( $sell_price_per_unit_excluding_tax * $qty_refunded);
    
                        // Store refund data
                        $refund_data[$item_id]['product_id']                  = $active_product_id;
                        $refund_data[$item_id]['qty_refunded']                = $qty_refunded;
                        $refund_data[$item_id]['cost_price_refund_exemption'] = $cost_price_refund_exemption;
                        $refund_data[$item_id]['product_amount_refunded']     = $sell_price_per_unit_including_tax * $qty_refunded;

                    }
    
                }
    
                // Further calculations after refunds
                // Product revenue is net of refunded qty, matching the costs below, so product profit is not overstated on partial refunds.
                $total_product_revenue 					    += $line_item_total_after_discounts_inc_tax;
                $total_product_revenue_ex_tax 			    += $line_item_total_after_discounts_ex_tax;
                $total_product_cost 	+= $total_line_item_cost_price;
                $total_product_cogs     += $total_line_item_product_cogs;
                $line_item_profit 		= $line_item_total_after_discounts_ex_tax - $total_line_item_cost_price;
                $profit_per_product 	= $sell_price_per_unit_excluding_tax - $total_cost_per_unit;
                $total_product_profit 	+= $line_item_profit;
    
                // Store data
                if ( is_a( $product_object, 'WC_Product' ) ) {
    
                    $rrp_price = (float) $product_object->get_regular_price();
                    if ( $rrp_price == 0 ) $rrp_price = $sell_price_per_unit_including_tax;

                    // A bundle child priced at $0 is paid for by its bundle line: it has no RRP of its own,
                    // otherwise its full RRP counts as a 100% discount
                    if ( $this->is_unpriced_bundle_child( $item, $line_item_total_before_discounts_inc_tax ) ) $rrp_price = 0;
        
                    // Product revenue at rrp
                    $product_revenue_at_rrp 		= $rrp_price * $quantity;
                    $total_product_revenue_at_rrp 	+= $product_revenue_at_rrp;
    
                    // Reduce rounding issues that come from combining tax and ex tax amount
                    $product_discount_amount 		= $product_revenue_at_rrp - $line_item_total_before_discounts_inc_tax;
                    if ( $product_discount_amount < 0.01 ) $product_discount_amount = 0; 
                    $product_discount_percentage = wpdai_calculate_percentage( $product_discount_amount, $product_revenue_at_rrp );
                    $total_product_discounts += $product_discount_amount;
    
                    // Total discounts
                    $total_product_discount_amount = $product_discount_amount + $product_coupon_discount_amount;
                    $total_product_discount_percentage = wpdai_calculate_percentage( $total_product_discount_amount, $product_revenue_at_rrp );

                    // If this line item has been fully refunded, 0 out some vars
                    if ( $qty_refunded == $item->get_quantity() ) {
    
                        $product_revenue_at_rrp = 0;
                        $line_item_total_after_discounts_inc_tax = 0;
                        $total_line_item_cost_price = 0;
                        $line_item_profit = 0;
                        $profit_per_product = 0;
                        $total_line_item_cost_price = 0;
                        $product_discount_amount = 0;
                        $product_discount_percentage = 0;
                        $product_coupon_discount_amount = 0;
                        $product_coupon_discount_percentage = 0;
                        $total_product_discount_amount = 0;
                        $total_product_discount_percentage = 0;
                        $line_item_total_after_discounts_ex_tax = 0;
                        $line_item_tax_after_discounts = 0;
                        $cost_price_per_unit = 0;

                    }
    
                    // Store product data, one entry per line item: a product can appear on more than one line
                    // (sold alone and inside a bundle), so keying by product ID would overwrite a line.
                    // Readers take the product from 'product_id', see wpdai_get_line_item_product_id()
                    $product_data[$item_id] = array(
    
                        'product_name' 								=> $product_object->get_title(),
                        'sku' 										=> $product_object->get_sku(),
                        'product_type' 								=> $product_object->get_type(),
                        'item_id' 									=> $item_id,
                        'product_id' 								=> $active_product_id,
                        'variation_id' 								=> $variation_id,
                        'parent_product_id' 						=> $product_id,
                        'qty_sold' 									=> $quantity,
    
                        'product_revenue_at_rrp' 					=> $product_revenue_at_rrp,
                        'rrp_per_unit' 								=> $rrp_price,
    
                        'product_revenue' 							=> $line_item_total_after_discounts_inc_tax,
                        'product_revenue_per_unit' 					=> $sell_price_per_unit_including_tax,

                        'product_revenue_excluding_tax' 			=> $line_item_total_after_discounts_ex_tax,
                        'product_revenue_per_unit_excluding_tax' 	=> $sell_price_per_unit_excluding_tax,
                        'product_tax' 								=> $line_item_tax, // $line_item_tax_after_discounts,
    
                        'total_cost_of_goods' 						=> $total_line_item_cost_price,
                        'total_product_cogs'                        => $total_line_item_product_cogs,
                        'total_custom_product_cost' 				=> $total_line_item_custom_product_cost,
                        'total_cost_per_unit'                       => $total_cost_per_unit,
                        'cost_of_goods_per_unit' 					=> $cost_price_per_unit,
    
                        'total_profit' 								=> $line_item_profit,
                        'profit_per_unit' 							=> $profit_per_product,
                        'product_margin'							=> wpdai_calculate_margin( $line_item_profit, $line_item_total_after_discounts_ex_tax ),
    
                        'product_discount_amount' 					=> $product_discount_amount, // Only Considers Sale Price
                        'product_discount_percentage' 				=> $product_discount_percentage, // Only Considers Sale Price
    
                        'coupon_discount_amount' 					=> $product_coupon_discount_amount, // Only Considers Coupon Discounts
                        'coupon_discount_percentage' 				=> $product_coupon_discount_percentage, // Only Considers Coupon Discounts
    
                        'total_discount_amount' 					=> $total_product_discount_amount, // Combines Coupons & Sale Price
                        'total_discount_percentage' 				=> $total_product_discount_percentage, // Combines Coupons & Sale Price
    
                        'qty_refunded' 								=> $qty_refunded,
                        'amount_refunded' 							=> $sell_price_per_unit_including_tax * $qty_refunded,

                        'custom_product_cost_data' 					=> $line_item_custom_product_cost_data
    
                    );
    
                }
    
            }
    
        }

        // Override by meta
        $meta_total_product_cost = $this->order->get_meta( '_wpd_ai_total_product_cost' );
        if ( is_numeric($meta_total_product_cost) ) {

            $total_product_cogs = (float) $meta_total_product_cost;
            $total_product_cost = $total_product_cogs + $total_product_custom_costs;
            
        }

        /**
         *
         *  Overrides the total product COGS for the order after line items are summed.
         *
         *  Runs after order meta _wpd_ai_total_product_cost. Custom product costs are added separately.
         *
         *  @param float $total_product_cogs Current total product COGS for the order.
         *  @param WC_Order $order The order being calculated.
         *
         *  @return float Total product COGS to use. Must be numeric to take effect.
         *
         **/
        $total_product_cogs = apply_filters( '_wpd_ai_override_total_product_cost', $total_product_cogs, $this->order );
        if ( is_numeric($total_product_cogs) ) {
            $total_product_cost = $total_product_cogs + $total_product_custom_costs;
        }

        // If we've overriden at the order level
        $meta_total_order_product_custom_cost = $this->order->get_meta( '_wpd_ai_total_order_product_custom_cost' );
        if ( is_numeric($meta_total_order_product_custom_cost) ) {

            $total_product_custom_costs = (float) $meta_total_order_product_custom_cost;
            $total_product_cost = $total_product_cogs + $total_product_custom_costs;

        } 

        // Few calculation variables
        $total_product_profit 		                                    = $total_product_revenue_ex_tax - $total_product_cost;
        $refunded_sku_count 		                                    = ( is_array($refunded_skus) ) ? count($refunded_skus) : 0;
        $total_product_discount_percent                                 = wpdai_calculate_percentage( $total_product_discounts, $total_product_revenue_at_rrp );
        $order_revenue_before_product_discounts                         = $total_product_discounts + $this->results['total_order_revenue'];

        // Update Results
        $this->results['total_product_revenue']                         = $total_product_revenue;
        $this->results['total_order_revenue_before_product_discounts']  = $order_revenue_before_product_discounts;
        $this->results['total_product_revenue_at_rrp']                  = $total_product_revenue_at_rrp;
        $this->results['total_product_revenue_ex_tax']                  = $total_product_revenue_ex_tax;
        $this->results['total_qty_sold']                                = $total_qty_sold;
        $this->results['total_skus_sold']                               = $total_skus_sold;
        $this->results['total_refund_quantity']                         = $total_quantity_refunded;
        $this->results['total_refund_sku_count']                        = $refunded_sku_count;
        $this->results['total_product_cost']                            = $total_product_cost; // COGS and product custom costs
        $this->results['total_product_cost_of_goods']                   = $total_product_cogs;
        $this->results['total_product_custom_costs']                    = $total_product_custom_costs;
        $this->results['custom_product_cost_data']                      = $custom_product_cost_data;
        $this->results['total_product_discounts']                       = $total_product_discounts;
        $this->results['total_product_discount_percent']                = $total_product_discount_percent;
        $this->results['total_product_profit']                          = $total_product_profit;
        $this->results['product_data']                                  = $product_data;
        $this->results['refund_data']                                   = $refund_data;

    }

    /**
     *
     *  Whether a line item is a bundle child that was sold at $0 because its bundle line carries the price
     *
     *  Children of WPC Product Bundles (_woosb_parent_id) and WooCommerce Product Bundles (_bundled_by)
     *  are detected. A child with a price of its own (a bundle priced per item) is not unpriced.
     *
     *  @param WC_Order_Item_Product $item The line item.
     *  @param float $line_item_total_before_discounts_inc_tax Line total before coupons, including tax.
     *
     *  @return bool
     *
     **/
    private function is_unpriced_bundle_child( $item, $line_item_total_before_discounts_inc_tax ) {

        if ( $line_item_total_before_discounts_inc_tax >= 0.01 ) return false;

        return wpdai_is_bundle_child_order_item( $item, $this->order );

    }

    /**
     *
     *  Quantity refunded on a line item, counting a refund of its bundle
     *
     *  A bundle child priced at $0 is usually not refunded itself: the refund goes on the bundle line. When the
     *  bundle line is refunded, the same share of each child counts as refunded, so the children's costs come
     *  off the order with it. A child refunded directly keeps its own quantity, whichever is larger.
     *
     *  @param WC_Order_Item_Product $item The line item.
     *  @param float $quantity Line quantity, before refunds.
     *
     *  @return float Quantity refunded.
     *
     **/
    private function get_qty_refunded_for_line_item( $item, $quantity ) {

        if ( $this->results['full_refund'] ) return $quantity;

        $qty_refunded = abs( (float) $this->order->get_qty_refunded_for_item( $item->get_id() ) );

        $parent_item_id = $this->get_bundle_parent_item_id( $item );
        if ( $parent_item_id ) {

            $parent_item     = $this->order->get_item( $parent_item_id );
            $parent_quantity = ( $parent_item ) ? (float) $parent_item->get_quantity() : 0;

            if ( $parent_quantity > 0 ) {
                $parent_qty_refunded  = abs( (float) $this->order->get_qty_refunded_for_item( $parent_item_id ) );
                $parent_refund_share  = min( 1, $parent_qty_refunded / $parent_quantity );
                $qty_refunded         = max( $qty_refunded, round( $quantity * $parent_refund_share, 4 ) );
            }

        }

        return min( $quantity, $qty_refunded );

    }

    /**
     *
     *  Cost of goods per unit for a line item
     *
     *  1. The cost saved on the line item when the order was placed (_wpd_ai_product_cogs)
     *  2. Line item meta keys added by the _wpd_ai_line_item_cost_per_unit_meta_keys filter
     *  3. The product's current cost price
     *
     *  @param WC_Order_Item_Product $item The line item.
     *
     *  @return float
     *
     **/
    private function get_line_item_cost_per_unit( $item ) {

        $order_item_cogs = $item->get_meta( '_wpd_ai_product_cogs' ); // Dont type case so we can check for empty

        // Optionally grab COGS from COGS from other line item meta if available
        if ( ! is_numeric($order_item_cogs) ) {

            /**
             *
             *  Filters the line item meta keys checked for per-unit COGS when _wpd_ai_product_cogs is not set.
             *
             *  @param array $meta_keys Line item meta keys to check (default: empty array). Last numeric value wins.
             *  @param WC_Order $order The order being calculated.
             *  @param WC_Order_Item_Product $item The current line item.
             *
             *  @return array Meta key strings to check on the line item.
             *
             **/
            $meta_keys_to_check = apply_filters( '_wpd_ai_line_item_cost_per_unit_meta_keys', array(), $this->order, $item );
            if ( is_array($meta_keys_to_check) && ! empty($meta_keys_to_check) ) {
                foreach( $meta_keys_to_check as $meta_key ) {
                    $wc_line_item_cogs = $item->get_meta( $meta_key );
                    if ( is_numeric($wc_line_item_cogs) ) {
                        $order_item_cogs = $wc_line_item_cogs;
                    }
                }
            }
        }

        if ( is_numeric( $order_item_cogs ) ) return (float) $order_item_cogs;

        $variation_id      = (int) $item->get_variation_id();
        $active_product_id = ( $variation_id > 0 ) ? $variation_id : (int) $item->get_product_id();

        return (float) wpdai_get_cost_price_by_product_id( $active_product_id );

    }

    /**
     *
     *  Order item ID of the bundle line that contains this line item, 0 if it is not a bundle child
     *
     *  @param WC_Order_Item_Product $item The line item.
     *
     *  @return int
     *
     **/
    private function get_bundle_parent_item_id( $item ) {

        if ( null === $this->bundle_parent_item_ids ) {
            $this->bundle_parent_item_ids = $this->map_bundle_children_to_parents();
        }

        return isset( $this->bundle_parent_item_ids[ $item->get_id() ] ) ? (int) $this->bundle_parent_item_ids[ $item->get_id() ] : 0;

    }

    /**
     *
     *  Maps each bundle child line to the bundle line that contains it
     *
     *  WooCommerce Product Bundles links them by cart key (_bundled_by on the child, _bundle_cart_key on the bundle).
     *  WPC Product Bundles stores only the bundle's product ID on the child (_woosb_parent_id), and adds the children
     *  straight after their bundle, so a child belongs to the last bundle line before it with that product.
     *
     *  @return array Child order item ID => bundle order item ID
     *
     **/
    private function map_bundle_children_to_parents() {

        $map                      = array();
        $wpc_last_bundle_line     = array();
        $wc_bundle_line_by_key    = array();
        $items                    = $this->order->get_items( 'line_item' );

        foreach ( $items as $item_id => $item ) {
            $bundle_cart_key = $item->get_meta( '_bundle_cart_key' );
            if ( $bundle_cart_key && $item->get_meta( '_bundled_items' ) ) $wc_bundle_line_by_key[ $bundle_cart_key ] = (int) $item_id;
        }

        foreach ( $items as $item_id => $item ) {

            // WPC Product Bundles
            if ( $item->get_meta( '_woosb_ids' ) ) {
                $wpc_last_bundle_line[ (int) $item->get_product_id() ] = (int) $item_id;
            }

            $wpc_parent_product_id = (int) $item->get_meta( '_woosb_parent_id' );
            if ( $wpc_parent_product_id && isset( $wpc_last_bundle_line[ $wpc_parent_product_id ] ) ) {
                $map[ (int) $item_id ] = $wpc_last_bundle_line[ $wpc_parent_product_id ];
                continue;
            }

            // WooCommerce Product Bundles
            $bundled_by = $item->get_meta( '_bundled_by' );
            if ( $bundled_by && isset( $wc_bundle_line_by_key[ $bundled_by ] ) ) {
                $map[ (int) $item_id ] = $wc_bundle_line_by_key[ $bundled_by ];
            }

        }

        /**
         *
         *  Filters the map of bundle child lines to the bundle line that contains them, for bundle plugins Alpha Insights does not detect.
         *
         *  When a bundle line is refunded, the same share of each of its children counts as refunded, so their costs come off the order.
         *
         *  @param array $map Child order item ID => bundle order item ID.
         *  @param WC_Order $order The order being calculated.
         *
         *  @return array Child order item ID => bundle order item ID.
         *
         **/
        $map = apply_filters( 'wpd_ai_bundle_child_parent_item_ids', $map, $this->order );

        return is_array( $map ) ? $map : array();

    }

    /**
     *
     *  Does calculations for custom product costs & updates the variables passed in
     * 
     **/
    private function calculate_custom_product_costs( $active_product_id, $item, $quantity, &$line_item_custom_product_cost_data, &$total_line_item_custom_product_cost, &$total_product_custom_costs, &$custom_product_cost_data) {

        // Custom Line Item Product Costs
        $custom_product_cost_defaults = wpdai_get_custom_product_cost_options( $active_product_id );

        if ( is_array($custom_product_cost_defaults) && ! empty($custom_product_cost_defaults) ) {

            // Collect Vars. Same guard as product costs: when refunds are ignored, total_refund_amount is 0 and nothing is deducted.
            $qty_refunded = 0;
            if ( $this->results['total_refund_amount'] > 0 || $this->results['full_refund'] ) {
                $qty_refunded = $this->get_qty_refunded_for_line_item( $item, $quantity );
            }
            $quantity = $quantity - $qty_refunded;
            
            // Check meta storage
            $line_item_custom_product_cost_meta = $item->get_meta( '_wpd_ai_custom_product_costs' );

            // Defined by filter
            foreach( $custom_product_cost_defaults as $custom_cost_slug => $custom_cost_data ) {
                
                // Default custom product cost value for filtering
				$default_custom_product_cost_value = (float) wpdai_calculate_custom_product_cost_by_line_item( $item, $custom_cost_data );

                /**
                 * 
                 * 	Sets the default custom cost value for a custom product cost for a line item. This value is the per unit cost.
                 * 	This will be overriden by the meta field input
                 * 
                 * 	@param float $default_custom_product_cost_value The default custom product cost if set by your product configuration
                 *  @param string $custom_cost_slug The custom product cost slug that we are currently looking at
                 * 	@param WC_Order $order The WC Order for this line item
                 * 	@param WC_Order_Item_Product $item The line item for this product
                 * 
                 * 	@return float $default_custom_product_cost_value The filtered custom product cost value (must return a floating integer)
                 * 
                 **/
                $default_custom_product_cost_value = (float) apply_filters( 'wpd_ai_custom_product_cost_default_value', $default_custom_product_cost_value, $custom_cost_slug, $this->order, $item );
                
                // Either use default or 
                $line_item_custom_product_cost_per_unit = ( isset($line_item_custom_product_cost_meta[$custom_cost_slug]) && is_numeric($line_item_custom_product_cost_meta[$custom_cost_slug]) ) ? (float) $line_item_custom_product_cost_meta[$custom_cost_slug] : $default_custom_product_cost_value;
                $line_item_custom_product_cost_total = $line_item_custom_product_cost_per_unit * $quantity;

                // Setup default
                $line_item_custom_product_cost_data[$custom_cost_slug] = array(

                    'unit_cost' => $line_item_custom_product_cost_per_unit,
                    'total' 	=> $line_item_custom_product_cost_total

                );

                // Add to total for line item
                $total_line_item_custom_product_cost += $line_item_custom_product_cost_total;

                // Add to total for order
                $total_product_custom_costs += $line_item_custom_product_cost_total;

                // Add to total data payload
                if ( ! isset($custom_product_cost_data[$custom_cost_slug]) ) {

                    $custom_product_cost_data[$custom_cost_slug] = array(
                        'label' => $custom_cost_data['label'],
                        'unit_cost' => $line_item_custom_product_cost_per_unit,
                        'total_value' => 0,
                        'total_quantity' => 0
                    );

                }

                // Iterate Totals
                $custom_product_cost_data[$custom_cost_slug]['total_value'] += $line_item_custom_product_cost_total;
                $custom_product_cost_data[$custom_cost_slug]['total_quantity'] += $quantity;

            }

        }

    }

    /**
     * 
     *  Final Calculations
     * 
     **/
    private function calculate_profit() {

        // Adjust for fully refunded orders
        if ( $this->results['full_refund'] == 1 ) $this->adjust_costs_for_fully_refunded_order();

        // Calculate Total Costs // total_product_cost includes custom product costs 
        $cost_elements = array( 'total_product_cost_of_goods', 'total_product_custom_costs', 'total_shipping_cost', 'payment_gateway_cost', 'total_custom_order_costs' );
        foreach( $cost_elements as $cost_key ) {
            $this->results['total_order_cost'] += $this->results[$cost_key];
        }

        // Profit Calculations
        $this->results['total_order_profit'] = $this->results['total_order_revenue'] - $this->results['total_order_cost'] - $this->results['total_order_tax'];
                
        // Order Discounts
        $this->results['total_order_discounts'] = $this->results['total_product_discounts'] + $this->results['total_coupon_discounts'];
        $this->results['total_order_revenue_before_discounts'] = $this->results['total_order_revenue'] + $this->results['total_order_discounts'];
        $this->results['total_order_discount_percent'] = wpdai_calculate_percentage( $this->results['total_order_discounts'], $this->results['total_order_revenue_before_discounts'] );

        // Calculate the margin on the tax-exclusive revenue
        $this->results['total_order_margin'] = wpdai_calculate_margin( $this->results['total_order_profit'], $this->results['total_order_revenue_excluding_tax'], true );

    }

    /**
     * 
     *  Adjusts the costs for a fully refunded order based on user settings
     * 
     *  This method handles the conditional zeroing of cost elements when an order
     *  is fully refunded. Revenue and tax-related fields are always zeroed,
     *  while other cost fields (product COGS, custom product costs, shipping,
     *  payment gateway, custom order costs) are conditionally zeroed based on
     *  the user's 'wpd_ai_refunded_order_costs' settings.
     * 
     *  @since 4.7.0
     *  @return void
     * 
     **/
    private function adjust_costs_for_fully_refunded_order() {
        
        // Get refunded order costs settings
        $refunded_order_costs = wpdai_get_refunded_order_costs_settings();

        // Target keys to null if fully refunded
        $array_keys_to_adjust_to_zero = array(

            // 'total_order_revenue_inc_tax_and_refunds', // Keep this to view original amount
            'total_order_revenue',
            'total_order_revenue_excluding_tax',
            'total_order_tax',

            // 'total_order_cost', // This will be calculated with our adjustment
            // 'total_order_profit', // This will be calculated with our adjustment
            // 'total_order_margin', // This will be calculated with our adjustment

            'total_product_cost', // The user settings will determine if this is included (COGS and product custom costs)
            'total_product_cost_of_goods', // The user settings will determine if this is included (COGS)
            'total_product_custom_costs', // The user settings will determine if this is included
            'total_shipping_cost', // The user settings will determine if this is included
            'payment_gateway_cost', // The user settings will determine if this is included
            'total_custom_order_costs', // The user settings will determine if this is included

            'total_shipping_charged',
            'total_product_revenue_at_rrp',
            'total_product_revenue',
            'total_product_profit',
            'total_product_revenue_ex_tax',
            // 'total_qty_sold',
            'total_order_revenue_before_coupons',
            'total_coupon_discounts',
            'total_coupon_discount_percent',
            'total_order_revenue_before_product_discounts',
            'total_product_discounts',
            'total_product_discount_percent',
            'total_order_revenue_before_discounts',
            'total_order_discounts',
            'total_order_discount_percent'
            
        );

        // Track which costs should be zeroed based on user settings
        $costs_to_zero = array();
        foreach( $array_keys_to_adjust_to_zero as $key ) {
            $costs_to_zero[$key] = true;
        }

        // Check user settings - if set to 1, they want to include the cost (don't zero it)
        if ( isset($refunded_order_costs['total_product_cost_of_goods']) && $refunded_order_costs['total_product_cost_of_goods'] == 1 ) {
            unset($costs_to_zero['total_product_cost_of_goods']);

            // Need to recalculate the product cost, because it's otherwise removed due to qty 0
            $refund_data = $this->results['refund_data'];
            if ( is_array($refund_data) && ! empty($refund_data) ) {
                foreach( $refund_data as $refund_item ) {
                    $this->results['total_product_cost_of_goods'] += $refund_item['cost_price_refund_exemption'];
                }
            }
        }
        if ( isset($refunded_order_costs['total_product_custom_costs']) && $refunded_order_costs['total_product_custom_costs'] == 1 ) {
            unset($costs_to_zero['total_product_custom_costs']);

            // Need to recalculate the product cost, because it's otherwise removed due to qty 0
            $product_data = $this->results['product_data'];
            foreach( $product_data as $product_data_item_id => $product_data_item_data ) {
                if ( isset($product_data_item_data['custom_product_cost_data']) && is_array($product_data_item_data['custom_product_cost_data']) && ! empty($product_data_item_data['custom_product_cost_data']) ) {
                    foreach( $product_data_item_data['custom_product_cost_data'] as $custom_product_cost_item_slug => $custom_product_cost_item_data ) {
                        $kept_custom_product_cost = $custom_product_cost_item_data['unit_cost'] * $product_data_item_data['qty_refunded'];
                        $this->results['total_product_custom_costs'] += $kept_custom_product_cost;

                        // Keep the per-cost breakdown in step with the total, so report lines add up
                        if ( isset( $this->results['custom_product_cost_data'][ $custom_product_cost_item_slug ] ) && is_array( $this->results['custom_product_cost_data'][ $custom_product_cost_item_slug ] ) ) {
                            $this->results['custom_product_cost_data'][ $custom_product_cost_item_slug ]['total_value']    += $kept_custom_product_cost;
                            $this->results['custom_product_cost_data'][ $custom_product_cost_item_slug ]['total_quantity'] += $product_data_item_data['qty_refunded'];
                        }
                    }
                }
            }
        }
        if ( isset($refunded_order_costs['total_shipping_cost']) && $refunded_order_costs['total_shipping_cost'] == 1 ) {
            unset($costs_to_zero['total_shipping_cost']);
        }
        if ( isset($refunded_order_costs['payment_gateway_cost']) && $refunded_order_costs['payment_gateway_cost'] == 1 ) {
            unset($costs_to_zero['payment_gateway_cost']);
        }
        if ( isset($refunded_order_costs['total_custom_order_costs']) && $refunded_order_costs['total_custom_order_costs'] == 1 ) {
            unset($costs_to_zero['total_custom_order_costs']);
        }

        // Set all tracked costs to 0
        foreach( $costs_to_zero as $array_key => $should_zero ) {
            if ( $should_zero ) $this->results[$array_key] = 0;
        }

        // Clean up total product cost
        $this->results['total_product_cost'] = $this->results['total_product_cost_of_goods'] + $this->results['total_product_custom_costs'];

        // Adjust custom order costs to zero if the main cost type is being zeroed
        if ( is_array($this->results['custom_order_cost_data']) && ! empty($this->results['custom_order_cost_data']) && isset($costs_to_zero['total_custom_order_costs']) ) {
            foreach( $this->results['custom_order_cost_data'] as $slug => $value ) {
                $this->results['custom_order_cost_data'][$slug] = 0;
            }
        }

        // Adjust custom product costs to zero if the main cost type is being zeroed
        if ( is_array($this->results['custom_product_cost_data']) && ! empty($this->results['custom_product_cost_data']) && isset($costs_to_zero['total_product_custom_costs']) ) {
            foreach( $this->results['custom_product_cost_data'] as $slug => $value ) {
                $this->results['custom_product_cost_data'][$slug]['total_quantity'] = 0;
                $this->results['custom_product_cost_data'][$slug]['total_value'] = 0;
            }
        }

        // Update a few values
        $this->results['full_refund'] = 1;
        $this->results['partial_refund'] = 0;

    }

    /**
     * 
     *  Stores the impact of this order's refunds in $this->results['refund_adjustments']
     * 
     *  Reports count an order at its pre-refund values on the order date, then apply each
     *  refund's change on the refund date. Each refund's change is fixed when the refund is first
     *  seen and kept in order meta, so a later refund (for example one that makes the order fully
     *  refunded and triggers the refunded order cost settings) does not rewrite earlier periods.
     * 
     *  @since 5.17.0
     *  @return void
     * 
     **/
    private function calculate_refund_adjustments() {

        unset( $this->results['refund_adjustments'] );

        // The no-refund calculation itself never carries adjustments
        if ( $this->ignore_refunds ) return;

        $refund_amounts = array();
        foreach ( $this->order->get_refunds() as $refund ) {
            if ( ! is_a( $refund, 'WC_Order_Refund' ) ) continue;
            $refund_amounts[ (int) $refund->get_id() ] = abs( (float) $refund->get_amount() );
        }

        $meta_changes   = $this->order->get_meta( self::REFUND_CHANGES_META_KEY );
        $meta_changes   = is_array( $meta_changes ) ? $meta_changes : array();
        $stored_changes = ! empty( $meta_changes ) ? $meta_changes : $this->get_cached_refund_changes();

        if ( empty( $refund_amounts ) ) {
            if ( ! empty( $meta_changes ) ) $this->save_refund_changes_meta( null );
            return;
        }

        // Same order, calculated as if no refund had been made (never saved)
        $calculator_without_refunds = new WPDAI_Order_Calculator( $this->order, true, true );
        $results_without_refunds    = $calculator_without_refunds->get_results();

        if ( ! is_array( $results_without_refunds ) ) return;

        $total_change   = self::build_refund_change( $this->results, $results_without_refunds );
        $stored_changes = self::remove_deleted_custom_costs( $stored_changes, $results_without_refunds );
        $refund_changes = self::allocate_refund_changes( $total_change, $refund_amounts, $stored_changes );

        if ( $refund_changes != $meta_changes ) $this->save_refund_changes_meta( $refund_changes );

        $this->results['refund_adjustments'] = array(
            'version'                    => self::REFUND_ADJUSTMENTS_VERSION,
            'refund_changes'             => $refund_changes,
            'custom_product_cost_labels' => self::get_custom_product_cost_labels( $this->results, $results_without_refunds ),
        );

    }

    /**
     * 
     *  Refund changes recorded in this order's previous calculation cache, if any
     * 
     *  @since 5.17.0
     *  @return array Refund ID => change
     * 
     **/
    private function get_cached_refund_changes() {

        $previous = wpdai_get_order_calculation_cache( $this->order_id );

        if ( is_array( $previous ) && isset( $previous['refund_adjustments']['refund_changes'] ) && is_array( $previous['refund_adjustments']['refund_changes'] ) ) {
            return $previous['refund_adjustments']['refund_changes'];
        }

        return array();

    }

    /**
     * 
     *  Keeps recorded refund changes in order meta, so they survive a calculation cache rebuild
     * 
     *  Only written while the order is being saved (which is when a new refund is first seen).
     *  Saving order meta at other times makes WooCommerce re-save the order and bump its modified
     *  date, which a report request must not do. Until then the calculation cache holds the record.
     * 
     *  @since 5.17.0
     *  @param array|null $refund_changes Refund ID => change, or null to remove
     *  @return void
     * 
     **/
    private function save_refund_changes_meta( $refund_changes ) {

        if ( ! doing_action( 'woocommerce_update_order' ) && ! doing_action( 'woocommerce_new_order' ) ) return;

        if ( null === $refund_changes ) {
            $this->order->delete_meta_data( self::REFUND_CHANGES_META_KEY );
        } else {
            $this->order->update_meta_data( self::REFUND_CHANGES_META_KEY, $refund_changes );
        }

        $this->order->save_meta_data();

    }

    /**
     * 
     *  The change refunds make to an order: result with refunds minus result without.
     * 
     *  @since 5.17.0
     *  @param array $results_with_refunds    Order calculation with refunds applied
     *  @param array $results_without_refunds Order calculation ignoring refunds
     *  @return array {
     *      @type array $totals               Result key (REFUND_ADJUSTMENT_KEYS) => change.
     *      @type array $custom_order_costs   Custom order cost slug => change.
     *      @type array $custom_product_costs Custom product cost slug => change.
     *  }
     * 
     **/
    public static function build_refund_change( array $results_with_refunds, array $results_without_refunds ) {

        $change = self::empty_refund_change();

        foreach ( self::REFUND_ADJUSTMENT_KEYS as $key ) {
            $with    = isset( $results_with_refunds[ $key ] ) ? (float) $results_with_refunds[ $key ] : 0.0;
            $without = isset( $results_without_refunds[ $key ] ) ? (float) $results_without_refunds[ $key ] : 0.0;
            $change['totals'][ $key ] = $with - $without;
        }

        $with_order_costs    = ( isset( $results_with_refunds['custom_order_cost_data'] ) && is_array( $results_with_refunds['custom_order_cost_data'] ) ) ? $results_with_refunds['custom_order_cost_data'] : array();
        $without_order_costs = ( isset( $results_without_refunds['custom_order_cost_data'] ) && is_array( $results_without_refunds['custom_order_cost_data'] ) ) ? $results_without_refunds['custom_order_cost_data'] : array();
        foreach ( array_unique( array_merge( array_keys( $with_order_costs ), array_keys( $without_order_costs ) ) ) as $slug ) {
            $with    = isset( $with_order_costs[ $slug ] ) && is_numeric( $with_order_costs[ $slug ] ) ? (float) $with_order_costs[ $slug ] : 0.0;
            $without = isset( $without_order_costs[ $slug ] ) && is_numeric( $without_order_costs[ $slug ] ) ? (float) $without_order_costs[ $slug ] : 0.0;
            $change['custom_order_costs'][ $slug ] = $with - $without;
        }

        $with_product_costs    = ( isset( $results_with_refunds['custom_product_cost_data'] ) && is_array( $results_with_refunds['custom_product_cost_data'] ) ) ? $results_with_refunds['custom_product_cost_data'] : array();
        $without_product_costs = ( isset( $results_without_refunds['custom_product_cost_data'] ) && is_array( $results_without_refunds['custom_product_cost_data'] ) ) ? $results_without_refunds['custom_product_cost_data'] : array();
        foreach ( array_unique( array_merge( array_keys( $with_product_costs ), array_keys( $without_product_costs ) ) ) as $slug ) {
            $with    = isset( $with_product_costs[ $slug ]['total_value'] ) ? (float) $with_product_costs[ $slug ]['total_value'] : 0.0;
            $without = isset( $without_product_costs[ $slug ]['total_value'] ) ? (float) $without_product_costs[ $slug ]['total_value'] : 0.0;
            $change['custom_product_costs'][ $slug ] = $with - $without;
        }

        return self::round_refund_change( $change );

    }

    /**
     * 
     *  Splits an order's total refund change across its refunds.
     * 
     *  Refunds already recorded keep their change. Refunds not yet recorded share what is left
     *  (total change minus the recorded changes), by refund amount. When every refund is already
     *  recorded but the total moved (cost settings or prices edited, a refund deleted), the
     *  difference is shared across all refunds by amount, so the changes always sum to the total.
     * 
     *  @since 5.17.0
     *  @param array $total_change   Change from build_refund_change()
     *  @param array $refund_amounts Refund ID => refund amount, for the order's current refunds
     *  @param array $stored_changes Refund ID => change, as previously recorded
     *  @return array Refund ID => change
     * 
     **/
    public static function allocate_refund_changes( array $total_change, array $refund_amounts, array $stored_changes ) {

        $changes = array();
        foreach ( $refund_amounts as $refund_id => $amount ) {
            if ( isset( $stored_changes[ $refund_id ] ) && is_array( $stored_changes[ $refund_id ] ) ) {
                $changes[ $refund_id ] = self::round_refund_change( wp_parse_args( $stored_changes[ $refund_id ], self::empty_refund_change() ) );
            }
        }

        $remaining = $total_change;
        foreach ( $changes as $recorded_change ) {
            $remaining = self::combine_refund_changes( $remaining, $recorded_change, -1 );
        }

        $new_refund_amounts = array_diff_key( $refund_amounts, $changes );
        $share_between      = empty( $new_refund_amounts ) ? $refund_amounts : $new_refund_amounts;

        // Nothing new and nothing left over: keep the record as it is
        if ( empty( $new_refund_amounts ) && self::is_zero_refund_change( $remaining ) ) {
            return $changes;
        }

        $amount_total = array_sum( $share_between );
        foreach ( $share_between as $refund_id => $amount ) {
            $share = ( $amount_total > 0 ) ? $amount / $amount_total : 1 / count( $share_between );
            $base  = isset( $changes[ $refund_id ] ) ? $changes[ $refund_id ] : self::empty_refund_change();
            $changes[ $refund_id ] = self::round_refund_change( self::combine_refund_changes( $base, $remaining, $share ) );
        }

        ksort( $changes );

        return $changes;

    }

    /**
     *
     *  Takes custom costs that no longer exist out of recorded refund changes.
     *
     *  Recorded changes are kept so a refund's effect on a closed period does not move. A custom cost
     *  deleted from settings should no longer count anywhere, so its share is removed from each
     *  recorded change, along with the totals it was part of. Each refund then matches the order as
     *  it is now calculated, instead of the difference being spread across the order's refunds.
     *
     *  A cost counts as current when the order's calculation (ignoring refunds) still includes it.
     *
     *  @since 5.17.1
     *  @param array $stored_changes  Refund ID => change, as previously recorded
     *  @param array $current_results Order calculation ignoring refunds, with current cost settings
     *  @return array Refund ID => change
     *
     **/
    public static function remove_deleted_custom_costs( array $stored_changes, array $current_results ) {

        $groups = array(
            'custom_order_costs'   => array(
                'current'    => ( isset( $current_results['custom_order_cost_data'] ) && is_array( $current_results['custom_order_cost_data'] ) ) ? $current_results['custom_order_cost_data'] : array(),
                'total_keys' => array( 'total_custom_order_costs' ),
            ),
            'custom_product_costs' => array(
                'current'    => ( isset( $current_results['custom_product_cost_data'] ) && is_array( $current_results['custom_product_cost_data'] ) ) ? $current_results['custom_product_cost_data'] : array(),
                'total_keys' => array( 'total_product_custom_costs', 'total_product_cost' ),
            ),
        );

        foreach ( $stored_changes as $refund_id => $change ) {

            if ( ! is_array( $change ) ) continue;

            foreach ( $groups as $group => $group_data ) {

                if ( empty( $change[ $group ] ) || ! is_array( $change[ $group ] ) ) continue;

                foreach ( $change[ $group ] as $slug => $value ) {

                    if ( array_key_exists( $slug, $group_data['current'] ) ) continue;

                    $value = (float) $value;
                    unset( $change[ $group ][ $slug ] );

                    foreach ( array_merge( $group_data['total_keys'], array( 'total_order_cost' ) ) as $total_key ) {
                        $change['totals'][ $total_key ] = ( isset( $change['totals'][ $total_key ] ) ? (float) $change['totals'][ $total_key ] : 0.0 ) - $value;
                    }
                    $change['totals']['total_order_profit'] = ( isset( $change['totals']['total_order_profit'] ) ? (float) $change['totals']['total_order_profit'] : 0.0 ) + $value;

                }

            }

            $stored_changes[ $refund_id ] = $change;

        }

        return $stored_changes;

    }

    /**
     *
     *  Labels for custom product cost slugs, as reports group them by label
     * 
     **/
    private static function get_custom_product_cost_labels( array $results_with_refunds, array $results_without_refunds ) {

        $labels = array();
        foreach ( array( $results_without_refunds, $results_with_refunds ) as $results ) {
            if ( empty( $results['custom_product_cost_data'] ) || ! is_array( $results['custom_product_cost_data'] ) ) continue;
            foreach ( $results['custom_product_cost_data'] as $slug => $data ) {
                if ( isset( $data['label'] ) ) $labels[ $slug ] = $data['label'];
            }
        }

        return $labels;

    }

    /**
     * 
     *  Refund change helpers
     * 
     **/
    private static function empty_refund_change() {
        return array(
            'totals'               => array_fill_keys( self::REFUND_ADJUSTMENT_KEYS, 0.0 ),
            'custom_order_costs'   => array(),
            'custom_product_costs' => array(),
        );
    }

    private static function combine_refund_changes( array $base, array $addition, $multiplier ) {
        foreach ( array( 'totals', 'custom_order_costs', 'custom_product_costs' ) as $group ) {
            $values = isset( $addition[ $group ] ) && is_array( $addition[ $group ] ) ? $addition[ $group ] : array();
            foreach ( $values as $key => $value ) {
                $current = isset( $base[ $group ][ $key ] ) ? (float) $base[ $group ][ $key ] : 0.0;
                $base[ $group ][ $key ] = $current + ( (float) $value * $multiplier );
            }
        }
        return $base;
    }

    private static function round_refund_change( array $change ) {
        foreach ( array( 'totals', 'custom_order_costs', 'custom_product_costs' ) as $group ) {
            $values = isset( $change[ $group ] ) && is_array( $change[ $group ] ) ? $change[ $group ] : array();
            foreach ( $values as $key => $value ) {
                $rounded = round( (float) $value, 6 );
                if ( 'totals' !== $group && 0.0 === $rounded ) {
                    unset( $change[ $group ][ $key ] );
                    continue;
                }
                $change[ $group ][ $key ] = ( 0.0 === $rounded ) ? 0.0 : $rounded; // avoid -0.0
            }
        }
        return $change;
    }

    private static function is_zero_refund_change( array $change ) {
        foreach ( array( 'totals', 'custom_order_costs', 'custom_product_costs' ) as $group ) {
            $values = isset( $change[ $group ] ) && is_array( $change[ $group ] ) ? $change[ $group ] : array();
            foreach ( $values as $value ) {
                if ( abs( (float) $value ) >= 0.0001 ) return false;
            }
        }
        return true;
    }

    /**
     * 
     *  Save calculations to cache
     * 
     */
    private function save_calculations() {

        // If we're ignoring refunds, we don't need to save the calculations
        if ( $this->ignore_refunds ) return;

        // Convert back to originally passed order id, if requested
        $order_id = ( $this->refund_order_id > 0 ) ? $this->refund_order_id : $this->order_id;

        // Save Value
        $update = wpdai_set_order_calculations_cache( $order_id, $this->results );

        // Log an error
        if ( $update === false ) wpdai_write_log( 'Unable to update the order cache for Order ID: #' . $order_id, 'order_update_error' );

    }

    /**
     * 
     *  Converts currency using stored order & store currency
     * 
     **/
    private function convert_currency( $amount ) {

        $converted_amount = (float) wpdai_convert_currency($this->order_currency, $this->store_currency, (float) $amount, $this->exchange_rate );

        return $converted_amount;

    }

    /**
     * 
     *  The main method for returning the results of the calculation
     * 
     *  @return bool|array Returns false on failure (if an order cant be found), otherwise returns an associative array of the results
     * 
     */
    public function get_results() {

        // Return results if set
        if ( is_array($this->results) && ! empty($this->results) ) return $this->results;

        // Otherwise we failed
        return false;

    }

}