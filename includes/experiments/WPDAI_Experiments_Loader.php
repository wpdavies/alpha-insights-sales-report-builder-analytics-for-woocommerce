<?php
/**
 * Bootstrap the experiments module.
 *
 * @package Alpha Insights
 * @since 5.9.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPDAI_Experiments_Loader
 */
class WPDAI_Experiments_Loader {

	/**
	 * Boot experiments.
	 *
	 * @return void
	 */
	public static function init() {
		require_once WPD_AI_PATH . 'includes/experiments/wpd-experiment-functions.php';
		require_once WPD_AI_PATH . 'includes/experiments/WPDAI_Experiment_Store.php';
		require_once WPD_AI_PATH . 'includes/experiments/WPDAI_Experiment_Eligibility.php';
		require_once WPD_AI_PATH . 'includes/experiments/WPDAI_Experiment_Assigner.php';
		require_once WPD_AI_PATH . 'includes/experiments/WPDAI_Experiment_Cache.php';
		require_once WPD_AI_PATH . 'includes/experiments/WPDAI_Experiment_Runtime.php';
		require_once WPD_AI_PATH . 'includes/experiments/WPDAI_Experiments_Admin.php';

		WPDAI_Experiment_Cache::init();
		WPDAI_Experiment_Runtime::init();
		WPDAI_Experiments_Admin::init();

		add_filter( 'wpd_ai_child_page_register', array( __CLASS__, 'register_child_pages' ) );
		add_filter( 'wpd_alpha_insights_menu_items', array( __CLASS__, 'filter_menu_items' ) );
	}

	/**
	 * Install the A/B test default report if it is missing.
	 *
	 * @deprecated 6.0.0 Default reports are installed by WPDAI_Report_Store::maybe_install_new_default_reports(),
	 *             and updated from their templates by WPDAI_Report_Templates.
	 * @return void
	 */
	public static function maybe_install_default_report() {
		if ( class_exists( 'WPDAI_Report_Store' ) ) {
			WPDAI_Report_Store::maybe_install_new_default_reports();
		}
	}

	/**
	 * Register the A/B Test admin page.
	 *
	 * @param array $child_pages Pages.
	 * @return array
	 */
	public static function register_child_pages( $child_pages ) {
		$child_pages[] = array(
			'parent_slug'   => WPDAI_Admin_Menu::$top_level_menu_slug,
			'page_title'    => __( 'A/B Tests (Beta)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'menu_title'    => __( 'A/B Tests', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'menu_slug'     => WPDAI_Admin_Menu::$experiments_slug,
			'page_callback' => 'wpdai_experiments_page',
			'menu_position' => 55,
		);
		return $child_pages;
	}

	/**
	 * Third-level A/B Test menu.
	 *
	 * @param array $menu_items Menu items.
	 * @return array
	 */
	public static function filter_menu_items( $menu_items ) {
		$base = admin_url( 'admin.php' ) . '?page=' . WPDAI_Admin_Menu::$experiments_slug;

		$menu_items[ WPDAI_Admin_Menu::$experiments_slug ] = array(
			'title'              => __( 'A/B Tests', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'url'                => $base,
			'icon'               => 'experiments',
			'additional_classes' => array(),
			'menu_order'         => 55,
			'children'           => array(
				'all_experiments'  => array(
					'title'              => __( 'All A/B Tests', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'url'                => $base,
					'page'               => WPDAI_Admin_Menu::$experiments_slug,
					'subpage'            => '',
					'icon'               => null,
					'additional_classes' => array(),
				),
				'add_experiment'   => array(
					'title'              => __( 'Add New', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'url'                => $base . '&subpage=edit',
					'page'               => WPDAI_Admin_Menu::$experiments_slug,
					'subpage'            => 'edit',
					'icon'               => null,
					'additional_classes' => array(),
				),
				'experiment_results' => array(
					'title'              => __( 'Results', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'url'                => $base . '&subpage=results',
					'page'               => WPDAI_Admin_Menu::$experiments_slug,
					'subpage'            => 'results',
					'icon'               => null,
					'additional_classes' => array(),
				),
			),
		);

		return $menu_items;
	}
}
