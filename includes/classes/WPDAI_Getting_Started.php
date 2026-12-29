<?php
/**
 * The Getting Started wizard: welcome, licence (Pro), costs, then where to go next.
 *
 * One page for the free and Pro versions: the licence step and the Pro script appear only in Pro.
 * assets/js/getting-started.js (and assets/js/pro/getting-started-pro.js in Pro) drive it by these class
 * names: wpd-gs-step-{n}, wpd-gs-progress-step[data-step], wpd-gs-button-next/prev/skip, #wpd-gs-settings-form,
 * #wpd-gs-license-form, #license_key, #wpd-gs-license-status-message.
 *
 * @package Alpha Insights
 * @since   5.0.0
 * @version 6.0.0
 * @author  WPDavies
 * @link    https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Getting_Started {

	/**
	 * Render the getting started page.
	 *
	 * @return void
	 */
	public static function render_getting_started_page() {

		// Seeing the wizard once is enough: it is not shown again after activation.
		update_option( 'wpd_ai_onboarding_completed', current_time( 'timestamp' ) );

		$is_pro      = defined( 'WPD_AI_PRO' ) && WPD_AI_PRO && class_exists( 'WPDAI_Authenticator' );
		$pro_script  = 'assets/js/pro/getting-started-pro.js';
		$license_key = '';
		$license     = 'active'; // The free version has no licence to activate.

		if ( $is_pro ) {
			$authenticator = new WPDAI_Authenticator();
			$license_data  = $authenticator->license_details();
			$license_key   = isset( $license_data['license_key'] ) ? $license_data['license_key'] : '';
			$license       = isset( $license_data['license_status'] ) ? $license_data['license_status'] : '';
		}

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'wpd-alpha-insights-getting-started', WPD_AI_URL_PATH . 'assets/css/getting-started.css', array( 'dashicons' ), WPD_AI_VER );
		wp_enqueue_script( 'wpd-alpha-insights-getting-started', WPD_AI_URL_PATH . 'assets/js/getting-started.js', array( 'jquery' ), WPD_AI_VER, true );
		if ( $is_pro && file_exists( WPD_AI_PATH . $pro_script ) ) {
			wp_enqueue_script( 'wpd-alpha-insights-getting-started-pro', WPD_AI_URL_PATH . $pro_script, array( 'jquery', 'wpd-alpha-insights-getting-started' ), WPD_AI_VER, true );
		}

		$dashboard_url = wpdai_admin_page_url( 'dashboard' );
		wp_localize_script(
			'wpd-alpha-insights-getting-started',
			'wpdGettingStarted',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( WPD_AI_AJAX_NONCE_ACTION ),
				'salesReportUrl' => $dashboard_url,
				'licenseStatus'  => $license,
				'isPro'          => $is_pro,
				'labels'         => array(
					'start'          => __( 'Get started', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'next'           => __( 'Continue', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'activate'       => __( 'Activate and continue', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'save'           => __( 'Save and continue', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'done'           => __( 'Open the Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'saveError'      => __( 'The settings could not be saved.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'saveFailed'     => __( 'The settings could not be saved. Please try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'licenseEmpty'   => __( 'Enter your licence key.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'licenseActive'  => __( 'Licence activated.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'licenseInvalid' => __( 'The licence could not be activated. Check the key and try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'licenseFailed'  => __( 'The licence could not be activated. Please try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				),
			)
		);

		$gateway_costs = wpdai_get_payment_gateway_cost_settings();
		$gateways      = wpdai_get_available_payment_gateways();
		$cost_defaults = get_option( 'wpd_ai_cost_defaults', array() );
		$default_cost  = is_array( $cost_defaults ) && isset( $cost_defaults['default_product_cost_percent'] ) ? $cost_defaults['default_product_cost_percent'] : 0;

		// Step numbers: the licence step only exists in Pro.
		$costs_step = $is_pro ? 3 : 2;
		$ready_step = $is_pro ? 4 : 3;
		$steps      = array( 1 => __( 'Welcome', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		if ( $is_pro ) {
			$steps[2] = __( 'Licence', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}
		$steps[ $costs_step ] = __( 'Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		$steps[ $ready_step ] = __( 'Ready', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );

		$pro_badge = '<span class="wpd-gs-pro-badge">' . esc_html__( 'Pro', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) . '</span>';

		$features = array(
			array( 'dashboard', __( 'Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'How the store is doing at a glance: sales, profit, and anything that needs your attention.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), false ),
			array( 'chart-bar', __( 'Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Ready-made reports for sales, products, customers, marketing and your website, and an editor to make your own.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), false ),
			array( 'money-alt', __( 'Costs and profit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Product costs, shipping, payment fees and other costs, set once and taken off every order.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), false ),
			array( 'format-chat', __( 'Ask AI', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Ask about your figures in plain words, or connect an AI app such as Claude or Cursor.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), false ),
			array( 'megaphone', __( 'Ads and expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Google and Meta ad spend and your business expenses, for profit after marketing and overheads.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), ! $is_pro ),
			array( 'visibility', __( 'Website and A/B tests', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Where visitors come from, what they do before they buy, and which test variant wins.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), false ),
		);

		$next_steps = array(
			array( 'products', __( 'Add exact product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Replace the default percentage with what each product really costs you. Import a CSV or edit in bulk.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( wpdai_admin_page_url( 'cost-of-goods-manager' ) => __( 'Open Cost Manager', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), false ),
			array( 'megaphone', __( 'Connect ad platforms', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'See which campaigns make a profit, not just sales.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array(
				wpdai_admin_page_url( 'settings-google-ads' ) => __( 'Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				wpdai_admin_page_url( 'settings-facebook' )   => __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			), ! $is_pro ),
			array( 'money-alt', __( 'Add business expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Rent, software, wages: add them once for a complete Profit & Loss.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( admin_url( 'admin.php?page=' . WPDAI_Admin_Menu::$manage_expenses_slug ) => __( 'Open Expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), ! $is_pro ),
			array( 'format-chat', __( 'Set up AI', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), __( 'Choose who can use AI, add an API key for Ask AI, or connect an AI app.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), array( wpdai_admin_page_url( 'settings-ai' ) => __( 'Open AI settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ), false ),
		);
		?>
		<div id="wpd-gs-modal-overlay" class="wpd-gs-modal-overlay active">
			<div class="wpd-gs-modal" role="dialog" aria-modal="true" aria-labelledby="wpd-gs-title">

				<aside class="wpd-gs-modal-brand">
					<div class="wpd-gs-brand-logo-row">
						<img src="<?php echo esc_url( wpdai_get_logo_icon_url() ); ?>" alt="" class="wpd-gs-brand-logo-icon" />
						<div>
							<div class="wpd-gs-brand-title"><?php esc_html_e( 'Alpha Insights', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
							<div class="wpd-gs-brand-subtitle"><?php esc_html_e( 'Profit reports for WooCommerce', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
						</div>
					</div>
					<ol class="wpd-gs-progress-container">
						<?php $position = 0; ?>
						<?php foreach ( $steps as $number => $label ) : ?>
							<?php ++$position; ?>
							<li class="wpd-gs-progress-step<?php echo 1 === $number ? ' active' : ''; ?>" data-step="<?php echo esc_attr( (string) $number ); ?>">
								<span class="wpd-gs-progress-number"><?php echo esc_html( (string) $position ); ?></span>
								<span class="wpd-gs-progress-label"><?php echo esc_html( $label ); ?></span>
							</li>
						<?php endforeach; ?>
					</ol>
					<p class="wpd-gs-brand-note"><?php esc_html_e( 'Takes about two minutes. You can change everything later in Settings.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
				</aside>

				<div class="wpd-gs-modal-content">

					<div class="wpd-gs-modal-header">
						<h2 class="wpd-gs-modal-title" id="wpd-gs-title"><?php esc_html_e( 'Getting started', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h2>
						<button type="button" class="wpd-gs-modal-close" aria-label="<?php esc_attr_e( 'Close and go to the Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">&times;</button>
					</div>

					<div class="wpd-gs-modal-body">

						<!-- Step 1: Welcome -->
						<section class="wpd-gs-step wpd-gs-step-1 active">
							<div class="wpd-gs-step-header">
								<h1><?php esc_html_e( 'Welcome to Alpha Insights', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h1>
								<p class="wpd-gs-lead"><?php esc_html_e( 'See the real profit of every order, product and campaign in your store. Here is what you get:', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
							</div>
							<div class="wpd-gs-feature-grid">
								<?php foreach ( $features as $feature ) : ?>
									<div class="wpd-gs-feature">
										<span class="wpd-gs-feature-icon dashicons dashicons-<?php echo esc_attr( $feature[0] ); ?>" aria-hidden="true"></span>
										<div>
											<h3><?php echo esc_html( $feature[1] ); ?><?php echo $feature[3] ? $pro_badge : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></h3>
											<p><?php echo esc_html( $feature[2] ); ?></p>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</section>

						<?php if ( $is_pro ) : ?>
						<!-- Step 2: Licence (Pro) -->
						<section class="wpd-gs-step wpd-gs-step-2">
							<div class="wpd-gs-step-header">
								<h2><?php esc_html_e( 'Activate your licence', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h2>
								<p><?php esc_html_e( 'Your licence unlocks every feature and keeps Alpha Insights up to date.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
							</div>
							<form id="wpd-gs-license-form" class="wpd-gs-card">
								<?php if ( 'active' === $license ) : ?>
									<div class="wpd-gs-license-status wpd-gs-license-active">
										<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
										<div>
											<h3><?php esc_html_e( 'Licence active', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h3>
											<p><?php esc_html_e( 'Every feature is unlocked. Continue to the next step.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
										</div>
									</div>
								<?php else : ?>
									<label for="license_key" class="wpd-gs-label"><?php esc_html_e( 'Licence key', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
									<input type="text" id="license_key" name="license_key" value="<?php echo esc_attr( $license_key ); ?>" placeholder="WPD-AI-XXXXXXXXXX-XXXXXXXXXX" class="wpd-gs-input wpd-gs-input-license" autocomplete="off">
									<p class="wpd-gs-input-help">
										<?php esc_html_e( 'It is in your purchase email, and in', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
										<a href="<?php echo esc_url( wpdai_wpdavies_url( '/my-account/licenses/', 'Alpha Insights Getting Started - Where to Find Your License Key' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'your WP Davies account', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>.
									</p>
									<div id="wpd-gs-license-status-message" class="wpd-gs-license-message" style="display: none;"></div>
								<?php endif; ?>
							</form>
						</section>
						<?php endif; ?>

						<!-- Costs -->
						<section class="wpd-gs-step wpd-gs-step-<?php echo esc_attr( (string) $costs_step ); ?>">
							<div class="wpd-gs-step-header">
								<h2><?php esc_html_e( 'Set up your costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h2>
								<p><?php esc_html_e( 'Profit is sales minus costs, so these two matter most. You can change them later in Costs > Settings.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
							</div>
							<form id="wpd-gs-settings-form">
								<div class="wpd-gs-card">
									<h3><?php esc_html_e( 'Product costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h3>
									<p class="wpd-gs-setting-description"><?php esc_html_e( 'Used for any product without its own cost, as a percentage of its price. Add exact costs later in the Cost Manager.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
									<div class="wpd-gs-field-row">
										<label for="wpd-gs-default-product-cost"><?php esc_html_e( 'Default product cost', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
										<span class="wpd-gs-input-wrap">
											<input type="number" id="wpd-gs-default-product-cost" name="default_product_cost_percent" value="<?php echo esc_attr( $default_cost ); ?>" step="0.01" min="0" max="100" placeholder="0" class="wpd-gs-input wpd-gs-input-sm">
											<span class="wpd-gs-input-suffix"><?php esc_html_e( '% of price', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
										</span>
									</div>
								</div>

								<div class="wpd-gs-card">
									<h3><?php esc_html_e( 'Payment fees', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h3>
									<p class="wpd-gs-setting-description"><?php esc_html_e( 'What each payment method charges you per order, taken off every order paid that way. Typical card fees are about 1.5% to 3% plus a small fixed fee.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
									<div class="wpd-gs-auto-fees">
										<span class="dashicons dashicons-update" aria-hidden="true"></span>
										<p>
											<?php esc_html_e( 'Stripe and PayPal fees are picked up automatically: Alpha Insights reads the exact fee their plugin records on each order. That works with WooCommerce Stripe Gateway, WooCommerce PayPal Payments, WooPayments, and Payment Plugins for Stripe and for PayPal. Fees you enter below are only used for orders with no recorded fee.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
										</p>
									</div>
									<?php if ( is_array( $gateways ) && $gateways ) : ?>
										<table class="wpd-gs-table">
											<thead>
												<tr>
													<th scope="col"><?php esc_html_e( 'Payment method', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
													<th scope="col"><?php esc_html_e( 'Percent of order', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
													<th scope="col"><?php esc_html_e( 'Fixed fee', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
												</tr>
											</thead>
											<tbody>
												<?php foreach ( $gateways as $gateway_id => $gateway ) : ?>
													<tr>
														<td class="wpd-gs-gateway-name">
															<?php echo esc_html( 'default' === $gateway_id ? __( 'Any other payment method', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : $gateway['title'] ); ?>
															<?php if ( ! empty( $gateway['automatic_fees'] ) ) : ?>
																<span class="wpd-gs-fee-auto">
																	<span class="dashicons dashicons-yes" aria-hidden="true"></span>
																	<?php
																	/* translators: %s: payment plugin name */
																	echo esc_html( sprintf( __( 'Fees read automatically from %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $gateway['automatic_fees'] ) );
																	?>
																</span>
															<?php endif; ?>
														</td>
														<td data-label="<?php esc_attr_e( 'Percent of order', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">
															<span class="wpd-gs-input-wrap">
																<input type="number" name="payment_gateway_costs[<?php echo esc_attr( $gateway_id ); ?>][percent_of_sales]" value="<?php echo esc_attr( isset( $gateway_costs[ $gateway_id ]['percent_of_sales'] ) ? $gateway_costs[ $gateway_id ]['percent_of_sales'] : 0 ); ?>" step="0.01" placeholder="0" class="wpd-gs-input wpd-gs-input-sm" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: payment method */ __( '%s percent of order', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $gateway['title'] ) ); ?>">
																<span class="wpd-gs-input-suffix">%</span>
															</span>
														</td>
														<td data-label="<?php esc_attr_e( 'Fixed fee', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">
															<input type="number" name="payment_gateway_costs[<?php echo esc_attr( $gateway_id ); ?>][static_fee]" value="<?php echo esc_attr( isset( $gateway_costs[ $gateway_id ]['static_fee'] ) ? $gateway_costs[ $gateway_id ]['static_fee'] : 0 ); ?>" step="0.01" placeholder="0" class="wpd-gs-input wpd-gs-input-sm" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: payment method */ __( '%s fixed fee', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $gateway['title'] ) ); ?>">
														</td>
													</tr>
												<?php endforeach; ?>
											</tbody>
										</table>
									<?php else : ?>
										<p class="wpd-gs-no-gateways"><?php esc_html_e( 'No payment methods are turned on in WooCommerce yet. Add their fees later in Costs > Settings.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
									<?php endif; ?>
								</div>
							</form>
						</section>

						<!-- Ready -->
						<section class="wpd-gs-step wpd-gs-step-<?php echo esc_attr( (string) $ready_step ); ?>">
							<div class="wpd-gs-success-header">
								<span class="dashicons dashicons-yes-alt wpd-gs-success-icon" aria-hidden="true"></span>
								<h2><?php esc_html_e( 'You\'re set up', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h2>
								<p><?php esc_html_e( 'Profit is worked out for every order from now on, and for past orders in the background. The Dashboard\'s setup checklist shows anything still worth doing.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
								<a href="<?php echo esc_url( $dashboard_url ); ?>" class="wpd-gs-button wpd-gs-button-primary wpd-gs-button-large"><?php esc_html_e( 'Open the Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
							</div>

							<h3 class="wpd-gs-section-title"><?php esc_html_e( 'When you have a minute', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></h3>
							<div class="wpd-gs-action-cards">
								<?php foreach ( $next_steps as $step ) : ?>
									<div class="wpd-gs-action-card">
										<span class="wpd-gs-feature-icon dashicons dashicons-<?php echo esc_attr( $step[0] ); ?>" aria-hidden="true"></span>
										<div>
											<h4><?php echo esc_html( $step[1] ); ?><?php echo $step[4] ? $pro_badge : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></h4>
											<p><?php echo esc_html( $step[2] ); ?></p>
											<div class="wpd-gs-action-links">
												<?php foreach ( $step[3] as $url => $text ) : ?>
													<a href="<?php echo esc_url( $url ); ?>" class="wpd-gs-link"><?php echo esc_html( $text ); ?> <span aria-hidden="true">&rarr;</span></a>
												<?php endforeach; ?>
											</div>
										</div>
									</div>
								<?php endforeach; ?>
							</div>

							<p class="wpd-gs-help-section">
								<?php esc_html_e( 'Need a hand? Read the', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
								<a href="<?php echo esc_url( wpdai_wpdavies_url( '/documentation/alpha-insights/getting-started/installing-alpha-insights/', 'Alpha Insights Getting Started - Documentation Link' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'documentation', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
								<?php esc_html_e( 'or', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
								<a href="<?php echo esc_url( wpdai_wpdavies_url( '/contact-us/', 'Alpha Insights Getting Started - Contact Support Link' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'contact support', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>.
							</p>
						</section>

					</div>

					<div class="wpd-gs-modal-footer">
						<button type="button" class="wpd-gs-button wpd-gs-button-text wpd-gs-button-skip"><?php esc_html_e( 'Skip setup', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
						<div class="wpd-gs-footer-right">
							<button type="button" class="wpd-gs-button wpd-gs-button-secondary wpd-gs-button-prev" style="display: none;"><?php esc_html_e( 'Back', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
							<button type="button" class="wpd-gs-button wpd-gs-button-primary wpd-gs-button-next"><?php esc_html_e( 'Get started', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
						</div>
					</div>

				</div>
			</div>
		</div>
		<?php
	}
}
