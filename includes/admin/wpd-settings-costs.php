<?php
/**
 *
 * Settings Page - Fees & Other Costs
 *
 * Default product cost, payment gateway fees, shipping costs, refund handling and custom costs. Shown under Costs.
 *
 * @package Alpha Insights
 * @version 6.0.0
 * @since 6.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

$cost_defaults 								= get_option( 'wpd_ai_cost_defaults' );
$custom_order_cost_options 					= wpdai_get_custom_order_cost_options();
$custom_product_cost_options 				= wpdai_get_custom_product_cost_options();
$refunded_order_costs 						= get_option( 'wpd_ai_refunded_order_costs' );
$payment_gateway_cost_settings				= wpdai_get_payment_gateway_cost_settings();
$available_payment_gateways					= wpdai_get_available_payment_gateways();
$shipping_cost_settings						= wpdai_get_shipping_cost_settings();
$available_shipping_methods					= wpdai_get_available_shipping_methods();

?>
<div class="wpd-wrapper">
	<div class="wpd-section-heading wpd-inline">
		<?php esc_html_e( 'Fees & Other Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
		<?php submit_button( __('Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'), 'primary pull-right', 'submit', false); ?>
	</div>
	<p class="wpd-meta wpd-settings-intro"><?php esc_html_e( 'Everything here is taken off revenue to work out your profit. Set a cost price for each product in Cost Of Goods.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
</div>
<div class="wpd-wrapper">
	<table class="wpd-table fixed widefat">
		<thead>
			<tr>
				<th colspan="2"><?php esc_html_e( 'Default Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>
					<label><?php esc_html_e( 'Default Product Cost Price', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?> (%)</label>
					<div class="wpd-meta"><?php esc_html_e( 'This will be a fallback setting for products in which you haven\'t entered a cost price. This is calculated as a percentage of the given product\'s retail price. Use the configure COGS Per Product to manage costs per product (recommended).', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
					<div class="wpd-meta">Our cost price hierarchy works as follows:</div>
					<div class="wpd-meta">1. Value saved for a product in the Alpha Insights Cost of Goods Manager (recommended)</div>
					<div class="wpd-meta">2. Fall back to WooCommerce Native COGS if set -> WooCommerce 10.0+</div>
					<div class="wpd-meta">3. Fall back to Parent Variable Product meta if a variation and value found in parent product</div>
					<div class="wpd-meta">4. Fall back to Default Cost Price (This Setting) e.g. 30% of RRP (if no other value is found)</div>
				</td>
				<td>
					<table class="wpd-table fixed" width="100%">
						<thead>
							<tr>
								<td>Percent Of RRP</td>
								<td colspan="2">Actions</td>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><input class="wpd-input" type="number" name="wpd_ai_cost_defaults[default_product_cost_percent]" value="<?php echo esc_attr( $cost_defaults['default_product_cost_percent'] ); ?>" step="0.01" placeholder="Percent of RRP"></td>
								<td colspan="2"><a href="<?php echo esc_url( wpdai_admin_page_url('cost-of-goods-manager') ); ?>" target="_blank" class="button btn wpd-input"><?php esc_html_e( 'Configure COGS Per Product', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ?></a></td>
							</tr>
						</tbody>
					</table>
				</td>
			</tr>
			<tr>
				<td>
					<label for="wpd_ai_payment_gateway_costs"><?php esc_html_e( 'Payment Gateway Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'This will define the costs associated with each of your payment gateways. Your orders will start with this cost, but you can override it on the order admin page. If we detect that your payment plugin has returned the actual fee we will use that instead.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<table class="wpd-table fixed" width="100%">
						<thead>
							<tr>
								<td>Payment Gateway</td>
								<td>Percent Of Order Value</td>
								<td>Static Fee</td>
							</tr>
						</thead>
						<tbody>
							<?php if ( is_array($available_payment_gateways) && ! empty($available_payment_gateways) ) : ?>
								<?php foreach( $available_payment_gateways as $payment_gateway_id => $payment_gateway_data ) : ?>
									<tr>
										<td><?php echo esc_html( $payment_gateway_data['title'] ); ?></td>
										<td>
											<input class="wpd-input" type="number" name="wpd_ai_payment_gateway_costs[<?php echo esc_attr( $payment_gateway_id ); ?>][percent_of_sales]" value="<?php echo esc_attr( (float) ( $payment_gateway_cost_settings[$payment_gateway_id]['percent_of_sales'] ?? 0 ) ); ?>" step="0.01" placeholder="Percent Of Order Value">
										</td>
										<td>
											<input class="wpd-input" type="number" name="wpd_ai_payment_gateway_costs[<?php echo esc_attr( $payment_gateway_id ); ?>][static_fee]" value="<?php echo esc_attr( (float) ( $payment_gateway_cost_settings[$payment_gateway_id]['static_fee'] ?? 0 ) ); ?>" step="0.01" placeholder="Static Fee">
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</td>
			</tr>
			<tr>
				<td>
					<label for="wpd_ai_general_settings"><?php esc_html_e( 'Default Shipping Cost', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php esc_html_e( 'This will be a fallback setting for the shipping fees you pay to your carrier. Your orders will start with this cost, but you can override it as the fee is finalised.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
				</td>
				<td>
					<table class="wpd-table fixed" width="100%">
						<thead>
							<tr>
								<td>Shipping Method</td>
								<td>Percent Of Order Value</td>
								<td>Percent Of Shipping Charged</td>
								<td>Static Fee</td>
							</tr>
						</thead>
						<tbody>
							<?php if ( is_array($available_shipping_methods) && ! empty($available_shipping_methods) ) : ?>
								<?php foreach( $available_shipping_methods as $shipping_method_instance_id => $shipping_method_data ) : ?>
									<tr>
										<td><?php echo esc_html( $shipping_method_data['title'] ); ?><div class="wpd-meta">Instance ID: <?php echo esc_attr( $shipping_method_data['instance_id'] ); ?></div></td>
										<td><input class="wpd-input" type="number" name="wpd_ai_shipping_costs[<?php echo esc_attr( $shipping_method_instance_id ); ?>][percent_of_order_value]" value="<?php echo esc_attr( $shipping_cost_settings[$shipping_method_instance_id]['percent_of_order_value'] ); ?>" step="0.01" max="100" placeholder="Percent Of Order Value"></td>
										<td><input class="wpd-input" type="number" name="wpd_ai_shipping_costs[<?php echo esc_attr( $shipping_method_instance_id ); ?>][percent_of_shipping_charged]" value="<?php echo esc_attr( $shipping_cost_settings[$shipping_method_instance_id]['percent_of_shipping_charged'] ); ?>" step="0.01" max="100" placeholder="Percent Of Shipping Charged"></td>
										<td><input class="wpd-input" type="number" name="wpd_ai_shipping_costs[<?php echo esc_attr( $shipping_method_instance_id ); ?>][static_fee]" value="<?php echo esc_attr( $shipping_cost_settings[$shipping_method_instance_id]['static_fee'] ); ?>" step="0.01" placeholder="Static Fee"></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>

				</td>
			</tr>
		</tbody>
	</table>
</div>
<div class="wpd-wrapper">
	<table class="wpd-table fixed widefat">
		<thead>
			<tr>
				<th colspan="2"><?php esc_html_e( 'Profit Calculation Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>
					<label><?php esc_html_e( 'Costs to include when an order is fully refunded', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta"><?php echo wp_kses_post( __( 'By default, all costs are set to 0 when an order is fully refunded.<br>You can use these settings to adjust which costs are included in your profit calculation when an order is fully refunded.<br>*Partially refunded orders have exemption calculations, per item refunded..', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?></div>
				</td>
				<td>
					<!-- Ensure a value is always set -->
					<input type="hidden" name="wpd-refunded-order-costs[__none]" value="0">
					<?php wpdai_checkbox( 'wpd-refunded-order-costs[total_product_cost_of_goods]', $refunded_order_costs['total_product_cost_of_goods'], __( 'Product Cost Of Goods', 'alpha-insights-sales-report-builder-analytics-for-woocommerce') ); ?>
					<?php wpdai_checkbox( 'wpd-refunded-order-costs[total_product_custom_costs]', $refunded_order_costs['total_product_custom_costs'], __( 'Product Custom Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce') ); ?>
					<?php wpdai_checkbox( 'wpd-refunded-order-costs[total_shipping_cost]', $refunded_order_costs['total_shipping_cost'], __( 'Shipping Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce') ); ?>
					<?php wpdai_checkbox( 'wpd-refunded-order-costs[payment_gateway_cost]', $refunded_order_costs['payment_gateway_cost'], __( 'Payment Gateway Fees', 'alpha-insights-sales-report-builder-analytics-for-woocommerce') ); ?>
					<?php wpdai_checkbox( 'wpd-refunded-order-costs[total_custom_order_costs]', $refunded_order_costs['total_custom_order_costs'], __( 'Custom Order Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce') ); ?>
				</td>
			</tr>
		</tbody>
	</table>
</div>
<!-- Custom Order Costs -->
<div class="wpd-wrapper">
	<table class="wpd-table fixed widefat">
		<thead>
			<tr>
				<th colspan="2"><?php esc_html_e( 'Custom Order & Product Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td>
					<label for="wpd_ai_custom_order_cost"><?php esc_html_e( 'Create Custom Order Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta">
						<?php
						$custom_order_cost_doc_url = wpdai_wpdavies_url( '/documentation/alpha-insights/additional-features/custom-order-costs/setting-up-custom-order-costs/', 'Alpha Insights Settings - Custom Order Costs Documentation');
						echo wp_kses_post(
							sprintf(
								__( 'You can use this setting to create additional order costs with default values for each order.<br>Every new cost field you add here will show up on the order edit page in the admin area.<br>You can override the default cost value for each order. <a href="%1$s" target="_blank">Click Here</a> for documentation.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
								esc_url( $custom_order_cost_doc_url )
							)
						);
						?></div>
				</td>
				<td>
					<table class="wpd-table fixed" width="100%">
						<thead>
							<tr>
								<td colspan="2">Name</td>
								<td colspan="2">% Of Order Value</td>
								<td colspan="2">Static Fee</td>
								<td>Action</td>
							</tr>
						</thead>
						<tbody>
							<?php if ( is_array($custom_order_cost_options) && ! empty($custom_order_cost_options) ) : ?>
								<?php foreach( $custom_order_cost_options as $slug => $data ) : ?>
									<tr class="wpd-custom-order-cost-row">
										<td colspan="2">
											<input class="wpd-input" type="text" name="wpd_ai_custom_order_cost[<?php echo esc_attr( $slug ); ?>][label]" placeholder="E.g. Commission" value="<?php echo esc_attr( $data['label'] ); ?>">
											<label for="wpd_ai_custom_order_cost[<?php echo esc_attr( $slug ); ?>][label]" class="wpd-meta wpd-block-label">Unique Key: <?php echo esc_html( $slug ); ?></label>
										</td>
										<td colspan="2">
											<input class="wpd-input" type="number" name="wpd_ai_custom_order_cost[<?php echo esc_attr( $slug ); ?>][percent_of_order_value]" placeholder="0" value="<?php echo esc_attr( $data['percent_of_order_value'] ); ?>" step="0.01" >
											<label for="wpd_ai_custom_order_cost[<?php echo esc_attr( $slug ); ?>][percent_of_order_value]" class="wpd-meta wpd-block-label">Percent Of Order Value</label>
										</td>
										<td colspan="2">
											<input class="wpd-input" type="number" name="wpd_ai_custom_order_cost[<?php echo esc_attr( $slug ); ?>][static_fee]" placeholder="0" value="<?php echo esc_attr( $data['static_fee'] ); ?>" step="0.01" >
											<label for="wpd_ai_custom_order_cost[<?php echo esc_attr( $slug ); ?>][static_fee]" class="wpd-meta wpd-block-label">+ Static Fee</label>
										</td>
										<td><div class="wpd-delete wpd-delete-custom-order-cost" style="color: red; cursor: pointer; text-decoration: underline; margin-bottom: 25px;">Delete</div></td>
										<input type="hidden" name="wpd_ai_custom_order_cost[<?php echo esc_attr( $slug ); ?>][slug]" value="<?php echo esc_attr( $slug ); ?>">
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
							<tr class="wpd-custom-order-cost-row-new">
								<td colspan="2">
									<input class="wpd-input" type="text" name="wpd_ai_custom_order_cost[new][label]" placeholder="E.g. Commission" value="">
									<label for="wpd_ai_custom_order_cost[new][label]" class="wpd-meta wpd-block-label">Unique Key: N/A</label>
								</td>
								<td colspan="2">
									<input class="wpd-input" type="number" name="wpd_ai_custom_order_cost[new][percent_of_order_value]" placeholder="0" value="" step="0.01" >
									<label for="wpd_ai_custom_order_cost[new][percent_of_order_value]" class="wpd-meta wpd-block-label">Percent Of Order Value</label>
								</td>
								<td colspan="2">
									<input class="wpd-input" type="number" name="wpd_ai_custom_order_cost[new][static_fee]" placeholder="0" value="" step="0.01" >
									<label for="wpd_ai_custom_order_cost[new][static_fee]" class="wpd-meta wpd-block-label">+ Static Fee</label>
								</td>
								<td></td>
							</tr>
						</tbody>
					</table>
				</td>
			</tr>
			<tr>
				<td>
					<label for="wpd_ai_custom_product_cost"><?php esc_html_e( 'Create Custom Product Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
					<div class="wpd-meta">
						<?php
						$custom_product_cost_doc_url = wpdai_wpdavies_url( '/documentation/alpha-insights/additional-features/custom-product-costs/setting-up-custom-product-costs/', 'Alpha Insights Settings - Custom Product Costs Documentation');
						echo wp_kses_post(
							sprintf(
								__( 'You can use this setting to create additional product costs with default values for each product.<br>Every new cost field you add here will show up on the product edit page and in the order admin area.<br>You can override the default cost value for each product & each order. <a href="%1$s" target="_blank">Click Here</a> for documentation.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
								esc_url( $custom_product_cost_doc_url )
							)
						);
						?></div>
				</td>
				<td>
					<table class="wpd-table fixed" width="100%">
						<thead>
							<tr>
								<td colspan="2">Name</td>
								<td colspan="2">% Of Sell Price</td>
								<td colspan="2">Static Fee</td>
								<td>Action</td>
							</tr>
						</thead>
						<tbody>
							<?php if ( is_array($custom_product_cost_options) && ! empty($custom_product_cost_options) ) : ?>
								<?php foreach( $custom_product_cost_options as $slug => $data ) : ?>
									<tr class="wpd-custom-order-cost-row">
										<td colspan="2">
											<input class="wpd-input" type="text" name="wpd_ai_custom_product_cost[<?php echo esc_attr( $slug ); ?>][label]" placeholder="E.g. Packing Fees" value="<?php echo esc_attr( $data['label'] ); ?>">
											<label for="wpd_ai_custom_product_cost[<?php echo esc_attr( $slug ); ?>][label]" class="wpd-meta wpd-block-label">Unique Key: <?php echo esc_html( $slug ); ?></label>
										</td>
										<td colspan="2">
											<input class="wpd-input" type="number" name="wpd_ai_custom_product_cost[<?php echo esc_attr( $slug ); ?>][percent_of_sell_price]" placeholder="0" value="<?php echo esc_attr( $data['percent_of_sell_price'] ); ?>" step="0.01" >
											<label for="wpd_ai_custom_product_cost[<?php echo esc_attr( $slug ); ?>][percent_of_sell_price]" class="wpd-meta wpd-block-label">Percent Of Sell Price</label>
										</td>
										<td colspan="2">
											<input class="wpd-input" type="number" name="wpd_ai_custom_product_cost[<?php echo esc_attr( $slug ); ?>][static_fee]" placeholder="0" value="<?php echo esc_attr( $data['static_fee'] ); ?>" step="0.01" >
											<label for="wpd_ai_custom_product_cost[<?php echo esc_attr( $slug ); ?>][static_fee]" class="wpd-meta wpd-block-label">+ Static Fee</label>
										</td>
										<td><div class="wpd-delete wpd-delete-custom-order-cost" style="color: red; cursor: pointer; text-decoration: underline; margin-bottom: 25px;">Delete</div></td>
										<input type="hidden" name="wpd_ai_custom_product_cost[<?php echo esc_attr( $slug ); ?>][slug]" value="<?php echo esc_attr( $slug ); ?>">
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
							<tr class="wpd-custom-order-cost-row-new">
								<td colspan="2">
									<input class="wpd-input" type="text" name="wpd_ai_custom_product_cost[new][label]" placeholder="E.g. Packing Fees" value="">
									<label for="wpd_ai_custom_product_cost[new][label]" class="wpd-meta wpd-block-label">Unique Key: N/A</label>
								</td>
								<td colspan="2">
									<input class="wpd-input" type="number" name="wpd_ai_custom_product_cost[new][percent_of_sell_price]" placeholder="0" value="" step="0.01" >
									<label for="wpd_ai_custom_product_cost[new][percent_of_sell_price]" class="wpd-meta wpd-block-label">Percent Of Sell Price</label>
								</td>
								<td colspan="2">
									<input class="wpd-input" type="number" name="wpd_ai_custom_product_cost[new][static_fee]" placeholder="0" value="" step="0.01" >
									<label for="wpd_ai_custom_product_cost[new][static_fee]" class="wpd-meta wpd-block-label">+ Static Fee</label>
								</td>
								<td></td>
							</tr>
						</tbody>
					</table>
				</td>
			</tr>
		</tbody>
	</table>
</div>
<div class="wpd-inline">
	<?php submit_button( __('Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'), 'primary pull-right', 'submit', false); ?>
</div>
