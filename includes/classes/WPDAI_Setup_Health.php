<?php
/**
 * WPDAI_Setup_Health Class
 *
 * Checks the inputs that decide whether profit figures can be trusted
 * (product costs, payment fees, shipping costs, ad connections, tracking,
 * expenses) and shows them as a checklist on the Dashboard. When products
 * sold recently have no cost price, a banner on profit reports says so.
 *
 * @package Alpha Insights
 * @since 6.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Setup_Health {

	/**
	 * Transient holding the product cost coverage figures.
	 */
	const COST_COVERAGE_TRANSIENT = 'wpd_ai_setup_health_cost_coverage_v1';

	/**
	 * Days of sales the product cost check looks at.
	 */
	const COST_COVERAGE_DAYS = 30;

	/**
	 * Whether the coverage transient was already cleared this request.
	 *
	 * @var bool
	 */
	private static $coverage_cleared = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'added_post_meta', array( __CLASS__, 'maybe_clear_cost_coverage' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'maybe_clear_cost_coverage' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'maybe_clear_cost_coverage' ), 10, 3 );
		add_filter( 'wpd_ai_save_settings', array( __CLASS__, 'clear_cost_coverage_on_settings_save' ), 99 );
		add_action( 'wp_ajax_wpd_setup_health_dismiss', array( __CLASS__, 'ajax_dismiss' ) );
		add_action( 'wp_ajax_wpd_setup_health_restore', array( __CLASS__, 'ajax_restore_all' ) );
		add_action( 'wp_ajax_wpd_missing_costs_banner_dismiss', array( __CLASS__, 'ajax_dismiss_missing_costs_banner' ) );
	}

	/**
	 * Meta keys that give a product its own cost price.
	 *
	 * @return string[]
	 */
	public static function get_cost_meta_keys() {
		$default_keys = apply_filters(
			'wpd_ai_default_product_cost_price_meta_keys',
			array( '_cogs_total_value', '_wc_cog_cost', '_alg_wc_cog_cost', '_purchase_price', '_cost_of_goods' )
		);
		$keys = array_merge( array( '_wpd_ai_product_cost' ), is_array( $default_keys ) ? $default_keys : array() );
		return array_values( array_unique( array_filter( array_map( 'strval', $keys ) ) ) );
	}

	/**
	 * Clear the coverage figures when a product cost changes.
	 *
	 * @param int    $meta_id   Meta ID (unused).
	 * @param int    $object_id Post ID (unused).
	 * @param string $meta_key  Meta key.
	 * @return void
	 */
	public static function maybe_clear_cost_coverage( $meta_id, $object_id, $meta_key ) {
		if ( self::$coverage_cleared || ! is_string( $meta_key ) ) {
			return;
		}
		if ( in_array( $meta_key, self::get_cost_meta_keys(), true ) ) {
			delete_transient( self::COST_COVERAGE_TRANSIENT );
			self::$coverage_cleared = true;
		}
	}

	/**
	 * Clear the coverage figures when settings save (the default cost may have changed).
	 *
	 * @param array $saved Saved settings.
	 * @return array
	 */
	public static function clear_cost_coverage_on_settings_save( $saved ) {
		delete_transient( self::COST_COVERAGE_TRANSIENT );
		return $saved;
	}

	/**
	 * How many products sold recently have their own cost price.
	 *
	 * Counts each product or variation sold in the last 30 days once. A
	 * variation counts as costed if it or its parent has a cost.
	 *
	 * @return array{sold: int, missing: int, days: int}|null Null when it can't be worked out.
	 */
	public static function get_cost_coverage() {

		$cached = get_transient( self::COST_COVERAGE_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		$lookup_table = $wpdb->prefix . 'wc_order_product_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Result cached in a transient.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lookup_table ) ) !== $lookup_table ) {
			return null;
		}

		$keys         = self::get_cost_meta_keys();
		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$since        = gmdate( 'Y-m-d H:i:s', time() - self::COST_COVERAGE_DAYS * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from the prefix; values are prepared.
		$sql = $wpdb->prepare(
			"SELECT COUNT(*) AS sold,
				SUM( CASE WHEN own_cost.post_id IS NULL AND parent_cost.post_id IS NULL THEN 1 ELSE 0 END ) AS missing
			FROM (
				SELECT DISTINCT IF( variation_id > 0, variation_id, product_id ) AS item_id, product_id AS parent_id
				FROM {$lookup_table}
				WHERE date_created >= %s AND product_id > 0
			) AS sold_items
			LEFT JOIN (
				SELECT DISTINCT post_id FROM {$wpdb->postmeta}
				WHERE meta_key IN ( {$placeholders} ) AND meta_value <> '' AND meta_value <> '0'
			) AS own_cost ON own_cost.post_id = sold_items.item_id
			LEFT JOIN (
				SELECT DISTINCT post_id FROM {$wpdb->postmeta}
				WHERE meta_key IN ( {$placeholders} ) AND meta_value <> '' AND meta_value <> '0'
			) AS parent_cost ON parent_cost.post_id = sold_items.parent_id AND sold_items.parent_id <> sold_items.item_id",
			array_merge( array( $since ), $keys, $keys )
		);
		// phpcs:enable

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above, cached below.
		$row = $wpdb->get_row( $sql, ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}

		$coverage = array(
			'sold'    => (int) $row['sold'],
			'missing' => (int) $row['missing'],
			'days'    => self::COST_COVERAGE_DAYS,
		);

		set_transient( self::COST_COVERAGE_TRANSIENT, $coverage, 6 * HOUR_IN_SECONDS );

		return $coverage;

	}

	/**
	 * Default cost price setting, as a percentage of the product price.
	 *
	 * @return float
	 */
	private static function get_default_cost_percent() {
		$defaults = get_option( 'wpd_ai_cost_defaults', array() );
		return isset( $defaults['default_product_cost_percent'] ) ? (float) $defaults['default_product_cost_percent'] : 0.0;
	}

	/**
	 * Build the checklist.
	 *
	 * Each check: key, status (good|warning|todo), title, detail, action_label, action_url.
	 *
	 * @return array[]
	 */
	public static function get_checks() {

		$checks    = array();
		$is_pro    = defined( 'WPD_AI_PRO' ) && WPD_AI_PRO;
		$costs_url = admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=costs' );

		// 1. Product costs
		$coverage        = self::get_cost_coverage();
		$default_percent = self::get_default_cost_percent();
		$cogs_url        = admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$cost_of_goods_slug );
		if ( null === $coverage ) {
			$checks[] = array(
				'key'          => 'product_costs',
				'status'       => 'warning',
				'title'        => __( 'Product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'detail'       => __( 'We could not check your product costs. Make sure every product you sell has a cost price.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_label' => __( 'Open Cost Of Goods', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_url'   => $cogs_url,
			);
		} elseif ( 0 === $coverage['sold'] ) {
			$checks[] = array(
				'key'          => 'product_costs',
				'status'       => 'good',
				'title'        => __( 'Product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				/* translators: %d: number of days */
				'detail'       => sprintf( __( 'No products sold in the last %d days to check.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $coverage['days'] ),
				'action_label' => __( 'Open Cost Of Goods', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_url'   => $cogs_url,
			);
		} elseif ( 0 === $coverage['missing'] ) {
			$checks[] = array(
				'key'          => 'product_costs',
				'status'       => 'good',
				'title'        => __( 'Product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				/* translators: 1: number of products, 2: number of days */
				'detail'       => sprintf( _n( 'The %1$d product sold in the last %2$d days has a cost price.', 'All %1$d products sold in the last %2$d days have a cost price.', $coverage['sold'], 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $coverage['sold'], $coverage['days'] ),
				'action_label' => '',
				'action_url'   => '',
			);
		} else {
			if ( $default_percent > 0 ) {
				/* translators: 1: products missing a cost, 2: products sold, 3: days, 4: default cost percent */
				$detail = sprintf( __( '%1$d of %2$d products sold in the last %3$d days have no cost price, so they use your default of %4$s%% of the price. Profit for them is an estimate.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $coverage['missing'], $coverage['sold'], $coverage['days'], wc_format_localized_decimal( $default_percent ) );
			} else {
				/* translators: 1: products missing a cost, 2: products sold, 3: days */
				$detail = sprintf( __( '%1$d of %2$d products sold in the last %3$d days have no cost price, so their profit is overstated.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $coverage['missing'], $coverage['sold'], $coverage['days'] );
			}
			$checks[] = array(
				'key'          => 'product_costs',
				'status'       => $default_percent > 0 ? 'warning' : 'todo',
				'title'        => __( 'Product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'detail'       => $detail,
				'action_label' => __( 'Add product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_url'   => $cogs_url,
			);
		}

		// 2. Payment fees
		$gateway_fees = function_exists( 'wpdai_get_payment_gateway_cost_settings' ) ? wpdai_get_payment_gateway_cost_settings() : array();
		$has_fees     = false;
		foreach ( (array) $gateway_fees as $fee ) {
			if ( ! empty( $fee['percent_of_sales'] ) || ! empty( $fee['static_fee'] ) ) {
				$has_fees = true;
				break;
			}
		}
		$checks[] = array(
			'key'          => 'payment_fees',
			'status'       => $has_fees ? 'good' : 'todo',
			'title'        => __( 'Payment fees', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'detail'       => $has_fees
				? __( 'Payment gateway fees are set up.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
				: __( 'No payment fees are set. Fees reported by Stripe and PayPal are read from each order; add the rest so profit includes them.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'action_label' => $has_fees ? '' : __( 'Set payment fees', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'action_url'   => $has_fees ? '' : $costs_url,
		);

		// 3. Shipping costs
		$shipping_costs = function_exists( 'wpdai_get_shipping_cost_settings' ) ? wpdai_get_shipping_cost_settings() : array();
		$has_shipping   = false;
		foreach ( (array) $shipping_costs as $cost ) {
			if ( ! empty( $cost['percent_of_order_value'] ) || ! empty( $cost['percent_of_shipping_charged'] ) || ! empty( $cost['static_fee'] ) ) {
				$has_shipping = true;
				break;
			}
		}
		$shipping_synced = ( class_exists( 'WPDAI_ShipStation' ) && WPDAI_ShipStation::get_instance()->is_configured() )
			|| ( class_exists( 'WPDAI_StarShipIt' ) && WPDAI_StarShipIt::get_instance()->is_configured() );
		$checks[] = array(
			'key'          => 'shipping_costs',
			'status'       => ( $has_shipping || $shipping_synced ) ? 'good' : 'warning',
			'title'        => __( 'Shipping costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'detail'       => ( $has_shipping || $shipping_synced )
				? __( 'Shipping costs are set up.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
				: __( 'No shipping costs are set, so what you pay your carrier is not in your profit.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'action_label' => ( $has_shipping || $shipping_synced ) ? '' : __( 'Set shipping costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'action_url'   => ( $has_shipping || $shipping_synced ) ? '' : $costs_url,
		);

		// 4. Ad platforms (Pro, when the module is on)
		if ( $is_pro && wpdai_is_module_enabled( 'meta_ads' ) && class_exists( 'WPDAI_Facebook_Auth' ) ) {
			$status = ( new WPDAI_Facebook_Auth() )->get_connection_status();
			$state  = isset( $status['health_state'] ) ? $status['health_state'] : 'not_connected';
			if ( 'ok' === $state ) {
				$checks[] = self::connection_check( 'meta_ads', 'good', __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Connected. Ad spend is included in your profit.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), '', '' );
			} elseif ( 'expiring' === $state ) {
				$checks[] = self::connection_check( 'meta_ads', 'warning', __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Your Meta connection expires soon. Reconnect to keep ad spend up to date.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Reconnect', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), wpdai_admin_page_url( 'settings-facebook' ) );
			} elseif ( in_array( $state, array( 'expired', 'invalid' ), true ) ) {
				$checks[] = self::connection_check( 'meta_ads', 'todo', __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Your Meta connection has stopped working, so recent ad spend is missing.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Reconnect', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), wpdai_admin_page_url( 'settings-facebook' ) );
			} else {
				$checks[] = self::connection_check( 'meta_ads', 'warning', __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Not connected. Connect it if you run Facebook or Instagram ads, or turn the module off.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Connect Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), wpdai_admin_page_url( 'settings-facebook' ) );
			}
		}

		if ( $is_pro && wpdai_is_module_enabled( 'google_ads' ) && class_exists( 'WPDAI_Google_Ads_Auth' ) ) {
			$status    = ( new WPDAI_Google_Ads_Auth() )->get_connection_status();
			$connected = ! empty( $status['is_connected'] );
			$checks[]  = $connected
				? self::connection_check( 'google_ads', 'good', __( 'Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Connected. Ad spend is included in your profit.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), '', '' )
				: self::connection_check( 'google_ads', 'warning', __( 'Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Not connected. Connect it if you run Google ads, or turn the module off.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Connect Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), wpdai_admin_page_url( 'settings-google-ads' ) );
		}

		// 5. Website tracking
		$analytics = function_exists( 'wpdai_get_analytics_settings' ) ? wpdai_get_analytics_settings() : array();
		$tracking  = ! empty( $analytics['enable_woocommerce_analytics'] );
		$checks[]  = array(
			'key'          => 'tracking',
			'status'       => $tracking ? 'good' : 'warning',
			'title'        => __( 'Website tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'detail'       => $tracking
				? __( 'Tracking is on, so traffic and attribution reports are filling up.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
				: __( 'Tracking is off, so Website and Marketing reports stay empty.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'action_label' => $tracking ? '' : __( 'Turn on tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'action_url'   => $tracking ? '' : admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=tracking' ),
		);

		// 6. Operating expenses (Pro)
		if ( $is_pro && post_type_exists( 'expense' ) ) {
			$recent_expense = get_posts(
				array(
					'post_type'      => 'expense',
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'date_query'     => array( array( 'after' => '90 days ago' ) ),
				)
			);
			$checks[] = array(
				'key'          => 'expenses',
				'status'       => $recent_expense ? 'good' : 'warning',
				'title'        => __( 'Operating expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'detail'       => $recent_expense
					? __( 'Expenses are being recorded, so net profit includes them.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
					: __( 'No expenses added in the last 90 days. Add rent, software and wages to see net profit.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_label' => $recent_expense ? '' : __( 'Add expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_url'   => $recent_expense ? '' : admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$manage_expenses_slug . '&subpage=add-expense' ),
			);
		}

		return apply_filters( 'wpd_ai_setup_health_checks', $checks );

	}

	/**
	 * Why a report data source may be empty, for widget empty states.
	 *
	 * Keyed by report entity. Only sources with a known problem are listed.
	 *
	 * @since 6.0.0
	 * @return array<string, array{message: string, action_label: string, action_url: string}>
	 */
	public static function get_data_source_status() {

		$status  = array();
		$modules = admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=integrations' );

		if ( defined( 'WPD_AI_PRO' ) && WPD_AI_PRO ) {

			if ( ! wpdai_is_module_enabled( 'meta_ads' ) ) {
				$status['facebook_campaigns'] = array(
					'message'      => __( 'The Meta Ads module is off, so there is no Meta data.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_label' => __( 'Turn on in Modules', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_url'   => $modules,
				);
			} elseif ( class_exists( 'WPDAI_Facebook_Auth' ) ) {
				$meta  = ( new WPDAI_Facebook_Auth() )->get_connection_status();
				$state = isset( $meta['health_state'] ) ? $meta['health_state'] : 'not_connected';
				if ( ! in_array( $state, array( 'ok', 'expiring' ), true ) ) {
					$status['facebook_campaigns'] = array(
						'message'      => in_array( $state, array( 'expired', 'invalid' ), true )
							? __( 'Your Meta Ads connection has stopped working, so recent data is missing.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
							: __( 'Meta Ads is not connected yet.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_label' => __( 'Connect Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => wpdai_admin_page_url( 'settings-facebook' ),
					);
				}
			}

			if ( ! wpdai_is_module_enabled( 'google_ads' ) ) {
				$status['google_campaigns'] = array(
					'message'      => __( 'The Google Ads module is off, so there is no Google Ads data.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_label' => __( 'Turn on in Modules', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'action_url'   => $modules,
				);
			} elseif ( class_exists( 'WPDAI_Google_Ads_Auth' ) ) {
				$google = ( new WPDAI_Google_Ads_Auth() )->get_connection_status();
				if ( empty( $google['is_connected'] ) ) {
					$status['google_campaigns'] = array(
						'message'      => __( 'Google Ads is not connected yet.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_label' => __( 'Connect Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
						'action_url'   => wpdai_admin_page_url( 'settings-google-ads' ),
					);
				}
			}

		}

		$analytics = function_exists( 'wpdai_get_analytics_settings' ) ? wpdai_get_analytics_settings() : array();
		if ( empty( $analytics['enable_woocommerce_analytics'] ) ) {
			$status['analytics'] = array(
				'message'      => __( 'Website tracking is off, so no visits or sessions are recorded.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_label' => __( 'Turn on tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'action_url'   => admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$settings_slug . '&subpage=tracking' ),
			);
		}

		return apply_filters( 'wpd_ai_data_source_status', $status );

	}

	/**
	 * Build an ad connection check row.
	 *
	 * @param string $key          Check key.
	 * @param string $status       good|warning|todo.
	 * @param string $title        Title.
	 * @param string $detail       Detail text.
	 * @param string $action_label Button label.
	 * @param string $action_url   Button URL.
	 * @return array
	 */
	private static function connection_check( $key, $status, $title, $detail, $action_label, $action_url ) {
		return compact( 'key', 'status', 'title', 'detail', 'action_label', 'action_url' );
	}

	/**
	 * User meta key holding the checks this user dismissed, as check key => status when dismissed.
	 */
	const DISMISSED_META = 'wpd_ai_setup_health_dismissed';

	/**
	 * User meta: how many products were missing a cost when the missing costs banner was dismissed.
	 */
	const BANNER_DISMISSED_META = 'wpd_ai_missing_costs_banner_dismissed';

	/**
	 * Checks the current user dismissed.
	 *
	 * @return array Check key => status at the time it was dismissed.
	 */
	public static function get_dismissed() {
		$dismissed = get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
		return is_array( $dismissed ) ? $dismissed : array();
	}

	/**
	 * Whether a check is dismissed. A dismissed check comes back when its status changes.
	 *
	 * @param array $check     Check from get_checks().
	 * @param array $dismissed From get_dismissed().
	 * @return bool
	 */
	public static function is_dismissed( $check, $dismissed ) {
		return isset( $dismissed[ $check['key'] ] ) && $dismissed[ $check['key'] ] === $check['status'];
	}

	/**
	 * AJAX: dismiss one check, dismiss all, or show dismissed checks again. Returns the new card HTML.
	 *
	 * @return void
	 */
	public static function ajax_dismiss() {

		if ( ! function_exists( 'wpdai_verify_ajax_request' ) || ! wpdai_verify_ajax_request() ) {
			return;
		}

		$mode      = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		$key       = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$checks    = self::get_checks();
		$dismissed = self::get_dismissed();

		if ( 'one' === $mode ) {
			foreach ( $checks as $check ) {
				if ( $check['key'] === $key ) {
					$dismissed[ $key ] = $check['status'];
				}
			}
		} elseif ( 'all' === $mode ) {
			foreach ( $checks as $check ) {
				$dismissed[ $check['key'] ] = $check['status'];
			}
		} elseif ( 'restore' === $mode ) {
			$dismissed = array();
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
		}

		if ( empty( $dismissed ) ) {
			delete_user_meta( get_current_user_id(), self::DISMISSED_META );
		} else {
			update_user_meta( get_current_user_id(), self::DISMISSED_META, $dismissed );
		}

		wp_send_json_success( array( 'html' => self::get_dashboard_card_html( $checks ) ) );

	}

	/**
	 * AJAX (Settings > Tools): show every dismissed Setup health item again.
	 *
	 * @return void
	 */
	public static function ajax_restore_all() {

		if ( ! function_exists( 'wpdai_verify_ajax_request' ) || ! wpdai_verify_ajax_request() ) {
			return;
		}

		delete_user_meta( get_current_user_id(), self::DISMISSED_META );
		delete_user_meta( get_current_user_id(), self::BANNER_DISMISSED_META );

		wp_send_json(
			array(
				'success' => true,
				'message' => __( 'Setup health and the missing product costs notice are showing again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			)
		);

	}

	/**
	 * Output the checklist card for the Dashboard.
	 *
	 * @return void
	 */
	public static function render_dashboard_card() {
		echo self::get_dashboard_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped when built.
		self::render_card_script();
	}

	/**
	 * HTML for the checklist card. Empty when there are no checks or the user dismissed them all.
	 *
	 * @param array|null $checks Checks, or null to load them.
	 * @return string
	 */
	public static function get_dashboard_card_html( $checks = null ) {

		if ( null === $checks ) {
			$checks = self::get_checks();
		}
		if ( empty( $checks ) ) {
			return '';
		}

		$dismissed     = self::get_dismissed();
		$visible       = array();
		$hidden_count  = 0;
		foreach ( $checks as $check ) {
			if ( self::is_dismissed( $check, $dismissed ) ) {
				$hidden_count++;
			} else {
				$visible[] = $check;
			}
		}

		if ( empty( $visible ) ) {
			return '';
		}

		$total = count( $checks );
		$todo  = count( array_filter( $visible, function( $check ) { return 'good' !== $check['status']; } ) );
		$done  = $total - $todo;
		$open  = $todo > 0;
		$x_svg = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

		ob_start();
		?>
		<div class="wpd-setup-health<?php echo $open ? '' : ' wpd-setup-health-complete'; ?>" id="wpd-setup-health" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( WPD_AI_AJAX_NONCE_ACTION ) ); ?>">
			<details>
				<summary class="wpd-setup-health-header">
					<span class="wpd-setup-health-title"><?php esc_html_e( 'Setup health', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
					<span class="wpd-setup-health-score">
						<?php
						/* translators: 1: checks done, 2: total checks */
						echo esc_html( sprintf( __( '%1$d of %2$d done', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $done, $total ) );
						?>
					</span>
					<span class="wpd-setup-health-bar" aria-hidden="true"><span style="width: <?php echo esc_attr( (string) round( $done / $total * 100 ) ); ?>%;"></span></span>
					<span class="wpd-setup-health-summary">
						<?php
						echo $open
							? esc_html(
								sprintf(
									/* translators: %d: number of setup items still to do */
									_n( '%d item could make your profit figures more accurate. Click to see it.', '%d items could make your profit figures more accurate. Click to see them.', $todo, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
									$todo
								)
							)
							: esc_html__( 'Everything that feeds your profit figures is set up.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
						?>
					</span>
				</summary>
				<ul class="wpd-setup-health-list">
					<?php foreach ( $visible as $check ) : ?>
						<li class="wpd-setup-health-item wpd-setup-health-<?php echo esc_attr( $check['status'] ); ?>">
							<span class="wpd-setup-health-icon" aria-hidden="true"></span>
							<span class="screen-reader-text">
								<?php
								echo esc_html(
									'good' === $check['status'] ? __( 'Done:', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' )
									: ( 'todo' === $check['status'] ? __( 'Needs attention:', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'Check:', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) )
								);
								?>
							</span>
							<span class="wpd-setup-health-text">
								<strong><?php echo esc_html( $check['title'] ); ?></strong>
								<span><?php echo esc_html( $check['detail'] ); ?></span>
							</span>
							<?php if ( ! empty( $check['action_url'] ) ) : ?>
								<a class="button <?php echo 'todo' === $check['status'] ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $check['action_url'] ); ?>"><?php echo esc_html( $check['action_label'] ); ?></a>
							<?php endif; ?>
							<button type="button" class="wpd-setup-health-dismiss" data-wpd-setup-health="one" data-key="<?php echo esc_attr( $check['key'] ); ?>" title="<?php esc_attr_e( 'Dismiss', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: setup item title */ __( 'Dismiss %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $check['title'] ) ); ?>"><?php echo $x_svg; // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG. ?></button>
						</li>
					<?php endforeach; ?>
				</ul>
				<div class="wpd-setup-health-footer">
					<?php if ( $hidden_count > 0 ) : ?>
						<button type="button" class="button-link" data-wpd-setup-health="restore">
							<?php
							/* translators: %d: number of dismissed setup items */
							echo esc_html( sprintf( _n( 'Show %d dismissed item', 'Show %d dismissed items', $hidden_count, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $hidden_count ) );
							?>
						</button>
					<?php endif; ?>
					<button type="button" class="button-link wpd-setup-health-dismiss-all" data-wpd-setup-health="all"><?php esc_html_e( 'Dismiss all', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
				</div>
			</details>
		</div>
		<?php
		return ob_get_clean();

	}

	/**
	 * Script for the dismiss buttons: saves without reloading the page and swaps in the new card.
	 *
	 * @return void
	 */
	private static function render_card_script() {
		?>
		<script>
		( function () {
			document.addEventListener( 'click', function ( event ) {
				var button = event.target.closest( '[data-wpd-setup-health]' );
				if ( ! button ) {
					return;
				}
				var card = button.closest( '#wpd-setup-health' );
				if ( ! card || button.disabled ) {
					return;
				}
				event.preventDefault();

				var mode = button.getAttribute( 'data-wpd-setup-health' );
				var item = button.closest( '.wpd-setup-health-item' );
				button.disabled = true;
				if ( item ) {
					item.classList.add( 'is-dismissing' );
				} else if ( 'all' === mode ) {
					card.classList.add( 'is-dismissing' );
				}

				var body = new URLSearchParams();
				body.append( 'action', 'wpd_setup_health_dismiss' );
				body.append( 'nonce', card.getAttribute( 'data-nonce' ) );
				body.append( 'mode', mode );
				body.append( 'key', button.getAttribute( 'data-key' ) || '' );

				fetch( card.getAttribute( 'data-ajax-url' ), { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( response ) { return response.json(); } )
					.then( function ( response ) {
						if ( ! response || ! response.success ) {
							throw new Error( 'failed' );
						}
						var wasOpen = card.querySelector( 'details' ) && card.querySelector( 'details' ).open;
						var holder = document.createElement( 'div' );
						holder.innerHTML = response.data.html || '';
						var next = holder.firstElementChild;
						if ( ! next ) {
							card.remove();
							return;
						}
						if ( wasOpen && next.querySelector( 'details' ) ) {
							next.querySelector( 'details' ).open = true;
						}
						card.replaceWith( next );
					} )
					.catch( function () {
						button.disabled = false;
						card.classList.remove( 'is-dismissing' );
						if ( item ) {
							item.classList.remove( 'is-dismissing' );
						}
					} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Output a banner on profit reports when products sold recently have no cost.
	 *
	 * @return void
	 */
	public static function render_missing_costs_banner() {

		$coverage = self::get_cost_coverage();
		if ( ! $coverage || $coverage['missing'] < 1 ) {
			return;
		}

		// Dismissed: stay hidden until more products are missing a cost than when it was dismissed.
		$dismissed_at = get_user_meta( get_current_user_id(), self::BANNER_DISMISSED_META, true );
		if ( '' !== $dismissed_at && (int) $coverage['missing'] <= (int) $dismissed_at ) {
			return;
		}

		$default_percent = self::get_default_cost_percent();
		if ( $default_percent > 0 ) {
			/* translators: 1: products missing a cost, 2: products sold, 3: days, 4: default cost percent */
			$message = sprintf( __( 'Profit includes estimates: %1$d of %2$d products sold in the last %3$d days have no cost price and use your default of %4$s%% of the price.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $coverage['missing'], $coverage['sold'], $coverage['days'], wc_format_localized_decimal( $default_percent ) );
		} else {
			/* translators: 1: products missing a cost, 2: products sold, 3: days */
			$message = sprintf( __( 'Profit may be overstated: %1$d of %2$d products sold in the last %3$d days have no cost price.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $coverage['missing'], $coverage['sold'], $coverage['days'] );
		}

		?>
		<div class="wpd-missing-costs-banner<?php echo $default_percent > 0 ? ' is-estimate' : ''; ?>" role="status">
			<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			<span class="wpd-missing-costs-text"><?php echo esc_html( $message ); ?></span>
			<a class="wpd-missing-costs-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$cost_of_goods_slug ) ); ?>"><?php esc_html_e( 'Add product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?> &rarr;</a>
			<button type="button" class="wpd-missing-costs-dismiss" aria-label="<?php esc_attr_e( 'Dismiss this notice', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>" title="<?php esc_attr_e( 'Dismiss. It comes back if more products are missing a cost.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( WPD_AI_AJAX_NONCE_ACTION ) ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
			</button>
		</div>
		<script>
		( function () {
			var button = document.currentScript && document.currentScript.previousElementSibling && document.currentScript.previousElementSibling.querySelector( '.wpd-missing-costs-dismiss' );
			if ( ! button ) {
				return;
			}
			button.addEventListener( 'click', function () {
				var banner = button.closest( '.wpd-missing-costs-banner' );
				banner.style.display = 'none';
				var body = new URLSearchParams( { action: 'wpd_missing_costs_banner_dismiss', nonce: button.getAttribute( 'data-nonce' ) } );
				fetch( button.getAttribute( 'data-ajax-url' ), { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( response ) { return response.json(); } )
					.then( function ( json ) { if ( ! json || ! json.success ) { banner.style.display = ''; } } )
					.catch( function () { banner.style.display = ''; } );
			} );
		} )();
		</script>
		<?php

	}

	/**
	 * AJAX: hide the missing product costs banner for this user.
	 *
	 * Stores how many products were missing a cost, so the banner returns if that number grows.
	 *
	 * @since 6.0.0
	 * @return void
	 */
	public static function ajax_dismiss_missing_costs_banner() {

		if ( ! function_exists( 'wpdai_verify_ajax_request' ) || ! wpdai_verify_ajax_request() ) {
			return;
		}

		$coverage = self::get_cost_coverage();
		update_user_meta( get_current_user_id(), self::BANNER_DISMISSED_META, $coverage ? (int) $coverage['missing'] : 0 );

		wp_send_json_success();

	}

	/**
	 * Whether a report shows profit, so the missing costs banner belongs on it.
	 *
	 * @param string|null $dashboard_id Report slug.
	 * @return bool
	 */
	public static function is_profit_report( $dashboard_id ) {
		if ( ! $dashboard_id ) {
			return false;
		}
		$config = get_option( 'wpd_dashboard_config_' . $dashboard_id );
		if ( ! is_array( $config ) ) {
			return false; // Not a report, e.g. the Manage Reports screen.
		}
		$group     = wpdai_get_report_category( $config );
		$is_profit = in_array( $group, array( 'sales', 'products', 'customers' ), true ) || in_array( $dashboard_id, array( 'overview', 'facebook', 'google-ads', 'acquisitions' ), true );
		return (bool) apply_filters( 'wpd_ai_is_profit_report', $is_profit, $dashboard_id );
	}

}

WPDAI_Setup_Health::init();
