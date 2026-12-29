<?php
/**
 *
 * Plugin Name:         Alpha Insights - Advanced Analytics, Sales Reporting & COGS for WooCommerce
 * Plugin URI:          https://wpdavies.dev/plugins/alpha-insights/
 * Description:         Track your store's profit & loss, cost of goods, expenses & website traffic. Build custom WooCommerce reports using our advanced drag & drop report builder. <a href="https://wpdavies.dev/plugins/alpha-insights/pricing/?utm_source=Alpha+Insights+Plugin&utm_campaign=Alpha+Insights+Plugin+Description+Upgrade+to+Pro+Link&utm_medium=plugin_description&utm_content=upgrade_to_pro_link" target="_blank">Upgrade to Pro</a> to unlock advanced insights and integrations.
 * Author:              WP Davies
 * Author URI:          https://wpdavies.dev/
 *
 * Version:             	3.0.0
 * Requires at least:   	5.0
 * Tested up to:        	7.2
 * Requires PHP: 			7.4
 * Requires Plugins: 		woocommerce
 * WC requires at least: 	3.0
 * WC tested up to: 		11.4
 *
 * License:             GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Text Domain:         alpha-insights-sales-report-builder-analytics-for-woocommerce
 * Domain Path: 		/languages
 *
 * Alpha Insights
 * Copyright (C) 2026, WP Davies, support@wpdavies.dev
 *
  * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category            Plugin
 * @copyright           Copyright WP Davies © 2026
 * @author              WP Davies
 * @package             Alpha Insights
 * @textdomain 			alpha-insights-pro
 *
 */
defined( 'ABSPATH' ) || exit;

// Pro-owned version (not shared with Free). Used when Free has already claimed WPD_AI_VER this request.
if ( ! defined( 'WPD_AI_PRO_PACKAGE_VERSION' ) ) {
	define( 'WPD_AI_PRO_PACKAGE_VERSION', '6.0.0' );
}

class WPD_Alpha_Insights_Free_Plugin {

	/**
	 * Singleton instance
	 *
	 * @var WPD_Alpha_Insights_Free_Plugin
	 */
	private static $instance = null;

	/**
	 * Stores bool for whether or not we've passed the version check
	 *
	 * @var bool
	 */
	public $version_check = true;

	/**
	 * Bytes kept free so a memory-exhaustion shutdown can still log and respond.
	 *
	 * @var string|null
	 */
	private $fatal_error_memory_reserve = null;

	/**
	 * Stores the cached compatibility check results to avoid running checks multiple times
	 *
	 * @var array|null
	 */
	private $compatibility_check_result = null;

	/**
	 * Get singleton instance
	 *
	 * @return WPD_Alpha_Insights_Free_Plugin
	 */
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;

	}

	/**
	 * Constructor (private for singleton)
	 */
	private function __construct() {

		// Free loads alphabetically first and claims shared constants (WPD_AI_PATH, WPD_AI_PRO, etc.).
		// If Free is already bootstrapped this request, deactivate it and skip Pro's full init —
		// otherwise Pro would include Free paths / redeclare symbols. Next request Pro boots cleanly.
		if ( $this->is_free_version_already_bootstrapped() ) {
			$this->check_for_conflicting_plugins();
			register_activation_hook( __FILE__, array( $this, 'plugin_installed' ) );
			register_deactivation_hook( __FILE__, array( $this, 'plugin_deactivated' ) );
			register_uninstall_hook( __FILE__, 'wpdai_plugin_uninstall' );
			add_action( 'admin_notices', array( $this, 'output_alpha_insights_init_admin_notices' ) );
			return;
		}

		// Setup Definitions -> Must be first
		$this->define_constants();

		// Check for conflicts with free version (must be early)
		$this->check_for_conflicting_plugins();

		// Ensure log directory exists early
		$this->ensure_log_directory();

		// Keep a small buffer free. PHP cannot catch an out-of-memory fatal, but releasing
		// this in the shutdown function leaves enough memory to log it and return JSON.
		$this->fatal_error_memory_reserve = str_repeat( 'x', 262144 );

		// Register shutdown function to catch fatal/critical errors
		register_shutdown_function( array( $this, 'log_fatal_errors' ) );

		// Add links to plugin page
		add_action( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'alpha_insights_plugin_action_links' ) );

		// Pro build only: explicitly load the text domain on init (priority 1) for bundled .mo / non–WordPress.org distribution.
		// The free WordPress.org build must set WPD_AI_PRO to false before bootstrap; core then loads translations via just-in-time loading (no load_plugin_textdomain call).
		if ( defined( 'WPD_AI_PRO' ) && WPD_AI_PRO ) {
			add_action( 'init', array( $this, 'load_plugin_textdomain' ), 1 );
		}

		// Declare HPOS compatibility
		add_action( 'before_woocommerce_init', array( $this, 'declare_wc_hpos_compatability' ) );

		// Fires when plugin is installed (outside compatibility check - just schedules tasks)
		register_activation_hook( __FILE__, array( $this, 'plugin_installed' ) );

		// Fires when plugin is deactivated or deleted — clear Action Scheduler tasks
		register_deactivation_hook( __FILE__, array( $this, 'plugin_deactivated' ) );
		register_uninstall_hook( __FILE__, 'wpdai_plugin_uninstall' );

		// Fires when plugin is updated (outside compatibility check - just schedules tasks)
		add_action( 'upgrader_process_complete', array( $this, 'plugin_updated' ), 10, 2 );

		// Checks for compatibility with versions (run once and cache result)
		$this->compatibility_check_result = $this->check_compatability_and_return_notices();

		// If we are all good, load the plugin
		if ( $this->is_plugin_compatible() ) {

			// Load the plugin
			add_action( 'plugins_loaded', array( $this, 'initialize_plugin' ), 20 );

		}

		// Output plugin init admin notices (hook only fires in admin area)
		add_action( 'admin_notices', array( $this, 'output_alpha_insights_init_admin_notices' ) );

		// Process any pending post-installation/update tasks
		add_action( 'admin_init', array( $this, 'process_pending_plugin_tasks' ), 10 );

	}

	/**
	 * Prevent cloning
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization
	 */
	public function __wakeup() {
		throw new Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Setup definitions
	 */
	public function define_constants() {

		// Changing this in the free version will trigger a fatal error as it will reference files that do not exist.
		// If you are trying to break the locks, just use discount code "WPDAVIESDEV30" when purchasing the pro version for 30% off.
		// It's our gift to you from developer to developer.
		if ( ! defined('WPD_AI_PRO') ) define( 'WPD_AI_PRO', false );

		// Alpha Insights Meta
		if ( ! defined('WPD_AI_VER') ) define( 'WPD_AI_VER', WPD_AI_PRO_PACKAGE_VERSION );
		if ( ! defined('WPD_AI_CACHE_VERSION') ) define( 'WPD_AI_CACHE_VERSION', '5.18.2' ); // Follows along pro versioning
		// Version this up when a release changes how orders are calculated: the order calculation cache is
		// emptied (one query) and rebuilt in the background.
		if ( ! defined('WPD_AI_CACHE_UPDATE_REQUIRED_VER') ) define( 'WPD_AI_CACHE_UPDATE_REQUIRED_VER', '5.18.2' );
		// Version this up only when a release changes the product data store (wpdai_product_data_collection)
		// or product analytics. A product reset makes reports and the products list rebuild product data as
		// they read it, which is real work on a large catalog, so don't bump it for order calculation fixes.
		if ( ! defined('WPD_AI_PRODUCT_CACHE_UPDATE_REQUIRED_VER') ) define( 'WPD_AI_PRODUCT_CACHE_UPDATE_REQUIRED_VER', '5.8.0' );
		if ( ! defined('WPD_AI_DB_VERSION') ) define( 'WPD_AI_DB_VERSION', '6.0.0' );
		if ( ! defined('WPD_AI_PRODUCT_ID') ) define( 'WPD_AI_PRODUCT_ID', 8330 );
		
		// Security Constants
		if ( ! defined('WPD_AI_AJAX_NONCE_ACTION') ) define( 'WPD_AI_AJAX_NONCE_ACTION', 'wpd_alpha_insights_nonce' );

		// Date Formats
		if ( ! defined('WPD_AI_PHP_PRETTY_DATE') ) define( 'WPD_AI_PHP_PRETTY_DATE', 'F jS, Y' );
		if ( ! defined('WPD_AI_PHP_PRETTY_DATETIME') ) define( 'WPD_AI_PHP_PRETTY_DATETIME', 'F jS, Y \a\t g:ia' );
		if ( ! defined('WPD_AI_PHP_ISO_DATE') ) define( 'WPD_AI_PHP_ISO_DATE', 'Y-m-d' );
		if ( ! defined('WPD_AI_PHP_ISO_DATETIME') ) define( 'WPD_AI_PHP_ISO_DATETIME', 'Y-m-d H:i:s' );

		// Main Path Constants
		if ( ! defined('WPD_AI_PATH') ) define( 'WPD_AI_PATH', plugin_dir_path( __FILE__ ) ); // Server Path
		if ( ! defined('WPD_AI_URL_PATH') ) define( 'WPD_AI_URL_PATH', plugin_dir_url( __FILE__ ) ); // Public URL Path

		// Make sure function is available at this stage
		if ( ! function_exists( 'wp_upload_dir' ) ) require_once ABSPATH . WPINC . '/functions.php';

		// Get upload directories
		$upload_directory = wp_upload_dir();

		// Content paths
		if ( ! defined('WPD_AI_UPLOADS_FOLDER_SYSTEM') ) define( 'WPD_AI_UPLOADS_FOLDER_SYSTEM', trailingslashit( $upload_directory['basedir'] ) . 'alpha-insights/' ); // System Path
		if ( ! defined('WPD_AI_UPLOADS_FOLDER') ) define( 'WPD_AI_UPLOADS_FOLDER', trailingslashit( $upload_directory['baseurl'] ) . 'alpha-insights/' ); // Public URL Path
		if ( ! defined('WPD_AI_CSV_SYSTEM_PATH') ) define( 'WPD_AI_CSV_SYSTEM_PATH', trailingslashit( $upload_directory['basedir'] ) . 'alpha-insights/exports/csv_files/' ); // System Path
		if ( ! defined('WPD_AI_CSV_PATH') ) define( 'WPD_AI_CSV_PATH', trailingslashit( $upload_directory['baseurl'] ) . 'alpha-insights/exports/csv_files/' ); // Public URL Path

		// Minimum Versions
		if ( ! defined('WPD_AI_MIN_PHP_VER') ) define( 'WPD_AI_MIN_PHP_VER', '7.4.0' );
		if ( ! defined('WPD_AI_MIN_WP_VER') ) define( 'WPD_AI_MIN_WP_VER', '5.0.0' );
		if ( ! defined('WPD_AI_MIN_WC_VER') ) define( 'WPD_AI_MIN_WC_VER', '3.0.0' );

		// APIs
		if ( ! defined('WPD_AI_FACEBOOK_API_VER') ) define( 'WPD_AI_FACEBOOK_API_VER', 'v24.0' );
		if ( ! defined('WPD_AI_GOOGLE_ADS_API_VER') ) define( 'WPD_AI_GOOGLE_ADS_API_VER', 'v24' );

	}

	/**
	 * Whether the free plugin has already bootstrapped in this request.
	 *
	 * Free's slug sorts before Pro, so it defines shared constants first when both load.
	 * The Free build is renamed to WPD_Alpha_Insights_Free_Plugin; that class existing
	 * is only a "Free already loaded" signal when THIS instance is Pro.
	 *
	 * @return bool
	 */
	private function is_free_version_already_bootstrapped() {

		// Free build must not treat itself as an already-loaded sibling.
		if ( 'WPD_Alpha_Insights_Free_Plugin' === get_class( $this ) ) {
			return false;
		}

		if ( class_exists( 'WPD_Alpha_Insights_Free_Plugin', false ) ) {
			return true;
		}

		return defined( 'WPD_AI_PRO' ) && false === WPD_AI_PRO;
	}

	/**
	 * Check for conflicting plugins (pro version)
	 * Deactivates free version if pro is active
	 */
	private function check_for_conflicting_plugins() {
		
		// Need to include plugin functions
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		}
		
		// Get free plugin file path
		$pro_plugin_file = 'wp-davies-alpha-insights/wpd-alpha-insights.php';
		
		// Check if free version is active
		if ( is_plugin_active( $pro_plugin_file ) || class_exists( 'WPD_Alpha_Insights_Plugin' ) ) {
			
			// Deactivate free version
			deactivate_plugins( plugin_basename( __FILE__ ) );
			
			// Set transient for admin notice
			set_transient( 'wpd_ai_free_deactivated_by_pro', true, 30 );
			
		}
		
	}

	/**
	 * Check for compatibility with this WP install
	 *
	 * Checks all compatibility requirements and collects all notices instead of returning early.
	 * This allows multiple issues to be reported at once.
	 *
	 * @since 1.0.0
	 * @return array Array with 'notices' (array of messages) and 'version_check' (bool)
	 */
	public function check_compatability_and_return_notices() {

		// Ensure constants are defined before checking
		if ( ! defined( 'WPD_AI_MIN_PHP_VER' ) || ! defined( 'WPD_AI_MIN_WP_VER' ) || ! defined( 'WPD_AI_MIN_WC_VER' ) ) {
			// Constants not yet defined, return safe defaults
			return array(
				'notices' => array(),
				'version_check' => true
			);
		}

		// WP Version
		global $wp_version;

		// Message array - collect ALL issues, don't return early
		$notices = array();
		$is_compatible = true;

		// Check PHP version
		if ( version_compare( PHP_VERSION, WPD_AI_MIN_PHP_VER, '<' ) ) {
			$is_compatible = false;
			$notices[] = sprintf(
				/* translators: 1: Minimum required PHP version, 2: Current PHP version */
				__( 'Alpha Insights requires at least PHP %1$s to run correctly. You are currently using PHP %2$s. Please upgrade your PHP version to use this plugin.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				esc_html( WPD_AI_MIN_PHP_VER ),
				esc_html( PHP_VERSION )
			);
		}

		// Check WordPress version
		if ( version_compare( $wp_version, WPD_AI_MIN_WP_VER, '<' ) ) {
			$is_compatible = false;
			$notices[] = sprintf(
			/* translators: 1: Minimum required WordPress version, 2: Current WordPress version */
				__( 'Alpha Insights requires at least WordPress version %1$s to run. You are currently using version %2$s. Please upgrade WordPress to use this plugin.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				esc_html( WPD_AI_MIN_WP_VER ),
				esc_html( $wp_version )
			);
		}

		// Check if WooCommerce is active - use multiple methods for reliability
		$woocommerce_active = false;
		$woocommerce_version = null;
		
		// Method 1: Check if WooCommerce class exists (most reliable when WooCommerce is loaded)
		if ( class_exists( 'WooCommerce' ) ) {
			$woocommerce_active = true;
			// WC_VERSION should be defined if class exists, but check anyway
			if ( defined( 'WC_VERSION' ) ) {
				$woocommerce_version = WC_VERSION;
			}
		}
		
		// Method 2: If class doesn't exist yet, check if plugin is active (early check)
		if ( ! $woocommerce_active ) {
			// Include plugin.php if needed
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
			}
			
			// Check if WooCommerce plugin is active
			if ( is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
				$woocommerce_active = true;
				// Try to get version from plugin data if constant isn't defined yet
				if ( ! defined( 'WC_VERSION' ) && function_exists( 'get_plugin_data' ) ) {
					$plugin_file = WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
					if ( file_exists( $plugin_file ) ) {
						$plugin_data = get_plugin_data( $plugin_file, false, false );
						if ( isset( $plugin_data['Version'] ) ) {
							$woocommerce_version = $plugin_data['Version'];
						}
					}
				} elseif ( defined( 'WC_VERSION' ) ) {
					$woocommerce_version = WC_VERSION;
				}
			}
		} elseif ( defined( 'WC_VERSION' ) ) {
			$woocommerce_version = WC_VERSION;
		}
		
		// If WooCommerce is not active, show error
		if ( ! $woocommerce_active ) {
			$is_compatible = false;
			$notices[] = __( 'Alpha Insights requires WooCommerce to be installed and activated. Please install and activate WooCommerce to use this plugin.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		} elseif ( ! empty( $woocommerce_version ) && version_compare( $woocommerce_version, WPD_AI_MIN_WC_VER, '<' ) ) {
			// Check WooCommerce version (only if we have a version to check)
			$is_compatible = false;
			$notices[] = sprintf(
			/* translators: 1: Minimum required WooCommerce version, 2: Current WooCommerce version */
				__( 'Alpha Insights requires at least WooCommerce version %1$s to run. You are currently using version %2$s. Please upgrade WooCommerce to use this plugin.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				esc_html( WPD_AI_MIN_WC_VER ),
				esc_html( $woocommerce_version )
			);
		}

		// Update version check property
		$this->version_check = $is_compatible;

		// Check DB Version - Schedule deferred update instead of immediate
		if ( defined( 'WPD_AI_DB_VERSION' ) ) {
			$installed_db_version = get_option( 'wpd_ai_db_version', null );
				if ( is_string( $installed_db_version ) && version_compare( $installed_db_version, WPD_AI_DB_VERSION, '<' ) ) {
				// Schedule DB update to run when classes are loaded
				update_option( 'wpd_ai_pending_db_update', true );
				$this->log( 'Database version check detected outdated schema, scheduled deferred update.' );
			}
		}

		// Return all collected notices
		return array(
			'notices' => $notices,
			'version_check' => $is_compatible
		);

	}

	/**
	 * Output error notice if we don't have dependencies
	 * 
	 * Safely outputs compatibility notices only in admin area and not during AJAX requests.
	 * Uses cached compatibility check results to avoid running checks multiple times.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function output_plugin_dependency_notices() {

		// Only output in admin area
		if ( ! is_admin() ) {
			return;
		}

		// Don't output during AJAX requests
		if ( wp_doing_ajax() ) {
			return;
		}

		// Don't output during autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Use cached compatibility check results if available, otherwise run check
		if ( null === $this->compatibility_check_result ) {
			$this->compatibility_check_result = $this->check_compatability_and_return_notices();
		}

		$version_check = $this->compatibility_check_result;
		
		// Validate notices array
		if ( ! isset( $version_check['notices'] ) || ! is_array( $version_check['notices'] ) ) {
			return;
		}

		$notice_messages = $version_check['notices'];

		// Output notices if any exist
		if ( ! empty( $notice_messages ) ) {
			foreach ( $notice_messages as $message ) {
				// Ensure message is a string and not empty
				if ( is_string( $message ) && ! empty( trim( $message ) ) ) {
					printf(
						'<div class="wpd-notice notice notice-error is-dismissible"><p>%s</p></div>',
						wp_kses_post( $message )
					);
				}
			}
		}

	}

	/**
	 * Declares compatibility with WC extensions, E.g. HPOS
	 */
	public function declare_wc_hpos_compatability() {

		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}

	}
	
	/**
	 * Fires when plugin is installed
	 */
	public function plugin_installed() {
		
		// Need to include plugin functions
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		}
		
		// Check for and deactivate free version on activation
		$pro_plugin_file = 'wp-davies-alpha-insights/wpd-alpha-insights.php';
		if ( is_plugin_active( $pro_plugin_file ) || class_exists( 'WPD_Alpha_Insights_Plugin' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			set_transient( 'wpd_ai_free_deactivated_by_pro', true, 30 );
		}

		// Ensure Pro constants exist even when Free claimed shared defines earlier this request.
		$this->define_constants();
		
		// Logging
		$this->log( 'Alpha Insights installation method has been triggered.' );
		
		// Set latest version — use Pro package version when Free already claimed WPD_AI_VER this request.
		$plugin_version = ( defined( 'WPD_AI_PRO' ) && WPD_AI_PRO && defined( 'WPD_AI_VER' ) )
			? WPD_AI_VER
			: WPD_AI_PRO_PACKAGE_VERSION;
		$cache_version = defined( 'WPD_AI_CACHE_VERSION' ) ? WPD_AI_CACHE_VERSION : '5.8.0';
		update_option( 'wpd_ai_cache_version', $cache_version );
		update_option( 'wpd_ai_product_cache_version', $cache_version );
		update_option( 'wpd_ai_plugin_update_version', $plugin_version );
		
		// Schedule database creation for next admin load
		update_option( 'wpd_ai_pending_db_update', true );
		$this->log( 'Database table creation scheduled for next admin page load.' );

		// Schedule rewrite rules flush for next admin load
		update_option( 'wpd_ai_pending_rewrite_flush', true );
		$this->log( 'Rewrite rules flush scheduled for next admin page load.' );

		// Schedule default report installation for next admin load
		update_option( 'wpd_ai_pending_report_installation', true );
		$this->log( 'Default reports installation scheduled for next admin page load.' );

		// Verify recurring Action Scheduler tasks on the next request
		wpdai_reset_schedule_verification();

		// Schedule getting started redirect (only on first activation)
		if ( ! get_option( 'wpd_ai_onboarding_completed' ) ) {
			set_transient( 'wpd_ai_activation_redirect', true, 30 );
			$this->log( 'Getting started redirect scheduled for next admin page load.' );
		}

		$this->log( 'Plugin installation method has completed successfully.' );

	}

	/**
	 * Fires when plugin is deactivated.
	 *
	 * Removes all Action Scheduler tasks registered by Alpha Insights.
	 *
	 * @return void
	 */
	public function plugin_deactivated() {

		$deleted_count = wpdai_clear_all_scheduled_tasks();

		// Tasks are gone, so they must be re-verified (and re-added) after reactivation
		wpdai_reset_schedule_verification();

		$this->log(
			sprintf(
				'Alpha Insights deactivation: cleared %d scheduled Action Scheduler task(s).',
				$deleted_count
			)
		);

	}

	/**
	 * Method that fires when plugin is updated
	 *
	 * @param object $upgrader_object
	 * @param array  $options
	 */
	public function plugin_updated( $upgrader_object, $options ) {

		// Security: Check if options keys exist
		if ( ! isset( $options['action'], $options['type'] ) ) {
			return;
		}

		$current_plugin_path_name = plugin_basename( __FILE__ );

		if ( $options['action'] === 'update' && $options['type'] === 'plugin' ) {

			if ( isset($options['plugins']) && is_array($options['plugins']) ) {

				foreach( $options['plugins'] as $each_plugin ) {

					if ( $each_plugin === $current_plugin_path_name ) {

						$current_plugin_version = get_option( 'wpd_ai_plugin_update_version', null );

						// Plugin upgrade
						$this->log( 'Upgrading Alpha Insights from version ' . $current_plugin_version . ' to version ' . WPD_AI_VER . '.' );

						// Set currently installed version at end of plugin update
						update_option( 'wpd_ai_plugin_update_version', WPD_AI_VER );

						// Verify recurring Action Scheduler tasks on the next request
						wpdai_reset_schedule_verification();

						// Schedule database update for next admin load
						update_option( 'wpd_ai_pending_db_update', true );
						$this->log( 'Database upgrade scheduled for next admin page load.' );

						// Schedule rewrite rules flush for next admin load
						update_option( 'wpd_ai_pending_rewrite_flush', true );
						$this->log( 'Rewrite rules flush scheduled for next admin page load.' );

					// Schedule default report installation for next admin load
					update_option( 'wpd_ai_pending_report_installation', true );
					$this->log( 'Default reports installation scheduled for next admin page load.' );

					// Schedule migration runner to check for pending migrations
					if ( class_exists( 'WPDAI_Action_Scheduler' ) ) {
						$action_scheduler = new WPDAI_Action_Scheduler();
						$action_scheduler->schedule_one_off_event( WPDAI_Action_Scheduler::SINGLE_EVENT_MIGRATION_RUNNER, 0 );
						$this->log( 'Migration runner scheduled via action scheduler.' );
					} else {
						update_option( 'wpd_ai_pending_migration_runner', true );
						$this->log( 'Migration runner scheduled for next admin page load.' );
					}

					$this->log( 'Plugin update scheduling complete.' );

					}
	
				}

			}

		}

	}

	/**
	 * Process all pending plugin tasks after installation or update
	 * Runs on admin_init to ensure all classes and dependencies are loaded
	 * Tasks are executed in order: DB -> Rewrite Rules -> Reports
	 */
	public function process_pending_plugin_tasks() {

		// Task 1: Database table creation/updates (must run first)
		if ( get_option( 'wpd_ai_pending_db_update' ) ) {

			$this->log( 'Processing pending database table updates.' );
			$this->create_tables_and_data();
			delete_option( 'wpd_ai_pending_db_update' );
			$this->log( 'Database tables updated successfully.' );

		}

		// Task 2: Rewrite rules flush (requires WPDAI_Live_Share_Handler class)
		if ( get_option( 'wpd_ai_pending_rewrite_flush' ) ) {

			// Verify the class exists (all dependencies loaded)
			if ( class_exists( 'WPDAI_Live_Share_Handler' ) ) {

				$this->log( 'Flushing pending rewrite rules for live share URLs.' );
				WPDAI_Live_Share_Handler::flush_rewrite_rules();
				delete_option( 'wpd_ai_pending_rewrite_flush' );
				$this->log( 'Rewrite rules flushed successfully for live share URLs.' );

			} else {

				$this->log( 'WPDAI_Live_Share_Handler class not found during deferred flush, will retry on next admin load.' );

			}

		}

		// Task 3: Default reports installation (requires WPDAI_Report_Builder class and DB tables)
		if ( get_option( 'wpd_ai_pending_report_installation' ) ) {

			// Verify the class exists (all dependencies loaded)
			if ( class_exists( 'WPDAI_Report_Builder' ) ) {

				$this->log( 'Installing pending default reports.' );
				WPDAI_Report_Builder::import_all_default_reports( false );
				delete_option( 'wpd_ai_pending_report_installation' );
				$this->log( 'Default reports installed successfully.' );

			} else {

				$this->log( 'WPDAI_Report_Builder class not found during deferred installation, will retry on next admin load.' );

			}

		}

		// Task 4: Migration runner (requires WPDAI_Action_Scheduler class)
		if ( get_option( 'wpd_ai_pending_migration_runner' ) ) {

			// Verify the class exists (all dependencies loaded)
			if ( class_exists( 'WPDAI_Action_Scheduler' ) ) {

				$this->log( 'Scheduling pending migration runner.' );
				$action_scheduler = new WPDAI_Action_Scheduler();
				$action_scheduler->schedule_one_off_event( WPDAI_Action_Scheduler::SINGLE_EVENT_MIGRATION_RUNNER, 0 );
				delete_option( 'wpd_ai_pending_migration_runner' );
				$this->log( 'Migration runner scheduled successfully.' );

			} else {

				$this->log( 'WPDAI_Action_Scheduler class not found during deferred migration scheduling, will retry on next admin load.' );

			}

		}

		// Task 4: Redirect to getting started page (after all other tasks complete)
		if ( get_transient( 'wpd_ai_activation_redirect' ) ) {

			// Delete the transient
			delete_transient( 'wpd_ai_activation_redirect' );

			// Get current page to prevent redirect loops
			$current_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

			// Only redirect if:
			// 1. Not in AJAX request
			// 2. Not in bulk activation
			// 3. User has capability to manage options
			// 4. Onboarding not completed
			// 5. Not already on getting started page (prevent loop)
			// 6. Not on reports pages (prevent redirect loop when user finishes wizard)
			if ( 
				! wp_doing_ajax() 
				&& ! isset( $_GET['activate-multi'] ) 
				&& current_user_can( 'manage_options' ) 
				&& ! get_option( 'wpd_ai_onboarding_completed' )
				&& $current_page !== WPDAI_Admin_Menu::$getting_started_slug
				&& $current_page !== WPDAI_Admin_Menu::$sales_report_slug
			) {

				$this->log( 'Redirecting to getting started page.' );
				
				// Perform redirect
				wp_safe_redirect( admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$getting_started_slug ) );
				exit;

			}

		}

	}

	/**
	 * Ensure log directory exists before any logging
	 */
	private function ensure_log_directory() {

		$log_directory = self::get_log_directory();
		
		if ( ! is_dir( $log_directory ) ) {
			wp_mkdir_p( $log_directory );
		}

	}

	/**
	 * Log fatal and critical errors that contain 'alpha-insights'
	 * 
	 * This shutdown function catches fatal errors, parse errors, core errors,
	 * compile errors, and recoverable errors that are related to the plugin.
	 */
	public function log_fatal_errors() {

		// Free the reserve first so logging and the JSON response can allocate.
		$this->fatal_error_memory_reserve = null;

		// Get the last error
		$error = error_get_last();

		// Only process if there's an error
		if ( empty( $error ) || ! is_array( $error ) ) {
			return;
		}

		// Define fatal/critical error types
		$fatal_error_types = array(
			E_ERROR,              // Fatal run-time errors
			E_PARSE,              // Compile-time parse errors
			E_CORE_ERROR,         // Fatal errors during PHP's initial startup
			E_COMPILE_ERROR,      // Fatal compile-time errors
			E_RECOVERABLE_ERROR,  // Catchable fatal errors
		);

		// Only log fatal/critical errors
		if ( ! in_array( $error['type'], $fatal_error_types, true ) ) {
			return;
		}

		$error_message_raw = isset( $error['message'] ) ? (string) $error['message'] : '';
		$error_file_raw    = isset( $error['file'] ) ? (string) $error['file'] : '';
		$error_message     = strtolower( $error_message_raw );
		$error_file        = strtolower( $error_file_raw );
		$search_string     = 'alpha-insights';
		$is_plugin_file    = ( false !== strpos( $error_message, $search_string ) || false !== strpos( $error_file, $search_string ) );
		$is_memory_error   = ( false !== strpos( $error_message, 'allowed memory size' ) || false !== strpos( $error_message, 'out of memory' ) );
		$is_timeout_error  = ( false !== strpos( $error_message, 'maximum execution time' ) );
		$is_plugin_request = $this->is_plugin_json_request();

		// Ignore fatals from other plugins, unless this was one of our report requests
		// (those often die inside WooCommerce while building a large query).
		if ( ! $is_plugin_file && ! $is_plugin_request ) {
			return;
		}

		// Build error log entry
		$error_type_name = $this->get_error_type_name( $error['type'] );
		$log_entry = sprintf(
			"FATAL ERROR [%s]: %s\nFile: %s\nLine: %s\n",
			$error_type_name,
			$error_message_raw,
			$error_file_raw,
			isset( $error['line'] ) ? $error['line'] : ''
		);

		// Log the error using wpdai_write_log if available, otherwise use the private log method
		if ( function_exists( 'wpdai_write_log' ) ) {
			wpdai_write_log( $log_entry, 'fatal_error' );
		} else {
			$this->log( $log_entry, 'fatal_error' );
		}

		if ( function_exists( 'error_log' ) ) {
			error_log( 'Alpha Insights: ' . str_replace( array( "\r", "\n" ), ' ', $log_entry ) );
		}

		if ( ! $is_plugin_request ) {
			return;
		}

		if ( $is_memory_error ) {
			$public_message = __( 'This report ran out of PHP memory before it could finish. Increase the PHP memory limit or use a shorter date range.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		} elseif ( $is_timeout_error ) {
			$public_message = __( 'This report hit the PHP time limit before it could finish. Increase max_execution_time or use a shorter date range.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		} else {
			$public_message = __( 'This report failed before it could finish. Check the Alpha Insights fatal error log for details.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		$this->send_fatal_json_response( $public_message );

	}

	/**
	 * Whether the current request is an Alpha Insights AJAX or REST call that expects JSON.
	 *
	 * @return bool
	 */
	private function is_plugin_json_request() {

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			// Reading the action only to recognise our own AJAX request after a fatal. Not a state change.
			$action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
			return ( 0 === strpos( $action, 'wpd_' ) || 0 === strpos( $action, 'wpd-' ) );
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$route = '';
			if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
				$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
			}
			if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
				$route = (string) wp_unslash( $_SERVER['REQUEST_URI'] );
			}
			return false !== strpos( $route, 'alpha-insights/v1' );
		}

		return false;

	}

	/**
	 * Replace an empty fatal response with a small JSON error.
	 *
	 * @param string $message Public error message.
	 * @return void
	 */
	private function send_fatal_json_response( $message ) {

		$buffer_level = ob_get_level();
		for ( $i = 0; $i < $buffer_level; $i++ ) {
			ob_end_clean();
		}

		$payload = array(
			'success' => false,
			'message' => $message,
		);
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload );
		if ( ! is_string( $json ) || '' === $json ) {
			$json = '{"success":false,"message":"This report ran out of PHP memory before it could finish."}';
		}

		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( 500 );
			} else {
				header( 'HTTP/1.1 500 Internal Server Error', true, 500 );
			}
			header( 'Content-Type: application/json; charset=utf-8' );
		}

		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON error response.
		exit( 1 );

	}

	/**
	 * Get human-readable error type name
	 * 
	 * @param int $error_type The error type constant
	 * @return string Human-readable error type name
	 */
	private function get_error_type_name( $error_type ) {

		$error_types = array(
			E_ERROR             => 'E_ERROR',
			E_PARSE             => 'E_PARSE',
			E_CORE_ERROR        => 'E_CORE_ERROR',
			E_COMPILE_ERROR     => 'E_COMPILE_ERROR',
			E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
		);

		return isset( $error_types[ $error_type ] ) ? $error_types[ $error_type ] : 'UNKNOWN';

	}

	/**
	 * Log events before files have been included
	 *
	 * @param mixed  $data
	 * @param string $log
	 */
	private function log( $data, $log = 'plugin_loader' ) {

		$log_directory = self::get_log_directory();
		
		// Ensure directory exists
		if ( ! is_dir( $log_directory ) ) {
			wp_mkdir_p( $log_directory );
		}

		$filepath = $log_directory . '/wpd_' . $log . '_log.txt';
		$time_stamp = current_time('Y-m-d h:i:sa') . ': ';

		if ( is_array( $data ) || is_object( $data ) ) {

			file_put_contents( $filepath, $time_stamp . print_r( $data, true ), FILE_APPEND );

		} else {

			file_put_contents( $filepath, $time_stamp . trim( $data ) . PHP_EOL, FILE_APPEND );

		}

	}

	/**
	 * Load the plugin text domain (alpha-insights-pro) — Pro builds only.
	 *
	 * Hooked on {@see 'init'} priority 1 so the active locale is available (WordPress 6.7+).
	 * The free WordPress.org build does not register this callback: WordPress loads directory
	 * language packs automatically when the text domain is used (see WP 6.7 dev notes).
	 *
	 * @return void
	 */
	public function load_plugin_textdomain() {
		load_plugin_textdomain( 'alpha-insights-sales-report-builder-analytics-for-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}

	/**
	 * Loads up all the files
	 */
	public function initialize_plugin() {

		$this->include_plugin_files();
		$this->create_uploads_folders();

	}

	/**
	 * Setup all our files
	 */
	public function include_plugin_files() {

		// Functions
		require_once( WPD_AI_PATH . 'includes/wpd-functions.php');
		require_once( WPD_AI_PATH . 'includes/functions/wpd-csv-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-hpos-compatability-functions.php');
		require_once( WPD_AI_PATH . 'includes/functions/wpd-currency-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-url-parsing-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-cache-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-formatting-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-data-fetch-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-date-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-debugging-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-debug-session-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-webhook-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-one-off-events-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-recurring-event-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-report-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-settings-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-module-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-deprecated.php');
		require_once( WPD_AI_PATH . 'includes/analytics/wpd-analytics-functions.php' );
		require_once( WPD_AI_PATH . 'includes/analytics/WPDAI_Analytics_Loader.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-subscription-functions.php' );
		require_once( WPD_AI_PATH . 'includes/emails/wpd-email-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-custom-cost-functions.php' );
		require_once( WPD_AI_PATH . 'includes/functions/wpd-pro-upsell-functions.php' );
		
		// Admin
		require_once( WPD_AI_PATH . 'includes/admin/wpd-admin-page-content.php');
		require_once( WPD_AI_PATH . 'includes/admin/wpd-settings.php');

		// Framework
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Core.php');
		require_once( WPD_AI_PATH . 'includes/wpd-scripts-styles.php' );
		require_once( WPD_AI_PATH . 'includes/wpd-ajax.php' );

		// Additional Classes -> No Dependencies
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Admin_Menu.php');		
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Order_Calculator.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Database_Interactor.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Migration.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Action_Scheduler.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_User_Agent_Classification.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Traffic_Type_Detection.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Traffic_Source_Backfill.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_CSV_Exporter.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Session_Tracking.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Task_Runner.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Reporting_API.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Getting_Started.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Data_Manager.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Reviews.php');

		// Additional Classes - With Dependencies
		require_once( WPD_AI_PATH . 'includes/classes/interfaces/WPDAI_Custom_Data_Source_Interface.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Custom_Data_Source_Base.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Custom_Data_Source_Registry.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Data_Warehouse.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Data_Service.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Store.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Schema.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Tools.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Templates.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Formula.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Widget_Data.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Editor.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Live_Share.php');
		require_once( WPD_AI_PATH . 'includes/classes/reports/WPDAI_Report_Ajax.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Report_Builder.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Report_Filters.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Woocommerce_Event_Tracking.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Cost_Of_Goods_Manager.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Metric_Catalogue.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Setup_Health.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Store_Health.php');
		require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Whats_New.php');

		// Integrations framework
		require_once( WPD_AI_PATH . 'includes/integrations/WPDAI_Integration_Base.php' );
		require_once( WPD_AI_PATH . 'includes/integrations/WPDAI_Integrations_Manager.php' );
		require_once( WPD_AI_PATH . 'includes/integrations/WPDAI_Native_Support_Plugins.php' );
		require_once( WPD_AI_PATH . 'includes/integrations/WPDAI_PPOM_Integration.php' ); // PPOM for WooCommerce: integration loads itself on init (adds cost field + COGS when PPOM is active).

		// Integrations providers
		require_once( WPD_AI_PATH . 'includes/integrations/providers/wpdavies/webhooks/WPDAI_Webhook_Provider.php');

		// Register Relevant Actions
		WPDAI_Report_Builder::register_ajax_actions();
		WPDAI_Cost_Of_Goods_Manager::register_ajax_actions();
		WPDAI_Reporting_API::register_routes();
		WPDAI_Data_Manager::register_ajax_actions();

		// Load the appropriate loader based on the plugin version
		if ( file_exists( WPD_AI_PATH . 'includes/classes/pro/WPDAI_Pro_Loader.php' ) ) {
			require_once( WPD_AI_PATH . 'includes/classes/pro/WPDAI_Pro_Loader.php');
		} else {
			require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Free_Loader.php');
		}

		// Data sources: load all and register (each file self-registers when required).
		require_once( WPD_AI_PATH . 'includes/classes/data-sources/WPDAI_Sales_Data_Source.php' );
		require_once( WPD_AI_PATH . 'includes/classes/data-sources/WPDAI_Store_Profit_Data_Source.php' );
		require_once( WPD_AI_PATH . 'includes/classes/data-sources/WPDAI_Analytics_Data_Source.php' );
		require_once( WPD_AI_PATH . 'includes/classes/data-sources/WPDAI_Refunds_Internal_Data_Source.php' );
		if ( wpdai_is_module_enabled( 'ab_testing' ) ) {
			require_once( WPD_AI_PATH . 'includes/classes/data-sources/WPDAI_Experiments_Data_Source.php' );
		}

		// A/B Testing is an optional module (Settings → Modules)
		if ( wpdai_is_module_enabled( 'ab_testing' ) ) {
			require_once( WPD_AI_PATH . 'includes/experiments/WPDAI_Experiments_Loader.php' );
			WPDAI_Experiments_Loader::init();
		}

		// AI agent access: read-only abilities (Abilities API) and the Alpha Insights MCP server
		require_once( WPD_AI_PATH . 'includes/mcp/WPDAI_MCP.php' );
		WPDAI_MCP::init();

	}

	/**
	 * The private log folder, without a trailing slash. Usable before the function files load.
	 * Same folder as wpdai_debug_log_directory().
	 *
	 * @return string
	 */
	private static function get_log_directory() {

		$token = get_option( 'wpd_ai_private_folder_token' );

		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{20}$/', $token ) ) {
			if ( function_exists( 'wpdai_get_private_folder_token' ) ) {
				$token = wpdai_get_private_folder_token();
			} else {
				$token = bin2hex( random_bytes( 10 ) );
				update_option( 'wpd_ai_private_folder_token', $token, true );
			}
		}

		return WPD_AI_UPLOADS_FOLDER_SYSTEM . 'log-' . $token;

	}

	/**
	 * Create the upload folders and keep them out of public reach.
	 *
	 * Logs and temporary files are in folders the web server is told not to serve (.htaccess for
	 * Apache), and logs sit in a randomly named folder for servers that ignore .htaccess. Every
	 * folder gets an index.php so it can't be listed. Export files are served by link, so their
	 * names carry a random part instead (see WPDAI_CSV_Exporter and wpd-pdf-functions.php).
	 *
	 * Runs on every request, so it returns after one check once the folders are set up.
	 */
	private function create_uploads_folders() {

		$log_directory = self::get_log_directory();
		$setup_version = '2';

		if ( get_option( 'wpd_ai_uploads_folders_version' ) === $setup_version && is_dir( $log_directory ) ) {
			return;
		}

		$base    = WPD_AI_UPLOADS_FOLDER_SYSTEM;
		$folders = array(
			$base,
			$base . 'exports',
			$base . 'exports/csv_files',
			$base . 'exports/pdf_files',
			$base . 'tmp',
			$log_directory,
		);

		foreach ( $folders as $folder ) {
			if ( ! is_dir( $folder ) ) {
				wp_mkdir_p( $folder );
			}
			$index = trailingslashit( $folder ) . 'index.php';
			if ( is_dir( $folder ) && ! file_exists( $index ) ) {
				file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}

		// Never served: logs and temporary export files.
		$deny = "# Alpha Insights: these files are not for the web.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
		foreach ( array( $log_directory, $base . 'tmp' ) as $folder ) {
			$htaccess = trailingslashit( $folder ) . '.htaccess';
			if ( is_dir( $folder ) && ! file_exists( $htaccess ) ) {
				file_put_contents( $htaccess, $deny ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}

		// Move logs out of the old, guessable log folder.
		$old_log_directory = $base . 'log';
		if ( is_dir( $old_log_directory ) ) {
			foreach ( (array) glob( $old_log_directory . '/*.txt' ) as $file ) {
				if ( ! is_file( $file ) ) {
					continue;
				}
				$target = $log_directory . '/' . basename( $file );
				if ( file_exists( $target ) ) {
					// Written to the new folder already this request: keep the old lines first.
					file_put_contents( $target, file_get_contents( $file ) . file_get_contents( $target ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					wp_delete_file( $file );
				} elseif ( ! @rename( $file, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					wp_delete_file( $file );
				}
			}
			foreach ( (array) scandir( $old_log_directory ) as $name ) {
				if ( is_file( $old_log_directory . '/' . $name ) ) {
					wp_delete_file( $old_log_directory . '/' . $name );
				}
			}
			@rmdir( $old_log_directory ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

		if ( is_dir( $log_directory ) ) {
			update_option( 'wpd_ai_uploads_folders_version', $setup_version, true );
		}

	}

	/**
	 * Responsible for loading any initialization admin notices
	 */
	public function output_alpha_insights_init_admin_notices() {

		// If there are dependency issues with Alpha Insights
		$this->output_plugin_dependency_notices();

		// Check if plugin cache is required
		$this->clear_cache_if_required();

		// Output plugin activity notices
		$this->output_plugin_activity_notices();
		
		// Show notice if free version was deactivated
		if ( get_transient( 'wpd_ai_free_deactivated_by_pro' ) ) {
			delete_transient( 'wpd_ai_free_deactivated_by_pro' );
			?>
			<div class="notice notice-warning is-dismissible">
				<p><strong><?php esc_html_e( 'Alpha Insights:', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></strong> <?php esc_html_e( 'The free version has been automatically deactivated because Alpha Insights Pro is active. Please deactivate the pro version first if you wish to use the free version.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
			</div>
			<?php
		}

	}

	/**
	 * If we need to tell the user anything is happening, do it here
	 */
	public function output_plugin_activity_notices() {

		// If the cache is being refreshed
		if ( get_transient('_wpd_updating_all_orders_cache') === 1 ) {
			
			// Output notice - check if function exists
			if ( function_exists( 'wpdai_admin_notice' ) ) {
				wpdai_admin_notice( __( 'Your Alpha Insights Order Cache is currently being updated, depending on how many orders you have this may take a few minutes.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			}

		}

		// Output any additional plugin activity notices
		do_action( 'wpd_ai_output_plugin_activity_notices' );

	}

	/**
	 * Detects if they need a cache delete
	 */
	private function clear_cache_if_required() {

		if ( ! defined( 'WPD_AI_CACHE_UPDATE_REQUIRED_VER' ) ) {
			return;
		}

		$required = $this->get_required_cache_resets();

		if ( $required['orders'] || $required['products'] ) {

			$this->log( 'This version of Alpha Insights requires a cache update, attempting to clear cache.' );
			$this->log( 'Order cache version ' . $required['order_version'] . ' (requires ' . WPD_AI_CACHE_UPDATE_REQUIRED_VER . '), product cache version ' . $required['product_version'] . ' (requires ' . $this->get_product_cache_required_version() . '). Performing update.' );

			$this->clear_cache( $required['orders'], $required['products'] );

			$this->log( 'Alpha Insights cache clear has completed.' );

		}

	}

	/**
	 * The product cache version this release requires.
	 *
	 * @return string
	 */
	private function get_product_cache_required_version() {
		return defined( 'WPD_AI_PRODUCT_CACHE_UPDATE_REQUIRED_VER' ) ? WPD_AI_PRODUCT_CACHE_UPDATE_REQUIRED_VER : WPD_AI_CACHE_UPDATE_REQUIRED_VER;
	}

	/**
	 * Which caches this release needs reset, from the cache versions stored on the site.
	 *
	 * Order and product caches are versioned separately so a fix to order calculations doesn't also
	 * reset every product. Sites from before the split have no product cache version stored; theirs is
	 * the last full cache version they ran.
	 *
	 * @return array orders (bool), products (bool), order_version, product_version
	 */
	private function get_required_cache_resets() {

		$order_version   = (string) get_option( 'wpd_ai_cache_version', '' );
		$product_version = (string) get_option( 'wpd_ai_product_cache_version', $order_version );

		return array(
			'orders'          => '' === $order_version || version_compare( $order_version, WPD_AI_CACHE_UPDATE_REQUIRED_VER, '<' ),
			'products'        => '' === $product_version || version_compare( $product_version, $this->get_product_cache_required_version(), '<' ),
			'order_version'   => $order_version,
			'product_version' => $product_version,
		);

	}

	/**
	 * Clear cache on plugin upgrade
	 *
	 * Runs inside an admin page load, so it must take the same time on any store size:
	 * - The versions are stored first. If anything below fails, the next page load does not start over.
	 * - The order cache table is truncated (one query) and the background collector rebuilds it.
	 * - The product cache, only when its own version requires it, moves to a new generation (one option
	 *   update) and each product rebuilds when it is next read.
	 *
	 * Before 5.18.3 this deleted the product cache one product at a time and stored the version last,
	 * so on large catalogs every admin page load restarted the loop until the request timed out. 5.18.2
	 * only needed the order cache rebuilt, but there was a single version for both.
	 *
	 * @param bool $orders   Reset the order calculation cache.
	 * @param bool $products Reset the product cache.
	 */
	private function clear_cache( $orders = true, $products = true ) {

		// Claim the upgrade before doing any work
		$this->log( 'Storing your cache version in the DB.' );
		update_option( 'wpd_ai_cache_version', WPD_AI_CACHE_VERSION );
		update_option( 'wpd_ai_product_cache_version', WPD_AI_CACHE_VERSION );

		if ( $orders && function_exists( 'wpdai_delete_all_order_data_cache' ) ) {
			wpdai_delete_all_order_data_cache();
		}

		if ( $products && function_exists( 'wpdai_delete_all_product_cache' ) ) {
			wpdai_delete_all_product_cache();
		}

	}

	/**
	 * Create tables and data
	 *
	 * @return array
	 */
	private function create_tables_and_data() {

		$response = array();

		$this->log( 'Verifying the database structure, updating if required.' );

		if ( ! class_exists('WPDAI_Database_Interactor') ) {
			require_once( WPD_AI_PATH . 'includes/classes/WPDAI_Database_Interactor.php');
		}

		$db_interactor = new WPDAI_Database_Interactor();
		$this->log( 'DB interactor has been initialized, going to attempt to update the DB to the latest version.' );

		if ( is_object( $db_interactor ) && method_exists( $db_interactor, 'create_update_tables_columns' ) ) {

			$db_upgrade_response = $db_interactor->create_update_tables_columns();
			$this->log( 'Executing DB upgrader.' );

			if ( $db_upgrade_response ) {

				$response['success']	= true;
				$response['message']	= __( 'DB Upgrade completed successfully, you can check the Alpha Insights logs for more details if required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
				$this->log( 'DB Upgrade completed successfully, you can check the Alpha Insights logs for more details if required.' );

			} else {

				$response['success']	= false;
				$response['message']	= __( 'Error occurred during DB upgrade, please check the Alpha Insights logs for more details.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
				$this->log( 'Error occurred during DB upgrade, please check the Alpha Insights logs for more details.' );

			}

		} else {

			$response['success']	= false;
			$response['message']	= __( 'We couldn\'t complete this action unfortunately, feel free to shoot us an email and we\'ll help you resolve this.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
			$this->log( 'Could not complete the DB upgrade, couldn\'t locate the DB interactor object, please contact support or re-trigger the DB upgrade in general settings.' );

		}

		$this->log( 'DB upgrade complete.' );

		return $response;

	}

	/**
	 * Returns plugin compatibility
	 *
	 * @return bool
	 */
	private function is_plugin_compatible() {

		return $this->version_check;

	}

	/**
	 * Extra links on plugin page
	 *
	 * @since 1.4.1
	 * @param array $links
	 * @return array
	 */
	public function alpha_insights_plugin_action_links( $links ) {

		$new_links = array();

		// Settings
		$link = admin_url( 'admin.php') . '?page=wpd-settings';
		$new_links[] = '<a href="' . esc_url( $link ) . '">' . esc_html__( 'Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) . '</a>';
		
		// Docs
		$new_links[] = '<a href="' . esc_url( wpdai_wpdavies_url( '/docs/alpha-insights/', 'Plugin Row Links - Docs' ) ) . '" target="_blank">' . esc_html__( 'Docs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) . '</a>';	

		// Upgrade to Pro
		if ( ! WPD_AI_PRO ) {
			$new_links[] = '<a href="' . esc_url( wpdai_wpdavies_url( '/plugins/alpha-insights/pricing/', 'Plugin Row Links - Alpha Insights Upgrade to Pro' ) ) . '" target="_blank" style="color: #2271b1; font-weight: 600;">' . esc_html__('Upgrade to Pro', 'alpha-insights-sales-report-builder-analytics-for-woocommerce') . '</a>';
			
		}

		$links = array_merge( $new_links, $links );

		return $links;

	}

}

/**
 * Clear all Alpha Insights Action Scheduler tasks.
 *
 * Used on plugin deactivation and uninstall so scheduled actions do not run as ghosts.
 * Guarded so activating Pro while Free is still loaded does not fatal on redeclaration.
 *
 * @return int Number of tasks unscheduled/deleted.
 */
if ( ! function_exists( 'wpdai_clear_all_scheduled_tasks' ) ) {
	function wpdai_clear_all_scheduled_tasks() {

		if ( ! defined( 'WPD_AI_PATH' ) ) {
			define( 'WPD_AI_PATH', plugin_dir_path( __FILE__ ) );
		}

		require_once WPD_AI_PATH . 'includes/classes/WPDAI_Data_Manager.php';

		return WPDAI_Data_Manager::get_instance()->delete_all_scheduled_tasks();
	}
}

/**
 * Make Alpha Insights verify its recurring Action Scheduler tasks on the next request.
 *
 * Safe to call before the plugin's classes load (activation, deactivation, upgrade).
 * Keep the option name in sync with WPDAI_Action_Scheduler::SCHEDULES_VERIFIED_OPTION.
 *
 * @return void
 */
if ( ! function_exists( 'wpdai_reset_schedule_verification' ) ) {
	function wpdai_reset_schedule_verification() {
		delete_option( 'wpd_ai_schedules_verified' );
	}
}

/**
 * Fires when the plugin is uninstalled (deleted).
 *
 * @return void
 */
if ( ! function_exists( 'wpdai_plugin_uninstall' ) ) {
	function wpdai_plugin_uninstall() {
		wpdai_clear_all_scheduled_tasks();
	}
}

// Initialize the singleton instance
WPD_Alpha_Insights_Free_Plugin::get_instance();