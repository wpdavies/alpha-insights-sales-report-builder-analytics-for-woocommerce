<?php
/**
 *
 * Handles appropriate notices for the free version
 *
 * @package Alpha Insights
 * @since 1.0.0
 * @version 1.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 *
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Free_Loader {

    /**
     * Instance of this class
     *
     * @var WPDAI_Free_Loader
     */
    private static $instance = null;

    /**
     * Get the singleton instance of this class
     *
     * @return WPDAI_Free_Loader
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Prevent cloning of the instance
     *
     * @return void
     */
    private function __clone() {
        // Prevent cloning
    }

    /**
     * Prevent unserialization of the instance
     *
     * @return void
     */
    public function __wakeup() {
        // Prevent unserialization
    }

    /**
     * 
     *  Initiate class
     * 
     **/
    private function __construct() {

        add_filter('wpd_alpha_insights_menu_items', array($this, 'filter_wpd_alpha_insights_menu_items'));
        add_action('admin_footer', array($this, 'maybe_render_upgrade_modal_popup'), 25);

    }

    /**
     * Filter the Alpha Insights menu items
     * 
     * @param array $menu_items The menu items
     * @return array The filtered menu items
     */
    public function filter_wpd_alpha_insights_menu_items($menu_items) {
        
        // Classes for locked Pro items: styled as Pro and open the upgrade modal on click
        $pro_locked_classes = array( 'wpd-pro-menu-item', 'wpd-trigger-upgrade-modal' );

        // License is Pro only
        if (isset($menu_items['wpd-settings']['children']['license_manager'])) unset($menu_items['wpd-settings']['children']['license_manager']);

        // Costs: show expense tracking as a locked Pro item
        if ( isset( $menu_items[WPDAI_Admin_Menu::$cost_of_goods_slug] ) ) {
            $menu_items[WPDAI_Admin_Menu::$cost_of_goods_slug]['children']['expenses_dashboard'] = array(
                'title' => __( 'Expenses', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'url'   => '#pro-feature',
                'page'  => '',
                'subpage' => '',
                'icon'  => null,
                'additional_classes' => $pro_locked_classes,
                'menu_order' => 30,
            );
        }

        // Reports → Marketing: show the ad reports as locked Pro items
        if ( isset( $menu_items[WPDAI_Admin_Menu::$sales_report_slug]['children'] ) ) {
            $locked_ad_reports = array(
                'locked_meta_ads' => array(
                    'title' => __( 'Meta Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                    'url'   => '#pro-feature',
                    'page'  => '',
                    'subpage' => '',
                    'icon'  => null,
                    'additional_classes' => $pro_locked_classes,
                ),
                'locked_google_ads' => array(
                    'title' => __( 'Google Ads', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                    'url'   => '#pro-feature',
                    'page'  => '',
                    'subpage' => '',
                    'icon'  => null,
                    'additional_classes' => $pro_locked_classes,
                ),
            );
            $report_children = $menu_items[WPDAI_Admin_Menu::$sales_report_slug]['children'];
            if ( isset( $report_children['group_marketing'] ) ) {
                $report_children['group_marketing']['children'] += $locked_ad_reports;
            }
            $menu_items[WPDAI_Admin_Menu::$sales_report_slug]['children'] = $report_children;
        }

        // Add new menu item for Upgrade to Pro
        $menu_items['wpd-upgrade-to-pro'] = array(
            'title' => __('Upgrade to Pro', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
            'url' => wpdai_wpdavies_url( '/plugins/alpha-insights/pricing/', 'Alpha Insights Upgrade to Pro Menu Item' ),
            'target' => '_blank',
            'icon' => 'upgrade',
            'menu_order' => 950,
            'additional_classes' => array(),
        );

        // Return filtered results
        return $menu_items;
    }

    /**
     * Output the pro upgrade modal as a popup in the footer (free version only).
     * Modal is shown when user clicks any .wpd-trigger-upgrade-modal link (locked Meta Ads, Google Ads and Expenses menu items, and locked modules).
     */
    public function maybe_render_upgrade_modal_popup() {
        if ( ! is_wpdai_page() ) {
            return;
        }
        if ( function_exists( 'wpdai_render_pro_upsell_modal_popup' ) ) {
            wpdai_render_pro_upsell_modal_popup();
        }
    }

}

// Initialize the class
WPDAI_Free_Loader::get_instance();