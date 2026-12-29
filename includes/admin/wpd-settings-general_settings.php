<?php
/**
 *
 * Settings Page - General Settings
 *
 * @package Alpha Insights
 * @version 5.0.0
 * @since 1.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;


$admin_custom_column_settings 				= wpdai_get_admin_custom_column_settings();
$allowed_roles 								= wpdai_get_authorized_user_roles_settings();

?>
<div class="wpd-wrapper">
	<div class="wpd-section-heading wpd-inline">
		<?php esc_html_e( 'General Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
		<?php submit_button( __('Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'), 'primary pull-right', 'submit', false); ?>
	</div>
</div>
<div class="wpd-wrapper">
	<table class="wpd-table fixed widefat">
		<thead>
			<tr>
				<th colspan="2"><?php esc_html_e( 'Report Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>
					<label><?php esc_html_e( 'Paid Order Status For Reporting', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php echo wp_kses_post( __( 'These are the order statuses that we will look at when reviewing your profitability.<br>These statuses are the ones that are considered paid for and will be used in your report calculations.<br>Refund status is required.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?></div>
				</td>
				<td>
					<select class="wpd-input wpd-combo-select" name="wpd_ai_order_status[]" value="" multiple="multiple">
						<?php 
							$chosen_status 	= wpdai_paid_order_statuses();
							$order_status 	= wc_get_order_statuses();
							foreach( $order_status as $key => $value ) {
								$selected = '';
								if ( in_array( $key, $chosen_status ) ) {
									$selected = 'selected="selected"';
								}
								echo '<option value="' . esc_attr( $key ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $value ) . '</option>';
							}

						?>
					</select>
				</td>
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'Cache Build Batch Size', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php echo wp_kses_post( __( 'This will define the batch size for the cache build process. This is the number of orders that will be processed at a time.<br>Lowering this value if you are having errors in the cache building process, but this may increase processing time.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?></div>
				</td>
				<td>
					<input class="wpd-input" type="number" name="wpd_ai_cache_build_batch_size" value="<?php echo esc_attr( get_option( 'wpd_ai_cache_build_batch_size', 250 ) ); ?>" step="1" placeholder="Batch Size" min="1" max="10000">
				</td>
			</tr>
			<tr>
				<td>
					<label for="wpd_ai_report_logo_attachment_id"><?php esc_html_e( 'Whitelabel Report Logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php echo wp_kses_post( __( 'This logo appears on public-facing report outputs only: exported PDFs and Live Share links. It will not appear in the WordPress admin.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?></div>
				</td>
				<td>
					<?php
					$report_logo_attachment_id = get_option( 'wpd_ai_report_logo_attachment_id', '' );
					$report_logo_url           = '';
					if ( ! empty( $report_logo_attachment_id ) ) {
						$report_logo_data = wp_get_attachment_image_src( (int) $report_logo_attachment_id, 'thumbnail' );
						$report_logo_url  = is_array( $report_logo_data ) ? $report_logo_data[0] : '';
					}
					?>
					<input type="hidden" name="wpd_ai_report_logo_attachment_id" id="wpd_ai_report_logo_attachment_id" value="<?php echo esc_attr( $report_logo_attachment_id ); ?>">
					<div class="wpd-report-logo-preview-wrap" style="margin-bottom: 10px; min-height: 60px;">
						<?php if ( $report_logo_url ) : ?>
							<img class="wpd-report-logo-preview-img" src="<?php echo esc_url( $report_logo_url ); ?>" alt="" style="max-width: 200px; max-height: 60px; display: block;">
						<?php else : ?>
							<span class="wpd-report-logo-placeholder" style="display: block; color: #646970;"><?php esc_html_e( 'No logo selected', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
						<?php endif; ?>
					</div>
					<button type="button" class="button wpd-report-logo-upload-btn"><?php echo $report_logo_attachment_id ? esc_html__( 'Change Logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : esc_html__( 'Select Logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
					<button type="button" class="button wpd-report-logo-remove" style="margin-left: 5px;<?php echo ! $report_logo_attachment_id ? ' display: none;' : ''; ?>"><?php esc_html_e( 'Remove Logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
				</td>
			</tr>
		</tbody>
	</table>
</div>
<div class="wpd-wrapper">
	<table class="wpd-table fixed widefat">
		<thead>
			<tr>
				<th colspan="2"><?php esc_html_e( 'Plugin Access', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>
					<label><?php esc_html_e( 'Plugin Access Permissions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php echo wp_kses_post( __( 'Choose which user roles can view and use this plugin. Those who are denied access will not see any part of the plugin.<br>Administrators will always have access.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?></div>
				</td>
				<td>
					<select class="wpd-input wpd-combo-select" name="wpd_ai_plugin_visibility[]" multiple="multiple" placeholder="Select Role Type(s) To Include">
						<?php

						    $all_roles = wpdai_get_available_store_roles();

							foreach( $all_roles as $role ) {

								$selected = '';

								if ( in_array( $role, $allowed_roles ) ) {
									$selected = 'selected="selected"';
								}

								if ( $role === 'administrator' ) {
									$selected = 'selected="selected"';
								}

								echo '<option value="' . esc_attr( $role ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $role ) . '</option>';
							}

						?>
					</select>
				</td>
			</tr>
		</tbody>
	</table>
</div>
<div class="wpd-wrapper">
	<table class="wpd-table fixed widefat">
		<thead>
			<tr>
				<th colspan="2">
					<?php esc_html_e( 'WordPress Admin Display Extensions', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
					<div class="wpd-meta">These checkboxes will display / hide any extensions to the standard WP Admin columns.</div>
					<?php $admin_custom_column_defaults = wpdai_get_admin_custom_column_defaults(); ?>
					<!-- Hidden input allows for saving empty values across the board due to empty multi-select not passing into _POST -->
					<input type="hidden" name="wpd_ai_admin_custom_columns[]" value="" />
				</th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>
					<label><?php esc_html_e( 'Product Admin Columns', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'Select which columns you would like to display in the Product Admin List section in your WP Dashboard.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input wpd-combo-select" name="wpd_ai_admin_custom_columns[products][]" value="" multiple="multiple" placeholder="Select Columns">
						<?php 
							$chosen_columns 	= ( isset($admin_custom_column_settings['products']) ) ? $admin_custom_column_settings['products'] : array();
							$product_columns 	= $admin_custom_column_defaults['products'];
							foreach( $product_columns as $key => $value ) {
								$selected = '';
								if ( array_key_exists( $key, $chosen_columns) ) {
									$selected = 'selected="selected"';
								}
								echo '<option value="' . esc_attr( $key ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $value ) . '</option>';
							}

						?>
					</select>
				</td>			
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'Order Admin Columns', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'Select which columns you would like to display in the Order Admin List section in your WP Dashboard.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input wpd-combo-select" name="wpd_ai_admin_custom_columns[orders][]" value="" multiple="multiple" placeholder="Select Columns">
						<?php 
							$chosen_columns = (isset($admin_custom_column_settings['orders'])) ? $admin_custom_column_settings['orders'] : array();
							$order_columns 	= $admin_custom_column_defaults['orders'];
							foreach( $order_columns as $key => $value ) {
								$selected = '';
								if ( array_key_exists( $key, $chosen_columns) ) {
									$selected = 'selected="selected"';
								}
								echo '<option value="' . esc_attr( $key ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $value ) . '</option>';
							}

						?>
					</select>
				</td>			
			</tr>
			<tr>
				<td>
					<label><?php esc_html_e( 'User Admin Columns', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'Select which columns you would like to display in the Users List section in your WP Dashboard.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<select class="wpd-input wpd-combo-select" name="wpd_ai_admin_custom_columns[users][]" value="" multiple="multiple" placeholder="Select Columns">
						<?php 
							$chosen_columns 	= (isset($admin_custom_column_settings['users'])) ? $admin_custom_column_settings['users'] : array();
							$user_columns 		= $admin_custom_column_defaults['users'];
							foreach( $user_columns as $key => $value ) {
								$selected = '';
								if ( array_key_exists( $key, $chosen_columns) ) {
									$selected = 'selected="selected"';
								}
								echo '<option value="' . esc_attr( $key ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $value ) . '</option>';
							}

						?>
					</select>
				</td>			
			</tr>
		</tbody>
	</table>
</div>
<script>
jQuery( function( $ ) {
	var $input = $( '#wpd_ai_report_logo_attachment_id' );
	var $previewWrap = $( '.wpd-report-logo-preview-wrap' );
	var $uploadBtn = $( '.wpd-report-logo-upload-btn' );
	var $removeBtn = $( '.wpd-report-logo-remove' );
	if ( ! $input.length || typeof wp === 'undefined' || ! wp.media ) return;
	$uploadBtn.on( 'click', function() {
		var frame = wp.media( {
			title: '<?php echo esc_js( __( 'Select Report Logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?>',
			button: { text: '<?php echo esc_js( __( 'Use as logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?>' },
			library: { type: 'image' },
			multiple: false
		} );
		frame.on( 'select', function() {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			$input.val( attachment.id );
			$previewWrap.find( '.wpd-report-logo-preview-img' ).remove();
			$previewWrap.find( '.wpd-report-logo-placeholder' ).remove();
			var url = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;
			$previewWrap.prepend( '<img class="wpd-report-logo-preview-img" src="' + url + '" alt="" style="max-width: 200px; max-height: 60px; display: block;">' );
			$uploadBtn.text( '<?php echo esc_js( __( 'Change Logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?>' );
			$removeBtn.show();
		} );
		frame.open();
	} );
	$removeBtn.on( 'click', function() {
		$input.val( '' );
		$previewWrap.find( '.wpd-report-logo-preview-img' ).remove();
		$previewWrap.find( '.wpd-report-logo-placeholder' ).remove();
		$previewWrap.append( '<span class="wpd-report-logo-placeholder" style="display: block; color: #646970;"><?php echo esc_js( __( 'No logo selected', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?></span>' );
		$uploadBtn.text( '<?php echo esc_js( __( 'Select Logo', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?>' );
		$( this ).hide();
	} );
} );
</script>
<div class="wpd-inline">
	<?php submit_button( __('Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'), 'primary pull-right', 'submit', false); ?>
</div>
