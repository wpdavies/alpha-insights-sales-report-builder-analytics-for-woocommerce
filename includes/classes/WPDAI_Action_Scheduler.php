<?php
/**
 *
 * Action Scheduler class responsible for single events & cron tasks
 * Implements the WooCommerce Action Scheduler
 *
 * @package Alpha Insights
 * @version 4.4.0
 * @since 4.4.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Action_Scheduler {

    public const EVENT_GROUP_SLUG                   = 'WP Davies';
    public const SINGLE_EVENT_REBUILD_PRODUCT_CACHE = 'wpd_rebuild_product_cache';
    public const SINGLE_EVENT_MIGRATION_RUNNER      = 'wpd_ai_migration_runner';
    public const RECURRING_EVENT_MIGRATION_CHECK    = 'wpd_schedule_migration_check';

    /** Product statistics refresh: 4 times a day. Not time-critical. */
    public const PRODUCT_ANALYTICS_INTERVAL         = 6 * 3600;

    /** Autoloaded option recording when recurring schedules were last verified. */
    public const SCHEDULES_VERIFIED_OPTION          = 'wpd_ai_schedules_verified';

    /** How long a schedule verification stays fresh. */
    public const SCHEDULES_VERIFY_INTERVAL          = HOUR_IN_SECONDS;

    /** Guards against registering the option-change listeners twice (Pro subclass). */
    private static $listeners_registered = false;

    /**
     * Class constructor: hooks into WooCommerce's Action Scheduler.
     */
    public function __construct() {

        // Setup the recurring actions. Stays on init (10): integrations register
        // their schedules on init 4-5, before this runs.
        add_action('init', array( $this, 'schedule_recurring_events' ));

        // Re-verify schedules on the next request when a setting that controls one changes
        $this->register_schedule_setting_listeners();

        // Free actions
        add_action( 'wpd_schedule_emails',                              'wpdai_schedule_emails_function' );
        add_action( 'wpd_schedule_log_cleanup',                         'wpdai_schedule_log_cleanup_function' );
        add_action( 'wpd_schedule_analytics_db_cleanup',                'wpdai_schedule_analytics_db_cleanup_function' );
        add_action( 'wpd_schedule_database_upgrade',                    'wpdai_schedule_database_upgrade_function' );
        add_action( 'wpd_schedule_product_analytics_collector',         'wpdai_collect_product_statistics_cron' );
        add_action( 'wpd_schedule_customer_analytics_collector',        'wpdai_collect_customer_statistics_cron' );
        add_action( 'wpd_schedule_order_calculation_cache_collector',   'wpdai_fetch_and_store_last_n_uncached_orders_cron' );
        add_action( 'wpd_ai_order_cache_collector_followup',            'wpdai_fetch_and_store_last_n_uncached_orders_cron' );
        add_action( 'wpd_schedule_analytics_table_object_id_check',     'wpdai_set_post_id_post_type_on_null_events_analytics_table' );
        
        // Migration check - use lazy loading to avoid class dependency issues
        if ( class_exists( 'WPDAI_Migration' ) ) {
            add_action( self::RECURRING_EVENT_MIGRATION_CHECK, array( WPDAI_Migration::get_instance(), 'run_pending_migrations' ) );
        }

        // All single action hooks will need to run off this
        add_action( self::SINGLE_EVENT_REBUILD_PRODUCT_CACHE,           'wpdai_delete_all_product_cache');
        
    }

    /**
     * Make sure every recurring task is scheduled.
     *
     * Runs on init, but only queries Action Scheduler when verification is due:
     * at most once an hour, after a plugin version change, or after a setting
     * that controls a schedule changes. Otherwise it costs one autoloaded
     * get_option() and no queries.
     *
     * @return void
     */
    public function schedule_recurring_events() {

        // One-off: clear duplicate recurring actions left by the old non-unique scheduling.
        $this->remove_duplicate_recurring_actions();

        // Drop pending actions whose interval we've since changed, so they're re-added below.
        $this->reschedule_changed_intervals();

        if ( ! $this->schedule_verification_due() ) {
            return;
        }

        if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_next_scheduled_action' ) ) {
            return;
        }

        // Mark as verified before checking, so concurrent requests don't all run the checks.
        update_option(
            self::SCHEDULES_VERIFIED_OPTION,
            array(
                'version' => defined( 'WPD_AI_VER' ) ? WPD_AI_VER : '',
                'until'   => time() + self::SCHEDULES_VERIFY_INTERVAL,
            ),
            true
        );

        /**
         * Action hook to schedule recurring events.
         *
         * Kept for backwards compatibility. Now only fires when schedules are being
         * verified, not on every request. Prefer the wpd_ai_recurring_schedules filter.
         *
         * @param WPDAI_Action_Scheduler $this The instance of the WPDAI_Action_Scheduler class.
         */
        do_action( 'wpd_schedule_recurring_events', $this );

        foreach ( $this->get_recurring_schedules() as $hook => $schedule ) {

            if ( ! is_string( $hook ) || '' === $hook || ! is_array( $schedule ) ) {
                continue;
            }

            $enabled  = ! isset( $schedule['enabled'] ) || (bool) $schedule['enabled'];
            $interval = isset( $schedule['interval'] ) ? (int) $schedule['interval'] : 0;
            $exists   = self::has_scheduled_action( $hook );

            if ( $enabled && $interval > 0 && ! $exists ) {

                $first_run = isset( $schedule['first_run'] ) ? (int) $schedule['first_run'] : time();
                $args      = isset( $schedule['args'] ) && is_array( $schedule['args'] ) ? $schedule['args'] : array();
                $group     = isset( $schedule['group'] ) ? (string) $schedule['group'] : self::EVENT_GROUP_SLUG;

                as_schedule_recurring_action( $first_run, $interval, $hook, $args, $group, true );

            } elseif ( ! $enabled && $exists && empty( $schedule['keep_when_disabled'] ) && function_exists( 'as_unschedule_all_actions' ) ) {

                as_unschedule_all_actions( $hook );
                wpdai_write_log( 'Unscheduled ' . $hook . ' because its feature is disabled.', 'cron' );

            }
        }

    }

    /**
     * The plugin's recurring tasks, keyed by hook.
     *
     * Only built when schedules are being verified, so the settings lookups for
     * the conditional entries don't run on every request.
     *
     * Each entry:
     * - interval  (int)  Seconds between runs.
     * - first_run (int)  Timestamp of the first run when the task is (re)created.
     * - enabled   (bool) Optional, default true. False unschedules an existing task.
     * - keep_when_disabled (bool) Optional. When true, a disabled task is not
     *             scheduled but an existing one is left alone.
     * - args      (array)  Optional, default array().
     * - group     (string) Optional, default self::EVENT_GROUP_SLUG.
     *
     * @return array
     */
    public function get_recurring_schedules() {

        $now = time();

        $schedules = array(
            // Upgrade Database - Once a day, triggered immediately
            'wpd_schedule_database_upgrade' => array(
                'interval'  => DAY_IN_SECONDS,
                'first_run' => $now,
            ),
            // Orders Cache - Every 5 minutes, 250 per run, delay by 10m for initial run
            'wpd_schedule_order_calculation_cache_collector' => array(
                'interval'  => 5 * MINUTE_IN_SECONDS,
                'first_run' => $now + 600,
            ),
            // Clean up the Analytics DB - Once a day
            'wpd_schedule_analytics_db_cleanup' => array(
                'interval'  => DAY_IN_SECONDS,
                'first_run' => $now + 720,
            ),
            // Schedule Emails - Once a day
            'wpd_schedule_emails' => array(
                'interval'  => DAY_IN_SECONDS,
                'first_run' => $now + 900,
            ),
            // Schedule log cleanup - Once a day
            'wpd_schedule_log_cleanup' => array(
                'interval'  => DAY_IN_SECONDS,
                'first_run' => $now + 1200,
            ),
            // Fill in missing object IDs on the analytics table - Once a day
            'wpd_schedule_analytics_table_object_id_check' => array(
                'interval'  => DAY_IN_SECONDS,
                'first_run' => $now + 1500,
            ),
            // Product Analytics - 4 times a day
            'wpd_schedule_product_analytics_collector' => array(
                'interval'  => self::PRODUCT_ANALYTICS_INTERVAL,
                'first_run' => $now + 2400,
            ),
            // Customer Analytics - Hourly
            'wpd_schedule_customer_analytics_collector' => array(
                'interval'  => HOUR_IN_SECONDS,
                'first_run' => $now + 3000,
            ),
            // Check for pending migrations - Once a day
            self::RECURRING_EVENT_MIGRATION_CHECK => array(
                'interval'  => DAY_IN_SECONDS,
                'first_run' => $now + 1800,
            ),
        );

        /**
         * Filter the recurring tasks Alpha Insights keeps scheduled.
         *
         * @param array                  $schedules Recurring tasks keyed by hook.
         * @param WPDAI_Action_Scheduler $this      The scheduler instance.
         */
        $schedules = apply_filters( 'wpd_ai_recurring_schedules', $schedules, $this );

        return is_array( $schedules ) ? $schedules : array();

    }

    /**
     * Whether schedules need verifying on this request.
     *
     * @return bool
     */
    private function schedule_verification_due() {

        $flag = get_option( self::SCHEDULES_VERIFIED_OPTION );

        if ( ! is_array( $flag ) ) {
            return true;
        }

        $version = defined( 'WPD_AI_VER' ) ? WPD_AI_VER : '';

        if ( ! isset( $flag['version'] ) || $flag['version'] !== $version ) {
            return true;
        }

        return ! isset( $flag['until'] ) || (int) $flag['until'] <= time();

    }

    /**
     * Whether a pending or in-progress action exists for a hook.
     *
     * Matches on hook only (any args, any group), like the checks this replaced.
     * One query with Action Scheduler 3.3+, three with the older fallback.
     *
     * @param string $hook Hook name.
     * @return bool
     */
    public static function has_scheduled_action( $hook ) {

        if ( function_exists( 'as_has_scheduled_action' ) ) {
            return (bool) as_has_scheduled_action( $hook );
        }

        return false !== as_next_scheduled_action( $hook );

    }

    /**
     * Force schedules to be verified on the next request.
     *
     * Call this when something changes which tasks should exist or their interval.
     *
     * @return void
     */
    public static function reset_schedule_verification() {
        delete_option( self::SCHEDULES_VERIFIED_OPTION );
    }

    /**
     * Options that control which recurring tasks exist, or their interval.
     *
     * Maps option name => the array keys that matter, or null when any change
     * to the value matters. Keys let us ignore the status and "last run"
     * timestamps some integrations write back to the same option on every run.
     *
     * @return array
     */
    public static function get_schedule_setting_options() {

        $options = array(
            'wpd_ai_api_key'                      => null,
            'wpd_ai_facebook_integration'         => array( 'access_token', 'facebook_api_call_schedule' ),
            'wpd_ai_google_ads_api'               => array( 'refresh_token', 'api_call_schedule' ),
            'wpd_ai_google_ads_api_refresh_token' => null,
            'wpd_ai_webhook_settings'             => array( 'webhook_url', 'webhook_schedule' ),
            'wpd_ai_shipstation_settings'         => null,
            'wpd_ai_starshipit_settings'          => null,
            'wpd_ai_starshipit_api_key'           => null,
            'wpd_ai_starshipit_subscription_key'  => null,
        );

        /**
         * Filter the options whose changes trigger a schedule re-verification.
         *
         * @param array $options Option name => relevant keys (array) or null for the whole value.
         */
        $options = apply_filters( 'wpd_ai_schedule_setting_options', $options );

        return is_array( $options ) ? $options : array();

    }

    /**
     * Reset schedule verification when a setting that controls a schedule changes.
     *
     * Covers settings saves, connect and disconnect, and licence activation
     * without touching each save path.
     *
     * @return void
     */
    private function register_schedule_setting_listeners() {

        if ( self::$listeners_registered ) {
            return;
        }
        self::$listeners_registered = true;

        foreach ( array_keys( self::get_schedule_setting_options() ) as $option ) {
            add_action( 'add_option_' . $option, array( __CLASS__, 'reset_schedule_verification' ) );
            add_action( 'update_option_' . $option, array( __CLASS__, 'maybe_reset_on_setting_update' ), 10, 3 );
            add_action( 'delete_option_' . $option, array( __CLASS__, 'reset_schedule_verification' ) );
        }

    }

    /**
     * update_option_{option} listener: reset verification if a relevant part changed.
     *
     * @param mixed  $old_value Previous value.
     * @param mixed  $new_value New value.
     * @param string $option    Option name.
     * @return void
     */
    public static function maybe_reset_on_setting_update( $old_value, $new_value, $option ) {

        $options = self::get_schedule_setting_options();
        $keys    = isset( $options[ $option ] ) ? $options[ $option ] : null;

        if ( is_array( $keys ) && is_array( $old_value ) && is_array( $new_value ) ) {

            foreach ( $keys as $key ) {
                $old = isset( $old_value[ $key ] ) ? $old_value[ $key ] : null;
                $new = isset( $new_value[ $key ] ) ? $new_value[ $key ] : null;
                if ( $old !== $new ) {
                    self::reset_schedule_verification();
                    return;
                }
            }

            return;
        }

        self::reset_schedule_verification();

    }

    /**
     * Unschedule pending recurring actions whose interval no longer matches the code.
     *
     * Scheduling is unique per hook, so an action already pending at the old
     * interval would otherwise keep it forever. Only does Action Scheduler
     * queries when the interval map differs from the one last applied. To
     * change another task's interval later, add its hook here.
     *
     * @return void
     */
    private function reschedule_changed_intervals() {

        $intervals = array(
            'wpd_schedule_product_analytics_collector' => (int) self::PRODUCT_ANALYTICS_INTERVAL,
        );

        $option_name = 'wpd_ai_recurring_action_intervals';

        if ( get_option( $option_name ) === $intervals ) {
            return;
        }

        if ( ! function_exists( 'as_get_scheduled_actions' ) || ! function_exists( 'as_unschedule_all_actions' ) || ! class_exists( 'ActionScheduler_Store' ) ) {
            return;
        }

        update_option( $option_name, $intervals, true );

        foreach ( $intervals as $hook => $interval ) {

            $actions = as_get_scheduled_actions(
                array(
                    'hook'     => $hook,
                    'group'    => self::EVENT_GROUP_SLUG,
                    'status'   => ActionScheduler_Store::STATUS_PENDING,
                    'per_page' => -1,
                )
            );

            if ( ! is_array( $actions ) ) {
                continue;
            }

            foreach ( $actions as $action ) {

                $schedule = is_object( $action ) && method_exists( $action, 'get_schedule' ) ? $action->get_schedule() : null;

                if ( ! $schedule || ! $schedule->is_recurring() || ! method_exists( $schedule, 'get_recurrence' ) ) {
                    continue;
                }

                if ( (int) $schedule->get_recurrence() !== $interval ) {
                    // Cancels every pending copy of this hook; it's re-added at the new interval below.
                    as_unschedule_all_actions( $hook );
                    self::reset_schedule_verification();
                    wpdai_write_log( 'Rescheduling ' . $hook . ' to run every ' . $interval . ' seconds.', 'cron' );
                    break;
                }
            }
        }

    }

    /**
     * Cancel duplicate pending recurring actions in our group, once.
     *
     * Before 5.14.1 the init check-then-schedule wasn't atomic, so concurrent
     * requests could each add a copy of a recurring action. Every copy recurs,
     * so an hourly task could end up running many times a minute. Keeps the
     * earliest pending action per hook + args and cancels the rest.
     *
     * @return void
     */
    private function remove_duplicate_recurring_actions() {

        $option_name = 'wpd_ai_recurring_actions_deduped';

        if ( get_option( $option_name ) ) {
            return;
        }

        if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( 'ActionScheduler' ) || ! class_exists( 'ActionScheduler_Store' ) ) {
            return;
        }

        // Set first so concurrent requests don't all run the cleanup.
        update_option( $option_name, WPD_AI_VER, true );

        $actions = as_get_scheduled_actions(
            array(
                'group'    => self::EVENT_GROUP_SLUG,
                'status'   => ActionScheduler_Store::STATUS_PENDING,
                'per_page' => -1,
                'orderby'  => 'date',
                'order'    => 'ASC',
            )
        );

        if ( ! is_array( $actions ) || empty( $actions ) ) {
            return;
        }

        $seen      = array();
        $cancelled = 0;
        $store     = ActionScheduler::store();

        foreach ( $actions as $action_id => $action ) {

            if ( ! is_object( $action ) || ! method_exists( $action, 'get_schedule' ) || ! $action->get_schedule()->is_recurring() ) {
                continue;
            }

            $key = $action->get_hook() . '|' . md5( wp_json_encode( $action->get_args() ) );

            if ( ! isset( $seen[ $key ] ) ) {
                $seen[ $key ] = true;
                continue;
            }

            try {
                $store->cancel_action( $action_id );
                $cancelled++;
            } catch ( Exception $e ) {
                wpdai_write_log( 'Could not cancel duplicate scheduled action ' . $action_id . ': ' . $e->getMessage(), 'cron' );
            }
        }

        if ( $cancelled > 0 ) {
            wpdai_write_log( 'Cancelled ' . $cancelled . ' duplicate recurring scheduled actions.', 'cron' );
        }

    }

    /**
     * Method to schedule a one-off event.
     * 
     * @param string $hook_name (Required) The unique hook name for this action, only accepts the static parms in this class
     * @param int $delay_in_seconds (Optional) The delay in seconds before the event runs. Default is 0 (run immediately).
     * 
     *  @return bool Returns true if it is scheduled in or false on failure
     */
    public function schedule_one_off_event( $hook_name, $delay_in_seconds = 0, $args = array()) {

        if (!as_next_scheduled_action( $hook_name )) {
            $result = as_schedule_single_action( time(), $hook_name, $args, self::EVENT_GROUP_SLUG );
            return ( $result ) ? true : false;
        }

        return true;
    }
}

// Initialize the class
new WPDAI_Action_Scheduler();