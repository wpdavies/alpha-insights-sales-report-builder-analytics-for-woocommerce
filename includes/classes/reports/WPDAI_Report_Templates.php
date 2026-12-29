<?php
/**
 * The 6.0 default report templates: includes/reports/v6/{slug}.json, schema 2 with template_id,
 * template_version and changes. Built by scripts/build-report-templates.php until 3.1, edited by hand after.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */

defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Templates {

	/** @var array|null Templates by slug, read once a request. */
	private static $templates = null;

	/**
	 * Option holding the plugin version whose templates maybe_update_all() last checked.
	 */
	const CHECKED_OPTION = 'wpd_ai_report_templates_checked_version';

	/**
	 * Hooks: unchanged default reports update themselves once per set of templates.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_update_all' ) );
	}

	/**
	 * Folder the templates are in.
	 *
	 * @return string
	 */
	public static function dir() {
		return WPD_AI_PATH . 'includes/reports/v6/';
	}

	/**
	 * Every template, by slug, in menu order.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$templates ) {
			return self::$templates;
		}
		self::$templates = array();
		foreach ( (array) glob( self::dir() . '*.json' ) as $file ) {
			if ( 'retired.json' === basename( $file ) ) {
				continue;
			}
			$template = json_decode( (string) file_get_contents( $file ), true );
			if ( is_array( $template ) && ! empty( $template['template_id'] ) && WPDAI_Report_Schema::is_current( $template ) ) {
				self::$templates[ $template['template_id'] ] = $template;
			}
		}
		uasort( self::$templates, function ( $a, $b ) {
			return ( (int) ( $a['menu_order'] ?? 0 ) ) <=> ( (int) ( $b['menu_order'] ?? 0 ) );
		} );
		return self::$templates;
	}

	/**
	 * One template.
	 *
	 * @param string $slug Template ID.
	 * @return array|null
	 */
	public static function get( $slug ) {
		$all = self::all();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * 5.x default reports 6.0 no longer installs: slug => { replaced_by, note }.
	 *
	 * @return array
	 */
	public static function retired() {
		$retired = json_decode( (string) @file_get_contents( self::dir() . 'retired.json' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing file means none.
		return is_array( $retired ) ? $retired : array();
	}

	/**
	 * A template as a report: the template fields removed.
	 *
	 * @param array $template Template.
	 * @return array
	 */
	public static function as_report( array $template ) {
		unset( $template['template_id'], $template['template_version'], $template['changes'] );
		return $template;
	}

	/*
	 * Installed default reports and their updates.
	 *
	 * An installed default report carries template { id, version, fingerprint, dismissed? }: the template
	 * and version it was installed from, and the fingerprint of what was installed. While the report's own
	 * fingerprint still matches, nobody has changed it, and a newer template version replaces it on its own.
	 * Once it differs, the report shows Update available instead, and the store owner chooses.
	 */

	/** Keys the fingerprint covers: what the template decides. */
	const FINGERPRINT_KEYS = array( 'name', 'description', 'realtime_data', 'widgets' );

	/** Keys a store owner sets for their store, kept through an update. */
	const STORE_KEYS = array( 'dashboard_id', 'menu_order', 'appear_in_menu', 'icon', 'color', 'live_share_links', 'created_at' );

	/** Default reports 5.x shipped hidden from the menu. */
	const SHIPPED_HIDDEN = array( 'coupons', 'profit-loss-statement', 'taxes' );

	/** Date keys of filters, kept through an update. data_filters come from the template. */
	const STORE_FILTER_KEYS = array( 'date_preset', 'date_from', 'date_to', 'comparison_date_selection' );

	/**
	 * Whether installed default reports are updated from these templates. On with
	 * WPDAI_Report_Schema::SAVE_ON_READ: 6.0 retired the 5.x viewer, so installed reports no longer need
	 * to stay readable by it.
	 *
	 * @return bool
	 */
	public static function updates_enabled() {
		/**
		 * Whether default reports are updated from the 6.0 templates.
		 *
		 * @since 6.0.0
		 * @param bool $enabled Default WPDAI_Report_Schema::SAVE_ON_READ.
		 */
		return (bool) apply_filters( 'wpd_ai_report_template_updates_enabled', WPDAI_Report_Schema::SAVE_ON_READ );
	}

	/**
	 * Fingerprint of a report's content: the template keys and the data filters, in a fixed key order,
	 * with empty values left out, so saving a report unchanged keeps its fingerprint.
	 *
	 * @param array $report Schema 2 report, or template.
	 * @return string
	 */
	public static function fingerprint( array $report ) {
		$content = array();
		foreach ( self::FINGERPRINT_KEYS as $key ) {
			$content[ $key ] = isset( $report[ $key ] ) ? $report[ $key ] : null;
		}
		$content['data_filters'] = isset( $report['filters']['data_filters'] ) ? $report['filters']['data_filters'] : null;
		return md5( (string) wp_json_encode( self::canonical( $content ) ) );
	}

	/**
	 * A value with object keys sorted, empty values removed and numeric strings as numbers.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function canonical( $value ) {
		if ( is_array( $value ) ) {
			$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			$out     = array();
			foreach ( $value as $key => $item ) {
				$item = self::canonical( $item );
				if ( null === $item || '' === $item || array() === $item ) {
					continue;
				}
				$out[ $key ] = $item;
			}
			if ( $is_list ) {
				return array_values( $out );
			}
			ksort( $out, SORT_STRING );
			return $out;
		}
		if ( is_string( $value ) && is_numeric( $value ) ) {
			return $value + 0;
		}
		if ( is_float( $value ) && floor( $value ) === $value ) {
			return (int) $value;
		}
		return $value;
	}

	/**
	 * A template ready to save as a report, with its install record.
	 *
	 * @param array $template Template.
	 * @return array
	 */
	public static function for_install( array $template ) {
		$report             = self::as_report( $template );
		$report['template'] = array(
			'id'          => (string) $template['template_id'],
			'version'     => (int) $template['template_version'],
			'fingerprint' => self::fingerprint( $report ),
		);
		return $report;
	}

	/**
	 * A report's standing against its template.
	 *
	 * status is one of:
	 * - custom: not a default report;
	 * - current: installed from the newest template version;
	 * - outdated: a newer version exists and the report is unchanged, so it can update itself;
	 * - update_available: a newer version exists and the report has been changed;
	 * - dismissed: as update_available, with that version dismissed;
	 * - retired: the default report is no longer shipped (replaced_by, note).
	 *
	 * @param array  $report Report, schema 2 or 5.x.
	 * @param string $slug   Report slug, for 5.x defaults with no install record.
	 * @return array status, template_id, installed_version, version, modified, changes (newer only), replaced_by, note
	 */
	public static function status( array $report, $slug = '' ) {
		$record = self::record_of( $report, $slug );
		if ( ! $record ) {
			return array( 'status' => 'custom' );
		}
		$id      = $record['id'];
		$retired = self::retired();
		if ( isset( $retired[ $id ] ) && ! self::get( $id ) ) {
			$replaced_by = isset( $retired[ $id ]['replaced_by'] ) ? (string) $retired[ $id ]['replaced_by'] : '';
			return array(
				'status'          => 'retired',
				'template_id'     => $id,
				'replaced_by'     => $replaced_by,
				// A replacement that is not a report (the Store Health dashboard) has its own page.
				'replaced_by_url' => 'store-health' === $replaced_by && class_exists( 'WPDAI_Admin_Menu' ) ? admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$dashboard_slug ) : '',
				'note'            => isset( $retired[ $id ]['note'] ) ? (string) $retired[ $id ]['note'] : '',
			);
		}
		$template = self::get( $id );
		if ( ! $template ) {
			return array( 'status' => 'custom' );
		}
		$installed = (int) $record['version'];
		$latest    = (int) $template['template_version'];
		$modified  = ! $record['untouched'];
		$out       = array(
			'template_id'       => $id,
			'installed_version' => $installed,
			'version'           => $latest,
			'modified'          => $modified,
		);
		if ( $installed >= $latest ) {
			return array( 'status' => 'current' ) + $out;
		}
		$out['changes'] = array_values(
			array_filter(
				isset( $template['changes'] ) && is_array( $template['changes'] ) ? $template['changes'] : array(),
				function ( $change ) use ( $installed ) {
					return isset( $change['version'] ) && (int) $change['version'] > $installed;
				}
			)
		);
		if ( ! $modified ) {
			return array( 'status' => 'outdated' ) + $out;
		}
		$dismissed = isset( $record['dismissed'] ) ? (int) $record['dismissed'] : 0;
		return array( 'status' => $dismissed >= $latest ? 'dismissed' : 'update_available' ) + $out;
	}

	/**
	 * A report's install record, worked out for a 5.x default report that has none.
	 *
	 * A 5.x default report has no record. It counts as installed at version 0, so every 6.0 template is
	 * newer, and as unchanged when it still matches the 5.x default it came from.
	 *
	 * @param array  $report Report.
	 * @param string $slug   Report slug.
	 * @return array|null id, version, untouched, dismissed
	 */
	private static function record_of( array $report, $slug ) {
		if ( isset( $report['template']['id'] ) && '' !== (string) $report['template']['id'] ) {
			$record = $report['template'];
			return array(
				'id'        => sanitize_key( (string) $record['id'] ),
				'version'   => isset( $record['version'] ) ? (int) $record['version'] : 0,
				'untouched' => isset( $record['fingerprint'] ) && self::fingerprint( WPDAI_Report_Schema::migrate( $report ) ) === $record['fingerprint'],
				'dismissed' => isset( $record['dismissed'] ) ? (int) $record['dismissed'] : 0,
			);
		}
		$slug = sanitize_key( (string) ( '' !== $slug ? $slug : ( isset( $report['dashboard_id'] ) ? $report['dashboard_id'] : '' ) ) );
		if ( '' === $slug || ( ! self::get( $slug ) && ! isset( self::retired()[ $slug ] ) ) ) {
			return null;
		}
		$v5 = self::v5_default( $slug );
		if ( ! $v5 ) {
			return null;
		}
		return array(
			'id'        => $slug,
			'version'   => 0,
			'untouched' => self::fingerprint( WPDAI_Report_Schema::migrate( $report ) ) === self::fingerprint( WPDAI_Report_Schema::migrate( $v5 ) ),
			'dismissed' => 0,
		);
	}

	/**
	 * The 5.x default report a slug was installed from, from includes/reports/. Kept until 7.0 for this.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function v5_default( $slug ) {
		$file = WPD_AI_PATH . 'includes/reports/dashboard-config-' . sanitize_key( $slug ) . '.json';
		if ( ! file_exists( $file ) ) {
			return null;
		}
		$data = json_decode( (string) file_get_contents( $file ), true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * A report replaced by a newer template version, keeping what the store owner set for their store.
	 *
	 * @param array $current  Installed report.
	 * @param array $template Template.
	 * @return array
	 */
	public static function updated( array $current, array $template ) {
		$report = self::for_install( $template );
		foreach ( self::STORE_KEYS as $key ) {
			if ( array_key_exists( $key, $current ) ) {
				$report[ $key ] = $current[ $key ];
			}
		}
		// 5.x shipped some defaults hidden from the menu. Hidden as shipped is not the owner's choice: the
		// template decides. Hidden by the owner (the 5.x default showed it) stays hidden.
		$v5 = empty( $current['template']['id'] ) ? self::v5_default( (string) $template['template_id'] ) : null;
		if ( $v5 && isset( $current['appear_in_menu'] ) && ! $current['appear_in_menu'] && in_array( (string) $template['template_id'], self::SHIPPED_HIDDEN, true ) ) {
			$report['appear_in_menu'] = isset( $template['appear_in_menu'] ) ? (bool) $template['appear_in_menu'] : true;
		}
		foreach ( self::STORE_FILTER_KEYS as $key ) {
			if ( isset( $current['filters'] ) && is_array( $current['filters'] ) && array_key_exists( $key, $current['filters'] ) ) {
				$report['filters'][ $key ] = $current['filters'][ $key ];
			}
		}
		$report['updated_at'] = current_time( 'timestamp' );
		return $report;
	}

	/**
	 * Update an installed default report to its newest template.
	 *
	 * @param string $slug      Report slug.
	 * @param bool   $keep_copy Save the report as it is first, as "Name (my version)".
	 * @return array|WP_Error slug, copy (slug of the copy, or '')
	 */
	public static function update( $slug, $keep_copy = false ) {
		$slug    = sanitize_key( (string) $slug );
		$current = WPDAI_Report_Store::get_config( $slug, false );
		if ( ! is_array( $current ) ) {
			return new WP_Error( 'wpd_ai_report_not_found', __( 'Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$status = self::status( $current, $slug );
		if ( ! in_array( $status['status'], array( 'outdated', 'update_available', 'dismissed' ), true ) ) {
			return new WP_Error( 'wpd_ai_report_no_update', __( 'This report has no update.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$template = self::get( $status['template_id'] );

		$copy = '';
		if ( $keep_copy ) {
			$mine = WPDAI_Report_Schema::migrate( $current );
			unset( $mine['template'] );
			/* translators: %s: report name */
			$mine['name']           = sprintf( __( '%s (my version)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), isset( $current['name'] ) ? $current['name'] : $slug );
			$copy                   = WPDAI_Report_Store::get_unique_report_slug( $mine['name'] );
			$mine['dashboard_id']   = $copy;
			$mine['appear_in_menu'] = true;
			$mine['menu_order']     = ( isset( $current['menu_order'] ) ? (int) $current['menu_order'] : 0 ) + 1;
			$mine['live_share_links'] = array();
			$mine['created_at']     = current_time( 'timestamp' );
			$mine['updated_at']     = current_time( 'timestamp' );
			if ( ! add_option( WPDAI_Report_Store::CONFIG_PREFIX . $copy, $mine, '', false ) ) {
				return new WP_Error( 'wpd_ai_report_copy_failed', __( 'Could not save a copy of the report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 500 ) );
			}
		}

		self::save_updated( $slug, $current, self::updated( $current, $template ) );
		wpdai_write_log( sprintf( 'Report %s updated to template version %d%s.', $slug, (int) $template['template_version'], $copy ? ', copy kept as ' . $copy : '' ), 'reports' );

		return array( 'slug' => $slug, 'copy' => $copy );
	}

	/**
	 * Save an updated report, keeping the 5.x copy of a 5.x report.
	 *
	 * @param string $slug    Slug.
	 * @param array  $current Report as stored.
	 * @param array  $updated Updated report.
	 * @return void
	 */
	private static function save_updated( $slug, array $current, array $updated ) {
		if ( ! WPDAI_Report_Schema::is_current( $current ) && false === get_option( WPDAI_Report_Store::V5_BACKUP_PREFIX . $slug ) ) {
			add_option( WPDAI_Report_Store::V5_BACKUP_PREFIX . $slug, $current, '', false );
		}
		update_option( WPDAI_Report_Store::CONFIG_PREFIX . $slug, $updated, false );
	}

	/**
	 * Stop showing Update available for a report until the next template version.
	 *
	 * @param string $slug Report slug.
	 * @return bool|WP_Error
	 */
	public static function dismiss( $slug ) {
		$slug    = sanitize_key( (string) $slug );
		$current = WPDAI_Report_Store::get_config( $slug, false );
		if ( ! is_array( $current ) ) {
			return new WP_Error( 'wpd_ai_report_not_found', __( 'Report not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$status = self::status( $current, $slug );
		if ( 'update_available' !== $status['status'] ) {
			return new WP_Error( 'wpd_ai_report_no_update', __( 'This report has no update.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$report = WPDAI_Report_Schema::migrate( $current );
		if ( empty( $report['template']['id'] ) ) {
			// A 5.x default: record what it was installed from, so the dismissal has somewhere to live.
			$report['template'] = array( 'id' => $status['template_id'], 'version' => 0, 'fingerprint' => '' );
		}
		$report['template']['dismissed'] = (int) $status['version'];
		self::save_updated( $slug, $current, $report );
		return true;
	}

	/**
	 * Update every unchanged default report whose template has a newer version. Runs once per set of
	 * templates: the versions are remembered in wpd_ai_report_templates_applied.
	 *
	 * Runs on admin_init, which also fires for every admin-ajax and heartbeat request, so it does nothing
	 * there, and once the templates shipped with this plugin version have been checked it skips reading
	 * them (one autoloaded option, CHECKED_OPTION). Templates only change with a plugin version; after
	 * regenerating them on a dev site, scripts/build-report-templates.php clears that option.
	 *
	 * @param bool $force Run even when these templates have been applied.
	 * @return array slug => version, of the reports updated
	 */
	public static function maybe_update_all( $force = false ) {
		if ( true !== $force && ( wp_doing_ajax() || get_option( self::CHECKED_OPTION ) === WPD_AI_VER ) ) {
			return array();
		}
		if ( ! self::updates_enabled() ) {
			return array();
		}
		$versions = array();
		foreach ( self::all() as $id => $template ) {
			$versions[ $id ] = (int) $template['template_version'];
		}
		$key = md5( (string) wp_json_encode( $versions ) );
		if ( ! $force && get_option( 'wpd_ai_report_templates_applied' ) === $key ) {
			update_option( self::CHECKED_OPTION, WPD_AI_VER, true );
			return array();
		}

		$updated = array();
		foreach ( self::installed() as $slug => $current ) {
			$status = self::status( $current, $slug );
			if ( 'outdated' !== $status['status'] ) {
				continue;
			}
			self::save_updated( $slug, $current, self::updated( $current, self::get( $status['template_id'] ) ) );
			$updated[ $slug ] = $status['version'];
		}
		update_option( 'wpd_ai_report_templates_applied', $key, false );
		update_option( self::CHECKED_OPTION, WPD_AI_VER, true );
		if ( $updated ) {
			wpdai_write_log( sprintf( 'Default reports updated from their templates: %s.', implode( ', ', array_keys( $updated ) ) ), 'reports' );
		}
		return $updated;
	}

	/**
	 * Installed reports as stored, by slug.
	 *
	 * @return array
	 */
	public static function installed() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs once per template release.
		$names   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( WPDAI_Report_Store::CONFIG_PREFIX ) . '%' ) );
		$reports = array();
		foreach ( (array) $names as $option ) {
			$slug   = substr( $option, strlen( WPDAI_Report_Store::CONFIG_PREFIX ) );
			$report = WPDAI_Report_Store::get_config( $slug, false );
			if ( is_array( $report ) ) {
				$reports[ $slug ] = $report;
			}
		}
		return $reports;
	}
}

WPDAI_Report_Templates::register();
