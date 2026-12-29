<?php
/**
 *
 * Settings Page - Tracking
 *
 * Website tracking and attribution settings.
 *
 * @package Alpha Insights
 * @version 6.0.0
 * @since 6.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

$analytics_settings							= wpdai_get_analytics_settings();

?>
<div class="wpd-wrapper">
	<div class="wpd-section-heading wpd-inline">
		<?php esc_html_e( 'Tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
		<?php submit_button( __('Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'), 'primary pull-right', 'submit', false); ?>
	</div>
	<p class="wpd-meta wpd-settings-intro"><?php esc_html_e( 'Website tracking powers the Website and Marketing reports and order attribution.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
</div>
<div class="wpd-wrapper">
	<table class="wpd-table fixed widefat">
		<thead>
			<tr>
				<th colspan="2"><?php esc_html_e( 'Alpha Analytics & Event Tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?><div class="wpd-meta">Full WooCommerce Analytics suite for event tracking & session data</div></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>
					<label><?php esc_html_e( 'Enable Woocommerce Event Tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'This will enable product analytics which will add additional tracking to monitor things like product clicks, add to carts and purchases - utilising this will add a small additional load to your server.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input" name="wpd_ai_analytics[enable_woocommerce_analytics]">
						<option value="1" <?php echo esc_attr( wpdai_selected_option( '1', $analytics_settings['enable_woocommerce_analytics'] ) ); ?> ><?php esc_html_e( 'True', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="0" <?php echo esc_attr( wpdai_selected_option( '0', $analytics_settings['enable_woocommerce_analytics'] ) ); ?> ><?php esc_html_e( 'False', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'Exclude These Roles From Tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'This will prevent these user roles from being tracked on your website.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input wpd-combo-select" name="wpd_ai_analytics[exclude_roles][]" value="" multiple="multiple" placeholder="Select Role Type(s) To Exclude">
						<?php 
							$analytics_excluded_roles 	= ( ! empty($analytics_settings['exclude_roles']) ) ? $analytics_settings['exclude_roles'] : array();
							$analytics_all_roles 		= wpdai_get_available_store_roles();
							foreach( $analytics_all_roles as $analytics_role ) {
								$analytics_selected = '';
								$analytics_role = 'exclude_' . $analytics_role; // Prevent collisions with other settings?
								if ( in_array( $analytics_role, $analytics_excluded_roles ) ) {
									$analytics_selected = 'selected="selected"';
								}
								echo '<option value="' . esc_attr( $analytics_role ) . '" ' . esc_attr( $analytics_selected ) . '>' . esc_html( $analytics_role ) . '</option>';
							}
						?>
					</select>
				</td>
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'Only Track & Report On Engaged Sessions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'This feature will only track & report on engaged sessions.<br>Page views will only be tracked if there\'s mouse movement or clicks & Alpha Insights will only report sessions that are marked as engaged or greater than 0 seconds in duration.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input" name="wpd_ai_analytics[only_track_engaged_sessions]">
						<option value="1" <?php echo esc_attr( wpdai_selected_option( '1', $analytics_settings['only_track_engaged_sessions'] ) ); ?>><?php esc_html_e( 'True', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="0" <?php echo esc_attr( wpdai_selected_option( '0', $analytics_settings['only_track_engaged_sessions'] ) ); ?>><?php esc_html_e( 'False', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'Attribution Window', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'How long landing page and referral source are remembered. Session Only resets attribution whenever a new session starts (after the session inactivity timeout). Multi-day options keep first-touch attribution across return visits within the selected period.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				<td>	
					<select class="wpd-input" name="wpd_ai_analytics[attribution_timeout_in_days]">
						<option value="0" <?php echo esc_attr( wpdai_selected_option( '0', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( 'Session Only', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="1" <?php echo esc_attr( wpdai_selected_option( '1', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '1 Day', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="2" <?php echo esc_attr( wpdai_selected_option( '2', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '2 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="3" <?php echo esc_attr( wpdai_selected_option( '3', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '3 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="4" <?php echo esc_attr( wpdai_selected_option( '4', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '4 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="5" <?php echo esc_attr( wpdai_selected_option( '5', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '5 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="6" <?php echo esc_attr( wpdai_selected_option( '6', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '6 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="7" <?php echo esc_attr( wpdai_selected_option( '7', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '7 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="14" <?php echo esc_attr( wpdai_selected_option( '14', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '14 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="30" <?php echo esc_attr( wpdai_selected_option( '30', $analytics_settings['attribution_timeout_in_days'] ) ); ?>><?php esc_html_e( '30 Days', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'Override Attribution on New UTM Visit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'When a returning visitor starts a new session with UTM tags or click IDs (gclid, fbclid, and similar), replace the stored landing page and referral. Leave this off to keep first-touch attribution for the attribution window.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input" name="wpd_ai_analytics[override_attribution_on_new_utm]">
						<option value="1" <?php echo esc_attr( wpdai_selected_option( '1', $analytics_settings['override_attribution_on_new_utm'] ?? 1 ) ); ?>><?php esc_html_e( 'True', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="0" <?php echo esc_attr( wpdai_selected_option( '0', $analytics_settings['override_attribution_on_new_utm'] ?? 1 ) ); ?>><?php esc_html_e( 'False', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'Cookie Storage Mode', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'Cache-safe analytics stores session identity in the browser. Checkout Only keeps analytics data in localStorage until cart/checkout for best cache performance. Immediate writes cookies on first visit.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input" name="wpd_ai_analytics[cookie_storage_mode]">
						<option value="checkout_only" <?php echo esc_attr( wpdai_selected_option( 'checkout_only', $analytics_settings['cookie_storage_mode'] ?? 'checkout_only' ) ); ?>><?php esc_html_e( 'Checkout Only (Recommended)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
						<option value="immediate" <?php echo esc_attr( wpdai_selected_option( 'immediate', $analytics_settings['cookie_storage_mode'] ?? 'checkout_only' ) ); ?>><?php esc_html_e( 'Immediate', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
					</select>
				</td>
			</tr>
		</tbody>
	</table>
</div>
<div class="wpd-inline">
	<?php submit_button( __('Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'), 'primary pull-right', 'submit', false); ?>
</div>
