<?php
/**
 *
 * Load admin page content
 *
 * @package Alpha Insights
 * @version 1.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

/**
 *
 * Admin Activity
 *
 */
function wpdai_profit_reports_page_content() {

	// Warn when profit on this report leans on products with no cost price
	$subpage = isset( $_GET['subpage'] ) ? sanitize_text_field( wp_unslash( $_GET['subpage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( WPDAI_Setup_Health::is_profit_report( $subpage ) ) {
		echo '<div class="wpd-report-notices">'; // Not .wrap: the report app hides #wpbody-content > .wrap.
		WPDAI_Setup_Health::render_missing_costs_banner();
		echo '</div>';
	}

	$react_report_loader = new WPDAI_Report_Builder(); // Will default to subpage if no slug passed in
	$react_report_loader->output_report();

}

/**
 *
 *	Dashboard: the Store Health page
 *
 */
function wpdai_dashboard_page() {

	/**
	 * Filter: wpd_ai_dashboard_report
	 *
	 * Return a report slug to show that report on the Dashboard instead of Store Health.
	 *
	 * @since 6.0.0
	 * @param string $dashboard_report Report slug, or empty for Store Health.
	 */
	$dashboard_report = apply_filters( 'wpd_ai_dashboard_report', '' );
	if ( is_string( $dashboard_report ) && '' !== $dashboard_report && get_option( 'wpd_dashboard_config_' . sanitize_key( $dashboard_report ) ) ) {
		$react_report_loader = new WPDAI_Report_Builder( sanitize_key( $dashboard_report ) );
		$react_report_loader->output_report();
		return;
	}

	WPDAI_Store_Health::render_page();

}

/**
 *
 *	Inventory page (Stock Planner and Purchasing). Runs inside the expense manager app.
 *
 */
function wpdai_inventory_page() {

	if ( ! class_exists( 'WPDAI_Expense_Management_Dashboard' ) ) {
		return;
	}

	?>
	<div class="wrap">
		<?php
			$expense_management = new WPDAI_Expense_Management_Dashboard();
			$expense_management->output_expense_management();
		?>
	</div>
	<?php

}

/**
 *
 *	Analytics Dashboard -> This is being called from the actual sub menu page
 * 	@class WPD_Analytics_Report_Dashboard
 *
 */
function wpdai_analytics_dashboard() {

	$react_report_loader = new WPDAI_Report_Builder(); // Will default to subpage if no slug passed in
	$react_report_loader->output_report();
	return null;

}

/**
 *
 * Admin Activity
 *
 */
function wpdai_expense_reports_page() { 

	$react_report_loader = new WPDAI_Report_Builder('expenses'); // Will default to subpage if no slug passed in
	$react_report_loader->output_report();
	return null;

}
/**
 *
 * Admin Activity
 *
 */
function wpdai_advertising_reports_page() { 

	// Get the option to use React reports

	$subpage = ( isset($_GET['subpage']) ) ? sanitize_text_field( $_GET['subpage'] ) : null;
	if ( ! empty( $subpage ) && $subpage == 'facebook' ) {

		$react_report_loader = new WPDAI_Report_Builder('facebook'); // Will default to subpage if no slug passed in
		$react_report_loader->output_report();

	} elseif ( ! empty( $subpage ) && $subpage == 'google-ads' ) {

		$react_report_loader = new WPDAI_Report_Builder('google-ads'); // Will default to subpage if no slug passed in
		$react_report_loader->output_report();

	} else {

		$react_report_loader = new WPDAI_Report_Builder(); // Will default to subpage if no slug passed in
		$react_report_loader->output_report();

	}

}

/**
 *
 *	Inventory Management page
 *
 */
function wpdai_cost_of_goods_manager_page() {

	// Use modern Cost of Goods Manager
	WPDAI_Cost_Of_Goods_Manager::output();

}

/**
 *
 *	P&L statement page
 *
 */
function wpdai_pl_statement_page() {

	$react_report_loader = new WPDAI_Report_Builder('profit-loss-statement');
	$react_report_loader->output_report();

}

/**
 *
 *	Expense Management page
 *
 */
function wpdai_expense_management_page() {

	?>
	<div class="wrap">
		<?php

			// Load React Expense Management app
			$expense_management = new WPDAI_Expense_Management_Dashboard();
			$expense_management->output_expense_management();

		?>
	</div>
	<?php

}

/**
 *
 *	Settings page
 *
 */
function wpdai_settings_page() { 

	(isset($_GET['subpage'])) ? $subpage = sanitize_text_field( $_GET['subpage'] ) : $subpage = null;
	(isset($_GET['wpd-action'])) ? $wpd_action = sanitize_text_field( $_GET['wpd-action'] ) : $wpd_action = null;
	$page_heading = ( 'costs' === $subpage ) ? __( 'Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );

	?>
  
	<div class="wrap">
		<?php do_action( 'wpd_before_heading' ); ?>
		<h3><?php echo esc_html( $page_heading ); ?></h3>
		<?php do_action( 'wpd_before_content' ); ?>
		<div class="wpd-white-block">
			<form method="post" action="" id="wpd-ai-settings" class="<?php echo esc_attr( $subpage ); ?>-form">
				<?php

					// Add nonce field for settings form security
					wp_nonce_field( 'wpd_alpha_insights_settings', 'wpd_alpha_insights_settings_nonce' );

					// Output the content for the selected page
					wpdai_output_settings_page_content( $subpage, $wpd_action );

				?>

			</form>
		</div>
	</div>
	<?php

}

/**
 *
 *	Getting Started page
 *
 */
function wpdai_getting_started_page() {

	// Use Pro class if available, otherwise fall back to base class
	if ( class_exists( 'WPDAI_Getting_Started_Pro' ) ) {
		WPDAI_Getting_Started_Pro::render_getting_started_page();
	} else {
		WPDAI_Getting_Started::render_getting_started_page();
	}
	
}

/**
 * A/B Test admin page.
 *
 * @return void
 */
function wpdai_experiments_page() {
	WPDAI_Experiments_Admin::render();
}