<?php
/**
 * Report format, schema 2 (6.0): recognising it and converting 5.x configs to it.
 *
 * A 5.x config lays widgets out in rows of columns and points them at warehouse paths
 * ("orders.data_by_date.profit_by_date"). Schema 2 places each widget on a 12-column grid and points
 * it at catalogue metrics and shapes. The format is written down in
 * assets/js/react-dashboard/src/report/SCHEMA.md; the TypeScript types are in report/types.ts.
 *
 * @package Alpha Insights
 * @since 6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Schema {

	const VERSION = 2;

	/**
	 * Save a 5.x report as schema 2 when it is read. On since 6.0 retired the 5.x viewer and builder: the
	 * 5.x config is kept as a backup (WPDAI_Report_Store::V5_BACKUP_PREFIX) and can be restored.
	 */
	const SAVE_ON_READ = true;

	/** Grid columns. */
	const COLUMNS = 12;

	/** Pixels per grid row unit (ROW_HEIGHT in types.ts). */
	const ROW_HEIGHT = 80;

	/** Pixels a widget's title bar and padding add to a 5.x chart or table height. */
	const CHROME_HEIGHT = 90;

	/** 5.x widget type => schema 2 display, where it does not depend on the data. */
	const DISPLAYS = array(
		'metric_card'           => 'number',
		'metric_list'           => 'metric_list',
		'pie_chart'             => 'doughnut',
		'doughnut_chart'        => 'doughnut',
		'simple_table'          => 'table',
		'data_table'            => 'table',
		'heading'               => 'heading',
		'profit_loss_statement' => 'pnl',
	);

	/** 5.x report keys that schema 2 replaces or no longer uses. */
	const DROPPED_KEYS = array( 'rows', 'widgets', 'build_mode_enabled' );

	/**
	 * Whether a config is in schema 2.
	 *
	 * @param mixed $config Report config.
	 * @return bool
	 */
	public static function is_current( $config ) {
		return is_array( $config ) && isset( $config['schema'] ) && (int) $config['schema'] === self::VERSION;
	}

	/**
	 * Convert a 5.x config to schema 2. A schema 2 config comes back unchanged.
	 *
	 * @param array $config 5.x report config.
	 * @return array Schema 2 config.
	 */
	public static function migrate( array $config ) {

		if ( self::is_current( $config ) ) {
			return $config;
		}

		$out = array( 'schema' => self::VERSION );
		foreach ( $config as $key => $value ) {
			if ( ! in_array( $key, self::DROPPED_KEYS, true ) ) {
				$out[ $key ] = $value;
			}
		}

		$filters        = isset( $config['filters'] ) && is_array( $config['filters'] ) ? $config['filters'] : array();
		$out['filters'] = array_merge(
			array(
				'date_preset'               => 'last_30_days',
				'date_from'                 => null,
				'date_to'                   => null,
				'comparison_date_selection' => 'previous_period',
				'data_filters'              => array(),
			),
			$filters
		);
		if ( ! is_array( $out['filters']['data_filters'] ) ) {
			$out['filters']['data_filters'] = array();
		}

		$out['widgets'] = self::migrate_widgets( isset( $config['rows'] ) && is_array( $config['rows'] ) ? $config['rows'] : array() );

		/**
		 * A 5.x report after conversion to schema 2.
		 *
		 * @since 6.0.0
		 * @param array $out    Schema 2 config.
		 * @param array $config 5.x config.
		 */
		return apply_filters( 'wpd_ai_report_migrated', $out, $config );
	}

	/**
	 * Widgets of 5.x rows, in reading order, with their grid places for each screen size.
	 *
	 * @param array $rows 5.x rows.
	 * @return array
	 */
	private static function migrate_widgets( array $rows ) {

		// Convert each widget once, keeping its column widths.
		$converted = array();
		$grid_rows = array();
		foreach ( $rows as $row ) {
			$grid_row = array();
			foreach ( isset( $row['columns'] ) && is_array( $row['columns'] ) ? $row['columns'] : array() as $column ) {
				$ids = array();
				foreach ( isset( $column['widgets'] ) && is_array( $column['widgets'] ) ? $column['widgets'] : array() as $widget ) {
					if ( ! is_array( $widget ) ) {
						continue;
					}
					$new = self::migrate_widget( $widget );
					// Ids must be unique on a grid.
					while ( isset( $converted[ $new['id'] ] ) ) {
						$new['id'] .= '_';
					}
					$converted[ $new['id'] ] = $new;
					$ids[]                   = $new['id'];
				}
				$width      = isset( $column['width'] ) && is_array( $column['width'] ) ? $column['width'] : array();
				$grid_row[] = array( 'width' => $width, 'ids' => $ids );
			}
			$grid_rows[] = $grid_row;
		}

		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $breakpoint ) {
			foreach ( self::flow( $grid_rows, $converted, $breakpoint ) as $id => $placement ) {
				$converted[ $id ]['layout'][ $breakpoint ] = $placement;
			}
		}
		foreach ( $converted as $id => $widget ) {
			unset( $converted[ $id ]['_height'] );
		}

		return array_values( $converted );
	}

	/**
	 * Lay 5.x rows out on the grid for one screen size: columns left to right, wrapping to a new line
	 * when they no longer fit, widgets in a column stacked, each row starting under the last.
	 *
	 * @param array  $grid_rows  Rows of columns: { width: { desktop, tablet, mobile }, ids: [] }.
	 * @param array  $widgets    Converted widgets by ID (for their heights).
	 * @param string $breakpoint desktop, tablet or mobile.
	 * @return array Placement by widget ID.
	 */
	private static function flow( array $grid_rows, array $widgets, $breakpoint ) {

		$fallback   = array( 'desktop' => self::COLUMNS, 'tablet' => self::COLUMNS, 'mobile' => self::COLUMNS );
		$placements = array();
		$top        = 0;

		foreach ( $grid_rows as $grid_row ) {
			$line_x = 0;
			$line_y = $top;
			$line_h = 0;
			foreach ( $grid_row as $column ) {
				$w = isset( $column['width'][ $breakpoint ] ) && is_numeric( $column['width'][ $breakpoint ] ) ? (int) $column['width'][ $breakpoint ] : $fallback[ $breakpoint ];
				$w = max( 1, min( self::COLUMNS, $w ) );
				if ( $line_x + $w > self::COLUMNS ) {
					$line_y += $line_h;
					$line_x  = 0;
					$line_h  = 0;
				}
				$y = $line_y;
				foreach ( $column['ids'] as $id ) {
					$h                 = self::height_of( $widgets[ $id ] );
					$placements[ $id ] = array( 'x' => $line_x, 'y' => $y, 'w' => $w, 'h' => $h );
					$y                += $h;
				}
				$line_h  = max( $line_h, $y - $line_y );
				$line_x += $w;
			}
			$top = $line_y + $line_h;
		}

		return $placements;
	}

	/**
	 * Grid rows a converted widget needs, from its display and the 5.x height it had.
	 *
	 * @param array $widget Schema 2 widget, with _height (5.x pixels) while converting.
	 * @return int
	 */
	private static function height_of( array $widget ) {
		$pixels = isset( $widget['_height'] ) ? (int) $widget['_height'] : 0;
		switch ( $widget['display'] ) {
			case 'heading':
				return 1;
			case 'number':
				return 2;
			case 'metric_list':
				$count = count( $widget['data']['metrics'] );
				return max( 3, (int) ceil( ( 70 + 44 * $count ) / self::ROW_HEIGHT ) );
			case 'pnl':
				// About 22 lines: the whole statement without scrolling inside the card.
				return 12;
			case 'legacy':
				return 2;
		}
		if ( $pixels > 0 ) {
			return max( 3, (int) ceil( ( $pixels + self::CHROME_HEIGHT ) / self::ROW_HEIGHT ) );
		}
		return 'table' === $widget['display'] ? 8 : 6;
	}

	/**
	 * Convert one 5.x widget. Its layout is added by migrate_widgets().
	 *
	 * @param array $widget 5.x widget: { id, type, config }.
	 * @return array Schema 2 widget, with a temporary _height.
	 */
	public static function migrate_widget( array $widget ) {

		$type   = isset( $widget['type'] ) ? (string) $widget['type'] : '';
		$config = isset( $widget['config'] ) && is_array( $widget['config'] ) ? $widget['config'] : array();
		$id     = isset( $widget['id'] ) && '' !== (string) $widget['id'] ? (string) $widget['id'] : 'w_' . substr( md5( wp_json_encode( $widget ) ), 0, 12 );

		$new = array(
			'id'      => $id,
			'display' => isset( self::DISPLAYS[ $type ] ) ? self::DISPLAYS[ $type ] : 'legacy',
			'title'   => isset( $config['title'] ) ? (string) $config['title'] : '',
			'data'    => array( 'metrics' => array() ),
			'options' => array(),
			'layout'  => array(),
		);
		if ( ! empty( $config['realtime_data'] ) ) {
			$new['options']['realtime'] = true;
		}

		switch ( $type ) {

			case 'metric_card':
				if ( ! empty( $config['metric'] ) && is_string( $config['metric'] ) ) {
					$new['data']['metrics'][] = self::metric_ref( $config['metric'], 'total' );
				}
				$change = isset( $config['change_indicator'] ) ? $config['change_indicator'] : null;
				$new['data']['compare'] = 'previous_period' === $change;
				if ( is_string( $change ) && false !== strpos( $change, '.' ) ) {
					$new['data']['compare_to'] = self::metric_ref( $change, 'total' );
				}
				$sub = isset( $config['sub_value'] ) ? $config['sub_value'] : null;
				if ( 'previous_period' === $sub ) {
					$new['options']['show_previous'] = true;
				} elseif ( is_string( $sub ) && false !== strpos( $sub, '.' ) ) {
					$new['data']['secondary'] = self::metric_ref( $sub, 'total' );
				}
				if ( ! empty( $config['icon'] ) ) {
					$new['options']['icon'] = (string) $config['icon'];
				}
				break;

			case 'metric_list':
				$new['data']['metrics'] = self::metric_refs( isset( $config['metrics'] ) ? $config['metrics'] : array(), 'total' );
				$new['data']['compare'] = isset( $config['change_indicator'] ) && 'previous_period' === $config['change_indicator'];
				break;

			case 'line_chart':
			case 'bar_chart':
			case 'pie_chart':
			case 'doughnut_chart':
				$data_type = isset( $config['data_type'] ) ? (string) $config['data_type'] : '';
				if ( in_array( $type, array( 'line_chart', 'bar_chart' ), true ) && ( '' === $data_type || 'data_by_date' === $data_type ) ) {
					$new['display']         = 'line_chart' === $type ? 'line' : 'bar';
					$new['data']['metrics'] = self::metric_refs( isset( $config['metrics'] ) ? $config['metrics'] : array(), 'over_time' );
					// 5.x drew the comparison period on every time chart except realtime ones.
					$new['data']['compare'] = empty( $config['realtime_data'] );
					$new['options']['date_grouping'] = isset( $config['date_format'] ) && '' !== $config['date_format'] ? (string) $config['date_format'] : 'auto';
					if ( ! empty( $config['stacked'] ) ) {
						$new['options']['stacked'] = true;
					}
				} else {
					// A split or a list: groups or rows as bars or slices.
					if ( in_array( $type, array( 'line_chart', 'bar_chart' ), true ) ) {
						$new['display'] = 'ranked_bars';
					}
					$new['data'] = array_merge( $new['data'], self::group_source( isset( $config['metric'] ) ? $config['metric'] : '' ) );
					if ( ! empty( $config['metric_field'] ) && is_string( $config['metric_field'] ) ) {
						$new['data']['columns'] = array( $config['metric_field'] );
					}
					if ( ! empty( $config['default_sort_key'] ) ) {
						$new['data']['sort'] = self::sort( $config['default_sort_key'], isset( $config['default_sort_direction'] ) ? $config['default_sort_direction'] : 'desc' );
					}
				}
				$new['options']['legend'] = ! isset( $config['show_legend'] ) || (bool) $config['show_legend'];
				$new['_height']           = isset( $config['chart_height'] ) && is_numeric( $config['chart_height'] ) ? (int) $config['chart_height'] : 450;
				break;

			case 'simple_table':
				$data_type = isset( $config['data_type'] ) ? (string) $config['data_type'] : '';
				if ( 'data_by_date' === $data_type ) {
					$new['data']['metrics'] = self::metric_refs( isset( $config['metrics'] ) ? $config['metrics'] : array(), 'over_time' );
				} else {
					$new['data'] = array_merge( $new['data'], self::group_source( isset( $config['metric'] ) ? $config['metric'] : '' ) );
					$columns     = 'data_table' === $data_type || ! empty( $new['data']['list'] )
						? self::ordered_columns( $config )
						: ( isset( $config['metric_fields'] ) && is_array( $config['metric_fields'] ) ? array_values( array_filter( $config['metric_fields'], 'is_string' ) ) : array() );
					if ( $columns ) {
						$new['data']['columns'] = $columns;
					}
				}
				if ( isset( $config['rows_limit'] ) && is_numeric( $config['rows_limit'] ) ) {
					$new['data']['limit'] = (int) $config['rows_limit'];
				}
				if ( isset( $config['sort_config']['key'] ) && '' !== $config['sort_config']['key'] ) {
					$new['data']['sort'] = self::sort( $config['sort_config']['key'], isset( $config['sort_config']['direction'] ) ? $config['sort_config']['direction'] : 'desc' );
				} elseif ( ! empty( $config['default_sort_key'] ) ) {
					$new['data']['sort'] = self::sort( $config['default_sort_key'], isset( $config['default_sort_direction'] ) ? $config['default_sort_direction'] : 'desc' );
				}
				$new['options']['compact']    = true;
				$new['options']['max_height'] = ! empty( $config['no_max_height'] ) ? 0 : ( isset( $config['max_height'] ) && is_numeric( $config['max_height'] ) ? (int) $config['max_height'] : 490 );
				$new['_height']               = $new['options']['max_height'] ? $new['options']['max_height'] : 0;
				break;

			case 'data_table':
				$new['data'] = array_merge( $new['data'], self::group_source( isset( $config['metric'] ) ? $config['metric'] : '' ) );
				$columns     = self::ordered_columns( $config );
				if ( $columns ) {
					$new['data']['columns'] = $columns;
				}
				if ( isset( $config['max_records'] ) && is_numeric( $config['max_records'] ) ) {
					$new['data']['max_records'] = (int) $config['max_records'];
				}
				if ( ! empty( $config['default_sort_key'] ) ) {
					$new['data']['sort'] = self::sort( $config['default_sort_key'], isset( $config['default_sort_direction'] ) ? $config['default_sort_direction'] : 'desc' );
				}
				$row_filters = self::row_filters( isset( $config['filters'] ) ? $config['filters'] : array() );
				if ( $row_filters ) {
					$new['data']['row_filters'] = $row_filters;
				}
				$new['options']['page_size']  = isset( $config['limit'] ) && is_numeric( $config['limit'] ) ? (int) $config['limit'] : 50;
				$new['options']['searchable'] = ! isset( $config['searchable'] ) || (bool) $config['searchable'];
				$new['options']['sortable']   = ! isset( $config['sortable'] ) || (bool) $config['sortable'];
				$new['options']['max_height'] = ! empty( $config['no_max_height'] ) ? 0 : ( isset( $config['max_height'] ) && is_numeric( $config['max_height'] ) ? (int) $config['max_height'] : 360 );
				$new['_height']               = $new['options']['max_height'] ? $new['options']['max_height'] : 0;
				break;

			case 'heading':
				$new['options']['level'] = isset( $config['heading_type'] ) && in_array( $config['heading_type'], array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $config['heading_type'] : 'h4';
				if ( ! empty( $config['icon'] ) ) {
					$new['options']['icon'] = (string) $config['icon'];
				}
				break;

			case 'profit_loss_statement':
				$new['data']['split_by'] = 'store_profit.profit_loss_statement_data';
				$new['data']['compare']  = ! isset( $config['show_comparison'] ) || (bool) $config['show_comparison'];
				break;

			default:
				$new['legacy'] = array( 'type' => $type, 'config' => $config );
		}

		return $new;
	}

	/**
	 * A catalogue metric reference for a 5.x path; a custom one when the catalogue does not know it.
	 *
	 * @param string $path  5.x path.
	 * @param string $shape Shape to assume for an unknown path.
	 * @param string $label Label the 5.x widget gave it.
	 * @return array
	 */
	public static function metric_ref( $path, $shape, $label = '' ) {
		$path     = (string) $path;
		$location = WPDAI_Metric_Catalogue::locate_path( $path );
		if ( $location && 'metric' === $location['type'] ) {
			$ref = array( 'metric' => $location['metric'], 'shape' => $location['shape'] );
			if ( ! empty( $location['dimension'] ) ) {
				$ref['dimension'] = $location['dimension'];
			}
			$metric = WPDAI_Metric_Catalogue::get_metric( $location['metric'] );
			if ( '' !== $label && ( ! $metric || ! isset( $metric['label'] ) || $metric['label'] !== $label ) ) {
				$ref['label'] = $label;
			}
			return $ref;
		}
		$parts = explode( '.', $path );
		if ( isset( $parts[1] ) ) {
			$shape = 'data_by_date' === $parts[1] ? 'over_time' : ( 'totals' === $parts[1] ? 'total' : $shape );
		}
		return array(
			'metric' => 'custom',
			'shape'  => $shape,
			'path'   => $path,
			'label'  => '' !== $label ? $label : ucwords( str_replace( '_', ' ', (string) end( $parts ) ) ),
		);
	}

	/**
	 * Metric references for a 5.x metrics array ([{ metric, label }]).
	 *
	 * @param mixed  $metrics 5.x metrics.
	 * @param string $shape   Shape to assume for unknown paths.
	 * @return array
	 */
	private static function metric_refs( $metrics, $shape ) {
		$refs = array();
		foreach ( is_array( $metrics ) ? $metrics : array() as $metric ) {
			if ( is_array( $metric ) && ! empty( $metric['metric'] ) && is_string( $metric['metric'] ) ) {
				$refs[] = self::metric_ref( $metric['metric'], $shape, isset( $metric['label'] ) ? (string) $metric['label'] : '' );
			} elseif ( is_string( $metric ) && '' !== $metric ) {
				$refs[] = self::metric_ref( $metric, $shape );
			}
		}
		return $refs;
	}

	/**
	 * Where a split or list widget reads its groups or rows: split_by, list or source_path.
	 *
	 * @param mixed $path 5.x path (entity.categorized_data.key or entity.data_table.key).
	 * @return array
	 */
	private static function group_source( $path ) {
		$path = is_string( $path ) ? $path : '';
		if ( '' === $path ) {
			return array();
		}
		$location = WPDAI_Metric_Catalogue::locate_path( $path );
		if ( $location && 'dimension' === $location['type'] && empty( $location['field'] ) ) {
			return array( 'split_by' => $location['entity'] . '.' . $location['dimension'] );
		}
		if ( $location && 'list' === $location['type'] && empty( $location['column'] ) ) {
			return array( 'list' => $location['entity'] . '.' . $location['list'] );
		}
		return array( 'source_path' => $path );
	}

	/**
	 * Visible columns of a 5.x table, in its column order.
	 *
	 * @param array $config 5.x widget config.
	 * @return array
	 */
	private static function ordered_columns( array $config ) {
		$selected = isset( $config['selected_columns'] ) && is_array( $config['selected_columns'] ) ? array_values( array_filter( $config['selected_columns'], 'is_string' ) ) : array();
		$order    = isset( $config['column_order'] ) && is_array( $config['column_order'] ) ? array_values( array_filter( $config['column_order'], 'is_string' ) ) : array();
		if ( ! $selected ) {
			return array();
		}
		$columns = array();
		foreach ( $order as $column ) {
			if ( in_array( $column, $selected, true ) && ! in_array( $column, $columns, true ) ) {
				$columns[] = $column;
			}
		}
		foreach ( $selected as $column ) {
			if ( ! in_array( $column, $columns, true ) ) {
				$columns[] = $column;
			}
		}
		return $columns;
	}

	/**
	 * A sort setting.
	 *
	 * @param mixed $by        Column or field.
	 * @param mixed $direction asc or desc.
	 * @return array
	 */
	private static function sort( $by, $direction ) {
		return array(
			'by'        => (string) $by,
			'direction' => 'asc' === strtolower( (string) $direction ) ? 'asc' : 'desc',
		);
	}

	/**
	 * Row filters of a 5.x data table.
	 *
	 * @param mixed $filters 5.x filters: [{ id, column, operator, value, value2 }].
	 * @return array
	 */
	private static function row_filters( $filters ) {
		$out = array();
		foreach ( is_array( $filters ) ? $filters : array() as $filter ) {
			if ( ! is_array( $filter ) || empty( $filter['column'] ) || empty( $filter['operator'] ) ) {
				continue;
			}
			$row = array(
				'column'   => (string) $filter['column'],
				'operator' => (string) $filter['operator'],
				'value'    => isset( $filter['value'] ) && is_scalar( $filter['value'] ) ? (string) $filter['value'] : '',
			);
			if ( isset( $filter['value2'] ) && is_scalar( $filter['value2'] ) && '' !== (string) $filter['value2'] ) {
				$row['value2'] = (string) $filter['value2'];
			}
			$out[] = $row;
		}
		return $out;
	}
}
