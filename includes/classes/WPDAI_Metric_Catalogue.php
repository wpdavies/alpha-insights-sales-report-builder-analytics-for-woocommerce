<?php
/**
 * Metric catalogue: every metric, dimension, list and filter reports can use, described once.
 *
 * The catalogue is one JSON file per entity in includes/catalogue/. Reports, the MCP server, emails and
 * Store Health all read it from here. A metric knows every shape its data comes in (a total, a series over
 * time, a series per dimension value, a split by a dimension), so a widget stores "net profit, over time"
 * rather than a raw path, and the builder can offer the displays that fit before anything is drawn.
 *
 * Custom data sources add their metrics in one of two ways:
 * - get_catalogue(): an entity catalogue in the same format as the JSON files (6.0 and later).
 * - get_data_mapping(): the 5.x React mapping format, converted here so older sources keep working.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Metric_Catalogue {

	/**
	 * Words that mark a metric where a lower value is better, for sources that do not say.
	 */
	const DOWN_WORDS = '/(cost|refund|expense|fee|cancel|churn|error|unpaid|unassigned|cogs|cpc|bounce|return_rate|abandon)/i';

	/**
	 * Formats a metric value can have.
	 */
	const FORMATS = array( 'currency', 'percentage', 'integer', 'decimal', 'duration', 'date', 'datetime', 'text', 'url', 'html', 'boolean', 'array', 'badge' );

	/**
	 * Catalogue for this request, keyed by entity.
	 *
	 * @var array|null
	 */
	private static $catalogue = null;

	/**
	 * Path => location index, built on first use.
	 *
	 * @var array|null
	 */
	private static $path_index = null;

	/**
	 * for_client() as JSON, built on first use.
	 *
	 * @var string|null
	 */
	private static $client_json = null;

	/**
	 * The whole catalogue, keyed by entity, after custom data sources and the filter.
	 *
	 * @return array
	 */
	public static function get_all() {
		if ( null !== self::$catalogue ) {
			return self::$catalogue;
		}

		$catalogue = self::load_core();

		foreach ( self::load_custom_sources() as $entity => $entity_catalogue ) {
			// A custom source can extend a core entity (new metrics) but never replace core metrics.
			if ( isset( $catalogue[ $entity ] ) ) {
				$catalogue[ $entity ] = self::merge_entity( $catalogue[ $entity ], $entity_catalogue );
			} else {
				$catalogue[ $entity ] = $entity_catalogue;
			}
		}

		/**
		 * Filter the metric catalogue.
		 *
		 * @since 6.0.0
		 *
		 * @param array $catalogue Entity catalogues keyed by entity name.
		 */
		$catalogue = apply_filters( 'wpd_ai_metric_catalogue', $catalogue );
		$catalogue = is_array( $catalogue ) ? $catalogue : array();

		foreach ( $catalogue as $entity => $entity_catalogue ) {
			$catalogue[ $entity ] = self::normalise_entity( (string) $entity, is_array( $entity_catalogue ) ? $entity_catalogue : array() );
		}

		self::$catalogue  = $catalogue;
		self::$path_index = null;
		return self::$catalogue;
	}

	/**
	 * Forget the loaded catalogue, so the next call reads it again (tests, filters added late).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$catalogue   = null;
		self::$path_index  = null;
		self::$client_json = null;
	}

	/**
	 * One entity's catalogue, or null.
	 *
	 * @param string $entity Entity name, e.g. orders.
	 * @return array|null
	 */
	public static function get_entity( $entity ) {
		$all = self::get_all();
		return isset( $all[ $entity ] ) ? $all[ $entity ] : null;
	}

	/**
	 * One metric by its ID ("entity.key"), or null.
	 *
	 * @param string $id Metric ID, e.g. orders.total_order_profit.
	 * @return array|null Metric, with 'id' and 'entity' added.
	 */
	public static function get_metric( $id ) {
		$parts = explode( '.', (string) $id, 2 );
		if ( 2 !== count( $parts ) ) {
			return null;
		}
		$entity = self::get_entity( $parts[0] );
		if ( ! $entity || ! isset( $entity['metrics'][ $parts[1] ] ) ) {
			return null;
		}
		return array_merge( $entity['metrics'][ $parts[1] ], array( 'id' => $id, 'entity' => $parts[0] ) );
	}

	/**
	 * The data path of a metric in a shape, or null when it does not come in that shape.
	 *
	 * @param string $id        Metric ID.
	 * @param string $shape     total, over_time or over_time_by.
	 * @param string $dimension Dimension ID, for over_time_by.
	 * @return string|null
	 */
	public static function path_of( $id, $shape, $dimension = '' ) {
		$metric = self::get_metric( $id );
		if ( ! $metric || ! isset( $metric['shapes'][ $shape ] ) ) {
			return null;
		}
		$path = $metric['shapes'][ $shape ];
		if ( is_string( $path ) ) {
			return $path;
		}
		return is_array( $path ) && isset( $path[ $dimension ] ) && is_string( $path[ $dimension ] ) ? $path[ $dimension ] : null;
	}

	/**
	 * A dimension or list by its reference ("entity.key"), or null.
	 *
	 * @param string $section dimensions or lists.
	 * @param string $ref     e.g. orders.order_status_data.
	 * @return array|null With 'entity' and 'key' added.
	 */
	public static function get_group( $section, $ref ) {
		$parts = explode( '.', (string) $ref, 2 );
		if ( 2 !== count( $parts ) || ! in_array( $section, array( 'dimensions', 'lists' ), true ) ) {
			return null;
		}
		$entity = self::get_entity( $parts[0] );
		if ( ! $entity || ! isset( $entity[ $section ][ $parts[1] ] ) || ! is_array( $entity[ $section ][ $parts[1] ] ) ) {
			return null;
		}
		return array_merge( $entity[ $section ][ $parts[1] ], array( 'entity' => $parts[0], 'key' => $parts[1] ) );
	}

	/**
	 * Every metric, keyed by ID.
	 *
	 * @param bool $include_hidden Include metrics hidden from the picker (duplicates kept for old reports).
	 * @return array
	 */
	public static function get_metrics( $include_hidden = false ) {
		$metrics = array();
		foreach ( self::get_all() as $entity => $entity_catalogue ) {
			foreach ( $entity_catalogue['metrics'] as $key => $metric ) {
				if ( ! $include_hidden && ! empty( $metric['hidden'] ) ) {
					continue;
				}
				$metrics[ $entity . '.' . $key ] = array_merge( $metric, array( 'id' => $entity . '.' . $key, 'entity' => $entity ) );
			}
		}
		return $metrics;
	}

	/**
	 * Where a 5.x data path lives in the catalogue.
	 *
	 * Totals and date series resolve to a metric and shape. A categorized path resolves to its dimension,
	 * a categorized field path ("entity.categorized_data.group.field") to the dimension and field, a
	 * data table path to its list, and a column path ("entity.data_table.table.column") to the list and column.
	 *
	 * @param string $path e.g. orders.data_by_date.profit_by_date.
	 * @return array|null { type: metric|dimension|list, ... }
	 */
	public static function locate_path( $path ) {
		$index = self::get_path_index();
		$path  = (string) $path;
		if ( isset( $index[ $path ] ) ) {
			return $index[ $path ];
		}
		// A categorized field: entity.categorized_data.group.field.
		$parts = explode( '.', $path );
		if ( 4 === count( $parts ) && 'categorized_data' === $parts[1] ) {
			$group = implode( '.', array_slice( $parts, 0, 3 ) );
			if ( isset( $index[ $group ] ) && 'dimension' === $index[ $group ]['type'] ) {
				return array_merge( $index[ $group ], array( 'field' => $parts[3] ) );
			}
		}
		// A data table column: entity.data_table.table.column.
		if ( 4 === count( $parts ) && 'data_table' === $parts[1] ) {
			$table = implode( '.', array_slice( $parts, 0, 3 ) );
			if ( isset( $index[ $table ] ) && 'list' === $index[ $table ]['type'] ) {
				$all = self::get_all();
				$location = $index[ $table ];
				if ( isset( $all[ $location['entity'] ]['lists'][ $location['list'] ]['columns'][ $parts[3] ] ) ) {
					return array_merge( $location, array( 'column' => $parts[3] ) );
				}
			}
		}
		return null;
	}

	/**
	 * True when a metric, dimension or list needs Pro and this is the free version: its entity is Pro,
	 * or the item itself is (product brands, store profit). The same rule for_client() marks as locked.
	 *
	 * @param string $section metrics, dimensions or lists.
	 * @param string $ref     "entity.key".
	 * @return bool
	 */
	public static function is_locked( $section, $ref ) {
		if ( defined( 'WPD_AI_PRO' ) && WPD_AI_PRO ) {
			return false;
		}
		$parts  = explode( '.', (string) $ref, 2 );
		$entity = 2 === count( $parts ) ? self::get_entity( $parts[0] ) : null;
		if ( ! $entity ) {
			return false;
		}
		if ( ! empty( $entity['pro'] ) ) {
			return true;
		}
		return ! empty( $entity[ $section ][ $parts[1] ]['pro'] );
	}

	/**
	 * The catalogue as the browser needs it, with Pro entities marked locked in the free version.
	 *
	 * Hidden metrics stay in, so older reports that use them still get a label and format; the browser
	 * leaves them out of search.
	 *
	 * @return array
	 */
	public static function for_client() {
		$is_pro = defined( 'WPD_AI_PRO' ) && WPD_AI_PRO;
		$out    = array();
		foreach ( self::get_all() as $entity => $entity_catalogue ) {
			$entity_locked              = ! $is_pro && ! empty( $entity_catalogue['pro'] );
			$entity_catalogue['locked'] = $entity_locked;
			// Some metrics and lists need Pro inside a free entity (product brands, store profit).
			foreach ( array( 'metrics', 'lists' ) as $section ) {
				foreach ( $entity_catalogue[ $section ] as $key => $item ) {
					if ( is_array( $item ) ) {
						$entity_catalogue[ $section ][ $key ]['locked'] = $entity_locked || ( ! $is_pro && ! empty( $item['pro'] ) );
					}
				}
			}
			$out[ $entity ] = $entity_catalogue;
		}
		return $out;
	}

	/**
	 * Version of the browser catalogue: changes whenever its content does (plugin update, language,
	 * custom data sources, the filter), so the browser can cache the catalogue URL for a long time.
	 *
	 * @return string
	 */
	public static function client_version() {
		if ( null === self::$client_json ) {
			self::$client_json = (string) wp_json_encode( self::for_client() );
		}
		return substr( md5( self::$client_json ), 0, 12 );
	}

	/**
	 * REST URL of the browser catalogue, including its version.
	 *
	 * @return string
	 */
	public static function client_url() {
		return add_query_arg( 'v', self::client_version(), rest_url( 'alpha-insights/v1/catalogue' ) );
	}

	/**
	 * The browser catalogue with its version, as the endpoint and inline copies send it.
	 *
	 * @return array { version: string, entities: array }
	 */
	public static function client_payload() {
		return array(
			'version'  => self::client_version(),
			'entities' => self::for_client(),
		);
	}

	/**
	 * Convert a 5.x get_data_mapping() result into an entity catalogue.
	 *
	 * @param string $entity  Entity name.
	 * @param array  $mapping { totals?: { label, totals: {} }, data_by_date?: {}, categorized_data?: {}, data_table?: {} }.
	 * @return array Entity catalogue.
	 */
	public static function from_legacy_mapping( $entity, array $mapping ) {
		$out = array(
			'entity'     => $entity,
			'label'      => isset( $mapping['totals']['label'] ) ? (string) $mapping['totals']['label'] : self::humanise( $entity ),
			'group'      => isset( $mapping['group'] ) ? (string) $mapping['group'] : 'sales',
			'pro'        => false,
			'custom'     => true,
			'metrics'    => array(),
			'dimensions' => array(),
			'lists'      => array(),
			'filters'    => array(),
		);

		$totals = isset( $mapping['totals']['totals'] ) && is_array( $mapping['totals']['totals'] ) ? $mapping['totals']['totals'] : array();
		foreach ( $totals as $key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$out['metrics'][ $key ]                    = self::legacy_metric( $key, $field );
			$out['metrics'][ $key ]['shapes']['total'] = $entity . '.totals.' . $key;
		}

		$by_date = isset( $mapping['data_by_date'] ) && is_array( $mapping['data_by_date'] ) ? $mapping['data_by_date'] : array();
		foreach ( $by_date as $key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$path = $entity . '.data_by_date.' . $key;

			// The mapping's own legend summary says which total this series is.
			$legend = isset( $field['legend_summary_value'] ) ? explode( '.', (string) $field['legend_summary_value'] ) : array();
			if ( 3 === count( $legend ) && $legend[0] === $entity && 'totals' === $legend[1] && isset( $out['metrics'][ $legend[2] ] ) && empty( $out['metrics'][ $legend[2] ]['shapes']['over_time'] ) ) {
				$out['metrics'][ $legend[2] ]['shapes']['over_time'] = $path;
				continue;
			}
			// A series with the same key as a total, less "_by_date", is that total over time.
			$base = preg_replace( '/_by_date$/', '', (string) $key );
			if ( $base !== $key && isset( $out['metrics'][ $base ] ) && empty( $out['metrics'][ $base ]['shapes']['over_time'] ) ) {
				$out['metrics'][ $base ]['shapes']['over_time'] = $path;
				continue;
			}
			$out['metrics'][ $key ]                        = self::legacy_metric( $key, $field );
			$out['metrics'][ $key ]['shapes']['over_time'] = $path;
			if ( ! empty( $field['multi_dimensional'] ) ) {
				$out['metrics'][ $key ]['multi_series'] = true;
			}
		}

		$categorized = isset( $mapping['categorized_data'] ) && is_array( $mapping['categorized_data'] ) ? $mapping['categorized_data'] : array();
		foreach ( $categorized as $key => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$fields = array();
			if ( isset( $group['metric_fields'] ) && is_array( $group['metric_fields'] ) ) {
				foreach ( $group['metric_fields'] as $field ) {
					if ( is_array( $field ) && isset( $field['value'] ) ) {
						$fields[ (string) $field['value'] ] = array(
							'label'  => isset( $field['label'] ) ? (string) $field['label'] : self::humanise( $field['value'] ),
							'format' => self::format_of( $field ),
						);
					}
				}
			}
			$out['dimensions'][ $key ] = array(
				'id'          => (string) $key,
				'label'       => isset( $group['label'] ) ? (string) $group['label'] : self::humanise( $key ),
				'description' => isset( $group['description'] ) ? (string) $group['description'] : '',
				'source'      => $entity . '.categorized_data.' . $key,
				'fields'      => $fields,
			);
		}

		$tables = isset( $mapping['data_table'] ) && is_array( $mapping['data_table'] ) ? $mapping['data_table'] : array();
		foreach ( $tables as $key => $table ) {
			if ( ! is_array( $table ) ) {
				continue;
			}
			$columns     = isset( $table['columns'] ) && is_array( $table['columns'] ) ? $table['columns'] : $table;
			$out_columns = array();
			foreach ( $columns as $column_key => $column ) {
				if ( is_array( $column ) ) {
					$out_columns[ $column_key ] = array(
						'label'  => isset( $column['label'] ) ? (string) $column['label'] : self::humanise( $column_key ),
						'format' => self::format_of( $column ),
					);
				}
			}
			$out['lists'][ $key ] = array(
				'label'   => isset( $table['label'] ) && is_string( $table['label'] ) ? $table['label'] : self::humanise( $key ),
				'source'  => $entity . '.data_table.' . $key,
				'columns' => $out_columns,
			);
		}

		return $out;
	}

	/* -------------------------------------------------------------------------------------------
	 * Loading
	 * ---------------------------------------------------------------------------------------- */

	/**
	 * Core entity catalogues from includes/catalogue/*.json, translated.
	 *
	 * @return array
	 */
	private static function load_core() {
		$catalogue = array();
		$files     = glob( WPD_AI_PATH . 'includes/catalogue/*.json' );
		if ( ! is_array( $files ) ) {
			return $catalogue;
		}
		sort( $files );
		foreach ( $files as $file ) {
			$json = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
			$data = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( ! is_array( $data ) || empty( $data['entity'] ) ) {
				if ( function_exists( 'wpdai_write_log' ) ) {
					wpdai_write_log( sprintf( 'Metric catalogue file could not be read: %s', basename( $file ) ), 'catalogue' );
				}
				continue;
			}
			$catalogue[ $data['entity'] ] = self::translate_entity( $data );
		}
		return $catalogue;
	}

	/**
	 * Entity catalogues from registered custom data sources.
	 *
	 * @return array
	 */
	private static function load_custom_sources() {
		if ( ! class_exists( 'WPDAI_Custom_Data_Source_Registry' ) ) {
			return array();
		}
		$out = array();

		// 6.0 sources: get_catalogue() returns entity catalogues keyed by entity, or one with an 'entity' key.
		$seen = array();
		foreach ( WPDAI_Custom_Data_Source_Registry::get_all() as $source ) {
			if ( ! is_object( $source ) || ! method_exists( $source, 'get_catalogue' ) ) {
				continue;
			}
			// A source that provides several entities is registered once per entity.
			if ( isset( $seen[ spl_object_id( $source ) ] ) ) {
				continue;
			}
			$seen[ spl_object_id( $source ) ] = true;
			try {
				$catalogue = $source->get_catalogue();
			} catch ( Exception $e ) {
				continue;
			}
			if ( ! is_array( $catalogue ) || empty( $catalogue ) ) {
				continue;
			}
			if ( isset( $catalogue['entity'] ) ) {
				$catalogue = array( (string) $catalogue['entity'] => $catalogue );
			}
			foreach ( $catalogue as $entity => $entity_catalogue ) {
				if ( is_array( $entity_catalogue ) ) {
					$entity_catalogue['custom'] = true;
					$out[ (string) $entity ]    = $entity_catalogue;
				}
			}
		}

		// 5.x sources: get_data_mapping(), converted.
		foreach ( WPDAI_Custom_Data_Source_Registry::get_all_mappings() as $entity => $mapping ) {
			if ( isset( $out[ $entity ] ) || ! is_array( $mapping ) ) {
				continue;
			}
			$out[ $entity ] = self::from_legacy_mapping( (string) $entity, $mapping );
		}

		return $out;
	}

	/**
	 * Add a custom source's metrics, dimensions, lists and filters to a core entity; core keys win.
	 *
	 * @param array $core   Core entity catalogue.
	 * @param array $custom Custom entity catalogue.
	 * @return array
	 */
	private static function merge_entity( array $core, array $custom ) {
		foreach ( array( 'metrics', 'dimensions', 'lists', 'filters' ) as $section ) {
			if ( isset( $custom[ $section ] ) && is_array( $custom[ $section ] ) ) {
				$core[ $section ] = array_merge( $custom[ $section ], isset( $core[ $section ] ) ? $core[ $section ] : array() );
			}
		}
		return $core;
	}

	/**
	 * Give every entity the same keys and every metric a valid format and direction.
	 *
	 * @param string $entity           Entity name.
	 * @param array  $entity_catalogue Entity catalogue.
	 * @return array
	 */
	private static function normalise_entity( $entity, array $entity_catalogue ) {
		$entity_catalogue = array_merge(
			array(
				'entity'     => $entity,
				'label'      => self::humanise( $entity ),
				'group'      => 'sales',
				'pro'        => false,
				'metrics'    => array(),
				'dimensions' => array(),
				'lists'      => array(),
				'filters'    => array(),
			),
			$entity_catalogue
		);
		$entity_catalogue['entity'] = $entity;

		foreach ( array( 'metrics', 'dimensions', 'lists', 'filters' ) as $section ) {
			if ( ! is_array( $entity_catalogue[ $section ] ) ) {
				$entity_catalogue[ $section ] = array();
			}
		}

		foreach ( $entity_catalogue['metrics'] as $key => $metric ) {
			if ( ! is_array( $metric ) ) {
				unset( $entity_catalogue['metrics'][ $key ] );
				continue;
			}
			$metric['label']  = isset( $metric['label'] ) ? (string) $metric['label'] : self::humanise( $key );
			$metric['format'] = isset( $metric['format'] ) && in_array( $metric['format'], self::FORMATS, true ) ? $metric['format'] : 'decimal';
			if ( ! isset( $metric['good'] ) || ! in_array( $metric['good'], array( 'up', 'down', 'neutral' ), true ) ) {
				$metric['good'] = preg_match( self::DOWN_WORDS, $key . ' ' . $metric['label'] ) ? 'down' : 'up';
			}
			$metric['shapes']                         = isset( $metric['shapes'] ) && is_array( $metric['shapes'] ) ? $metric['shapes'] : array();
			$entity_catalogue['metrics'][ $key ] = $metric;
		}

		return $entity_catalogue;
	}

	/**
	 * Translate the human text in a core entity catalogue. The strings are listed for translators in
	 * includes/catalogue/catalogue-strings.php.
	 *
	 * @param array $data Entity catalogue.
	 * @return array
	 */
	private static function translate_entity( array $data ) {
		$t = static function ( $text ) {
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- strings are listed in catalogue-strings.php.
			return is_string( $text ) && '' !== $text ? __( $text, 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : $text;
		};

		$data['label'] = $t( isset( $data['label'] ) ? $data['label'] : '' );
		foreach ( array( 'metrics', 'dimensions', 'lists', 'filters' ) as $section ) {
			if ( empty( $data[ $section ] ) || ! is_array( $data[ $section ] ) ) {
				continue;
			}
			foreach ( $data[ $section ] as $key => $item ) {
				foreach ( array( 'label', 'description' ) as $field ) {
					if ( isset( $item[ $field ] ) ) {
						$item[ $field ] = $t( $item[ $field ] );
					}
				}
				// Static filter options: a list of { value, label }.
				if ( isset( $item['options'] ) && is_array( $item['options'] ) ) {
					foreach ( $item['options'] as $option_key => $option ) {
						if ( is_array( $option ) && isset( $option['label'] ) ) {
							$item['options'][ $option_key ]['label'] = $t( $option['label'] );
						}
					}
				}
				foreach ( array( 'fields', 'columns' ) as $children ) {
					if ( isset( $item[ $children ] ) && is_array( $item[ $children ] ) ) {
						foreach ( $item[ $children ] as $child_key => $child ) {
							foreach ( array( 'label', 'description' ) as $field ) {
								if ( isset( $child[ $field ] ) ) {
									$item[ $children ][ $child_key ][ $field ] = $t( $child[ $field ] );
								}
							}
						}
					}
				}
				$data[ $section ][ $key ] = $item;
			}
		}
		return $data;
	}

	/**
	 * Path => location for every shape, dimension and list.
	 *
	 * @return array
	 */
	private static function get_path_index() {
		if ( null !== self::$path_index ) {
			return self::$path_index;
		}
		$index = array();
		foreach ( self::get_all() as $entity => $entity_catalogue ) {
			foreach ( $entity_catalogue['metrics'] as $key => $metric ) {
				foreach ( $metric['shapes'] as $shape => $path ) {
					if ( is_string( $path ) ) {
						$index[ $path ] = array( 'type' => 'metric', 'metric' => $entity . '.' . $key, 'shape' => $shape );
					} elseif ( is_array( $path ) ) {
						foreach ( $path as $dimension => $dimension_path ) {
							if ( is_string( $dimension_path ) ) {
								$index[ $dimension_path ] = array( 'type' => 'metric', 'metric' => $entity . '.' . $key, 'shape' => $shape, 'dimension' => $dimension );
							}
						}
					}
				}
			}
			foreach ( $entity_catalogue['dimensions'] as $key => $dimension ) {
				if ( ! empty( $dimension['source'] ) ) {
					$index[ $dimension['source'] ] = array( 'type' => 'dimension', 'entity' => $entity, 'dimension' => $key );
				}
			}
			foreach ( $entity_catalogue['lists'] as $key => $list ) {
				if ( ! empty( $list['source'] ) ) {
					$index[ $list['source'] ] = array( 'type' => 'list', 'entity' => $entity, 'list' => $key );
				}
			}
		}
		self::$path_index = $index;
		return $index;
	}

	/* -------------------------------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------------------------------- */

	/**
	 * A catalogue metric from a 5.x mapping field.
	 *
	 * @param string $key   Field key.
	 * @param array  $field Mapping field.
	 * @return array
	 */
	private static function legacy_metric( $key, array $field ) {
		$label  = isset( $field['label'] ) ? (string) $field['label'] : self::humanise( $key );
		$metric = array(
			'label'       => $label,
			'description' => isset( $field['description'] ) ? (string) $field['description'] : '',
			'format'      => self::format_of( $field ),
			'good'        => preg_match( self::DOWN_WORDS, $key . ' ' . $label ) ? 'down' : 'up',
			'shapes'      => array(),
		);
		if ( isset( $field['chart_calculation'] ) && 'average' === $field['chart_calculation'] ) {
			$metric['aggregate'] = 'average';
		}
		return $metric;
	}

	/**
	 * A valid format from a 5.x field's format or type.
	 *
	 * @param array $field Mapping field.
	 * @return string
	 */
	private static function format_of( array $field ) {
		$aliases = array( 'number' => 'integer', 'count' => 'integer', 'int' => 'integer', 'float' => 'decimal', 'percent' => 'percentage', 'money' => 'currency' );
		foreach ( array( 'format', 'type' ) as $key ) {
			if ( empty( $field[ $key ] ) || ! is_string( $field[ $key ] ) ) {
				continue;
			}
			$format = isset( $aliases[ $field[ $key ] ] ) ? $aliases[ $field[ $key ] ] : $field[ $key ];
			if ( in_array( $format, self::FORMATS, true ) ) {
				return $format;
			}
		}
		return 'decimal';
	}

	/**
	 * "total_order_count" => "Total order count".
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function humanise( $key ) {
		return ucfirst( str_replace( '_', ' ', (string) $key ) );
	}
}
