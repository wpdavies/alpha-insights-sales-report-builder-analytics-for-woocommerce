<?php
/**
 * Stored traffic source per session.
 *
 * The analytics report groups and filters sessions by traffic source (Organic, Social, Google Ads...).
 * It used to work that out from the landing page, referrer and user agent of every session on every
 * report. The session_data table now stores it in a traffic_source column: session tracking writes it,
 * and this class fills it in for older sessions in the background.
 *
 * Stored values are only used once every session has one for the current detection rules. Until then
 * reports work it out as before. Bump VERSION whenever WPDAI_Traffic_Type_Detection changes how it
 * labels traffic: every session is then worked out again.
 *
 * @package Alpha Insights
 * @since 5.18.5
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

/**
 * Traffic source backfill.
 */
class WPDAI_Traffic_Source_Backfill {

	/**
	 * Detection rules version. Bump when WPDAI_Traffic_Type_Detection changes its results.
	 */
	const VERSION = 1;

	/**
	 * Option holding the backfill state.
	 */
	const STATE_OPTION = 'wpd_ai_traffic_source_backfill';

	/**
	 * Action Scheduler hook for a backfill run.
	 */
	const HOOK = 'wpd_ai_traffic_source_backfill';

	/**
	 * Transient lock, so only one run works at a time.
	 */
	const LOCK = 'wpd_ai_traffic_source_backfill_lock';

	/**
	 * Per-request copy of the state.
	 *
	 * @var array|null
	 */
	protected static $state = null;

	/**
	 * Register the Action Scheduler hook.
	 *
	 * @return void
	 */
	public static function init() {

		add_action( self::HOOK, array( __CLASS__, 'run' ) );

	}

	/**
	 * Backfill state.
	 *
	 * @return array{column_ready: bool, version: int, last_id: int, complete: bool}
	 */
	public static function get_state() {

		if ( null === self::$state ) {
			$state       = get_option( self::STATE_OPTION, array() );
			$state       = is_array( $state ) ? $state : array();
			self::$state = array(
				'column_ready' => ! empty( $state['column_ready'] ),
				'version'      => isset( $state['version'] ) ? (int) $state['version'] : 0,
				'last_id'      => isset( $state['last_id'] ) ? (int) $state['last_id'] : 0,
				'complete'     => ! empty( $state['complete'] ),
			);
		}

		return self::$state;
	}

	/**
	 * Save the backfill state.
	 *
	 * @param array $state State.
	 * @return void
	 */
	protected static function save_state( $state ) {

		self::$state = $state;
		update_option( self::STATE_OPTION, $state, false );

	}

	/**
	 * Whether the session_data table has the traffic_source column.
	 *
	 * @return bool
	 */
	public static function column_ready() {

		$state = self::get_state();
		return $state['column_ready'];
	}

	/**
	 * Whether reports can use stored traffic sources: every session has one for the current rules.
	 *
	 * @return bool
	 */
	public static function stored_values_usable() {

		$state = self::get_state();
		return (bool) apply_filters(
			'wpd_ai_use_stored_traffic_source',
			$state['column_ready'] && $state['complete'] && self::VERSION === $state['version']
		);
	}

	/**
	 * Called by the database upgrade once the column exists. Starts the backfill.
	 *
	 * @return void
	 */
	public static function mark_column_ready() {

		global $wpdb;

		$table  = ( new WPDAI_Database_Interactor() )->session_data_table;
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = DATABASE() AND table_name = %s AND column_name = %s',
				$table,
				'traffic_source'
			)
		);

		if ( ! $exists ) {
			return;
		}

		$state                 = self::get_state();
		$state['column_ready'] = true;
		self::save_state( $state );

		self::maybe_schedule( 30 );
	}

	/**
	 * Schedule a backfill run when one is needed and none is waiting.
	 *
	 * @param int $delay Seconds from now.
	 * @return bool True when a run was scheduled.
	 */
	public static function maybe_schedule( $delay = 60 ) {

		$state = self::get_state();

		if ( ! $state['column_ready'] || ( $state['complete'] && self::VERSION === $state['version'] ) ) {
			return false;
		}

		if ( ! function_exists( 'as_schedule_single_action' ) || ! function_exists( 'as_get_scheduled_actions' ) ) {
			return false;
		}

		$pending = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);

		if ( ! empty( $pending ) ) {
			return false;
		}

		as_schedule_single_action( time() + max( 0, (int) $delay ), self::HOOK, array(), 'wpd_alpha_insights' );

		return true;
	}

	/**
	 * Work out a session's traffic source, as reports do.
	 *
	 * @param string|null $landing_page    Landing page URL.
	 * @param string|null $referral_url    Referral URL.
	 * @param mixed       $additional_data Session additional_data (JSON string or array), holding the user agent.
	 * @return string Traffic source label.
	 */
	public static function detect( $landing_page, $referral_url, $additional_data ) {

		$query_parameters = array();

		if ( is_string( $landing_page ) && '' !== $landing_page ) {
			$parsed_url = wp_parse_url( htmlspecialchars_decode( $landing_page ) );
			if ( ! empty( $parsed_url['query'] ) ) {
				parse_str( $parsed_url['query'], $query_parameters );
			}
		}

		$user_agent = ! empty( $additional_data ) ? WPDAI_Traffic_Type_Detection::user_agent_from_additional_data( $additional_data ) : '';

		$detection = new WPDAI_Traffic_Type_Detection( $referral_url, $query_parameters, $user_agent );

		return (string) $detection->determine_traffic_source();
	}

	/**
	 * Fill in traffic sources, oldest sessions first, for about 20 seconds. Books the next run while
	 * sessions remain.
	 *
	 * Filters: wpd_ai_traffic_source_backfill_batch_size (rows per query, default 2000),
	 * wpd_ai_traffic_source_backfill_time_budget (seconds, default 20).
	 *
	 * @return void
	 */
	public static function run() {

		global $wpdb;

		$state = self::get_state();

		if ( ! $state['column_ready'] ) {
			return;
		}

		// New detection rules: work every session out again.
		if ( self::VERSION !== $state['version'] ) {
			$state['version']  = self::VERSION;
			$state['last_id']  = 0;
			$state['complete'] = false;
			self::save_state( $state );
		}

		if ( $state['complete'] ) {
			return;
		}

		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		$table       = ( new WPDAI_Database_Interactor() )->session_data_table;
		$batch_size  = max( 100, (int) apply_filters( 'wpd_ai_traffic_source_backfill_batch_size', 2000 ) );
		$time_budget = max( 1, (int) apply_filters( 'wpd_ai_traffic_source_backfill_time_budget', 20 ) );
		$started     = microtime( true );
		$processed   = 0;

		while ( microtime( true ) - $started < $time_budget ) {

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted source.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, landing_page, referral_url, additional_data FROM $table WHERE ID > %d ORDER BY ID ASC LIMIT %d",
					$state['last_id'],
					$batch_size
				),
				ARRAY_A
			);

			if ( $wpdb->last_error ) {
				wpdai_write_log( 'Traffic source backfill could not read sessions: ' . $wpdb->last_error, 'db_error' );
				break;
			}

			if ( empty( $rows ) ) {
				$state['complete'] = true;
				break;
			}

			// One UPDATE per traffic source in the batch.
			$ids_by_source = array();
			foreach ( $rows as $row ) {
				$source                     = self::detect( $row['landing_page'], $row['referral_url'], $row['additional_data'] );
				$ids_by_source[ $source ][] = (int) $row['ID'];
			}

			$failed = false;
			foreach ( $ids_by_source as $source => $ids ) {
				foreach ( array_chunk( $ids, 1000 ) as $ids_chunk ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted source, IDs are integers.
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE $table SET traffic_source = %s WHERE ID IN (" . implode( ',', $ids_chunk ) . ')',
							$source
						)
					);
					if ( $wpdb->last_error ) {
						wpdai_write_log( 'Traffic source backfill could not update sessions: ' . $wpdb->last_error, 'db_error' );
						$failed = true;
						break 2;
					}
				}
			}

			if ( $failed ) {
				break;
			}

			$last_row         = end( $rows );
			$state['last_id'] = (int) $last_row['ID'];
			$processed       += count( $rows );
			self::save_state( $state );

			if ( count( $rows ) < $batch_size ) {
				$state['complete'] = true;
				break;
			}
		}

		self::save_state( $state );
		delete_transient( self::LOCK );

		wpdai_write_log(
			sprintf( 'Traffic source backfill: %d sessions in %.1f s, up to ID %d%s.', $processed, microtime( true ) - $started, $state['last_id'], $state['complete'] ? ', complete' : '' ),
			'db_upgrade'
		);

		if ( ! $state['complete'] ) {
			self::maybe_schedule( 60 );
		}
	}

}

WPDAI_Traffic_Source_Backfill::init();
