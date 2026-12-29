<?php
/**
 *
 * Migration class responsible for database migrations
 * Handles data migrations that need to run after plugin updates
 *
 * @package Alpha Insights
 * @version 5.2.0
 * @since 5.2.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Migration {

    /**
     * Instance of this class
     *
     * @var WPDAI_Migration
     */
    private static $instance = null;

    /**
     * Option name for tracking completed migrations
     */
    const MIGRATION_COMPLETED_OPTION = 'wpd_ai_migrations_completed';

    /**
     * Get the singleton instance of this class
     *
     * @return WPDAI_Migration
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Prevent cloning of the instance
     *
     * @return void
     */
    private function __clone() {
        // Prevent cloning
    }
    
    /**
     * Prevent unserialization of the instance
     *
     * @return void
     */
    public function __wakeup() {
        // Prevent unserialization
    }

    /**
     * Class constructor (private for singleton)
     */
    private function __construct() {
        // Hook into the migration runner action
        add_action( 'wpd_ai_migration_runner', array( $this, 'run_pending_migrations' ) );
        
        // Hook into individual migration actions
        add_action( 'wpd_ai_migration_build_engaged_sessions', array( $this, 'build_engaged_sessions' ) );
        add_action( 'wpd_ai_migration_promote_cache_safe_event_tracking', array( $this, 'promote_cache_safe_event_tracking' ) );
        add_action( 'wpd_ai_migration_retire_legacy_event_tracking', array( $this, 'retire_legacy_event_tracking' ) );
        add_action( 'wpd_ai_migration_backfill_untagged_session_landing_pages', array( $this, 'backfill_untagged_session_landing_pages' ) );
        add_action( 'wpd_ai_migration_simplify_navigation_5_19', array( $this, 'simplify_navigation_5_19' ) );
        add_action( 'wpd_ai_migration_report_categories_5_19', array( $this, 'report_categories_5_19' ) );
        
        // Register AJAX actions
        add_action( 'wp_ajax_wpd_run_migration', array( $this, 'run_migration_ajax_handler' ) );
    }

    /**
     * Get all available migrations
     * 
     * @return array Array of available migrations
     */
    public function get_available_migrations() {
        return array(
            'build_engaged_sessions' => array(
                'hook' => 'wpd_ai_migration_build_engaged_sessions',
                'version' => '5.2.1',
                'description' => __( 'Build engaged sessions flag for existing sessions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                'name' => __( 'Build Engaged Sessions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            ),
            'promote_cache_safe_event_tracking' => array(
                'hook' => 'wpd_ai_migration_promote_cache_safe_event_tracking',
                'version' => '5.6.6',
                'description' => __( 'Promote cache-safe event tracking to default and migrate analytics settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                'name' => __( 'Promote Cache-Safe Event Tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            ),
            'retire_legacy_event_tracking' => array(
                'hook' => 'wpd_ai_migration_retire_legacy_event_tracking',
                'version' => '5.10.0',
                'description' => __( 'Remove the retired legacy event tracking setting so cache-safe analytics is the only loader', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                'name' => __( 'Retire Legacy Event Tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            ),
            'backfill_untagged_session_landing_pages' => array(
                'hook' => 'wpd_ai_migration_backfill_untagged_session_landing_pages',
                'version' => '5.10.5',
                'description' => __( 'Upgrade Direct/untagged session landing pages when a later event in the same session includes UTM tags or click IDs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                'name' => __( 'Backfill Tagged Landing Pages', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            ),
            'simplify_navigation_5_19' => array(
                'hook' => 'wpd_ai_migration_simplify_navigation_5_19',
                'version' => '6.0.0',
                'description' => __( 'Remove retired admin skin and notice settings, and rename the default Facebook and Google reports to Meta Ads and Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                'name' => __( 'Simplify Navigation', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            ),
            'report_categories_5_19' => array(
                'hook' => 'wpd_ai_migration_report_categories_5_19',
                'version' => '6.0.0',
                'description' => __( 'Move reports from the old Sales Reports and Website Traffic categories to the new report groups', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                'name' => __( 'Update Report Categories', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            ),
        );
    }

    /**
     * Get migration status information
     * 
     * @param string $migration_key The migration key
     * @return array Status information including completed status and completion time
     */
    public function get_migration_status( $migration_key ) {
        $completed_migrations = get_option( self::MIGRATION_COMPLETED_OPTION, array() );
        if ( ! is_array( $completed_migrations ) ) {
            $completed_migrations = array();
        }

        $is_completed = in_array( $migration_key, $completed_migrations, true );
        
        // Get completion time from option (we'll store this when marking as completed)
        $completion_times = get_option( 'wpd_ai_migrations_completion_times', array() );
        if ( ! is_array( $completion_times ) ) {
            $completion_times = array();
        }

        $completion_time = isset( $completion_times[ $migration_key ] ) ? $completion_times[ $migration_key ] : null;

        return array(
            'completed' => $is_completed,
            'completion_time' => $completion_time,
            'completion_time_formatted' => $completion_time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $completion_time ) : null,
        );
    }

    /**
     * Migration runner - checks for pending migrations and schedules them
     * 
     * This method determines which migrations need to run based on what's been completed
     * and schedules the appropriate single events via Action Scheduler
     * 
     * @return bool True on success, false on failure
     */
    public function run_pending_migrations() {

        wpdai_write_log( 'Starting migration runner to check for pending migrations', 'migration' );

        // Get list of completed migrations
        $completed_migrations = get_option( self::MIGRATION_COMPLETED_OPTION, array() );
        if ( ! is_array( $completed_migrations ) ) {
            $completed_migrations = array();
        }

        // Get all available migrations
        $available_migrations = $this->get_available_migrations();

        // Check which migrations need to run
        $pending_migrations = array();
        foreach ( $available_migrations as $migration_key => $migration_data ) {
            if ( ! in_array( $migration_key, $completed_migrations, true ) ) {
                $pending_migrations[ $migration_key ] = $migration_data;
            }
        }

        // If no pending migrations, log and return
        if ( empty( $pending_migrations ) ) {
            wpdai_write_log( 'No pending migrations found. All migrations are up to date.', 'migration' );
            return true;
        }

        /* translators: %d: Number of pending migrations */
        wpdai_write_log( sprintf( __( 'Found %d pending migration(s) to schedule.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), count( $pending_migrations ) ), 'migration' );

        // Schedule each pending migration
        if ( ! class_exists( 'WPDAI_Action_Scheduler' ) ) {
            wpdai_write_log( 'WPDAI_Action_Scheduler class not found. Cannot schedule migrations.', 'migration_error' );
            return false;
        }

        $action_scheduler = new WPDAI_Action_Scheduler();
        $scheduled_count = 0;

        foreach ( $pending_migrations as $migration_key => $migration_data ) {
            $hook_name = $migration_data['hook'];
            
            // Check if this migration is already scheduled
            if ( ! as_next_scheduled_action( $hook_name ) ) {
                $result = $action_scheduler->schedule_one_off_event( $hook_name, 0 );
                if ( $result ) {
                    $scheduled_count++;
                    /* translators: 1: Migration key, 2: Migration description */
                    wpdai_write_log( sprintf( __( 'Scheduled migration: %1$s (%2$s)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $migration_key, $migration_data['description'] ), 'migration' );
                } else {
                    /* translators: %s: Migration key */
                    wpdai_write_log( sprintf( __( 'Failed to schedule migration: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $migration_key ), 'migration_error' );
                }
            } else {
                /* translators: %s: Migration key */
                wpdai_write_log( sprintf( __( 'Migration already scheduled: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $migration_key ), 'migration' );
            }
        }

        /* translators: %d: Number of scheduled migrations */
        wpdai_write_log( sprintf( __( 'Migration runner completed. Scheduled %d migration(s).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $scheduled_count ), 'migration' );

        return true;

    }

    /**
     * Mark a migration as completed
     * 
     * @param string $migration_key The key of the migration to mark as completed
     * @return bool True on success, false on failure
     */
    private function mark_migration_completed( $migration_key ) {

        $completed_migrations = get_option( self::MIGRATION_COMPLETED_OPTION, array() );
        if ( ! is_array( $completed_migrations ) ) {
            $completed_migrations = array();
        }

        if ( ! in_array( $migration_key, $completed_migrations, true ) ) {
            $completed_migrations[] = $migration_key;
            update_option( self::MIGRATION_COMPLETED_OPTION, $completed_migrations );
            
            // Store completion time
            $completion_times = get_option( 'wpd_ai_migrations_completion_times', array() );
            if ( ! is_array( $completion_times ) ) {
                $completion_times = array();
            }
            $completion_times[ $migration_key ] = current_time( 'timestamp', true );
            update_option( 'wpd_ai_migrations_completion_times', $completion_times );
            
            /* translators: %s: Migration key */
            wpdai_write_log( sprintf( __( 'Marked migration as completed: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $migration_key ), 'migration' );
        }

        return true;

    }

    /**
     * Migration: Build engaged sessions
     * 
     * Updates engaged_session to true (1) for sessions where 
     * date_created_gmt != date_updated_gmt, indicating the session was updated
     * Processes in batches of 2500 to handle large sites
     * 
     * @return bool True on success, false on failure
     */
    public function build_engaged_sessions() {

        wpdai_write_log( 'Starting migration: build_engaged_sessions', 'migration' );

        global $wpdb;

        // Get the database interactor instance
        $db_interactor = new WPDAI_Database_Interactor();
        $session_data_table = $db_interactor->session_data_table;

        // Check if the column exists
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from trusted source.
        $column_exists = $wpdb->get_var( $wpdb->prepare( 
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
            WHERE table_name = %s AND column_name = 'engaged_session'", 
            $session_data_table 
        ) );

        if ( ! $column_exists ) {
            wpdai_write_log( 'Column engaged_session does not exist. Migration cannot proceed.', 'migration_error' );
            return false;
        }

        // Batch size for processing
        $batch_size = 2500;
        $total_updated = 0;
        $batch_number = 0;

        // Process in batches until no more sessions need updating
        while ( true ) {
            $batch_number++;

            // Get session IDs that need updating (limit to batch size)
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from trusted source.
            $session_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT session_id 
                FROM $session_data_table 
                WHERE date_created_gmt != date_updated_gmt 
                AND (engaged_session IS NULL OR engaged_session = 0)
                LIMIT %d",
                $batch_size
            ) );

            // If no more sessions to update, we're done
            if ( empty( $session_ids ) ) {
                break;
            }

            // Prepare session IDs for IN clause
            $session_ids_placeholder = implode( ',', array_fill( 0, count( $session_ids ), '%s' ) );

            // Update this batch of sessions
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from trusted source.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are properly prepared.
            $sql = $wpdb->prepare(
                "UPDATE $session_data_table 
                SET engaged_session = 1 
                WHERE session_id IN ($session_ids_placeholder)",
                ...$session_ids
            );

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query is prepared above.
            $updated_rows = $wpdb->query( $sql );

            // Check for errors
            if ( $wpdb->last_error ) {
                $error = $wpdb->last_error;
                $query = $wpdb->last_query;
                /* translators: %d: Batch number */
                wpdai_write_log( sprintf( __( 'Error occurred during build_engaged_sessions migration at batch %d', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $batch_number ), 'migration_error' );
                wpdai_write_log( $error, 'migration_error' );
                wpdai_write_log( $query, 'migration_error' );
                return false;
            }

            $total_updated += $updated_rows;

            /* translators: 1: Batch number, 2: Number of updated sessions in this batch, 3: Total updated sessions */
            wpdai_write_log( sprintf( __( 'Migration build_engaged_sessions batch %1$d completed. Updated %2$d sessions (Total: %3$d).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $batch_number, $updated_rows, $total_updated ), 'migration' );

            // If we got fewer rows than the batch size, we've processed all remaining sessions
            if ( count( $session_ids ) < $batch_size ) {
                break;
            }
        }

        /* translators: %d: Total number of updated sessions */
        wpdai_write_log( sprintf( __( 'Migration build_engaged_sessions completed. Updated %d sessions in %d batches.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $total_updated, $batch_number ), 'migration' );

        // Mark this migration as completed
        $this->mark_migration_completed( 'build_engaged_sessions' );

        return true;

    }

    /**
     * Migration: Promote cache-safe event tracking to the default analytics system.
     *
     * Converts the retired beta opt-in flag to the legacy opt-out flag and enables
     * cache-safe tracking for sites that had not explicitly opted into the beta.
     *
     * @return bool True on success, false on failure
     */
    public function promote_cache_safe_event_tracking() {

        wpdai_write_log( 'Starting migration: promote_cache_safe_event_tracking', 'migration' );

        $analytics_settings = get_option( 'wpd_ai_analytics', array() );
        if ( ! is_array( $analytics_settings ) ) {
            $analytics_settings = array();
        }

        if ( array_key_exists( 'enable_legacy_event_tracking', $analytics_settings ) ) {
            wpdai_write_log( 'Analytics settings already migrated for cache-safe event tracking.', 'migration' );
            $this->mark_migration_completed( 'promote_cache_safe_event_tracking' );
            return true;
        }

        $analytics_settings['enable_legacy_event_tracking'] = 0;

        if ( array_key_exists( 'enable_cache_safe_tracking_beta', $analytics_settings ) ) {
            unset( $analytics_settings['enable_cache_safe_tracking_beta'] );
        }

        if ( empty( $analytics_settings['cookie_storage_mode'] ) ) {
            $analytics_settings['cookie_storage_mode'] = 'checkout_only';
        }

        update_option( 'wpd_ai_analytics', $analytics_settings );

        wpdai_write_log( 'Migration promote_cache_safe_event_tracking completed.', 'migration' );

        $this->mark_migration_completed( 'promote_cache_safe_event_tracking' );

        return true;

    }

    /**
     * Migration: Drop the retired legacy event tracking opt-out.
     *
     * Cache-safe analytics is the only loader. Stored settings no longer control that.
     *
     * @return bool
     */
    public function retire_legacy_event_tracking() {

        wpdai_write_log( 'Starting migration: retire_legacy_event_tracking', 'migration' );

        $analytics_settings = get_option( 'wpd_ai_analytics', array() );
        if ( ! is_array( $analytics_settings ) ) {
            $analytics_settings = array();
        }

        unset( $analytics_settings['enable_legacy_event_tracking'], $analytics_settings['enable_cache_safe_tracking_beta'] );

        if ( empty( $analytics_settings['cookie_storage_mode'] ) ) {
            $analytics_settings['cookie_storage_mode'] = 'checkout_only';
        }

        update_option( 'wpd_ai_analytics', $analytics_settings );

        wpdai_write_log( 'Migration retire_legacy_event_tracking completed.', 'migration' );

        $this->mark_migration_completed( 'retire_legacy_event_tracking' );

        return true;

    }

    /**
     * Migration: clean up after the 6.0 navigation changes.
     *
     * Deletes two retired settings and renames the default ad reports. A report
     * is only renamed while it still has its default name, so user edits stay.
     *
     * @since 6.0.0
     * @return bool
     */
    public function simplify_navigation_5_19() {

        wpdai_write_log( 'Starting migration: simplify_navigation_5_19', 'migration' );

        delete_option( 'wpd_ai_admin_style_override' );
        delete_option( 'wpd_ai_prevent_wp_notices' );

        $renames = array(
            'facebook'   => array(
                'names'  => array( 'Facebook Campaigns' => 'Meta Ads' ),
                'prefix' => array( 'Facebook ' => 'Meta ' ),
            ),
            'google-ads' => array(
                'names'  => array( 'Google Campaigns' => 'Google Ads' ),
                'prefix' => array(),
            ),
        );

        foreach ( $renames as $report_id => $rename ) {

            $config = get_option( 'wpd_dashboard_config_' . $report_id );
            if ( ! is_array( $config ) ) {
                continue;
            }

            if ( isset( $config['name'] ) && isset( $rename['names'][ $config['name'] ] ) ) {
                $config['name'] = $rename['names'][ $config['name'] ];
            }

            // Widgets sit in rows (current layout) or widgets (older layout).
            foreach ( array( 'rows', 'widgets' ) as $layout_key ) {
                if ( ! empty( $rename['prefix'] ) && isset( $config[ $layout_key ] ) && is_array( $config[ $layout_key ] ) ) {
                    $config[ $layout_key ] = $this->rename_widget_labels( $config[ $layout_key ], $rename['prefix'] );
                }
            }

            update_option( 'wpd_dashboard_config_' . $report_id, $config );

        }

        wpdai_write_log( 'Migration simplify_navigation_5_19 completed.', 'migration' );

        $this->mark_migration_completed( 'simplify_navigation_5_19' );

        return true;

    }

    /**
     * Migration: give every saved report one of the 6.0 categories.
     *
     * Built-in reports get their group (Products, Marketing, …); the store's own
     * reports keep Website if they were Website Traffic, otherwise Sales & Profit.
     *
     * @since 6.0.0
     * @return bool
     */
    public function report_categories_5_19() {

        global $wpdb;

        wpdai_write_log( 'Starting migration: report_categories_5_19', 'migration' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
        $option_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wpd_dashboard_config_' ) . '%' ) );
        $updated      = 0;

        foreach ( (array) $option_names as $option_name ) {

            $config = get_option( $option_name );
            if ( ! is_array( $config ) ) {
                continue;
            }

            if ( empty( $config['dashboard_id'] ) ) {
                $config['dashboard_id'] = substr( $option_name, strlen( 'wpd_dashboard_config_' ) );
            }

            $category = wpdai_get_report_category( $config );
            if ( isset( $config['report_category'] ) && $config['report_category'] === $category ) {
                continue;
            }

            $config['report_category'] = $category;
            update_option( $option_name, $config );
            $updated++;

        }

        wpdai_write_log( sprintf( 'Migration report_categories_5_19 completed. %d report(s) updated.', $updated ), 'migration' );

        $this->mark_migration_completed( 'report_categories_5_19' );

        return true;

    }

    /**
     * Replace a leading word in widget titles and labels, recursively.
     *
     * @param array $data     Widget data.
     * @param array $prefixes Old prefix => new prefix.
     * @return array
     */
    private function rename_widget_labels( $data, $prefixes ) {

        foreach ( $data as $key => $value ) {

            if ( is_array( $value ) ) {
                $data[ $key ] = $this->rename_widget_labels( $value, $prefixes );
                continue;
            }

            if ( ! is_string( $value ) || ! in_array( $key, array( 'title', 'label' ), true ) ) {
                continue;
            }

            foreach ( $prefixes as $old => $new ) {
                if ( 0 === strpos( $value, $old ) ) {
                    $data[ $key ] = $new . substr( $value, strlen( $old ) );
                    break;
                }
            }

        }

        return $data;

    }

    /**
     * Option that stores the session-table ID cursor for the landing-page backfill.
     */
    const BACKFILL_LANDING_CURSOR_OPTION = 'wpd_ai_backfill_untagged_landing_cursor';

    /**
     * Migration: upgrade untagged session landing pages from tagged event URLs.
     *
     * Finds sessions whose stored landing page has no campaign/click-id params,
     * then sets landing_page to the earliest same-session event URL that does.
     * Also updates matching order meta. Safe to re-run.
     *
     * @return bool
     */
    public function backfill_untagged_session_landing_pages() {

        wpdai_write_log( 'Starting migration: backfill_untagged_session_landing_pages', 'migration' );

        if ( ! function_exists( 'wpdai_url_has_tracking_params' ) || ! function_exists( 'wpdai_choose_first_touch_landing_page' ) ) {
            wpdai_write_log( 'Attribution helpers are not available. Migration cannot proceed.', 'migration_error' );
            return false;
        }

        global $wpdb;

        $db_interactor      = new WPDAI_Database_Interactor();
        $session_data_table = $db_interactor->session_data_table;
        $events_table       = $db_interactor->events_table;
        $batch_size         = 200;
        $max_batches        = wp_doing_ajax() ? 200 : 40;
        $total_updated      = 0;
        $total_orders       = 0;
        $cursor             = (int) get_option( self::BACKFILL_LANDING_CURSOR_OPTION, 0 );
        $untagged_sql       = $this->get_untagged_landing_sql( 'landing_page' );
        $event_like_sql     = $this->get_tagged_url_like_sql( 'page_href' );

        for ( $batch_number = 1; $batch_number <= $max_batches; $batch_number++ ) {
            $id_sql    = $wpdb->prepare( 'ID > %d', $cursor );
            $limit_sql = $wpdb->prepare( 'LIMIT %d', $batch_size );
            $session_sql = "SELECT ID, session_id, landing_page
                FROM {$session_data_table}
                WHERE {$untagged_sql}
                AND {$id_sql}
                ORDER BY ID ASC
                {$limit_sql}";

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name and LIKE fragments are escaped separately; IDs are prepared.
            $sessions = $wpdb->get_results( $session_sql, ARRAY_A );

            if ( ! is_array( $sessions ) || empty( $sessions ) ) {
                delete_option( self::BACKFILL_LANDING_CURSOR_OPTION );
                /* translators: %d: Number of updated sessions */
                wpdai_write_log( sprintf( __( 'Migration backfill_untagged_session_landing_pages completed. Updated %d sessions.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $total_updated ), 'migration' );
                $this->mark_migration_completed( 'backfill_untagged_session_landing_pages' );
                return true;
            }

            $cursor      = (int) end( $sessions )['ID'];
            $session_ids = array();
            $by_session  = array();

            foreach ( $sessions as $session ) {
                $session_id = isset( $session['session_id'] ) ? (string) $session['session_id'] : '';
                if ( '' === $session_id ) {
                    continue;
                }
                $session_ids[]            = $session_id;
                $by_session[ $session_id ] = isset( $session['landing_page'] ) ? (string) $session['landing_page'] : '';
            }

            $upgraded = array();
            if ( ! empty( $session_ids ) ) {
                $placeholders = implode( ',', array_fill( 0, count( $session_ids ), '%s' ) );
                $in_sql       = $wpdb->prepare( $placeholders, ...$session_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholder count matches session IDs.
                $event_sql    = "SELECT session_id, page_href
                    FROM {$events_table}
                    WHERE session_id IN ({$in_sql})
                    AND page_href != ''
                    AND {$event_like_sql}
                    ORDER BY date_created_gmt ASC";

                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Session IDs are prepared; LIKE fragments are escaped separately.
                $events = $wpdb->get_results( $event_sql, ARRAY_A );

                if ( is_array( $events ) ) {
                    foreach ( $events as $event ) {
                        $session_id = isset( $event['session_id'] ) ? (string) $event['session_id'] : '';
                        $page_href  = isset( $event['page_href'] ) ? (string) $event['page_href'] : '';

                        if ( '' === $session_id || isset( $upgraded[ $session_id ] ) ) {
                            continue;
                        }

                        if ( $this->is_unusable_backfill_url( $page_href ) ) {
                            continue;
                        }

                        if ( ! wpdai_url_has_tracking_params( $page_href ) ) {
                            continue;
                        }

                        $existing = isset( $by_session[ $session_id ] ) ? $by_session[ $session_id ] : '';
                        $chosen   = wpdai_choose_first_touch_landing_page( $existing, $page_href );

                        if ( '' !== $chosen && $chosen !== $existing ) {
                            $upgraded[ $session_id ] = $chosen;
                        }
                    }
                }
            }

            foreach ( $upgraded as $session_id => $landing_page ) {
                $updated = $wpdb->update(
                    $session_data_table,
                    array( 'landing_page' => $landing_page ),
                    array( 'session_id' => $session_id ),
                    array( '%s' ),
                    array( '%s' )
                );

                if ( false !== $updated ) {
                    $total_updated += (int) $updated;
                }
            }

            if ( ! empty( $upgraded ) ) {
                $total_orders += $this->backfill_order_landing_pages( $upgraded );
            }

            update_option( self::BACKFILL_LANDING_CURSOR_OPTION, $cursor, false );

            /* translators: 1: Batch number, 2: Sessions upgraded in this batch, 3: Total upgraded */
            wpdai_write_log( sprintf( __( 'Migration backfill_untagged_session_landing_pages batch %1$d upgraded %2$d sessions (Total: %3$d).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $batch_number, count( $upgraded ), $total_updated ), 'migration' );

            if ( count( $sessions ) < $batch_size ) {
                delete_option( self::BACKFILL_LANDING_CURSOR_OPTION );
                /* translators: 1: Updated sessions, 2: Updated orders */
                wpdai_write_log( sprintf( __( 'Migration backfill_untagged_session_landing_pages completed. Updated %1$d sessions and %2$d orders.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $total_updated, $total_orders ), 'migration' );
                $this->mark_migration_completed( 'backfill_untagged_session_landing_pages' );
                return true;
            }
        }

        if ( class_exists( 'WPDAI_Action_Scheduler' ) ) {
            $action_scheduler = new WPDAI_Action_Scheduler();
            $action_scheduler->schedule_one_off_event( 'wpd_ai_migration_backfill_untagged_session_landing_pages', 15 );
        }

        /* translators: 1: Updated sessions so far, 2: Cursor ID */
        wpdai_write_log( sprintf( __( 'Migration backfill_untagged_session_landing_pages paused after %1$d updates (cursor ID %2$d). Another pass is scheduled.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $total_updated, $cursor ), 'migration' );

        return true;

    }

    /**
     * SQL fragment: column looks like it has no campaign or click-id params.
     *
     * @param string $column Column name.
     * @return string
     */
    private function get_untagged_landing_sql( $column ) {
        $likes = array();
        foreach ( $this->get_backfill_tracking_needles() as $needle ) {
            $likes[] = $this->build_url_like_clause( $column, $needle, true );
        }

        return "({$column} IS NULL OR {$column} = '' OR (" . implode( ' AND ', $likes ) . '))';
    }

    /**
     * SQL fragment: column likely contains a campaign or click-id param.
     *
     * @param string $column Column name.
     * @return string
     */
    private function get_tagged_url_like_sql( $column ) {
        $likes = array();
        foreach ( $this->get_backfill_tracking_needles() as $needle ) {
            $likes[] = $this->build_url_like_clause( $column, $needle, false );
        }

        return '(' . implode( ' OR ', $likes ) . ')';
    }

    /**
     * Escaped LIKE comparison for a tracking-param needle.
     *
     * Built without $wpdb->prepare() so % characters are not treated as placeholders.
     *
     * @param string $column Column name.
     * @param string $needle Query-string needle, e.g. gclid=.
     * @param bool   $not    Whether to use NOT LIKE.
     * @return string
     */
    private function build_url_like_clause( $column, $needle, $not ) {
        global $wpdb;

        $like = '%' . $wpdb->esc_like( $needle ) . '%';
        $op   = $not ? 'NOT LIKE' : 'LIKE';

        return $column . ' ' . $op . " '" . esc_sql( $like ) . "'";
    }

    /**
     * High-confidence query-string needles used to prefilter URLs in SQL.
     *
     * @return array<int, string>
     */
    private function get_backfill_tracking_needles() {
        return array(
            'gclid=',
            'gbraid=',
            'wbraid=',
            'dclid=',
            'fbclid=',
            'msclkid=',
            'utm_source=',
            'utm_medium=',
            'utm_campaign=',
            'google_cid=',
            'gad_source=',
            'gad_campaignid=',
        );
    }

    /**
     * AJAX / checkout endpoints should not become a landing page.
     *
     * @param string $url Candidate URL.
     * @return bool
     */
    private function is_unusable_backfill_url( $url ) {
        if ( ! is_string( $url ) || '' === $url ) {
            return true;
        }

        $lower = strtolower( $url );
        if ( str_contains( $lower, 'wc-ajax=' ) || str_contains( $lower, 'admin-ajax' ) || str_contains( $lower, 'wp-admin' ) || str_contains( $lower, 'wp-login' ) ) {
            return true;
        }

        return false;
    }

    /**
     * Copy upgraded landing pages onto orders that stored the same session id.
     *
     * @param array<string, string> $upgraded Session ID => landing page.
     * @return int Orders updated.
     */
    private function backfill_order_landing_pages( $upgraded ) {
        if ( empty( $upgraded ) || ! function_exists( 'wc_get_orders' ) ) {
            return 0;
        }

        $orders = wc_get_orders(
            array(
                'limit'      => 250,
                'return'     => 'objects',
                'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-off migration lookup by session id.
                    array(
                        'key'     => '_wpd_ai_session_id',
                        'value'   => array_keys( $upgraded ),
                        'compare' => 'IN',
                    ),
                ),
            )
        );

        if ( empty( $orders ) ) {
            return 0;
        }

        $updated = 0;

        foreach ( $orders as $order ) {
            if ( ! is_a( $order, 'WC_Order' ) ) {
                continue;
            }

            $session_id = (string) $order->get_meta( '_wpd_ai_session_id' );
            if ( '' === $session_id || ! isset( $upgraded[ $session_id ] ) ) {
                continue;
            }

            $current = (string) $order->get_meta( '_wpd_ai_landing_page' );
            $chosen  = wpdai_choose_first_touch_landing_page( $current, $upgraded[ $session_id ] );

            if ( '' === $chosen || $chosen === $current ) {
                continue;
            }

            $order->update_meta_data( '_wpd_ai_landing_page', $chosen );

            $query_params = function_exists( 'wpdai_get_query_params' ) ? wpdai_get_query_params( $chosen ) : array();
            if ( isset( $query_params['google_cid'] ) && is_numeric( $query_params['google_cid'] ) && '' === (string) $order->get_meta( '_wpd_ai_google_campaign_id' ) ) {
                $order->update_meta_data( '_wpd_ai_google_campaign_id', trim( (string) $query_params['google_cid'] ) );
            }

            $order->save();
            $updated++;
        }

        return $updated;
    }

    /**
     * Enqueue migration script
     * 
     * @return void
     */
    private function enqueue_migration_script() {
        // Use constant if available (defined in main plugin file)
        if ( defined( 'WPD_AI_URL_PATH' ) ) {
            $js_url = WPD_AI_URL_PATH . 'assets/js/wpd-migration.js';
        } else {
            // Fallback: calculate from current file location
            // This file is in: includes/classes/
            // We need plugin root URL: wp-content/plugins/wp-davies-alpha-insights/
            $plugin_root_file = dirname( dirname( dirname( __FILE__ ) ) ) . '/wpd-alpha-insights.php';
            $js_url = plugin_dir_url( $plugin_root_file ) . 'assets/js/wpd-migration.js';
        }
        
        $js_version = defined( 'WPD_AI_VER' ) ? WPD_AI_VER : '1.0.0';

        wp_enqueue_script(
            'wpd-migration',
            $js_url,
            array( 'jquery' ),
            $js_version,
            true
        );

        // Localize script with data
        wp_localize_script(
            'wpd-migration',
            'wpdMigrationVars',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( WPD_AI_AJAX_NONCE_ACTION ),
                'strings' => array(
                    'running' => __( 'Running...', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                    'runMigration' => __( 'Run Migration', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                    'completed' => __( 'Completed', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                    'ran' => __( 'Ran:', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                    'migrationFailed' => __( 'Migration failed. Please check logs.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                    'errorRunningMigration' => __( 'Error running migration. Please try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
                ),
            )
        );
    }

    /**
     * Render migrations management table
     * 
     * @return void
     */
    public function render_migrations_table() {
        // Enqueue migration script
        $this->enqueue_migration_script();
        
        $available_migrations = $this->get_available_migrations();
        ?>
        <div class="wpd-wrapper">
            <div class="wpd-section-heading"><?php esc_html_e( 'Migrations', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
            <div class="wpd-notice wpd-notice-info" style="background-color: #e7f5fe; border-left: 4px solid #2271b1; padding: 12px; margin: 15px 0;">
                <p style="margin: 0;">
                    <strong><?php esc_html_e( 'Info:', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></strong> 
                    <?php esc_html_e( 'Migrations are data updates that run automatically after plugin updates. You can manually trigger them here if needed.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
                </p>
            </div>
        </div>
        <div class="wpd-wrapper">
            <table class="wpd-table fixed widefat">
                <thead>
                    <tr>
                        <th style="width: 25%;"><?php esc_html_e( 'Migration', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
                        <th style="width: 40%;"><?php esc_html_e( 'Description', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
                        <th style="width: 20%;"><?php esc_html_e( 'Status', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
                        <th style="width: 15%;"><?php esc_html_e( 'Actions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $available_migrations as $migration_key => $migration_data ) : 
                        $status = $this->get_migration_status( $migration_key );
                        ?>
                        <tr class="wpd-migration-row" data-migration-key="<?php echo esc_attr( $migration_key ); ?>">
                            <td>
                                <strong><?php echo esc_html( $migration_data['name'] ); ?></strong>
                                <br>
                                <span class="wpd-meta" style="font-size: 11px; color: #666;">
                                    <?php echo esc_html( sprintf( __( 'Version: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $migration_data['version'] ) ); ?>
                                </span>
                            </td>
                            <td>
                                <span class="wpd-meta"><?php echo esc_html( $migration_data['description'] ); ?></span>
                            </td>
                            <td>
                                <?php if ( $status['completed'] ) : ?>
                                    <span class="wpd-meta" style="color: #00a32a;">
                                        <span class="dashicons dashicons-yes-alt" style="font-size: 16px; vertical-align: middle;"></span>
                                        <?php esc_html_e( 'Completed', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
                                    </span>
                                    <?php if ( $status['completion_time_formatted'] ) : ?>
                                        <br>
                                        <span class="wpd-meta" style="font-size: 11px; color: #666;">
                                            <?php echo esc_html( sprintf( __( 'Ran: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $status['completion_time_formatted'] ) ); ?>
                                        </span>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <span class="wpd-meta" style="color: #d63638;">
                                        <span class="dashicons dashicons-clock" style="font-size: 16px; vertical-align: middle;"></span>
                                        <?php esc_html_e( 'Pending', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button 
                                    type="button" 
                                    class="button button-secondary wpd-run-migration" 
                                    data-migration-key="<?php echo esc_attr( $migration_key ); ?>"
                                    data-migration-name="<?php echo esc_attr( $migration_data['name'] ); ?>"
                                >
                                    <?php esc_html_e( 'Run Migration', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * AJAX handler to run a migration manually
     * 
     * @return void
     */
    public function run_migration_ajax_handler() {
        // Verify AJAX request
        if ( ! function_exists( 'wpdai_verify_ajax_request' ) ) {
            require_once( WPD_AI_PATH . 'includes/wpd-ajax.php' );
        }
        
        if ( ! wpdai_verify_ajax_request() ) {
            return; // wpdai_verify_ajax_request sends JSON error and dies
        }

        // Get migration key
        $migration_key = isset( $_POST['migration_key'] ) ? sanitize_text_field( $_POST['migration_key'] ) : '';
        
        if ( empty( $migration_key ) ) {
            wp_send_json_error( array( 'message' => __( 'Migration key is required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
            return;
        }

        // Get available migrations
        $available_migrations = $this->get_available_migrations();
        
        if ( ! isset( $available_migrations[ $migration_key ] ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid migration key.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
            return;
        }

        // Get the migration method name
        $migration_data = $available_migrations[ $migration_key ];
        $method_name = $migration_key;
        
        // Check if method exists
        if ( ! method_exists( $this, $method_name ) ) {
            wp_send_json_error( array( 'message' => __( 'Migration method not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
            return;
        }

        // Run the migration
        $result = call_user_func( array( $this, $method_name ) );
        
        if ( $result ) {
            // Get updated status after migration
            $status = $this->get_migration_status( $migration_key );
            /* translators: %s: Migration name */
            wp_send_json_success( array( 
                'message' => sprintf( __( 'Migration "%s" completed successfully.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), esc_html( $migration_data['name'] ) ),
                'completion_time' => $status['completion_time_formatted'] ? esc_html( $status['completion_time_formatted'] ) : ''
            ) );
        } else {
            /* translators: %s: Migration name */
            wp_send_json_error( array( 
                'message' => sprintf( __( 'Migration "%s" failed. Please check the logs for details.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), esc_html( $migration_data['name'] ) )
            ) );
        }
    }

}

// Initialize the class
WPDAI_Migration::get_instance();

