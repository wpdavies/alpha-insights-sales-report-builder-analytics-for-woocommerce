<?php
/**
 * Settings > Tools: report tools. Restore a report's 5.x layout from the copy kept when it was
 * converted to the 6.0 format.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Report_Tools {

	/**
	 * Hook the Tools section and its AJAX action.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wpd_ai_settings_tools_general', array( __CLASS__, 'render' ), 5 );
		add_action( 'wp_ajax_wpd_ai_report_restore_v5', array( __CLASS__, 'ajax_restore_v5' ) );
	}

	/**
	 * Output the Reports section, when there is a 5.x copy to restore.
	 *
	 * @return void
	 */
	public static function render() {
		$backups = WPDAI_Report_Store::get_v5_backups();
		if ( ! $backups ) {
			return;
		}
		?>
		<div class="wpd-wrapper">
			<table class="wpd-table fixed widefat">
				<thead>
					<tr>
						<th colspan="2"><?php esc_html_e( 'Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td>
							<label for="wpd-report-restore-v5"><?php esc_html_e( 'Restore Previous Layout', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
							<div class="wpd-meta"><?php esc_html_e( 'Each report was converted to the new report format the first time it opened, and its previous layout was kept. Restoring puts the previous layout back, for going back to the previous version of Alpha Insights. If the report is opened again in this version, it is converted again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
						</td>
						<td>
							<span id="wpd-report-restore-v5-form" style="display:inline-block">
								<select class="wpd-input" id="wpd-report-restore-v5" name="report">
									<?php foreach ( $backups as $slug => $backup ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>">
											<?php
											echo esc_html( $backup['name'] );
											if ( ! $backup['has_report'] ) {
												echo ' ' . esc_html__( '(deleted)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
											}
											?>
										</option>
									<?php endforeach; ?>
								</select>
								<a class="button btn wpd-input" id="wpd-report-restore-v5-button" data-wpd-ajax-action="wpd_ai_report_restore_v5" data-wpd-ajax-form="#wpd-report-restore-v5-form :input"><?php esc_html_e( 'Restore', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
							</span>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * AJAX: put a report's 5.x layout back.
	 *
	 * @return void
	 */
	public static function ajax_restore_v5() {
		if ( ! wpdai_verify_ajax_request() ) {
			return;
		}
		$slug = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in wpdai_verify_ajax_request().
		$form = isset( $_POST['form'] ) && is_array( $_POST['form'] ) ? wp_unslash( $_POST['form'] ) : array();
		foreach ( $form as $field ) {
			if ( is_array( $field ) && isset( $field['name'], $field['value'] ) && 'report' === $field['name'] ) {
				$slug = sanitize_key( $field['value'] );
			}
		}
		$backups = WPDAI_Report_Store::get_v5_backups();
		if ( '' === $slug || ! isset( $backups[ $slug ] ) ) {
			wp_send_json( array( 'success' => false, 'message' => __( 'Choose a report to restore.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
		}
		if ( ! WPDAI_Report_Store::restore_v5( $slug ) ) {
			wp_send_json( array( 'success' => false, 'message' => __( 'The previous layout could not be restored.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
		}
		wp_send_json(
			array(
				'success' => true,
				/* translators: %s: report name */
				'message' => sprintf( __( '%s has its previous layout back.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $backups[ $slug ]['name'] ),
			)
		);
	}
}

WPDAI_Report_Tools::register();
