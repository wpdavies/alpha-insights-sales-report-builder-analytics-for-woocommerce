<?php
/**
 * Analytics Data Source
 *
 * Provides analytics entity data for the Alpha Insights data warehouse.
 *
 * @package Alpha Insights
 * @since 5.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 * Analytics data source class
 *
 * @since 5.0.0
 */
class WPDAI_Analytics_Data_Source extends WPDAI_Custom_Data_Source_Base {

    /**
     * Entity names this data source provides
     *
     * @since 5.0.0
     * @var array<string>
     */
    protected $entity_names = array( 'analytics' );

    /**
     * Event types whose additional_data is read: checkout errors and form IDs are counted, and order
     * details are shown with the session's events. Other events don't fetch it.
     *
     * @var array<string>
     */
    const EVENT_TYPES_WITH_ADDITIONAL_DATA = array( 'checkout_error', 'form_submit', 'transaction', 'product_purchase' );

    /**
     * Session flags, one bit per "session did this at least once" counter.
     */
    const FLAG_CATEGORY_VIEW   = 1;
    const FLAG_PRODUCT_VIEW    = 2;
    const FLAG_ADD_TO_CART     = 4;
    const FLAG_INIT_CHECKOUT   = 8;
    const FLAG_TRANSACTION     = 16;
    const FLAG_FORM_SUBMIT     = 32;

    /**
     * Positions in a compact session record (see load_session_data()).
     */
    const S_SOURCE    = 0;
    const S_DEVICE    = 1;
    const S_LANDING   = 2;
    const S_REFERRAL  = 3;
    const S_CAMPAIGN  = 4;
    const S_USER_KEY  = 5;
    const S_DURATION  = 6;
    const S_EXCLUDED  = 7;

    /**
     * Totals the analytics_data_scope 'totals' warehouse filter computes with one SQL aggregate, without
     * reading each event. A report that asks only for these skips the event scan.
     *
     * @var array<string>
     */
    const TOTALS_SCOPE_METRICS = array(
        'sessions',
        'users',
        'transactions',
        'transaction_value',
        'sessions_with_transaction',
        'conversion_rate',
        'sessions_per_day',
        'users_per_day',
        'total_records',
    );

    /**
     * Fetch analytics data
     *
     * Get filters via $data_warehouse->get_filter(). Use get_data_by_date_range_container() for date alignment.
     *
     * Events are read newest first in keyset-paged batches. Session details are read once per session and
     * kept as a compact record; the full row is only kept while the session's first event is counted.
     *
     * @since 5.0.0
     * @param WPDAI_Data_Warehouse $data_warehouse The data warehouse instance (required).
     * @return array Single-entity structure: totals, categorized_data, data_table, data_by_date, total_db_records.
     */
    public function fetch_data( WPDAI_Data_Warehouse $data_warehouse ) {

        $data_table_limit               = $data_warehouse->get_data_table_limit('analytics');
        $traffic_type_filter            = $data_warehouse->get_data_filter('website_traffic', 'traffic_source');

        // Settings - Show product variations
        $show_product_variations        = apply_filters( 'wpd_ai_show_product_variations', true );

        // Reports that show no product rows skip the product lookups and per-product counts.
        $include_products               = ( 'skip' !== $data_warehouse->get_filter( 'analytics_products' ) );

        // Start prep
        $session_data_table = array();
        $session_summary_container = array(
            'page_views'                    => 0,
            'non_page_view_events'          => 0, // All non-page view events
            'category_page_views'           => 0,
            'product_clicks'                => 0,
            'product_page_views'            => 0,
            'account_created'               => 0,
            'add_to_carts'                  => 0,
            'add_to_cart_value'             => 0,
            'initiate_checkouts'            => 0,
            'transactions'                  => 0,
            'transaction_value'             => 0,
            'checkout_error_count'          => 0,
            'form_submits'                  => 0,
            'product_transaction_value'     => 0,
            'unique_products_purchased'     => 0, // Unique line items
            'total_products_purchased'      => 0, // Quantity of products purchased
        );
        $session_container = array_merge(
            $session_summary_container,
            array(
                'session_id' => '',
                'ip_address' => '',
                'user_id' => '',
                'session_start_in_local' => '',
                'session_end_in_local' => '',
                'session_duration' => 0,
                'engaged_session' => null,
                'landing_page' => '',
                'landing_page_path' => '',
                'landing_page_query_parameters' => array(),
                'landing_page_campaign' => '',
                'referral_url' => '',
                'referral_source' => '',
                'device_category' => '',
                'events' => array()
            )
        );
        $analytics_performance_container = array(
            'session_count'             => array(),
            'user_count'                => array(),
            'views'                     => 0,
            'page_views'                => 0,
            'form_submits'              => 0,
            'account_created'           => 0,
            'total_session_duration'    => 0,
            'average_session_duration'  => 0,
            'add_to_carts'              => 0,
            'add_to_cart_value'         => 0,
            'initiate_checkouts'        => 0,
            'transactions'              => 0,
            'revenue'                   => 0,
            'total_value'               => 0,
            'conversion_rate'           => 0.00,
            'page_views_per_session'    => 0,
            'channel_percent'           => 0,
        );
        // Session-level breakdowns (channel, device, campaign, landing page, referral URL) never change
        // within a session, so their sessions are counted once, on the session's first event.
        $session_dimension_container = $analytics_performance_container;
        $session_dimension_container['session_count'] = 0;

        $totals = array(
            'total_records'                         => 0,
            'sessions'                              => 0,
            'users'                                 => 0, // (count of unique IP's)
            'page_views'                            => 0,
            'form_submits'                          => 0,
            'sessions_with_form_submit'             => 0,
            'percent_of_sessions_with_form_submit'  => 0.00,
            'non_page_view_events'                  => 0, // All non-page view events
            'session_duration'                      => 0,
            'average_session_duration'              => 0,
            'category_page_views'                   => 0,
            'sessions_with_category_page_views'     => 0,
            'product_clicks'                        => 0,
            'product_page_views'                    => 0,
            'sessions_with_product_page_views'      => 0,
            'add_to_carts'                          => 0,
            'add_to_cart_value'                     => 0,
            'sessions_with_add_to_cart'             => 0,
            'account_created'                       => 0,
            'initiate_checkouts'                    => 0,
            'sessions_with_initiate_checkout'       => 0,
            'transactions'                          => 0,
            'checkout_error_count'                  => 0,
            'sessions_with_transaction'             => 0,
            'transaction_value'                     => 0,
            'product_transaction_value'             => 0,
            'unique_products_purchased'             => 0, // Unique line items
            'total_products_purchased'              => 0, // Quantity of products purchased
            'sessions_per_day'                          => 0,
            'users_per_day'                             => 0,
            'page_views_per_session'                    => 0,
            'events_per_session'                        => 0,
            'percent_sessions_with_category_view'       => 0.00,
            'percent_sessions_with_product_page_view'   => 0.00,
            'percent_sessions_with_add_to_cart'         => 0.00,
            'percent_sessions_with_initiate_checkout'   => 0.00,
            'percent_sessions_checkout_complete'        => 0.00,
            'conversion_rate'                           => 0.00
        );

        $categorized_data = array(
            'event_summary'                         => array(),
            'campaign_summary'                      => array(),
            'acquisition_summary'                   => array(),
            'product_summary'                       => array(),
            'page_view_summary'                     => array(),
            'landing_page_summary'                  => array(),
            'referral_url_summary'                  => array(),
            'checkout_errors_summary'               => array(),
            'form_submits_by_id_summary'            => array(),
            'device_category_summary'               => array(),
            'conversion_funnel_summary'             => array(
                'sessions' => array(
                    'count' => 0,
                    'percent' => 0.00
                ),
                'category_page_view' => array(
                    'count' => 0,
                    'percent' => 0.00
                ),
                'product_page_views' => array(
                    'count' => 0,
                    'percent' => 0.00
                ),
                'add_to_carts' => array(
                    'count' => 0,
                    'percent' => 0.00
                ),
                'initiate_checkouts' => array(
                    'count' => 0,
                    'percent' => 0.00
                ),
                'transactions_complete' => array(
                    'count' => 0,
                    'percent' => 0.00
                ),
            )
        );

        $temp_counter = array(
            'sessions_by_date' => array(),
            'ip_address_by_date' => array(),
            'sessions_with_add_to_cart_by_date' => array(),
            'sessions_with_initiate_checkout_by_date' => array(),
            'sessions_with_transaction_by_date' => array(),
        );

        $data_by_date = array(

            'sessions_by_date' => $data_warehouse->get_data_by_date_range_container(), // Unique Per Day
            'users_by_date' => $data_warehouse->get_data_by_date_range_container(), // Unique Per Day
            'page_views_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'form_submits_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'events_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'category_page_views_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'product_clicks_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'product_page_views_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'add_to_carts_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'sessions_with_add_to_cart_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'sessions_with_initiate_checkout_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'sessions_with_transaction_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'percent_sessions_with_add_to_cart_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'percent_sessions_with_initiate_checkout_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'percent_sessions_checkout_complete_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'conversion_rate_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'transactions_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'checkout_errors_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'account_created_by_date' => $data_warehouse->get_data_by_date_range_container(),
            'acquisition_channels_by_date' => array( 'no_data_available' => $data_warehouse->get_data_by_date_range_container() ),
            'all_events_by_date' => array( 'no_data_available' => $data_warehouse->get_data_by_date_range_container() ), // Multi Dimensional

        );

        // Reports that need only session, user and transaction totals get them from one SQL aggregate.
        if ( 'totals' === $data_warehouse->get_filter( 'analytics_data_scope' ) ) {
            $aggregate = $this->query_totals_aggregate( $data_warehouse, $traffic_type_filter );
            if ( is_array( $aggregate ) ) {
                $totals['total_records']             = $aggregate['records'];
                $totals['sessions']                  = $aggregate['sessions'];
                $totals['users']                     = $aggregate['users'];
                $totals['transactions']              = $aggregate['transactions'];
                $totals['transaction_value']         = $aggregate['transaction_value'];
                $totals['sessions_with_transaction'] = $aggregate['sessions_with_transaction'];
                $number_of_days                      = $data_warehouse->get_n_days_elapsed();
                $totals['sessions_per_day']          = wpdai_divide( $totals['sessions'], $number_of_days, 2 );
                $totals['users_per_day']             = wpdai_divide( $totals['users'], $number_of_days, 2 );
                $totals['conversion_rate']           = wpdai_calculate_percentage( $totals['transactions'], $totals['sessions'], 2 );

                return apply_filters(
                    'wpd_alpha_insights_data_source_analytics',
                    array(
                        'totals'           => $totals,
                        'categorized_data' => $categorized_data,
                        'data_by_date'     => $data_by_date,
                        'data_table'       => array(
                            'sessions' => array(),
                            'products' => array(),
                        ),
                        'total_db_records' => $aggregate['events'],
                    ),
                    $data_warehouse
                );
            }
        }

        /**
         *
         *  Query the analytics data from the DB in keyset-paged batches (newest first)
         *
         **/
        $limit = absint( apply_filters( 'wpd_ai_analytics_data_fetch_batch_size', 10000 ) );
        if ( $limit < 1 ) {
            $limit = 10000;
        }

        // The where clause is the same for every batch, so build it once.
        $where_clause       = $this->get_analytics_where_clause( $data_warehouse );
        $index_hint         = $this->get_events_index_hint( $data_warehouse );
        $cursor             = null;
        $processed_records  = 0;

        // Compact session records, keyed by trimmed session ID (see load_session_data()).
        $sessions           = array();
        // Seen sessions (keyed by session ID as stored on the event), holding FLAG_* bits.
        $session_flags      = array();
        $users_seen         = array();
        $session_rows_count = 0;

        // Date bucket per 15-minute window of GMT time. Every timezone offset is a multiple of 15 minutes,
        // so all events in a window share a local date bucket. Minute buckets (realtime) are per event.
        $use_bucket_cache   = ( 'minute' !== $data_warehouse->get_filter( 'date_format_display' ) );
        $bucket_cache       = array();
        $page_path_cache    = array();

        $events_until_memory_check = 0;

        while ( true ) {

            if ( $data_warehouse->is_memory_exhausted() ) {
                break;
            }

            if ( wpdai_is_memory_usage_greater_than() ) {
                $this->mark_memory_exhausted( $data_warehouse );
                break;
            }

            $raw_analytics_data = $this->query_analytics_events_batch( $where_clause, $limit, $cursor, $index_hint );

            if ( ! is_array( $raw_analytics_data ) || empty( $raw_analytics_data ) ) {
                break;
            }

            $batch_count = count( $raw_analytics_data );
            $last_event  = $raw_analytics_data[ $batch_count - 1 ];
            $cursor      = array( $last_event['date_created_gmt'], (int) $last_event['ID'] );

            // Read the sessions first seen in this batch. Full rows are kept for this batch only.
            $new_sessions = $this->load_session_data( $raw_analytics_data, $sessions, $data_warehouse, $traffic_type_filter );

            // Load the products first seen in this batch together, rather than one query each.
            if ( $include_products ) {
                $this->prime_batch_products( $raw_analytics_data, $categorized_data['product_summary'], $show_product_variations, $data_warehouse );
            }

            /**
             *
             *  Perform all calculations
             *
             */
            foreach( $raw_analytics_data as $event ) {

                // Memory Check. Break this batch only so it can be unset before the while stops.
                if ( --$events_until_memory_check <= 0 ) {
                    $events_until_memory_check = 2000;
                    if ( wpdai_is_memory_usage_greater_than() ) {
                        $this->mark_memory_exhausted( $data_warehouse );
                        break;
                    }
                }

                // Event Data
                $session_id                 = $event['session_id'];
                $event_date_created_gmt     = $event['date_created_gmt'];
                $event_type                 = $event['event_type'] ?? null;
                $event_quantity             = $event['event_quantity'] ?? 1;
                $event_value                = $event['event_value'] ?? 0;
                $product_id                 = $event['product_id'] ?? 0;
                $variation_id               = $event['variation_id'] ?? 0;
                $page_href                  = $event['page_href'] ?? null;
                $object_type                = $event['object_type'] ?? null;

                // Session record
                $normalized_session_id      = trim( (string) $session_id );
                $session                    = isset( $sessions[ $normalized_session_id ] ) ? $sessions[ $normalized_session_id ] : $this->empty_session_record( $normalized_session_id, $traffic_type_filter );

                /**
                 *  Apply Traffic type filtering to sessions
                 **/
                if ( $session[ self::S_EXCLUDED ] ) continue;

                $session_traffic_source     = $session[ self::S_SOURCE ];
                $device_category            = $session[ self::S_DEVICE ];
                $landing_page_path          = $session[ self::S_LANDING ];
                $referral_url               = $session[ self::S_REFERRAL ];
                $utm_campaign               = $session[ self::S_CAMPAIGN ];
                $user_key                   = $session[ self::S_USER_KEY ];
                $session_duration           = $session[ self::S_DURATION ];

                // @todo this should likely be done on submission of data
                if ($event_type == 'add_to_cart') $event_value = $event_value * $event_quantity;

                // Local date bucket
                if ( $use_bucket_cache ) {
                    $bucket_key = substr( (string) $event_date_created_gmt, 0, 14 ) . intdiv( (int) substr( (string) $event_date_created_gmt, 14, 2 ), 15 );
                    if ( ! isset( $bucket_cache[ $bucket_key ] ) ) {
                        $bucket_cache[ $bucket_key ] = $data_warehouse->reformat_date_to_date_format( $data_warehouse->get_date_from_gmt( $event_date_created_gmt ) );
                    }
                    $event_formatted_date = $bucket_cache[ $bucket_key ];
                } else {
                    $event_formatted_date = $data_warehouse->reformat_date_to_date_format( $data_warehouse->get_date_from_gmt( $event_date_created_gmt ) );
                }

                // Event page path. The path never depends on the query string, so cache by the URL without it.
                $event_page_path = null;
                if ( null !== $page_href ) {
                    $page_href = (string) $page_href;
                    $href_base = substr( $page_href, 0, strcspn( $page_href, '?#' ) );
                    if ( ! array_key_exists( $href_base, $page_path_cache ) ) {
                        if ( count( $page_path_cache ) >= 20000 ) {
                            $page_path_cache = array();
                        }
                        $event_page_url_components = $data_warehouse->get_url_components( $page_href );
                        $page_path_cache[ $href_base ] = $event_page_url_components['path'];
                    }
                    $event_page_path = $page_path_cache[ $href_base ];
                }

                $additional_data = null;
                if ( ( 'checkout_error' === $event_type || 'form_submit' === $event_type ) && ! empty( $event['additional_data'] ) ) {
                    $additional_data = json_decode( maybe_unserialize( $event['additional_data'] ), true );
                }

                $is_first_session_event = ! isset( $session_flags[ $session_id ] );

                /**
                 *
                 *  Data table row (newest sessions first: events are fetched DESC, so the first N unique
                 *  sessions are the most recent). A row is only ever started on its session's first event.
                 *
                 */
                if ( $is_first_session_event && $session_rows_count < $data_table_limit && ! isset( $session_data_table[ $session_id ] ) ) {
                    $session_data_table[ $session_id ] = $this->build_session_row(
                        $session_container,
                        $session_id,
                        isset( $new_sessions[ $normalized_session_id ] ) ? $new_sessions[ $normalized_session_id ] : null,
                        $session,
                        $data_warehouse
                    );
                    $session_rows_count++;
                }
                $in_session_table = isset( $session_data_table[ $session_id ] );
                if ( $in_session_table ) {
                    $session_data_table[ $session_id ]['events'][] = $this->slim_event( $event );
                }

                /**
                 *
                 *  Calculate Totals
                 *
                 */
                // Data Totals
                $totals['total_records']++;

                // Total Sessions, and the session-level breakdowns
                if ( $is_first_session_event ) {

                    $session_flags[ $session_id ] = 0;
                    $totals['sessions']++;
                    $totals['session_duration'] += $session_duration;

                    // Traffic Source (Acquisition)
                    if ( ! isset($categorized_data['acquisition_summary'][$session_traffic_source]) ) $categorized_data['acquisition_summary'][$session_traffic_source] = $session_dimension_container;
                    $categorized_data['acquisition_summary'][$session_traffic_source]['session_count']++;
                    $categorized_data['acquisition_summary'][$session_traffic_source]['user_count'][$user_key] = 1;
                    $categorized_data['acquisition_summary'][$session_traffic_source]['total_session_duration'] += $session_duration;

                    // Device Category
                    if ( ! isset($categorized_data['device_category_summary'][$device_category]) ) $categorized_data['device_category_summary'][$device_category] = $session_dimension_container;
                    $categorized_data['device_category_summary'][$device_category]['session_count']++;
                    $categorized_data['device_category_summary'][$device_category]['user_count'][$user_key] = 1;
                    $categorized_data['device_category_summary'][$device_category]['total_session_duration'] += $session_duration;

                    // UTM Campaign
                    if ( ! is_null($utm_campaign) ) {
                        if ( ! isset($categorized_data['campaign_summary'][$utm_campaign]) ) $categorized_data['campaign_summary'][$utm_campaign] = $session_dimension_container;
                        $categorized_data['campaign_summary'][$utm_campaign]['session_count']++;
                        $categorized_data['campaign_summary'][$utm_campaign]['user_count'][$user_key] = 1;
                        $categorized_data['campaign_summary'][$utm_campaign]['total_session_duration'] += $session_duration;
                    }

                    // Landing Page
                    if ( ! empty($landing_page_path) ) {
                        if ( ! isset($categorized_data['landing_page_summary'][$landing_page_path]) ) $categorized_data['landing_page_summary'][$landing_page_path] = $session_dimension_container;
                        $categorized_data['landing_page_summary'][$landing_page_path]['session_count']++;
                        $categorized_data['landing_page_summary'][$landing_page_path]['user_count'][$user_key] = 1;
                        $categorized_data['landing_page_summary'][$landing_page_path]['total_session_duration'] += $session_duration;
                    }

                    // Referral URL
                    if ( ! empty($referral_url) ) {
                        if ( ! isset($categorized_data['referral_url_summary'][$referral_url]) ) $categorized_data['referral_url_summary'][$referral_url] = $session_dimension_container;
                        $categorized_data['referral_url_summary'][$referral_url]['session_count']++;
                        $categorized_data['referral_url_summary'][$referral_url]['user_count'][$user_key] = 1;
                        $categorized_data['referral_url_summary'][$referral_url]['total_session_duration'] += $session_duration;
                    }
                }

                // Total Users (unique IP; a session without an IP counts as its own user)
                if ( ! isset( $users_seen[ $user_key ] ) ) {
                    $users_seen[ $user_key ] = true;
                    $totals['users']++;
                }

                // Sessions by date
                if ( ! isset($temp_counter['sessions_by_date'][$event_formatted_date][$session_id]) ) {

                    // Temp Counter for unique sessions by date
                    $temp_counter['sessions_by_date'][$event_formatted_date][$session_id] = true;

                    // If this array key has not been setup, set it up
                    if ( ! isset($data_by_date['sessions_by_date'][$event_formatted_date]) ) $data_by_date['sessions_by_date'][$event_formatted_date] = 0;

                    // Increment the event count
                    $data_by_date['sessions_by_date'][$event_formatted_date]++;

                    // Acquisition channels by date -> Load the correct data defaults
                    if ( isset($data_by_date['acquisition_channels_by_date']['no_data_available']) ) $data_by_date['acquisition_channels_by_date'] = array(); // If we've still got the initial empty array, rebuild.
                    if ( ! isset($data_by_date['acquisition_channels_by_date'][$session_traffic_source]) ) $data_by_date['acquisition_channels_by_date'][$session_traffic_source] = $data_warehouse->get_data_by_date_range_container();
                    // Acquisitions channels by date -> fill in the data
                    if ( isset($data_by_date['acquisition_channels_by_date'][$session_traffic_source][$event_formatted_date]) ) $data_by_date['acquisition_channels_by_date'][$session_traffic_source][$event_formatted_date]++;

                }

                // Users by date
                if ( ! isset($temp_counter['ip_address_by_date'][$event_formatted_date][$user_key]) ) {

                    // Temp counter for unique users per date
                    $temp_counter['ip_address_by_date'][$event_formatted_date][$user_key] = true;

                    // Setup user count by date if it hasn't been setup
                    if ( ! isset($data_by_date['users_by_date'][$event_formatted_date]) ) $data_by_date['users_by_date'][$event_formatted_date] = 0;

                    // Increment the users by date count
                    $data_by_date['users_by_date'][$event_formatted_date]++;

                }

                /**
                 *
                 *  Handle specific event types
                 *
                 */
                // Page Views
                if ($event_type == 'page_view') {

                    if ( $in_session_table ) $session_data_table[$session_id]['page_views']++;
                    $totals['page_views']++;

                    if ( ! isset($data_by_date['page_views_by_date'][$event_formatted_date]) ) $data_by_date['page_views_by_date'][$event_formatted_date] = 0;
                    $data_by_date['page_views_by_date'][$event_formatted_date]++;

                    // Handle total page view data
                    if ( ! isset($categorized_data['page_view_summary'][$event_page_path]) ) {
                        $categorized_data['page_view_summary'][$event_page_path] = $analytics_performance_container;
                    }
                    $categorized_data['page_view_summary'][$event_page_path]['session_count'][$session_id] = 1;
                    $categorized_data['page_view_summary'][$event_page_path]['user_count'][$user_key] = 1;
                    $categorized_data['page_view_summary'][$event_page_path]['views']++;

                    // Enrich summary data
                    if ( ! empty($session_traffic_source) ) $categorized_data['acquisition_summary'][$session_traffic_source]['page_views']++;
                    if ( ! empty($device_category) ) $categorized_data['device_category_summary'][$device_category]['page_views']++;
                    if ( ! empty($landing_page_path) ) $categorized_data['landing_page_summary'][$landing_page_path]['page_views']++;
                    if ( ! empty($referral_url) ) $categorized_data['referral_url_summary'][$referral_url]['page_views']++;
                    if ( ! empty($utm_campaign) ) $categorized_data['campaign_summary'][$utm_campaign]['page_views']++;
                    if ( ! empty($session_traffic_source) ) $categorized_data['acquisition_summary'][$session_traffic_source]['views']++; // Legacy support
                    if ( ! empty($device_category) ) $categorized_data['device_category_summary'][$device_category]['views']++; // Legacy support
                    if ( ! empty($landing_page_path) ) $categorized_data['landing_page_summary'][$landing_page_path]['views']++; // Legacy support
                    if ( ! empty($referral_url) ) $categorized_data['referral_url_summary'][$referral_url]['views']++; // Legacy support
                    if ( ! empty($utm_campaign) ) $categorized_data['campaign_summary'][$utm_campaign]['views']++; // Legacy support

                }

                // Non Page View Events
                if ($event_type != 'page_view') {
                    if ( $in_session_table ) $session_data_table[$session_id]['non_page_view_events']++;
                    $totals['non_page_view_events']++;
                    if ( ! isset($data_by_date['events_by_date'][$event_formatted_date]) ) $data_by_date['events_by_date'][$event_formatted_date] = 0;
                    $data_by_date['events_by_date'][$event_formatted_date]++;
                }

                // Product Click
                if ($event_type == 'product_click') {
                    if ( $in_session_table ) $session_data_table[$session_id]['product_clicks']++;
                    $totals['product_clicks']++;
                    if ( ! isset($data_by_date['product_clicks_by_date'][$event_formatted_date]) ) $data_by_date['product_clicks_by_date'][$event_formatted_date] = 0;
                    $data_by_date['product_clicks_by_date'][$event_formatted_date]++;
                }

                // Product Category Page Views
                if ($event_type == 'page_view' && $object_type == 'product_cat') {
                    if ( $in_session_table ) $session_data_table[$session_id]['category_page_views']++;
                    $totals['category_page_views']++;
                    if ( ! isset($data_by_date['category_page_views_by_date'][$event_formatted_date]) ) $data_by_date['category_page_views_by_date'][$event_formatted_date] = 0;
                    $data_by_date['category_page_views_by_date'][$event_formatted_date]++;
                    if ( ! ( $session_flags[ $session_id ] & self::FLAG_CATEGORY_VIEW ) ) {
                        $session_flags[ $session_id ] |= self::FLAG_CATEGORY_VIEW;
                        $totals['sessions_with_category_page_views']++;
                    }
                }

                // Product Page Views
                if ($event_type == 'page_view' && $object_type == 'product') {
                    if ( $in_session_table ) $session_data_table[$session_id]['product_page_views']++;
                    $totals['product_page_views']++;
                    if ( ! isset($data_by_date['product_page_views_by_date'][$event_formatted_date]) ) $data_by_date['product_page_views_by_date'][$event_formatted_date] = 0;
                    $data_by_date['product_page_views_by_date'][$event_formatted_date]++;
                    if ( ! ( $session_flags[ $session_id ] & self::FLAG_PRODUCT_VIEW ) ) {
                        $session_flags[ $session_id ] |= self::FLAG_PRODUCT_VIEW;
                        $totals['sessions_with_product_page_views']++;
                    }
                }

                // Add to cart
                if ($event_type == 'add_to_cart') {
                    if ( $in_session_table ) {
                        $session_data_table[$session_id]['add_to_carts']++;
                        $session_data_table[$session_id]['add_to_cart_value'] += $event_value;
                    }
                    $totals['add_to_carts']++;
                    $totals['add_to_cart_value'] += $event_value;
                    if ( ! isset($data_by_date['add_to_carts_by_date'][$event_formatted_date]) ) $data_by_date['add_to_carts_by_date'][$event_formatted_date] = 0;
                    $data_by_date['add_to_carts_by_date'][$event_formatted_date]++;
                    if ( ! ( $session_flags[ $session_id ] & self::FLAG_ADD_TO_CART ) ) {
                        $session_flags[ $session_id ] |= self::FLAG_ADD_TO_CART;
                        $totals['sessions_with_add_to_cart']++;
                    }
                    if ( ! isset($temp_counter['sessions_with_add_to_cart_by_date'][$event_formatted_date][$session_id]) ) {
                        $temp_counter['sessions_with_add_to_cart_by_date'][$event_formatted_date][$session_id] = true;
                        if ( ! isset($data_by_date['sessions_with_add_to_cart_by_date'][$event_formatted_date]) ) $data_by_date['sessions_with_add_to_cart_by_date'][$event_formatted_date] = 0;
                        $data_by_date['sessions_with_add_to_cart_by_date'][$event_formatted_date]++;
                    }
                    // Add to carts
                    if ( ! empty($session_traffic_source) ) $categorized_data['acquisition_summary'][$session_traffic_source]['add_to_carts']++;
                    if ( ! empty($device_category) ) $categorized_data['device_category_summary'][$device_category]['add_to_carts']++;
                    if ( ! empty($landing_page_path) ) $categorized_data['landing_page_summary'][$landing_page_path]['add_to_carts']++;
                    if ( ! empty($referral_url) ) $categorized_data['referral_url_summary'][$referral_url]['add_to_carts']++;
                    if ( ! empty($utm_campaign) ) $categorized_data['campaign_summary'][$utm_campaign]['add_to_carts']++;
                    // Add to cart value
                    if ( ! empty($session_traffic_source) ) $categorized_data['acquisition_summary'][$session_traffic_source]['add_to_cart_value'] += $event_value;
                    if ( ! empty($device_category) ) $categorized_data['device_category_summary'][$device_category]['add_to_cart_value'] += $event_value;
                    if ( ! empty($landing_page_path) ) $categorized_data['landing_page_summary'][$landing_page_path]['add_to_cart_value'] += $event_value;
                    if ( ! empty($referral_url) ) $categorized_data['referral_url_summary'][$referral_url]['add_to_cart_value'] += $event_value;
                    if ( ! empty($utm_campaign) ) $categorized_data['campaign_summary'][$utm_campaign]['add_to_cart_value'] += $event_value;
                }

                // Initiate Checkout
                if ($event_type == 'init_checkout') {
                    if ( $in_session_table ) $session_data_table[$session_id]['initiate_checkouts']++;
                    $totals['initiate_checkouts']++;
                    if ( ! ( $session_flags[ $session_id ] & self::FLAG_INIT_CHECKOUT ) ) {
                        $session_flags[ $session_id ] |= self::FLAG_INIT_CHECKOUT;
                        $totals['sessions_with_initiate_checkout']++;
                    }
                    if ( ! isset($temp_counter['sessions_with_initiate_checkout_by_date'][$event_formatted_date][$session_id]) ) {
                        $temp_counter['sessions_with_initiate_checkout_by_date'][$event_formatted_date][$session_id] = true;
                        if ( ! isset($data_by_date['sessions_with_initiate_checkout_by_date'][$event_formatted_date]) ) $data_by_date['sessions_with_initiate_checkout_by_date'][$event_formatted_date] = 0;
                        $data_by_date['sessions_with_initiate_checkout_by_date'][$event_formatted_date]++;
                    }
                    // Initiate checkouts
                    if ( ! empty($session_traffic_source) ) $categorized_data['acquisition_summary'][$session_traffic_source]['initiate_checkouts']++;
                    if ( ! empty($device_category) ) $categorized_data['device_category_summary'][$device_category]['initiate_checkouts']++;
                    if ( ! empty($landing_page_path) ) $categorized_data['landing_page_summary'][$landing_page_path]['initiate_checkouts']++;
                    if ( ! empty($referral_url) ) $categorized_data['referral_url_summary'][$referral_url]['initiate_checkouts']++;
                    if ( ! empty($utm_campaign) ) $categorized_data['campaign_summary'][$utm_campaign]['initiate_checkouts']++;
                }

                // Purchase - Product Line Items
                if ($event_type == 'product_purchase') {
                    if ( $in_session_table ) {
                        $session_data_table[$session_id]['unique_products_purchased']++;
                        $session_data_table[$session_id]['total_products_purchased'] += $event_quantity;
                    }
                    $totals['unique_products_purchased']++;
                    $totals['total_products_purchased'] += $event_quantity;
                }

                // Transaction
                if ($event_type == 'transaction') {
                    if ( $in_session_table ) {
                        $session_data_table[$session_id]['transactions']++;
                        $session_data_table[$session_id]['transaction_value'] += $event_value;
                    }
                    $totals['transactions']++;
                    $totals['transaction_value'] += $event_value;
                    if ( ! isset($data_by_date['transactions_by_date'][$event_formatted_date]) ) $data_by_date['transactions_by_date'][$event_formatted_date] = 0;
                    $data_by_date['transactions_by_date'][$event_formatted_date]++;
                    if ( ! ( $session_flags[ $session_id ] & self::FLAG_TRANSACTION ) ) {
                        $session_flags[ $session_id ] |= self::FLAG_TRANSACTION;
                        $totals['sessions_with_transaction']++;
                    }
                    if ( ! isset($temp_counter['sessions_with_transaction_by_date'][$event_formatted_date][$session_id]) ) {
                        $temp_counter['sessions_with_transaction_by_date'][$event_formatted_date][$session_id] = true;
                        if ( ! isset($data_by_date['sessions_with_transaction_by_date'][$event_formatted_date]) ) $data_by_date['sessions_with_transaction_by_date'][$event_formatted_date] = 0;
                        $data_by_date['sessions_with_transaction_by_date'][$event_formatted_date]++;
                    }
                    if (! empty($landing_page_path)) {
                        $categorized_data['landing_page_summary'][$landing_page_path]['transactions']++;
                        $categorized_data['landing_page_summary'][$landing_page_path]['revenue'] += $event_value;
                        $categorized_data['landing_page_summary'][$landing_page_path]['total_value'] += $event_value;
                    }
                    if (! empty($referral_url)) {
                        $categorized_data['referral_url_summary'][$referral_url]['transactions']++;
                        $categorized_data['referral_url_summary'][$referral_url]['revenue'] += $event_value;
                        $categorized_data['referral_url_summary'][$referral_url]['total_value'] += $event_value;
                    }
                    if ( ! empty($utm_campaign) ) {
                        $categorized_data['campaign_summary'][$utm_campaign]['transactions']++;
                        $categorized_data['campaign_summary'][$utm_campaign]['revenue'] += $event_value;
                        $categorized_data['campaign_summary'][$utm_campaign]['total_value'] += $event_value;
                    }
                    if ( ! empty($session_traffic_source) ) {
                        $categorized_data['acquisition_summary'][$session_traffic_source]['transactions']++;
                        $categorized_data['acquisition_summary'][$session_traffic_source]['revenue'] += $event_value;
                        $categorized_data['acquisition_summary'][$session_traffic_source]['total_value'] += $event_value;
                    }
                    if ( ! empty($device_category) ) {
                        $categorized_data['device_category_summary'][$device_category]['transactions']++;
                        $categorized_data['device_category_summary'][$device_category]['revenue'] += $event_value;
                        $categorized_data['device_category_summary'][$device_category]['total_value'] += $event_value;
                    }
                }

                // Checkout Erors
                if ( $event_type == 'checkout_error' ) {
                    if ( $in_session_table ) $session_data_table[$session_id]['checkout_error_count']++;
                    $totals['checkout_error_count']++;
                    if ( ! isset($data_by_date['checkout_errors_by_date'][$event_formatted_date]) ) $data_by_date['checkout_errors_by_date'][$event_formatted_date] = 0;
                    $data_by_date['checkout_errors_by_date'][$event_formatted_date]++;

                    // Capture error message if available
                    if ( is_array($additional_data) && isset($additional_data['error_message']) && ! empty($additional_data['error_message']) ) {
                        $error_message = sanitize_text_field( $additional_data['error_message'] );
                        if ( ! isset($categorized_data['checkout_errors_summary'][$error_message]) ) {
                            $categorized_data['checkout_errors_summary'][$error_message] = 0;
                        }
                        $categorized_data['checkout_errors_summary'][$error_message]++;
                    }

                }

                // Form Submit
                if ( $event_type == 'form_submit' ) {

                    // ID
                    $form_id = 'unknown';
                    if ( is_array($additional_data) && isset($additional_data['form_id']) && ! empty($additional_data['form_id']) ) $form_id = sanitize_text_field( $additional_data['form_id'] );

                    // Add to datatable, if not at max
                    if ( $in_session_table ) $session_data_table[$session_id]['form_submits']++;

                    // Increment Totals
                    $totals['form_submits']++;

                    // Track Daily
                    if ( ! isset($data_by_date['form_submits_by_date'][$event_formatted_date]) ) $data_by_date['form_submits_by_date'][$event_formatted_date] = 0;
                    $data_by_date['form_submits_by_date'][$event_formatted_date]++;

                    // Setup form submit by id summary
                    if ( ! isset($categorized_data['form_submits_by_id_summary'][$form_id]) ) {
                        $categorized_data['form_submits_by_id_summary'][$form_id] = array();
                        $categorized_data['form_submits_by_id_summary'][$form_id]['total_count'] = 0;
                        $categorized_data['form_submits_by_id_summary'][$form_id]['sessions_with_submission'] = 0;
                        $categorized_data['form_submits_by_id_summary'][$form_id]['conversion_rate'] = 0.00;
                    }
                    $categorized_data['form_submits_by_id_summary'][$form_id]['total_count']++;

                    // Unique session tracking
                    if ( ! ( $session_flags[ $session_id ] & self::FLAG_FORM_SUBMIT ) ) {
                        $session_flags[ $session_id ] |= self::FLAG_FORM_SUBMIT;
                        $totals['sessions_with_form_submit']++;
                        $categorized_data['form_submits_by_id_summary'][$form_id]['sessions_with_submission']++;
                    }

                    // Form Submits
                    if ( ! empty($session_traffic_source) ) $categorized_data['acquisition_summary'][$session_traffic_source]['form_submits']++;
                    if ( ! empty($device_category) ) $categorized_data['device_category_summary'][$device_category]['form_submits']++;
                    if ( ! empty($landing_page_path) ) $categorized_data['landing_page_summary'][$landing_page_path]['form_submits']++;
                    if ( ! empty($referral_url) ) $categorized_data['referral_url_summary'][$referral_url]['form_submits']++;
                    if ( ! empty($utm_campaign) ) $categorized_data['campaign_summary'][$utm_campaign]['form_submits']++;

                }

                // Account created
                if ( $event_type == 'account_created' ) {
                    if ( $in_session_table ) $session_data_table[$session_id]['account_created']++;
                    $totals['account_created']++;
                    if ( ! isset($data_by_date['account_created_by_date'][$event_formatted_date]) ) $data_by_date['account_created_by_date'][$event_formatted_date] = 0;
                    $data_by_date['account_created_by_date'][$event_formatted_date]++;
                    // Account created
                    if ( ! empty($session_traffic_source) ) $categorized_data['acquisition_summary'][$session_traffic_source]['account_created']++;
                    if ( ! empty($device_category) ) $categorized_data['device_category_summary'][$device_category]['account_created']++;
                    if ( ! empty($landing_page_path) ) $categorized_data['landing_page_summary'][$landing_page_path]['account_created']++;
                    if ( ! empty($referral_url) ) $categorized_data['referral_url_summary'][$referral_url]['account_created']++;
                    if ( ! empty($utm_campaign) ) $categorized_data['campaign_summary'][$utm_campaign]['account_created']++;
                }

                /**
                 *
                 *  Log all events here
                 *
                 */
                // Setup container if not exists
                if ( ! isset($categorized_data['event_summary'][$event_type]) ) {
                    $categorized_data['event_summary'][$event_type] = array('total_count' => 0, 'user_count' => array(), 'session_count' => array(), 'total_value' => 0);
                }
                $categorized_data['event_summary'][$event_type]['total_count']++;
                $categorized_data['event_summary'][$event_type]['user_count'][$user_key] = 1;
                $categorized_data['event_summary'][$event_type]['session_count'][$session_id] = 1;
                $categorized_data['event_summary'][$event_type]['total_value'] += $event_value;

                // All events by date
                if ( isset($data_by_date['all_events_by_date']['no_data_available']) ) $data_by_date['all_events_by_date'] = array(); // If we've still got the initial empty array, rebuild.
                if ( ! isset($data_by_date['all_events_by_date'][$event_type]) ) $data_by_date['all_events_by_date'][$event_type] = $data_warehouse->get_data_by_date_range_container();
                if ( isset($data_by_date['all_events_by_date'][$event_type][$event_formatted_date]) ) $data_by_date['all_events_by_date'][$event_type][$event_formatted_date]++;

                /**
                 *
                 *  Product Performance
                 *
                 */
                if ( $include_products && $product_id > 0 ) {

                    if ( ! isset($categorized_data['product_summary'][$product_id]) ) {
                        $categorized_data['product_summary'][$product_id] = $this->new_product_summary_row( $product_id, 0, $data_warehouse );
                    }
                    if (empty($categorized_data['product_summary'][$product_id]['product_name'])) $categorized_data['product_summary'][$product_id]['product_name'] = 'Unknown ID ' . $product_id;
                    $categorized_data['product_summary'][$product_id]['user_count'][$user_key] = 1;
                    $categorized_data['product_summary'][$product_id]['session_count'][$session_id] = 1;
                    if ( $event_type == 'product_click' ) $categorized_data['product_summary'][$product_id]['product_clicks']++;
                    if ( $event_type == 'add_to_cart' ) $categorized_data['product_summary'][$product_id]['add_to_cart']++;
                    if ( $event_type == 'page_view' && $object_type == 'product' ) $categorized_data['product_summary'][$product_id]['product_page_views']++;
                    if ( $event_type == 'product_purchase' ) {
                        $categorized_data['product_summary'][$product_id]['transactions']++;
                        $categorized_data['product_summary'][$product_id]['total_value'] += $event_value;
                        $categorized_data['product_summary'][$product_id]['qty_purchased'] += $event_quantity;
                    }

                    // Duplicate for variation ID
                    if ( $show_product_variations && $variation_id > 0 ) {

                        if ( ! isset($categorized_data['product_summary'][$variation_id]) ) {
                            $categorized_data['product_summary'][$variation_id] = $this->new_product_summary_row( $variation_id, $product_id, $data_warehouse );
                        }

                        if (empty($categorized_data['product_summary'][$variation_id]['product_name'])) $categorized_data['product_summary'][$variation_id]['product_name'] = 'Unknown ID ' . $variation_id;
                        $categorized_data['product_summary'][$variation_id]['user_count'][$user_key] = 1;
                        $categorized_data['product_summary'][$variation_id]['session_count'][$session_id] = 1;
                        if ( $event_type == 'product_click' ) $categorized_data['product_summary'][$variation_id]['product_clicks']++;
                        if ( $event_type == 'add_to_cart' ) $categorized_data['product_summary'][$variation_id]['add_to_cart']++;
                        if ( $event_type == 'page_view' && $object_type == 'product' ) $categorized_data['product_summary'][$variation_id]['product_page_views']++;
                        if ( $event_type == 'product_purchase' ) {
                            $categorized_data['product_summary'][$variation_id]['transactions']++;
                            $categorized_data['product_summary'][$variation_id]['total_value'] += $event_value;
                            $categorized_data['product_summary'][$variation_id]['qty_purchased'] += $event_quantity;
                        }

                    }

                }

            }

            $processed_records += $batch_count;

            // Clear batch data from memory
            unset( $raw_analytics_data, $new_sessions );

            // A short batch is the last one.
            if ( $batch_count < $limit ) {
                break;
            }

        }

        unset( $sessions, $session_flags, $users_seen, $temp_counter, $bucket_cache, $page_path_cache );

        // Convert the blank performance container into all ints
        $analytics_performance_container['user_count'] = 0; // These begin as arrays
        $analytics_performance_container['session_count'] = 0; // These begin as arrays

        // Build the conversion rate chart
        foreach( $data_by_date['conversion_rate_by_date'] as $date_key => $value ) {

            $session_count  = ( isset($data_by_date['sessions_by_date'][$date_key]) ) ? (int) $data_by_date['sessions_by_date'][$date_key] : 0;
            $transactions   = ( isset($data_by_date['transactions_by_date'][$date_key]) ) ? (int) $data_by_date['transactions_by_date'][$date_key] : 0;
            $conversion_rate = wpdai_calculate_percentage( $transactions, $session_count );
            $data_by_date['conversion_rate_by_date'][$date_key] = $conversion_rate;

        }

        // Session add to cart rate: unique sessions with at least one add to cart / sessions
        foreach ( $data_by_date['percent_sessions_with_add_to_cart_by_date'] as $date_key => $value ) {
            $session_count = ( isset( $data_by_date['sessions_by_date'][ $date_key ] ) ) ? (int) $data_by_date['sessions_by_date'][ $date_key ] : 0;
            $sessions_with_add_to_cart = ( isset( $data_by_date['sessions_with_add_to_cart_by_date'][ $date_key ] ) ) ? (int) $data_by_date['sessions_with_add_to_cart_by_date'][ $date_key ] : 0;
            $data_by_date['percent_sessions_with_add_to_cart_by_date'][ $date_key ] = wpdai_calculate_percentage( $sessions_with_add_to_cart, $session_count );
        }

        // Session init checkout rate: unique sessions with at least one checkout start / sessions
        foreach ( $data_by_date['percent_sessions_with_initiate_checkout_by_date'] as $date_key => $value ) {
            $session_count = ( isset( $data_by_date['sessions_by_date'][ $date_key ] ) ) ? (int) $data_by_date['sessions_by_date'][ $date_key ] : 0;
            $sessions_with_initiate_checkout = ( isset( $data_by_date['sessions_with_initiate_checkout_by_date'][ $date_key ] ) ) ? (int) $data_by_date['sessions_with_initiate_checkout_by_date'][ $date_key ] : 0;
            $data_by_date['percent_sessions_with_initiate_checkout_by_date'][ $date_key ] = wpdai_calculate_percentage( $sessions_with_initiate_checkout, $session_count );
        }

        // Checkout completion rate: unique sessions with a transaction / unique sessions that initiated checkout
        foreach ( $data_by_date['percent_sessions_checkout_complete_by_date'] as $date_key => $value ) {
            $sessions_with_initiate_checkout = ( isset( $data_by_date['sessions_with_initiate_checkout_by_date'][ $date_key ] ) ) ? (int) $data_by_date['sessions_with_initiate_checkout_by_date'][ $date_key ] : 0;
            $sessions_with_transaction = ( isset( $data_by_date['sessions_with_transaction_by_date'][ $date_key ] ) ) ? (int) $data_by_date['sessions_with_transaction_by_date'][ $date_key ] : 0;
            $data_by_date['percent_sessions_checkout_complete_by_date'][ $date_key ] = wpdai_calculate_percentage( $sessions_with_transaction, $sessions_with_initiate_checkout );
        }

        // Some cleaning - All Events
        if ( is_array($categorized_data['event_summary']) && ! empty($categorized_data['event_summary']) ) {
            foreach( $categorized_data['event_summary'] as $event_key => $event_data ) {
                $categorized_data['event_summary'][$event_key]['user_count'] = count($event_data['user_count']);
                $categorized_data['event_summary'][$event_key]['session_count'] = count($event_data['session_count']);
            }
        } else {
            $categorized_data['event_summary'] = array(
                'no_events_found' => array(
                    'total_count' => 0,
                    'user_count' => 0,
                    'session_count' => 0,
                    'total_value' => 0
                )
            );
        }

        // Some cleaning - session-level breakdowns (session counts are already numbers)
        $session_dimension_fallbacks = array(
            'acquisition_summary'     => 'no_acquisition_data_found',
            'device_category_summary' => 'no_device_category_data_found',
            'campaign_summary'        => 'no_campaign_data_found',
            'landing_page_summary'    => 'no_landing_page_data_found',
            'referral_url_summary'    => 'no_referral_url_data_found',
        );
        foreach ( $session_dimension_fallbacks as $summary_key => $fallback_key ) {
            if ( is_array($categorized_data[$summary_key]) && ! empty($categorized_data[$summary_key]) ) {
                foreach( $categorized_data[$summary_key] as $dimension_key => $dimension_data ) {
                    $dimension_session_count = (int) $dimension_data['session_count'];
                    $categorized_data[$summary_key][$dimension_key]['user_count'] = count($dimension_data['user_count']);
                    $categorized_data[$summary_key][$dimension_key]['session_count'] = $dimension_session_count;
                    $categorized_data[$summary_key][$dimension_key]['conversion_rate'] = wpdai_calculate_percentage( $dimension_data['transactions'], $dimension_session_count, 2 );
                    $categorized_data[$summary_key][$dimension_key]['channel_percent'] = wpdai_calculate_percentage( $dimension_session_count, $totals['sessions'], 2 );
                    $categorized_data[$summary_key][$dimension_key]['average_session_duration'] = wpdai_divide( $dimension_data['total_session_duration'], $dimension_session_count, 2 );
                    $categorized_data[$summary_key][$dimension_key]['page_views_per_session'] = wpdai_divide( $dimension_data['page_views'], $dimension_session_count, 2 );
                }
            } else {
                $categorized_data[$summary_key][$fallback_key] = $analytics_performance_container;
            }
        }

        // Some cleaning - Products
        if ( is_array($categorized_data['product_summary']) && ! empty($categorized_data['product_summary']) ) {
            foreach( $categorized_data['product_summary'] as $product_id => $product_data ) {

                // Copy the main product datas user count, session count, product clicks, product page views into the variration,
                // We will keep the add to cart, transactions, qty purchased and total value as they have been fetched.
                if ( $product_data['variation_id'] > 0 ) {
                    $parent_data = $categorized_data['product_summary'][$product_data['product_id']] ?? null;
                    if ( $parent_data ) {
                        $parent_user_count = ( is_array($parent_data['user_count']) ) ? count($parent_data['user_count']) : (int)$parent_data['user_count'];
                        $parent_session_count = ( is_array($parent_data['session_count']) ) ? count($parent_data['session_count']) : (int)$parent_data['session_count'];
                        $parent_product_clicks = ( is_array($parent_data['product_clicks']) ) ? count($parent_data['product_clicks']) : (int)$parent_data['product_clicks'];
                        $parent_product_page_views = ( is_array($parent_data['product_page_views']) ) ? count($parent_data['product_page_views']) : (int)$parent_data['product_page_views'];
                        $categorized_data['product_summary'][$product_id]['user_count'] = $parent_user_count;
                        $categorized_data['product_summary'][$product_id]['session_count'] = $parent_session_count;
                        $categorized_data['product_summary'][$product_id]['product_clicks'] = $parent_product_clicks;
                        $categorized_data['product_summary'][$product_id]['product_page_views'] = $parent_product_page_views;
                    }
                } else {
                    $categorized_data['product_summary'][$product_id]['user_count'] = count($product_data['user_count']);
                    $categorized_data['product_summary'][$product_id]['session_count'] = count($product_data['session_count']);
                }

                // Few more calculations
                $categorized_data['product_summary'][$product_id]['conversion_rate'] = wpdai_calculate_percentage( $product_data['transactions'],$categorized_data['product_summary'][$product_id]['session_count'], 2 );
                $categorized_data['product_summary'][$product_id]['percent_of_sessions_with_add_to_cart'] = wpdai_calculate_percentage( $product_data['add_to_cart'], $categorized_data['product_summary'][$product_id]['session_count'], 2 );

            }

            // Re-key by product name for display. Build a new array so two products with the
            // same name (or a name that matches another row's ID) never overwrite each other.
            $product_summary_by_name = array();
            foreach( $categorized_data['product_summary'] as $product_id => $product_data ) {
                $name_key = (string) $product_data['product_name'];
                if ( isset( $product_summary_by_name[ $name_key ] ) ) {
                    $name_key .= ' (#' . $product_id . ')';
                }
                $product_summary_by_name[ $name_key ] = $product_data;
            }
            $categorized_data['product_summary'] = $product_summary_by_name;

        } else {
            $categorized_data['product_summary'] = array(
                'no_products_found' => array(
                    'user_count' => 0,
                    'session_count' => 0,
                    'product_clicks' => 0,
                    'product_page_views' => 0,
                    'add_to_cart' => 0,
                    'add_to_cart_per_session' => 0,
                    'transactions' => 0,
                    'qty_purchased' => 0,
                    'total_value' => 0
                    )
                );
        }
        // Some cleaning - Page View Data
        if ( is_array($categorized_data['page_view_summary']) && ! empty($categorized_data['page_view_summary']) ) {
            foreach($categorized_data['page_view_summary'] as $page_view_href => $page_data) {
                $categorized_data['page_view_summary'][$page_view_href]['session_count'] = count( $page_data['session_count'] );
                $categorized_data['page_view_summary'][$page_view_href]['user_count'] = count( $page_data['user_count'] );
            }
        } else {
            $categorized_data['page_view_summary'] = array(
                'no_page_views_found' => array(
                    'session_count' => 0,
                    'user_count'    => 0,
                    'views'         => 0,
                    'transactions'  => 0,
                    'revenue'       => 0
                )
            );
        }

        // Enrich the form submissions
        if ( is_array($categorized_data['form_submits_by_id_summary']) && ! empty($categorized_data['form_submits_by_id_summary']) ) {
            foreach( $categorized_data['form_submits_by_id_summary'] as $form_id => $form_data ) {
                $categorized_data['form_submits_by_id_summary'][$form_id]['conversion_rate'] = wpdai_calculate_percentage( $form_data['sessions_with_submission'], $totals['sessions'], 2 );
            }
        }

        // Do total calculations
        $number_of_days = $data_warehouse->get_n_days_elapsed();
        $totals['average_session_duration'] = wpdai_divide( $totals['session_duration'], $totals['sessions'], 2 );
        $totals['sessions_per_day'] = wpdai_divide( $totals['sessions'], $number_of_days, 2 );
        $totals['users_per_day'] = wpdai_divide( $totals['users'], $number_of_days, 2 );
        $totals['page_views_per_session'] = wpdai_divide( $totals['page_views'], $totals['sessions'], 2 );
        $totals['events_per_session'] = wpdai_divide( $totals['non_page_view_events'], $totals['sessions'], 2 );
        $totals['percent_sessions_with_category_view'] = wpdai_calculate_percentage( $totals['sessions_with_category_page_views'], $totals['sessions'], 2 );
        $totals['percent_sessions_with_product_page_view'] = wpdai_calculate_percentage( $totals['sessions_with_product_page_views'], $totals['sessions'], 2 );
        $totals['percent_sessions_with_add_to_cart'] = wpdai_calculate_percentage( $totals['sessions_with_add_to_cart'], $totals['sessions'], 2 );
        $totals['percent_sessions_with_initiate_checkout'] = wpdai_calculate_percentage( $totals['sessions_with_initiate_checkout'], $totals['sessions'], 2 );
        $totals['percent_sessions_checkout_complete'] = wpdai_calculate_percentage( $totals['sessions_with_transaction'], $totals['sessions_with_initiate_checkout'], 2 );
        $totals['percent_sessions_with_form_submit'] = wpdai_calculate_percentage( $totals['sessions_with_form_submit'], $totals['sessions'], 2 );
        $totals['conversion_rate'] = wpdai_calculate_percentage( $totals['transactions'], $totals['sessions'], 2 );

        // Conversion funnel summary
        $categorized_data['conversion_funnel_summary']['sessions']['count'] = $totals['sessions'];
        $categorized_data['conversion_funnel_summary']['sessions']['percent'] = 100.00;
        $categorized_data['conversion_funnel_summary']['category_page_view']['count'] = $totals['sessions_with_category_page_views'];
        $categorized_data['conversion_funnel_summary']['category_page_view']['percent'] = $totals['percent_sessions_with_category_view'];
        $categorized_data['conversion_funnel_summary']['product_page_views']['count'] = $totals['sessions_with_product_page_views'];
        $categorized_data['conversion_funnel_summary']['product_page_views']['percent'] = $totals['percent_sessions_with_product_page_view'];
        $categorized_data['conversion_funnel_summary']['add_to_carts']['count'] = $totals['sessions_with_add_to_cart'];
        $categorized_data['conversion_funnel_summary']['add_to_carts']['percent'] = $totals['percent_sessions_with_add_to_cart'];
        $categorized_data['conversion_funnel_summary']['initiate_checkouts']['count'] = $totals['sessions_with_initiate_checkout'];
        $categorized_data['conversion_funnel_summary']['initiate_checkouts']['percent'] = $totals['percent_sessions_with_initiate_checkout'];
        $categorized_data['conversion_funnel_summary']['transactions_complete']['count'] = $totals['sessions_with_transaction'];
        $categorized_data['conversion_funnel_summary']['transactions_complete']['percent'] = $totals['conversion_rate'];

        // Keep truncated session rows newest-first for data table consumers.
        if ( is_array( $session_data_table ) && ! empty( $session_data_table ) ) {
            uasort(
                $session_data_table,
                static function( $a, $b ) {
                    $a_date = isset( $a['session_start_in_local'] ) ? (string) $a['session_start_in_local'] : '';
                    $b_date = isset( $b['session_start_in_local'] ) ? (string) $b['session_start_in_local'] : '';
                    return strcmp( $b_date, $a_date );
                }
            );
        }

        // Return single-entity structure for the warehouse to store (do not call set_data here).
        $analytics_data = array(
            'totals'            => $totals,
            'categorized_data'  => $categorized_data,
            'data_by_date'      => $data_by_date,
            'data_table'        => array(
                'sessions' => $session_data_table,
                'products' => $categorized_data['product_summary'],
            ),
            'total_db_records'  => $processed_records,
        );

        return apply_filters( 'wpd_alpha_insights_data_source_analytics', $analytics_data, $data_warehouse );
    }

    /**
     * Session, user and transaction totals in one SQL aggregate, counted the way fetch_data() counts them:
     * a session is counted once, a user is a unique IP (a session without an IP, or without a session
     * row, is its own user), and the traffic source filter drops whole sessions.
     *
     * Returns null when SQL can't match the event scan: a traffic source filter while stored sources are
     * not usable yet, or a matched session whose stored source is empty. The caller then scans events.
     *
     * @param WPDAI_Data_Warehouse $data_warehouse      Warehouse.
     * @param array|false          $traffic_type_filter Traffic sources to keep, or false for all.
     * @return array{events:int,records:int,sessions:int,users:int,transactions:int,transaction_value:float,sessions_with_transaction:int}|null
     */
    protected function query_totals_aggregate( WPDAI_Data_Warehouse $data_warehouse, $traffic_type_filter ) {

        global $wpdb;

        $filter_sources = $traffic_type_filter ? array_values( array_map( 'strval', (array) $traffic_type_filter ) ) : array();
        $use_stored     = WPDAI_Traffic_Source_Backfill::stored_values_usable();
        if ( $filter_sources && ( ! $use_stored || $this->has_sessions_without_stored_source() ) ) {
            return null;
        }

        $wpd_db         = new WPDAI_Database_Interactor();
        $events_table   = $wpd_db->events_table;
        $sessions_table = $wpd_db->session_data_table;
        $where_clause   = $this->get_analytics_where_clause( $data_warehouse );
        $index_hint     = $this->get_events_index_hint( $data_warehouse );

        // Whether each session is kept. A session with no row is "direct" (see empty_session_record()).
        if ( $filter_sources ) {
            $direct    = ( new WPDAI_Traffic_Type_Detection( null, array(), '' ) )->determine_traffic_source();
            $in_list   = implode( ',', array_map( function ( $source ) use ( $wpdb ) {
                return $wpdb->prepare( '%s', $source );
            }, $filter_sources ) );
            $keep      = in_array( (string) $direct, $filter_sources, true ) ? 1 : 0;
            $kept      = "( CASE WHEN e.has_row = 0 THEN $keep ELSE BINARY e.src IN ( $in_list ) END )";
            $source_sq = ", ( SELECT s.traffic_source FROM $sessions_table s WHERE s.session_id = g.session_id LIMIT 1 ) AS src";
            $unknown   = 'SUM( e.has_row = 1 AND ( e.src IS NULL OR e.src = \'\' ) )';
        } else {
            $kept      = '1';
            $source_sq = '';
            $unknown   = '0';
        }

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are trusted; the where clause is prepared.
        $sql = "SELECT
                COALESCE( SUM( e.records ), 0 ) AS events,
                COALESCE( SUM( CASE WHEN $kept THEN e.records ELSE 0 END ), 0 ) AS records,
                COALESCE( SUM( CASE WHEN $kept THEN 1 ELSE 0 END ), 0 ) AS sessions,
                COUNT( DISTINCT CASE WHEN $kept THEN COALESCE( NULLIF( e.ip, '' ), CONCAT( 'session:', TRIM( e.session_id ) ) ) END ) AS users,
                COALESCE( SUM( CASE WHEN $kept THEN e.tx ELSE 0 END ), 0 ) AS transactions,
                COALESCE( SUM( CASE WHEN $kept THEN e.tv ELSE 0 END ), 0 ) AS transaction_value,
                COALESCE( SUM( CASE WHEN $kept AND e.tx > 0 THEN 1 ELSE 0 END ), 0 ) AS sessions_with_transaction,
                COALESCE( $unknown, 0 ) AS unknown_sources
            FROM (
                SELECT g.*,
                    EXISTS( SELECT 1 FROM $sessions_table s WHERE s.session_id = g.session_id ) AS has_row,
                    ( SELECT s.ip_address FROM $sessions_table s WHERE s.session_id = g.session_id LIMIT 1 ) AS ip
                    $source_sq
                FROM (
                    SELECT session_id,
                        COUNT(*) AS records,
                        SUM( event_type = 'transaction' ) AS tx,
                        SUM( CASE WHEN event_type = 'transaction' THEN COALESCE( event_value, 0 ) ELSE 0 END ) AS tv
                    FROM $events_table $index_hint
                    WHERE 1=1 $where_clause
                    GROUP BY session_id
                ) g
            ) e";
        // phpcs:enable

        $row = $wpdb->get_row( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

        if ( $wpdb->last_error || ! is_array( $row ) ) {
            wpdai_write_log( 'Analytics totals aggregate failed, scanning events instead: ' . $wpdb->last_error, 'db_error' );
            return null;
        }

        if ( (int) $row['unknown_sources'] > 0 ) {
            return null;
        }

        return array(
            'events'                    => (int) $row['events'],
            'records'                   => (int) $row['records'],
            'sessions'                  => (int) $row['sessions'],
            'users'                     => (int) $row['users'],
            'transactions'              => (int) $row['transactions'],
            'transaction_value'         => (float) $row['transaction_value'],
            'sessions_with_transaction' => (int) $row['sessions_with_transaction'],
        );
    }

    /**
     * Whether any session row has no stored traffic source, so a traffic source filter needs the event
     * scan (which works the source out). Checked once every 10 minutes.
     *
     * @return bool
     */
    protected function has_sessions_without_stored_source() {

        $cached = get_transient( 'wpd_ai_sessions_without_source' );
        if ( false !== $cached ) {
            return 'yes' === $cached;
        }

        global $wpdb;
        $sessions_table = ( new WPDAI_Database_Interactor() )->session_data_table;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted source.
        $found = (bool) $wpdb->get_var( "SELECT 1 FROM $sessions_table WHERE traffic_source IS NULL OR traffic_source = '' LIMIT 1" );
        if ( $wpdb->last_error ) {
            return true;
        }

        set_transient( 'wpd_ai_sessions_without_source', $found ? 'yes' : 'no', 10 * MINUTE_IN_SECONDS );

        return $found;
    }

    /**
     * Mark the warehouse as out of memory, with the usual message.
     *
     * @param WPDAI_Data_Warehouse $data_warehouse Warehouse.
     * @return void
     */
    protected function mark_memory_exhausted( WPDAI_Data_Warehouse $data_warehouse ) {

        $data_warehouse->mark_memory_exhausted();
        $data_warehouse->set_error(
            sprintf(
                /* translators: %s: PHP memory limit */
                __( 'You\'ve exhausted your memory usage. Increase your PHP memory limit or reduce the date range. Your current PHP memory limit is %s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                ini_get( 'memory_limit' )
            )
        );
    }

    /**
     * Load the data stores and posts of the products first seen in a batch, in a few queries.
     *
     * @param array<int, array>    $raw_analytics_data      Event rows of the batch.
     * @param array                $product_summary         Product rows so far, keyed by product or variation ID.
     * @param bool                 $show_product_variations Whether variations get their own rows.
     * @param WPDAI_Data_Warehouse $data_warehouse          Warehouse.
     * @return void
     */
    protected function prime_batch_products( $raw_analytics_data, $product_summary, $show_product_variations, WPDAI_Data_Warehouse $data_warehouse ) {

        $ids = array();
        foreach ( $raw_analytics_data as $event ) {
            $product_id = (int) ( $event['product_id'] ?? 0 );
            if ( $product_id <= 0 ) {
                continue;
            }
            if ( ! isset( $product_summary[ $product_id ] ) ) {
                $ids[ $product_id ] = true;
            }
            $variation_id = (int) ( $event['variation_id'] ?? 0 );
            if ( $show_product_variations && $variation_id > 0 && ! isset( $product_summary[ $variation_id ] ) ) {
                $ids[ $variation_id ] = true;
            }
        }

        if ( empty( $ids ) ) {
            return;
        }

        $ids = array_keys( $ids );

        if ( function_exists( '_prime_post_caches' ) ) {
            _prime_post_caches( $ids, false, false );
        }

        if ( method_exists( $data_warehouse, 'prime_product_data_cache' ) ) {
            $data_warehouse->prime_product_data_cache( $ids, max( 1000, (int) apply_filters( 'wpd_ai_report_product_cache_size', 15000, $data_warehouse ) ) );
        }
    }

    /**
     * Seconds between a session's start and last update, as WPDAI_Data_Warehouse::calculate_difference_in_seconds()
     * gives it, with the site timezone looked up once rather than twice per session.
     *
     * @param string|null          $date_updated_gmt Last update (GMT).
     * @param string|null          $date_created_gmt Start (GMT).
     * @param WPDAI_Data_Warehouse $data_warehouse   Warehouse, for anything that isn't a plain datetime.
     * @return int
     */
    protected function session_duration( $date_updated_gmt, $date_created_gmt, WPDAI_Data_Warehouse $data_warehouse ) {

        static $timezone = null;

        if ( ! is_string( $date_updated_gmt ) || ! is_string( $date_created_gmt )
            || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date_updated_gmt )
            || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date_created_gmt ) ) {
            return $data_warehouse->calculate_difference_in_seconds( $date_updated_gmt, $date_created_gmt );
        }

        if ( null === $timezone ) {
            $timezone = wp_timezone();
        }

        // Read in the site timezone like wpdai_local_date_string_to_utc_timestamp(), so the result is the same.
        $updated = date_create( $date_updated_gmt, $timezone );
        $created = date_create( $date_created_gmt, $timezone );
        $updated = $updated ? (int) $updated->getTimestamp() : 0;
        $created = $created ? (int) $created->getTimestamp() : 0;

        if ( $updated <= 0 || $created <= 0 ) {
            return $data_warehouse->calculate_difference_in_seconds( $date_updated_gmt, $date_created_gmt );
        }

        return $updated - $created;
    }

    /**
     * A new product summary row.
     *
     * @param int                  $id             Product or variation ID.
     * @param int                  $parent_id      Parent product ID for a variation, 0 for a product.
     * @param WPDAI_Data_Warehouse $data_warehouse Warehouse.
     * @return array
     */
    protected function new_product_summary_row( $id, $parent_id, WPDAI_Data_Warehouse $data_warehouse ) {

        $product_data_store = $data_warehouse->get_product_data_cache( $id );

        return array(
            'product_name'          => wp_strip_all_tags(html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8')),
            'product_display'       => $data_warehouse->get_product_html_display_badge( $id ), // Html representation of product
            'product_date_created'  => $product_data_store['product_date_created'] ?? null,
            'product_sku'           => $product_data_store['product_sku'] ?? null,
            'product_id'            => $parent_id > 0 ? $parent_id : $id,
            'variation_id'          => $parent_id > 0 ? $id : 0,
            'user_count'            => array(),
            'session_count'         => array(),
            'product_clicks'        => 0,
            'product_page_views'    => 0,
            'add_to_cart'           => 0,
            'percent_of_sessions_with_add_to_cart'   => 0,
            'transactions'          => 0,
            'qty_purchased'         => 0,
            'total_value'           => 0
        );
    }

    /**
     * The event as it is listed with its session in the sessions data table.
     *
     * @param array<string, mixed> $event Event row.
     * @return array<string, mixed>
     */
    protected function slim_event( $event ) {

        $slim = array(
            'date_created_gmt' => $event['date_created_gmt'],
            'event_type'       => $event['event_type'],
            'event_quantity'   => $event['event_quantity'],
            'event_value'      => $event['event_value'],
            'product_id'       => $event['product_id'],
            'variation_id'     => $event['variation_id'],
            'page_href'        => $event['page_href'],
            'object_type'      => $event['object_type'],
        );

        if ( isset( $event['additional_data'] ) && '' !== $event['additional_data'] ) {
            $slim['additional_data'] = $event['additional_data'];
        }

        return $slim;
    }

    /**
     * Start a sessions data table row from the session's full details.
     *
     * @param array                     $session_container Empty row.
     * @param string                    $session_id        Session ID as stored on the event.
     * @param array<string, mixed>|null $details           Session details from load_session_data(), null when the session has no stored row.
     * @param array                     $session           Compact session record.
     * @param WPDAI_Data_Warehouse      $data_warehouse    Warehouse.
     * @return array
     */
    protected function build_session_row( $session_container, $session_id, $details, $session, WPDAI_Data_Warehouse $data_warehouse ) {

        $row = $session_container;
        $row['session_id'] = $session_id;
        $row['session_duration'] = $session[ self::S_DURATION ];

        if ( $session[ self::S_SOURCE ] !== null && $session[ self::S_SOURCE ] !== '' ) {
            $row['referral_source'] = $session[ self::S_SOURCE ];
        }

        if ( ! is_array( $details ) ) {
            return $row;
        }

        if ( $details['ip_address'] !== null && $details['ip_address'] !== '' ) {
            $row['ip_address'] = $details['ip_address'];
        }
        if ( $details['user_id'] !== null && $details['user_id'] !== '' ) {
            $row['user_id'] = $details['user_id'];
        }
        $start_local = $data_warehouse->get_date_from_gmt( $details['date_created_gmt'] );
        if ( $start_local !== '' ) {
            $row['session_start_in_local'] = $start_local;
        }
        $end_local = $data_warehouse->get_date_from_gmt( $details['date_updated_gmt'] );
        if ( $end_local !== '' ) {
            $row['session_end_in_local'] = $end_local;
        }
        if ( $details['landing_page'] !== null && $details['landing_page'] !== '' ) {
            $row['landing_page'] = htmlspecialchars_decode( $details['landing_page'] );
        }
        if ( ! empty( $session[ self::S_LANDING ] ) ) {
            $row['landing_page_path'] = $session[ self::S_LANDING ];
        }
        if ( ! empty( $details['query_parameters'] ) ) {
            $row['landing_page_query_parameters'] = $details['query_parameters'];
        }
        if ( $session[ self::S_CAMPAIGN ] !== null && $session[ self::S_CAMPAIGN ] !== '' ) {
            $row['landing_page_campaign'] = $session[ self::S_CAMPAIGN ];
        }
        if ( $details['referral_url'] !== null && $details['referral_url'] !== '' ) {
            $row['referral_url'] = $details['referral_url'];
        }
        if ( $details['device_category'] !== null && $details['device_category'] !== '' ) {
            $row['device_category'] = $details['device_category'];
        }
        if ( $details['engaged_session'] !== null ) {
            $row['engaged_session'] = (int) $details['engaged_session'];
        }

        return $row;
    }

    /**
     * Compact record for a session that has no stored session row.
     *
     * @param string     $normalized_session_id Trimmed session ID.
     * @param array|bool $traffic_type_filter   Traffic Type filter, or false.
     * @return array
     */
    protected function empty_session_record( $normalized_session_id, $traffic_type_filter ) {

        static $direct = null;
        if ( null === $direct ) {
            $direct = ( new WPDAI_Traffic_Type_Detection( null, array(), '' ) )->determine_traffic_source();
        }

        $record = array();
        $record[ self::S_SOURCE ]   = $direct;
        $record[ self::S_DEVICE ]   = null;
        $record[ self::S_LANDING ]  = null;
        $record[ self::S_REFERRAL ] = null;
        $record[ self::S_CAMPAIGN ] = null;
        $record[ self::S_USER_KEY ] = 'session:' . $normalized_session_id;
        $record[ self::S_DURATION ] = 0;
        $record[ self::S_EXCLUDED ] = ( $traffic_type_filter && ! in_array( $direct, (array) $traffic_type_filter ) );

        return $record;
    }

    /**
     * Read the stored rows of the sessions first seen in this batch.
     *
     * Adds a compact record per session to $sessions (kept for the whole fetch) and returns the full
     * details of the new sessions, keyed by trimmed session ID, for this batch only.
     *
     * @param array<int, array>    $raw_analytics_data  Event rows of the batch.
     * @param array                $sessions            Compact session records, by trimmed session ID.
     * @param WPDAI_Data_Warehouse $data_warehouse      Warehouse.
     * @param array|bool           $traffic_type_filter Traffic Type filter, or false.
     * @return array<string, array> Full details of the sessions added, by trimmed session ID.
     */
    protected function load_session_data( $raw_analytics_data, &$sessions, WPDAI_Data_Warehouse $data_warehouse, $traffic_type_filter ) {

        global $wpdb;

        $new_ids = array();
        foreach ( $raw_analytics_data as $event ) {
            $normalized_session_id = trim( (string) $event['session_id'] );
            if ( '' === $normalized_session_id || isset( $sessions[ $normalized_session_id ] ) ) {
                continue;
            }
            $new_ids[ $normalized_session_id ] = true;
        }

        if ( empty( $new_ids ) ) {
            return array();
        }

        $session_data_table = ( new WPDAI_Database_Interactor() )->session_data_table;
        $use_stored_source  = WPDAI_Traffic_Source_Backfill::stored_values_usable();
        $source_column      = $use_stored_source ? ', traffic_source' : '';
        // additional_data (the user agent) is only read to work out a source that isn't stored.
        $additional_column  = $use_stored_source
            ? "IF( traffic_source IS NULL OR traffic_source = '', additional_data, NULL ) AS additional_data"
            : 'additional_data';
        $chunk_size         = max( 1, (int) apply_filters( 'wpd_ai_session_data_chunk_size', 1000 ) );
        $details_by_id      = array();
        $missing            = 0;
        $failed_chunks      = 0;

        // Repeated strings (channels, devices, paths, referrers, campaigns) share one copy.
        $intern = array();

        foreach ( array_chunk( array_keys( $new_ids ), $chunk_size ) as $session_ids_chunk ) {

            $session_ids_chunk = array_map( 'strval', $session_ids_chunk );
            $placeholders      = implode( ',', array_fill( 0, count( $session_ids_chunk ), '%s' ) );

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from trusted source.
            $session_sql_query = $wpdb->prepare(
                "SELECT session_id, user_id, landing_page, referral_url, date_created_gmt, date_updated_gmt,
                    device_category, ip_address, engaged_session, {$additional_column}{$source_column}
                FROM $session_data_table
                WHERE session_id IN ($placeholders)",
                $session_ids_chunk
            );

            $rows = $wpdb->get_results( $session_sql_query, 'ARRAY_A' );

            if ( $wpdb->last_error || ! is_array( $rows ) ) {
                $failed_chunks++;
                wpdai_write_log( 'Error capturing session data from DB: ' . $wpdb->last_error, 'db_error' );
                continue;
            }

            foreach ( $rows as $row ) {

                $normalized_session_id = trim( (string) $row['session_id'] );

                // First row wins if a session was stored twice.
                if ( isset( $details_by_id[ $normalized_session_id ] ) ) {
                    continue;
                }

                $landing_page                  = $row['landing_page'];
                $referral_url                  = $row['referral_url'];
                $landing_page_url_components   = $data_warehouse->get_url_components( $landing_page );
                $landing_page_query_parameters = $landing_page_url_components['query_parameters'];

                if ( $use_stored_source && null !== $row['traffic_source'] && '' !== $row['traffic_source'] ) {
                    $traffic_source = $row['traffic_source'];
                } else {
                    $session_user_agent = ! empty( $row['additional_data'] )
                        ? WPDAI_Traffic_Type_Detection::user_agent_from_additional_data( $row['additional_data'] )
                        : '';
                    $traffic_source = $data_warehouse->determine_traffic_source( $referral_url, $landing_page_query_parameters, $session_user_agent );
                }

                $utm_campaign = isset( $landing_page_query_parameters['utm_campaign'] ) ? $landing_page_query_parameters['utm_campaign'] : null;
                $ip_address   = $row['ip_address'];
                $path         = $landing_page_url_components['path'];
                $device       = $row['device_category'];

                foreach ( array( 'traffic_source', 'path', 'device', 'referral_url', 'utm_campaign' ) as $var ) {
                    if ( is_string( $$var ) ) {
                        if ( ! isset( $intern[ $$var ] ) ) {
                            $intern[ $$var ] = $$var;
                        }
                        $$var = $intern[ $$var ];
                    }
                }

                $record = array();
                $record[ self::S_SOURCE ]   = $traffic_source;
                $record[ self::S_DEVICE ]   = $device;
                $record[ self::S_LANDING ]  = $path;
                $record[ self::S_REFERRAL ] = $referral_url;
                $record[ self::S_CAMPAIGN ] = is_array( $utm_campaign ) ? null : $utm_campaign;
                $record[ self::S_USER_KEY ] = ( null !== $ip_address && '' !== $ip_address ) ? $ip_address : 'session:' . $normalized_session_id;
                $record[ self::S_DURATION ] = $this->session_duration( $row['date_updated_gmt'], $row['date_created_gmt'], $data_warehouse );
                $record[ self::S_EXCLUDED ] = ( $traffic_type_filter && ! in_array( $traffic_source, (array) $traffic_type_filter ) );

                $sessions[ $normalized_session_id ] = $record;

                $details_by_id[ $normalized_session_id ] = array(
                    'ip_address'       => $ip_address,
                    'user_id'          => $row['user_id'],
                    'date_created_gmt' => $row['date_created_gmt'],
                    'date_updated_gmt' => $row['date_updated_gmt'],
                    'landing_page'     => $landing_page,
                    'query_parameters' => $landing_page_query_parameters,
                    'referral_url'     => $referral_url,
                    'device_category'  => $device,
                    'engaged_session'  => $row['engaged_session'],
                );
            }
        }

        // Sessions without a stored row count as direct traffic with no details.
        foreach ( $new_ids as $normalized_session_id => $unused ) {
            if ( ! isset( $sessions[ $normalized_session_id ] ) ) {
                $sessions[ $normalized_session_id ] = $this->empty_session_record( $normalized_session_id, $traffic_type_filter );
                $missing++;
            }
        }

        if ( $missing > 0 || $failed_chunks > 0 ) {
            wpdai_write_log(
                sprintf( 'Session data lookup: %d of %d sessions have no session_data row (%d failed chunks).', $missing, count( $new_ids ), $failed_chunks ),
                'session_data_missing'
            );
        }

        return $details_by_id;
    }

    /**
     * Index hint for the events batches.
     *
     * The date_created_gmt index holds each event's ID too, so it is already in (date, ID) order: a batch
     * reads 10,000 index entries and stops. When a report covers a large share of the table, MySQL tends
     * to scan and sort the whole range for every batch instead. Force the date index when the only
     * filters are dates and event types. More selective filters (sessions, products, users) are left to
     * the optimizer.
     *
     * @param WPDAI_Data_Warehouse $data_warehouse Warehouse.
     * @return string 'FORCE INDEX (date_created_gmt)' or ''.
     */
    protected function get_events_index_hint( WPDAI_Data_Warehouse $data_warehouse ) {

        if ( ! apply_filters( 'wpd_ai_analytics_force_date_index', true, $data_warehouse ) ) {
            return '';
        }

        $data_filters = $data_warehouse->get_filter( 'data_filters', array() );
        $traffic      = ( is_array( $data_filters ) && isset( $data_filters['website_traffic'] ) && is_array( $data_filters['website_traffic'] ) ) ? $data_filters['website_traffic'] : array();
        $date_safe    = array( 'event_type', 'traffic_source', 'session_contains_event' );

        foreach ( $traffic as $key => $value ) {
            if ( empty( $value ) || in_array( $key, $date_safe, true ) ) {
                continue;
            }
            return '';
        }

        // Only when the index exists (it is added by the database upgrade).
        static $has_index = null;
        if ( null === $has_index ) {
            global $wpdb;
            $woo_events_table = ( new WPDAI_Database_Interactor() )->events_table;
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted source.
            $has_index = (bool) $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM $woo_events_table WHERE Key_name = %s", 'date_created_gmt' ) );
        }

        return $has_index ? 'FORCE INDEX (date_created_gmt)' : '';
    }

    /**
     * Read one batch of events, newest first, after the cursor.
     *
     * @param string     $where_clause Where clause from get_analytics_where_clause().
     * @param int        $limit        Batch size.
     * @param array|null $cursor       array( date_created_gmt, ID ) of the last event read, or null for the first batch.
     * @param string     $index_hint   Index hint from get_events_index_hint(), or ''.
     * @return array<int, array>|false Event rows, or false on a database error.
     */
    protected function query_analytics_events_batch( $where_clause, $limit, $cursor, $index_hint = '' ) {

        global $wpdb;

        $woo_events_table = ( new WPDAI_Database_Interactor() )->events_table;

        $cursor_clause = '';
        if ( is_array( $cursor ) ) {
            $cursor_clause = $wpdb->prepare(
                ' AND ( date_created_gmt < %s OR ( date_created_gmt = %s AND ID < %d ) )',
                $cursor[0],
                $cursor[0],
                $cursor[1]
            );
        }

        $additional_data_types = implode( ',', array_map( function ( $type ) use ( $wpdb ) {
            return $wpdb->prepare( '%s', $type );
        }, self::EVENT_TYPES_WITH_ADDITIONAL_DATA ) );

        // Newest-first so data_table truncation (e.g. 500 sessions) keeps the most recent sessions.
        // Note: Table names are trusted (from WPDAI_Database_Interactor), where_clause uses $wpdb->prepare() internally
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $events_sql_query = $wpdb->prepare(
            "SELECT
            ID,
            session_id,
            date_created_gmt,
            event_type,
            event_quantity,
            event_value,
            product_id,
            variation_id,
            page_href,
            object_type,
            CASE WHEN event_type IN ($additional_data_types) THEN additional_data ELSE NULL END AS additional_data
            FROM $woo_events_table $index_hint
            WHERE 1=1
            $where_clause
            $cursor_clause
            ORDER BY date_created_gmt DESC, ID DESC
            LIMIT %d",
            $limit
        );

        $rows = $wpdb->get_results( $events_sql_query, 'ARRAY_A' );

        if ( $wpdb->last_error ) {
            wpdai_write_log( 'Error capturing analytics data from DB, dumping the error and query.', 'db_error' );
            wpdai_write_log( $wpdb->last_error, 'db_error' );
            wpdai_write_log( $wpdb->last_query, 'db_error' );
            return false;
        }

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Get the where clause for the analytics data query
     * 
     * @param WPDAI_Data_Warehouse $data_warehouse The data warehouse instance (required).
     * @return string The where clause for the analytics data query
     */
    public function get_analytics_where_clause( WPDAI_Data_Warehouse $data_warehouse ) {

        global $wpdb;
        $wpd_db                         = new WPDAI_Database_Interactor();
        $woo_events_table               = $wpd_db->events_table;
        $session_data_table             = $wpd_db->session_data_table;
        $filters                        = $data_warehouse->get_filter();
        $analytics_settings             = wpdai_get_analytics_settings();
        $engaged_sessions_only          = ( isset($analytics_settings['only_track_engaged_sessions']) ) ? intval($analytics_settings['only_track_engaged_sessions']) : 0;
        $session_id_filter              = $data_warehouse->get_data_filter('website_traffic', 'session_id');
        $event_type_filter              = $data_warehouse->get_data_filter('website_traffic', 'event_type');
        $session_contains_event_filter  = $data_warehouse->get_data_filter('website_traffic', 'session_contains_event');
        $device_type_filter             = $data_warehouse->get_data_filter('website_traffic', 'device_type');
        $event_page_url_filter          = $data_warehouse->get_data_filter('website_traffic', 'page_href_contains');
        $referral_url_contains_filter   = $data_warehouse->get_data_filter('website_traffic', 'referral_url_contains');
        $user_id_filter                 = $data_warehouse->get_data_filter('website_traffic', 'user_id');
        $ip_address_filter              = $data_warehouse->get_data_filter('website_traffic', 'ip_address');
        $product_id_filter              = $data_warehouse->get_data_filter('website_traffic', 'product_id');
        $query_parameter_values_filter  = $data_warehouse->get_data_filter('website_traffic', 'query_parameter_values');
        $where_clause = '';

        // Check for all time filter
        if ( isset($filters['date_preset']) && $filters['date_preset'] === 'all_time' ) {
            if ( isset($filters['date_from']) ) unset($filters['date_from']);
            if ( isset($filters['date_to']) ) unset($filters['date_to']);
        }

        // Filter Events By Date
        if ( isset($filters['date_from']) && isset($filters['date_to']) ) {
            // Ensure dates are in Y-m-d H:i:s format for proper timezone handling
            // If only date is provided (Y-m-d), add time component
            $date_from_local = $filters['date_from'];
            $date_to_local = $filters['date_to'];
            
            // If date_from doesn't have time, assume start of day (00:00:00)
            if ( strlen( $date_from_local ) === 10 ) {
                $date_from_local .= ' 00:00:00';
            }
            
            // If date_to doesn't have time, use start of NEXT day (00:00:00) to capture full day
            // This ensures we get all events up to 23:59:59 of the specified day in local time
            if ( strlen( $date_to_local ) === 10 ) {
                // Parse the date and add 1 day in local timezone
                $date_to_datetime_local = new DateTime( $date_to_local . ' 00:00:00', wp_timezone() );
                $date_to_datetime_local->modify( '+1 day' );
                $date_to_local = $date_to_datetime_local->format( 'Y-m-d H:i:s' );
            }
            
            // Convert local times to GMT for querying (data is stored in GMT)
            $date_from_gmt = get_gmt_from_date( $date_from_local );
            $date_to_gmt = get_gmt_from_date( $date_to_local );

            // Use prepared statements for safety
            $where_clause .= $wpdb->prepare( ' AND date_created_gmt >= %s', $date_from_gmt );
            $where_clause .= $wpdb->prepare( ' AND date_created_gmt < %s', $date_to_gmt ); // Use < instead of <= since date_to is start of next day
        }

        // Filter Events By Event Type
        if ( $event_type_filter  ) {

            $escaped_values = array_map( fn($val) => $wpdb->prepare('%s', $val), $event_type_filter );
            $in_clause = implode( ',', $escaped_values );

            $where_clause .= ' AND event_type IN (' . $in_clause . ')';
        }

        // Filter Events By Product ID
        if ( $product_id_filter  ) {

            $escaped_values = array_map( fn($val) => $wpdb->prepare('%d', $val), $product_id_filter );
            $in_clause = implode( ',', $escaped_values );

            $where_clause .= ' AND product_id IN (' . $in_clause . ')';
        }

        // Filter Sessions By IP Address
        if ( $ip_address_filter  ) {
    
            $escaped_values = array_map( fn($val) => $wpdb->prepare('%s', $val), $ip_address_filter );
            $in_clause = implode( ',', $escaped_values );

            $where_clause .= " AND session_id IN (
                SELECT DISTINCT session_id
                FROM $session_data_table
                WHERE ip_address IN ($in_clause)
            )";
        }

        // Filter Sessions By User ID
        if ( $user_id_filter  ) {

            $escaped_values = array_map( fn($val) => $wpdb->prepare('%d', $val), $user_id_filter );
            $in_clause = implode( ',', $escaped_values );

            $where_clause .= " AND session_id IN (
                SELECT DISTINCT session_id
                FROM $session_data_table
                WHERE user_id IN ($in_clause)
            )";
        }
        
        // Filter Sessions By Device Type
        if ( $device_type_filter ) {

            $escaped_values = array_map( fn($val) => $wpdb->prepare('%s', $val), $device_type_filter );
            $in_clause = implode( ',', $escaped_values );

            $where_clause .= " AND session_id IN (
                SELECT DISTINCT session_id
                FROM $session_data_table
                WHERE device_category IN ($in_clause)
            )";

        }

        // Filter Sessions By Session ID
        if ( $session_id_filter  ) {

            $escaped_values = array_map( fn($val) => $wpdb->prepare('%s', $val), $session_id_filter );
            $in_clause = implode( ',', $escaped_values );

            $where_clause .= ' AND session_id IN (' . $in_clause . ')';
        }

        // Filter Events By Query Parameter Key-Value Pairs
        if ( $query_parameter_values_filter && is_array($query_parameter_values_filter) ) {
            
            $like_conditions = [];
            
            foreach ( $query_parameter_values_filter as $filter_pair ) {
                // Ensure filter pair has both key and value
                if ( ! isset($filter_pair['key']) || ! isset($filter_pair['value']) ) continue;
                
                // Urlencode replaces spaces and +s with encoded version, to match what's in the DB
                $filter_key = urlencode($filter_pair['key']);
                $filter_value = urlencode($filter_pair['value']);
                
                // The landing_page field stores encoded URLs
                $search_pattern = $filter_key . '=' . $filter_value;
                
                // Add LIKE condition for this key-value pair
                $like_conditions[] = $wpdb->prepare( 
                    "landing_page LIKE %s", 
                    '%' . $wpdb->esc_like( $search_pattern ) . '%' 
                );
            }
            
            // If we have any conditions, add them to the WHERE clause with OR logic
            if ( ! empty( $like_conditions ) ) {
                $where_clause .= " AND session_id IN (
                    SELECT DISTINCT session_id
                    FROM $session_data_table
                    WHERE " . implode( ' OR ', $like_conditions ) . "
                )";
            }
        }

        // Filter Events By Event Page HREF Containing
        if ( $event_page_url_filter ) {

            $like_clauses = array_map( function( $value ) use ( $wpdb ) {
                // Escape and safely format each LIKE comparison
                return $wpdb->prepare( "page_href LIKE %s", '%' . $wpdb->esc_like( $value ) . '%' );
            }, $event_page_url_filter );
        
            $where_clause .= ' AND (' . implode( ' OR ', $like_clauses ) . ')';
        }

        // Filter Sessions By Referral URL Containing
        if ( $referral_url_contains_filter ) {

            $like_clauses = array_map( function( $value ) use ( $wpdb ) {
                // Escape and safely format each LIKE comparison
                return $wpdb->prepare( "referral_url LIKE %s", '%' . $wpdb->esc_like( $value ) . '%' );
            }, $referral_url_contains_filter );
        
            $where_clause .= " AND session_id IN (
                SELECT DISTINCT session_id
                FROM $session_data_table
                WHERE (" . implode( ' OR ', $like_clauses ) . ")
            )";
        }

        // Filter Events By Sessions That Contain Particular Events
        if ( $session_contains_event_filter ) {

            $conditions = [];

            // --- Handle normal event types ---
            $normal_events = array_filter(
                (array) $session_contains_event_filter,
                fn($event) => $event !== 'product_page_view'
            );

            if ( ! empty( $normal_events ) ) {
                // Escape each value properly
                $escaped_values = array_map( fn($val) => $wpdb->prepare('%s', $val), $normal_events );
                $in_clause = implode( ',', $escaped_values );

                $conditions[] = "contains_event.event_type IN ($in_clause)";
            }

            // --- Handle the special case for product_page_view ---
            if ( in_array( 'product_page_view', (array) $session_contains_event_filter, true ) ) {
                $conditions[] = "( contains_event.event_type = 'page_view' AND contains_event.object_type = 'product' )";
            }

            // --- A session matches when any of its events (at any time) matches. Looked up per session
            // with the session_id index, rather than listing every matching session in the table. ---
            if ( ! empty( $conditions ) ) {
                $where_clause .= " AND EXISTS (
                    SELECT 1
                    FROM $woo_events_table AS contains_event
                    WHERE contains_event.session_id = $woo_events_table.session_id
                    AND ( " . implode( ' OR ', $conditions ) . " )
                )";
            }
        }

        // Filter Sessions By Traffic Type, once every session has a stored traffic source. Until then
        // fetch_data() filters in PHP. Sessions with no session_data row count as Direct and only exist
        // in PHP, so a filter that includes Direct also stays in PHP.
        $traffic_type_filter = $data_warehouse->get_data_filter( 'website_traffic', 'traffic_source' );
        if ( $traffic_type_filter && class_exists( 'WPDAI_Traffic_Source_Backfill' ) && WPDAI_Traffic_Source_Backfill::stored_values_usable() ) {

            $traffic_sources = array_values( array_filter( array_map( 'strval', (array) $traffic_type_filter ) ) );

            if ( ! empty( $traffic_sources ) && ! in_array( 'Direct', $traffic_sources, true ) ) {
                $escaped_values = array_map( fn($val) => $wpdb->prepare('%s', $val), $traffic_sources );
                $in_clause = implode( ',', $escaped_values );

                $where_clause .= " AND session_id IN (
                    SELECT session_id
                    FROM $session_data_table
                    WHERE traffic_source IN ($in_clause)
                )";
            }
        }

        // Filter Out Unengaged Sessions
        if ( $engaged_sessions_only ) {
            $where_clause .= " AND session_id IN (
                SELECT DISTINCT session_id
                FROM $session_data_table
                WHERE engaged_session = 1
                OR date_created_gmt != date_updated_gmt
            )";
        }

        // Return the where clause
        return $where_clause;

    }

    /**
     * Get the total count of analytics records for the current warehouse filters.
     *
     * Used by fetch_data() for batching and by the warehouse for public API.
     *
     * @since 5.0.0
     * @param WPDAI_Data_Warehouse $data_warehouse The data warehouse instance (filters, etc.).
     * @return int|false Total count of records or false on error.
     */
    public function get_analytics_event_count( WPDAI_Data_Warehouse $data_warehouse ) {
        global $wpdb;

        $wpd_db           = new WPDAI_Database_Interactor();
        $woo_events_table = $wpd_db->events_table;
        $where_clause     = $this->get_analytics_where_clause( $data_warehouse );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from trusted source.
        $count_sql_query  = "SELECT COUNT(*) FROM $woo_events_table WHERE 1=1 $where_clause";
        $total_count      = (int) $wpdb->get_var( $count_sql_query );

        if ( $wpdb->last_error ) {
            wpdai_write_log( __( 'Error getting analytics event count from DB, dumping the error and query.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'db_error' );
            wpdai_write_log( $wpdb->last_error, 'db_error' );
            wpdai_write_log( $wpdb->last_query, 'db_error' );
            return false;
        }

        return $total_count;
    }

    /**
     * Get the total count of sessions for the current warehouse filters.
     *
     * Counts distinct sessions from the events table that match the filters.
     *
     * @since 5.0.0
     * @param WPDAI_Data_Warehouse $data_warehouse The data warehouse instance (filters, etc.).
     * @return int|false Total count of sessions or false on error.
     */
    public function get_analytics_session_count( WPDAI_Data_Warehouse $data_warehouse ) {
        global $wpdb;

        $wpd_db           = new WPDAI_Database_Interactor();
        $woo_events_table = $wpd_db->events_table;
        $where_clause     = $this->get_analytics_where_clause( $data_warehouse );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from trusted source.
        $count_sql_query  = "SELECT COUNT(DISTINCT session_id) FROM $woo_events_table WHERE 1=1 $where_clause";
        $total_count      = (int) $wpdb->get_var( $count_sql_query );

        if ( $wpdb->last_error ) {
            wpdai_write_log( __( 'Error getting analytics session count from DB, dumping the error and query.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'db_error' );
            wpdai_write_log( $wpdb->last_error, 'db_error' );
            wpdai_write_log( $wpdb->last_query, 'db_error' );
            return false;
        }

        return $total_count;
    }

}

// Self-register when file is loaded.
new WPDAI_Analytics_Data_Source();
