<?php
/**
 *
 * Debugging Functions
 *
 * @package Alpha Insights
 * @version 2.2.0
 * @since 2.2.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 *
 *	Cleanly display print_r and optionally var_dump debug container with array or string
 *	
 *	@param array|string $data The data to display
 *	@param string $title The title to show in the container
 *	@param bool $var_dump Whether or not to var_dump, true to show additional details
 *
 */
function wpdai_debug( $data, $title = false, $var_dump = false, $file = false ) {

	// Setup the heading
	$heading = ( $title !== false ) ? 'Debug Container - ' . $title : 'Debug Container';

	// Any changes from using a file
	if ( $file ) {

		// Get Data (one entry for the one file)
		$file_data = wpdai_get_debug_log_data( $file );
		$file_data = ( is_array( $file_data ) && isset( $file_data[0] ) ) ? $file_data[0] : array();

		// Delete log file
		$additional_elements = '<span class="wpd-delete-log" data-file="' . esc_attr( $file ) . '">Delete Log</span>';

		// Download log file
		if ( isset($file_data['file_url']) ) $additional_elements .= '<span class="wpd-download-log"><a href="' . esc_url( $file_data['file_url'] ) . '" download>Download Log</a></span>';

		// Add file size to title
		if ( isset($file_data['file_size']) ) $heading .= ' (' . $file_data['file_size'] . ')'; 

	} 

	// Output
	ob_start(); ?>
	<div class="wpd-debug-container">
		<!-- Additional Elements -->
		<?php if ( isset( $additional_elements ) ) echo wp_kses_post( $additional_elements ); ?>
		<!-- Heading -->
		<h2><?php echo esc_html( $heading ); ?></h2>
		<!-- Debug Output -->
		<pre><?php ( $var_dump === true ) ? var_dump( $data ) : print_r( $data ); ?> </pre>
	</div>
	<?php 
	
	// Capture the HTML
	$html_output = ob_get_clean();

	// Output the HTML
	echo wp_kses_post( $html_output );

}

/**
 * 
 *	Returns Debug Log Directory including trailing slash 
 *	
 * 	@return string Full server log directory
 * 
 **/
function wpdai_debug_log_directory() {

	$directory = WPD_AI_UPLOADS_FOLDER_SYSTEM . wpdai_debug_log_folder_name() . '/';
	$directory = str_replace( '\\', '/', $directory );
	
	return $directory;

}

/**
 * Random token for this site's private upload folders, made once.
 *
 * Logs live in a folder named with it, so their URLs can't be guessed on servers that ignore
 * the folder's .htaccess (nginx).
 *
 * @since 6.0.0
 * @return string 20 lowercase hex characters.
 */
function wpdai_get_private_folder_token() {

	static $token = null;

	if ( null !== $token ) {
		return $token;
	}

	$stored = get_option( 'wpd_ai_private_folder_token' );

	if ( is_string( $stored ) && preg_match( '/^[a-f0-9]{20}$/', $stored ) ) {
		$token = $stored;
		return $token;
	}

	$token = bin2hex( random_bytes( 10 ) );
	update_option( 'wpd_ai_private_folder_token', $token, true );

	return $token;

}

/**
 * Name of the log folder inside the Alpha Insights uploads folder.
 *
 * @since 6.0.0
 * @return string Folder name, no slashes.
 */
function wpdai_debug_log_folder_name() {
	return 'log-' . wpdai_get_private_folder_token();
}

/**
 * 
 *	Returns Debug Log URL including trailing slash 
 *
 *	@deprecated 6.0.0 The log folder is not served to the web any more. Use wpdai_debug_log_download_url().
 * 	@return string Log folder URL
 * 
 **/
function wpdai_debug_log_url() {

	$directory = WPD_AI_UPLOADS_FOLDER . wpdai_debug_log_folder_name() . '/';
	$directory = str_replace( '\\', '/', $directory );
	
	return $directory;
}

/**
 * Admin URL that downloads one log file for a user allowed to use Alpha Insights.
 *
 * @since 6.0.0
 * @param string $file_name Log file name, e.g. wpd_cron_log.txt.
 * @return string
 */
function wpdai_debug_log_download_url( $file_name ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'wpd_ai_download_log',
				'log'    => rawurlencode( basename( (string) $file_name ) ),
			),
			admin_url( 'admin-post.php' )
		),
		'wpd_ai_download_log'
	);
}

/**
 * Send one log file as a download. admin-post handler for wpdai_debug_log_download_url().
 *
 * @since 6.0.0
 * @return void
 */
function wpdai_download_debug_log() {

	check_admin_referer( 'wpd_ai_download_log' );

	if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
		wp_die( esc_html__( 'You do not have permission to perform this action.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 403 );
	}

	$file_name = isset( $_GET['log'] ) ? sanitize_file_name( basename( rawurldecode( wp_unslash( $_GET['log'] ) ) ) ) : '';
	$log_dir   = realpath( wpdai_debug_log_directory() );
	$file_path = ( '' !== $file_name ) ? realpath( wpdai_debug_log_directory() . $file_name ) : false;

	if ( ! $log_dir || ! $file_path || '.txt' !== substr( $file_path, -4 ) || 0 !== strpos( $file_path, $log_dir . DIRECTORY_SEPARATOR ) || ! is_file( $file_path ) ) {
		wp_die( esc_html__( 'Log file not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 404 );
	}

	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $file_name . '"' );
	header( 'Content-Length: ' . filesize( $file_path ) );
	header( 'X-Content-Type-Options: nosniff' );
	readfile( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
	exit;

}
add_action( 'admin_post_wpd_ai_download_log', 'wpdai_download_debug_log' );

/**
 * 
 *  Returns the size of a file optionally in human readable format or bytes
 * 
 *  @param string $file, the full server location of a file
 *  @param bool $human_readable_size, if set to true will return file size in KB, MB, GB, if set to false will return size in bytes
 * 
 **/
function wpdai_get_file_size( $file, $human_readable = true ) {

	// No file found
	if ( ! file_exists($file) ) {
		return false;
	}

	$size = filesize($file);

	if ( $human_readable !== true ) {
		return (int) $size;
	}

    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    $formattedSize = $size;

    for ($i = 0; $size >= 1024 && $i < count($units) - 1; $i++) {
        $size /= 1024;
        $formattedSize = round($size, 2);
    }

    return $formattedSize . ' ' . $units[$i];

}

/**
 * 
 * 	Returns an array of data for the WP Davies Debug Logs
 * 
 * 	If no file is specificed, will return an array of all debug logs in the directory
 * 	Each array key contains the Title, the File Name, File Location & File Size
 * 
 * 	@param string|bool Expects the full file name location of the target file, otherwise if not set will search all available logs
 * 	@param bool $human_readable_size, if set to true will return file size in KB, MB, GB, if set to false will return size in bytes
 * 	@return array An associative array of log(s)
 * 
 **/
function wpdai_get_debug_log_data( $file = false, $human_readable_size = true ) {

	// Return array
	$available_log_data = array();

	// If we've targeted a file, lets use that as our array of searches
	if ( $file ) {

		if ( file_exists($file) ) {

			$file_name = str_replace( wpdai_debug_log_directory(), '', $file );
			$available_logs = array($file_name);

		} else {

			return $available_log_data;

		}

	} else {

		// Otherwise check for all Logs
		$available_logs = scandir( wpdai_debug_log_directory() );

	}

	// Now lets collect data
	if ( is_array($available_logs) && ! empty($available_logs) ) {

		foreach( $available_logs as $index => $file_name ) {

			// Skip non text files
			if ( strpos($file_name, '.txt') === false ) continue;

			// Title
			$title = wpdai_clean_string( str_replace( 'wpd_', '', str_replace( '.txt', '', $file_name) ) );
			$file_location = wpdai_debug_log_directory() . $file_name;
			$file_size = ($human_readable_size) ? wpdai_get_file_size($file_location) : wpdai_get_file_size($file_location, false);
			$file_url = wpdai_debug_log_download_url( $file_name );

			// Array Push
			$log = array(
				'title' => $title,
				'file_name' => $file_name,
				'file_location' => $file_location,
				'file_url' => $file_url,
				'file_size' => $file_size
			);

			// Push onto array
			$available_log_data[] = $log;

		}

	}

	// If we've only got one result, make this an associative array
	// if ( is_array($available_log_data) && count($available_log_data) === 1 ) {
	// 	$available_log_data = $available_log_data[0];
	// }

	// Return results
	return $available_log_data;

}

/**
 * 	
 * 	Displays an error log
 * 	Includes the ability to delete the error log if you want
 * 	Will do nothing if we couldn't find the error log
 * 
 * 	@param string The full log name, not include .txt, excluding the directory. Required.
 * 	@param string $title The title of the log if you would like, otherwise it will remove non alphanumeric characters of the log
 * 	@return output Will echo the error log
 * 
 **/
function wpdai_display_log( $log, $title = false ) {

	// Clean naming and try find file
	$log = str_replace( '.txt', '', $log );
	$file = wpdai_debug_log_directory() . basename( $log ) . '.txt';

	// Get Contents
	$file_contents = (file_exists($file)) ? file_get_contents( $file ) : 'Log is empty.';

	// Create Title
	$log_title = ( $title ) ? $title : wpdai_clean_string( $log );

	// Output Container
	wpdai_debug( $file_contents, $log_title, false, $file );

}

/**
 * Whether current PHP memory use is above the abort threshold.
 *
 * Uses current allocation (not peak). Peak never falls, so a spike earlier in the
 * request would abort every later query even after that memory was freed. Stopping
 * around 75% leaves room to finish the partial result and encode it as JSON.
 * The last 25% is not enough once the next batch, or json_encode(), allocates.
 *
 * @param int|null $percent Abort when current usage exceeds this percent of the limit. Default 75.
 * @return int|false Current usage in bytes when over the threshold, otherwise false.
 */
function wpdai_is_memory_usage_greater_than( $percent = null ) {

	if ( null === $percent ) {
		$percent = 75;
	}

	$limit_setting = ini_get( 'memory_limit' );
	if ( ! is_string( $limit_setting ) || '' === $limit_setting || '-1' === $limit_setting ) {
		return false;
	}

	$memory_limit_bytes = wpdai_get_memory_limit( true );
	$memory_usage_bytes = memory_get_usage( false );
	$memory_usage       = wpdai_divide( $memory_usage_bytes, $memory_limit_bytes ) * 100;

	if ( $memory_usage > $percent ) {
		return $memory_usage_bytes;
	}

	return false;

}

/**
 * Send a JSON response, including when encoding the payload fails.
 *
 * wp_send_json() prints the encoded string directly. When encoding fails it prints
 * nothing, and the browser reports an empty JSON body.
 *
 * @param mixed    $data        Response data.
 * @param int|null $status_code Optional HTTP status code.
 * @return void
 */
function wpdai_send_json( $data, $status_code = null ) {

	$json = wp_json_encode( $data );

	if ( ! is_string( $json ) || '' === $json ) {
		$detail = function_exists( 'json_last_error_msg' ) ? json_last_error_msg() : '';
		wpdai_write_log( 'JSON response encode failed: ' . $detail, 'fatal_error' );
		$data        = array(
			'success' => false,
			'message' => __( 'The report result was too large to return. Shorten the date range or increase the PHP memory limit and try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		);
		$json        = wp_json_encode( $data );
		$status_code = 500;
	}

	if ( ! is_string( $json ) || '' === $json ) {
		$json        = '{"success":false,"message":"The report result was too large to return."}';
		$status_code = 500;
	}

	if ( ! headers_sent() ) {
		header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
		if ( null !== $status_code && function_exists( 'status_header' ) ) {
			status_header( $status_code );
		}
	}

	echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response body.

	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && function_exists( 'wp_die' ) ) {
		wp_die(
			'',
			'',
			array(
				'response' => null,
			)
		);
	}

	die;

}

/**
 * 
 * 	Gets the store memory limit and returns it in MB
 * 
 * 	@param bool Return in bytes, defaults to false. Will return MB if left on false, or bytes on true.
 * 
 */
function wpdai_get_memory_limit( $return_bytes = false ) {

    $setting = trim( (string) ini_get( 'memory_limit' ) );

    // Handles K/M/G suffixes and plain byte values. An empty or -1 setting means no limit.
    $bytes = ( '' === $setting ) ? -1 : wp_convert_hr_to_bytes( $setting );
    if ( $bytes <= 0 ) {
        $bytes = PHP_INT_MAX;
    }

    if ( true === $return_bytes ) {
        return $bytes;
    }

    return round( $bytes / 1024 / 1024, 2 );
}

/**
 * 
 * 	Returns max execution time for a the PHP script on this server in seconds
 * 
 * * @deprecated 6.0.0 No longer used by Alpha Insights; will be removed in a future version.
*/
function wpdai_get_php_max_execution_time() {
	_deprecated_function( __FUNCTION__, '6.0.0' );

	return (int) ini_get( 'max_execution_time' );

}

/**
 * 
 *  Gets peak memory usage for script and returns it in MB
 * 
 **/
function wpdai_get_peak_memory_usage() {

	return round( memory_get_peak_usage() / 1024 / 1024, 2);

}

/**
 * 
 * 	Debugging in Query Montior
 * 
 **/
function wpdai_qm_debug( $debug ) {
	
	do_action('qm/debug', $debug);

}

/**
 * 
 * 	Deletes all log files larger in size then N megabytes
 * 
 * 	@return int Count of log files that were deleted
 * 
 **/
function wpdai_delete_large_logs( $max_size_in_mb = 10 ) {

	// Get all logs
	$log_files = wpdai_get_debug_log_data(false, false);

	// Iterate on each deletion
	$delete_count = 0;

	// Check data
	if ( is_array($log_files) && ! empty($log_files) ) {

		foreach( $log_files as $log_file ) {

			if ( ! is_array($log_file) ) continue;

			$log_file_location = $log_file['file_location'];
			$log_file_size_bytes = (int) $log_file['file_size'];
			$log_file_size_mb = $log_file_size_bytes / 1024 / 1024;

			// If larger than target MB
			if ( $log_file_size_mb > $max_size_in_mb ) {

				// Delete file
				if ( file_exists( $log_file_location ) ) {

					wp_delete_file( $log_file_location );
					$delete_count++;

				}

			}

		}

	}

	// Return total deleted count
	return $delete_count;

}

/**
 * Delete every Alpha Insights debug log file.
 *
 * @return int Number of log files deleted.
 */
function wpdai_delete_all_debug_logs() {

	$log_files    = wpdai_get_debug_log_data( false, false );
	$deleted      = 0;
	$real_log_dir = realpath( wpdai_debug_log_directory() );

	if ( ! $real_log_dir || ! is_array( $log_files ) ) {
		return 0;
	}

	foreach ( $log_files as $log_file ) {

		if ( empty( $log_file['file_location'] ) ) {
			continue;
		}

		$real_file_path = realpath( $log_file['file_location'] );

		if ( $real_file_path && strpos( $real_file_path, $real_log_dir ) === 0 && file_exists( $real_file_path ) ) {
			wp_delete_file( $real_file_path );
			$deleted++;
		}

	}

	return $deleted;

}