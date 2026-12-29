<?php
/**
 * WPDAI_Admin_Menu Class
 *
 * Handles the registration and output of the Alpha Insights admin menu.
 *
 * Menu layout (6.0.0):
 *  Dashboard · Reports · Costs · Inventory* · A/B Tests* · Settings · Help
 *  (* optional modules, switched on in Settings → Modules)
 *
 * Reports is one hub. Its second row groups reports by question (Sales & Profit,
 * Products, Customers, Marketing, Website, My Reports) and a third row lists the
 * reports in the active group. Older pages (Website Traffic, Advertising, P&L,
 * Expense Manager) stay registered so saved links keep working, and are shown
 * under their new menu item.
 *
 * @package Alpha Insights
 * @since 1.0.0
 * @version 6.0.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Admin_Menu {

    // Alpha Insights root menu
    public static $top_level_menu_slug          = 'wpd-dashboard';

    // Alpha Insights pages
    public static $dashboard_slug               = 'wpd-dashboard';
    public static $sales_report_slug            = 'wpd-sales-reports';
    public static $website_traffic_slug         = 'wpd-website-traffic-reports';
    public static $experiments_slug             = 'wpd-experiments';
    public static $profit_loss_statement_slug   = 'wpd-profit-loss-statement';
    public static $manage_expenses_slug         = 'wpd-expense-management';
    public static $expense_reports_slug         = 'wpd-expense-reports';
    public static $advertising_slug             = 'wpd-advertising';
    public static $cost_of_goods_slug           = 'wpd-cost-of-goods';
    public static $inventory_slug               = 'wpd-inventory';
    public static $settings_slug                = 'wpd-settings';
    public static $about_help_slug              = 'wpd-about-help';
    public static $getting_started_slug         = 'wpd-getting-started';

    /**
     * Cache for menu structure to prevent excessive regeneration
     *
     * @since 4.8.0
     */
    private $menu_cache = null;

    /**
     * Constructor
     *
     * @since 4.8.0
     */
    /**
     * Titles of pages registered without a sidebar entry, keyed by slug.
     *
     * @var array<string, string>
     */
    private $hidden_page_titles = array();

    public function __construct() {

        // Register Menu and Pages
        add_action( 'admin_menu', array( $this, 'register_admin_menu_and_pages' ) );

        // Highlight the right sidebar item for pages that are not listed in the sidebar
        add_filter( 'parent_file', array( $this, 'filter_parent_file' ) );
        add_filter( 'submenu_file', array( $this, 'filter_submenu_file' ), 10, 2 );

        // WordPress leaves the tab title empty for pages without a sidebar entry
        add_filter( 'admin_title', array( $this, 'filter_hidden_page_admin_title' ), 10, 2 );
        add_action( 'current_screen', array( $this, 'set_hidden_page_title' ) );

        // Output Menu
        add_action( 'admin_notices', array( $this, 'output_alpha_insights_menu' ) );

        // Enqueue admin scripts for third-level menu (late priority to ensure script is enqueued first)
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_menu_scripts' ), 99 );

        // Register AJAX handler for third-level menu
        add_action( 'wp_ajax_wpd_get_all_third_level_menus', array( $this, 'get_all_third_level_menus_ajax' ) );

        // The P&L has its own page: old links to it under Reports go there
        add_action( 'admin_init', array( $this, 'redirect_old_profit_loss_url' ) );

    }

    /**
     * Pages that live under another menu item. Old pages map to where they now sit.
     *
     * @since 6.0.0
     *
     * @return array<string, string> page slug => menu item key
     */
    public static function get_page_aliases() {
        return apply_filters(
            'wpd_ai_admin_menu_page_aliases',
            array(
                self::$website_traffic_slug       => self::$sales_report_slug,
                self::$advertising_slug           => self::$sales_report_slug,
                self::$manage_expenses_slug       => self::$cost_of_goods_slug,
                self::$expense_reports_slug       => self::$cost_of_goods_slug,
            )
        );
    }

    /**
     * Register the wordpress admin menu and pages
     *
     * @since 4.8.0
     */
    public function register_admin_menu_and_pages() {

        // Check if user is authorized to view Alpha Insights
        $capability = wpdai_is_user_authorized_to_use_alpha_insights() ? 'read' : 'do_not_allow';

        // Top level menu item - Dashboard
        add_menu_page(
            __( 'Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),						    // Page Title
            __( 'Alpha Insights', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 					// Menu Title
            $capability, 													// Capability
            self::$top_level_menu_slug, 									// Menu Slug
            'wpdai_dashboard_page',                                         // Callback (page content)
            WPD_AI_URL_PATH . 'assets/img/Alpha-Insights-Icon-20x20.png', 	// Icon URL
            5																// Position (defaults to 5)
        );

        // Child pages
        $child_pages = array(

            // Dashboard
            array(
                'parent_slug' => self::$top_level_menu_slug,
                'page_title' => __( 'Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_title' => __( 'Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_slug' => self::$dashboard_slug,
                'page_callback' => 'wpdai_dashboard_page',
                'menu_position' => 5,
            ),

            // Reports
            array(
                'parent_slug' => self::$top_level_menu_slug,
                'page_title' => __( 'Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_title' => __( 'Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_slug' => self::$sales_report_slug,
                'page_callback' => 'wpdai_profit_reports_page_content',
                'menu_position' => 10,
            ),

            // Website Traffic - not in the sidebar, kept so saved links work
            array(
                'parent_slug' => '',
                'page_title' => __( 'Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_title' => __( 'Website Traffic', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_slug' => self::$website_traffic_slug,
                'page_callback' => 'wpdai_analytics_dashboard',
                'menu_position' => 11,
            ),

            // Profit & Loss: its own page, after the Dashboard
            array(
                'parent_slug' => self::$top_level_menu_slug,
                'page_title' => __( 'Profit & Loss', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_title' => __( 'Profit & Loss', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_slug' => self::$profit_loss_statement_slug,
                'page_callback' => 'wpdai_pl_statement_page',
                'menu_position' => 7,
            ),

            // Costs (opens on the Cost Of Goods Manager)
            array(
                'parent_slug' => self::$top_level_menu_slug,
                'page_title' => __( 'Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_title' => __( 'Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_slug' => self::$cost_of_goods_slug,
                'page_callback' => 'wpdai_cost_of_goods_manager_page',
                'menu_position' => 40,
            ),

            // Settings
            array(
                'parent_slug' => self::$top_level_menu_slug,
                'page_title' => __( 'Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_title' => __( 'Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_slug' => self::$settings_slug,
                'page_callback' => 'wpdai_settings_page',
                'menu_position' => 80,
            ),

            // Getting Started
            array(
                'parent_slug' => self::$top_level_menu_slug,
                'page_title' => __( 'Getting Started', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_title' => __( 'Getting Started', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'menu_slug' => self::$getting_started_slug,
                'page_callback' => 'wpdai_getting_started_page',
                'menu_position' => 90,
            )

        );

        // Children menu items
        $child_pages = apply_filters( 'wpd_ai_child_page_register', $child_pages );

        // Sort child pages by menu_position (lowest first)
        usort( $child_pages, function( $a, $b ) {
            $menu_position_a = isset( $a['menu_position'] ) ? intval( $a['menu_position'] ) : 999;
            $menu_position_b = isset( $b['menu_position'] ) ? intval( $b['menu_position'] ) : 999;

            return $menu_position_a - $menu_position_b;
        } );

        // Load all child pages
        foreach( $child_pages as $child_page ) {

            $required_fields = array('page_title', 'menu_title', 'menu_slug', 'page_callback');
            foreach( $required_fields as $field ) {
                if ( ! isset($child_page[$field]) ) {
                    continue 2;
                }
            }

            if ( isset( $child_page['parent_slug'] ) && '' === $child_page['parent_slug'] ) {
                $this->hidden_page_titles[ $child_page['menu_slug'] ] = $child_page['page_title'];
            }

            add_submenu_page(
                $child_page['parent_slug'] ?? self::$top_level_menu_slug,
                $child_page['page_title'],
                $child_page['menu_title'],
                $child_page['capability'] ?? $capability,
                $child_page['menu_slug'],
                $child_page['page_callback'],
                $child_page['menu_position'] ?? 0,
            );
        }

    }

    /**
     * Set the page title for pages without a sidebar entry, before the admin header reads it.
     * WordPress finds no title for them, and admin-header.php passes the empty title to strip_tags().
     *
     * @since 6.0.0
     * @return void
     */
    public function set_hidden_page_title() {
        global $title;
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( empty( $title ) && isset( $this->hidden_page_titles[ $page ] ) ) {
            $title = $this->hidden_page_titles[ $page ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only fills an empty title.
        }
    }

    /**
     * Give pages without a sidebar entry a browser tab title.
     *
     * @since 6.0.0
     *
     * @param string $admin_title Full admin title.
     * @param string $title       Page title (empty for hidden pages).
     * @return string
     */
    public function filter_hidden_page_admin_title( $admin_title, $title ) {
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( '' !== trim( (string) $title ) || ! isset( $this->hidden_page_titles[ $page ] ) ) {
            return $admin_title;
        }
        return $this->hidden_page_titles[ $page ] . ' ' . ltrim( $admin_title );
    }

    /**
     * Keep the Alpha Insights sidebar menu open on pages that are not listed in it.
     *
     * @since 6.0.0
     *
     * @param string $parent_file Parent file.
     * @return string
     */
    public function filter_parent_file( $parent_file ) {
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $page && isset( self::get_page_aliases()[ $page ] ) ) {
            return self::$top_level_menu_slug;
        }
        return $parent_file;
    }

    /**
     * Highlight the sidebar item a hidden page belongs to.
     *
     * @since 6.0.0
     *
     * @param string|null $submenu_file Submenu file.
     * @param string      $parent_file  Parent file.
     * @return string|null
     */
    public function filter_submenu_file( $submenu_file, $parent_file = '' ) {
        $page    = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $subpage = isset( $_GET['subpage'] ) ? sanitize_text_field( wp_unslash( $_GET['subpage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $aliases = self::get_page_aliases();
        if ( $page && isset( $aliases[ $page ] ) ) {
            return $aliases[ $page ];
        }
        if ( $page === self::$settings_slug && 'costs' === $subpage ) {
            return self::$cost_of_goods_slug;
        }
        return $submenu_file;
    }

    /**
     * Enqueue admin menu scripts and localize data
     *
     * @since 4.8.0
     *
     * @return void
     */
    public function enqueue_admin_menu_scripts() {

        // Only enqueue on admin pages
        if ( ! is_admin() ) {
            return;
        }

        // Localize script with menu configuration
        wp_localize_script( 'wpd-alpha-insights-wordpress-admin', 'wpdAlphaInsightsMenu', array(
            'topLevelMenuSlug' => self::$top_level_menu_slug,
            'topLevelMenuId'   => 'toplevel_page_' . self::$top_level_menu_slug,
        ));

    }

    /**
     * Output the alpha insights menu
     * @hook admin_notices
     * @return void
     *
     * @since 4.8.0
     */
    public function output_alpha_insights_menu() {

        // Only on WPD pages
        if ( ! is_wpdai_page() ) return false;

        // Get the alpha insights menu
        $alpha_insights_menu = $this->register_alpha_insights_menu();
        $active_parent_menu_item = $this->get_active_parent_menu_item();
        $active_submenu_item = $this->get_active_submenu_item( $active_parent_menu_item );
        $tertiary_items = array();
        if ( $active_parent_menu_item && $active_submenu_item && ! empty( $alpha_insights_menu[ $active_parent_menu_item ]['children'][ $active_submenu_item ]['children'] ) ) {
            $tertiary_items = $alpha_insights_menu[ $active_parent_menu_item ]['children'][ $active_submenu_item ]['children'];
        }
        $active_tertiary_item = $tertiary_items ? $this->get_active_tertiary_item( $tertiary_items ) : null;
        ob_start(); ?>

        <div class="wpd-nav-wrapper">
            <div class="wpd-mobile-nav-backdrop" hidden aria-hidden="true"></div>
            <div class="wpd-mobile-nav-drawer" id="wpd-ai-mobile-drawer" role="dialog" aria-modal="true" aria-hidden="true" aria-label="<?php esc_attr_e( 'Alpha Insights navigation', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">
                <div class="wpd-mobile-nav-drawer__header">
                    <span class="wpd-mobile-nav-drawer__title"><?php esc_html_e( 'Main Menu', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
                    <button type="button" class="wpd-mobile-nav-close" aria-label="<?php esc_attr_e( 'Close navigation menu', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="wpd-mobile-nav-drawer__body" role="navigation">
                    <ul class="wpd-mobile-nav-list">
                        <?php foreach ( $alpha_insights_menu as $menu_key => $item ) : ?>
                            <?php
                            $menu_children         = ( isset( $item['children'] ) && is_array( $item['children'] ) ) ? $item['children'] : array();
                            $has_multiple_children = count( $menu_children ) > 1;
                            $is_active_parent      = ( $active_parent_menu_item === $menu_key );
                            ?>
                            <li class="wpd-mobile-nav-item<?php echo $is_active_parent ? ' is-active' : ''; ?><?php echo $has_multiple_children ? ' has-children' : ''; ?><?php echo ( $is_active_parent && $has_multiple_children ) ? ' is-expanded' : ''; ?>">
                                <div class="wpd-mobile-nav-item-row">
                                    <a
                                        class="wpd-mobile-nav-link<?php echo $is_active_parent ? ' is-active' : ''; ?> <?php echo esc_attr( implode( ' ', $item['additional_classes'] ) ); ?>"
                                        href="<?php echo esc_url( $item['url'] ); ?>"
                                        <?php echo ( isset( $item['target'] ) ) ? ' target="' . esc_attr( $item['target'] ) . '"' : ''; ?>
                                    ><?php echo self::get_menu_icon_html( isset( $item['icon'] ) ? $item['icon'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG or escaped class. ?><?php echo esc_html( $item['title'] ); ?></a>
                                    <?php if ( $has_multiple_children ) : ?>
                                        <button
                                            type="button"
                                            class="wpd-mobile-nav-accordion-trigger"
                                            aria-expanded="<?php echo $is_active_parent ? 'true' : 'false'; ?>"
                                            aria-label="<?php echo esc_attr( sprintf( /* translators: %s: menu item title */ __( 'Toggle %s submenu', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $item['title'] ) ); ?>"
                                        >
                                            <span class="wpd-mobile-nav-chevron" aria-hidden="true"></span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <?php if ( $has_multiple_children ) : ?>
                                    <ul class="wpd-mobile-nav-sublist" aria-hidden="<?php echo $is_active_parent ? 'false' : 'true'; ?>">
                                        <?php foreach ( $menu_children as $child_key => $child ) : ?>
                                            <?php $is_active_sub = ( $is_active_parent && $active_submenu_item === $child_key ); ?>
                                            <li class="wpd-mobile-nav-subitem<?php echo $is_active_sub ? ' is-active' : ''; ?>">
                                                <a
                                                    class="wpd-mobile-nav-sublink<?php echo $is_active_sub ? ' is-active' : ''; ?> <?php echo esc_attr( implode( ' ', $child['additional_classes'] ) ); ?>"
                                                    href="<?php echo esc_url( $child['url'] ); ?>"
                                                ><?php echo esc_html( $child['title'] ); ?></a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <div class="wrap">
                <div class="wpd-nav-mobile-toolbar">
                    <span class="wpd-plugin-logo">
                        <img height="50" src="<?php echo esc_url( wpdai_get_logo_icon_url() ); ?>" class="alpha-insights-menu-logo" alt="">
                        <span class="product-subtitle">Alpha Insights</span>
                    </span>
                    <button type="button" class="wpd-mobile-nav-toggle" aria-expanded="false" aria-controls="wpd-ai-mobile-drawer" aria-label="<?php esc_attr_e( 'Open navigation menu', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">
                        <span class="wpd-mobile-nav-toggle-label"><?php esc_html_e( 'Main Menu', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
                        <span class="wpd-hamburger-box" aria-hidden="true">
                            <span class="wpd-hamburger-line"></span>
                            <span class="wpd-hamburger-line"></span>
                            <span class="wpd-hamburger-line"></span>
                        </span>
                    </button>
                </div>
                <h3 class="nav-tab-wrapper wpd-nav-tab-wrapper wpd-desktop-nav" id="wpd-ai-menu">
                    <span class="wpd-plugin-logo">
                        <img height="50" src="<?php echo esc_url( wpdai_get_logo_icon_url() ); ?>" class="alpha-insights-menu-logo" alt="">
                        <span class="product-subtitle">Alpha Insights</span>
                    </span>
                    <?php foreach ( $alpha_insights_menu as $menu_key => $item ) : ?>
                        <?php
                        $menu_children         = ( isset( $item['children'] ) && is_array( $item['children'] ) ) ? $item['children'] : array();
                        $has_multiple_children = count( $menu_children ) > 1;
                        ?>
                        <span class="wpd-ai-menu-item-container<?php echo $has_multiple_children ? ' has-multiple-children' : ''; ?>">
                            <a class="wpd-nav-tab nav-tab <?php echo esc_attr( implode( ' ', $item['additional_classes'] ) ); ?> <?php echo esc_attr( ( $active_parent_menu_item === $menu_key ) ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( $item['url'] ); ?>"<?php echo ( isset( $item['target'] ) ) ? ' target="' . esc_attr( $item['target'] ) . '"' : ''; ?><?php echo ( isset( $item['aria_label'] ) ) ? ' aria-label="' . esc_attr( $item['aria_label'] ) . '" title="' . esc_attr( $item['aria_label'] ) . '"' : ''; ?>><?php echo self::get_menu_icon_html( isset( $item['icon'] ) ? $item['icon'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG or escaped class. ?><?php echo esc_html( $item['title'] ); ?></a>
                            <?php if ( $has_multiple_children ) : ?>
                                <ul class="wpd-ai-dropdown-submenu">
                                    <?php foreach ( $menu_children as $child_key => $child ) : ?>
                                        <?php $grandchildren = ( isset( $child['children'] ) && is_array( $child['children'] ) ) ? $child['children'] : array(); ?>
                                        <li class="wpd-drop-down-menu-item <?php echo esc_attr( implode( ' ', $child['additional_classes'] ) ); ?><?php echo $grandchildren ? ' has-flyout' : ''; ?>">
                                            <a href="<?php echo esc_url( $child['url'] ); ?>"<?php echo $grandchildren ? ' aria-haspopup="true"' : ''; ?>><?php echo esc_html( $child['title'] ); ?></a>
                                            <?php if ( $grandchildren ) : ?>
                                                <ul class="wpd-ai-dropdown-flyout">
                                                    <?php foreach ( $grandchildren as $grandchild ) : ?>
                                                        <li class="wpd-drop-down-menu-item <?php echo esc_attr( implode( ' ', $grandchild['additional_classes'] ) ); ?>">
                                                            <a href="<?php echo esc_url( $grandchild['url'] ); ?>"><?php echo esc_html( $grandchild['title'] ); ?></a>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </span>
                    <?php endforeach; ?>
                </h3>
                <?php $has_submenu = $active_parent_menu_item && ! empty( $alpha_insights_menu[ $active_parent_menu_item ]['children'] ); ?>
                <?php if ( $has_submenu ) : ?>
                <!-- Submenu container -->
                <div class="wpd-sub-menu-container">
                    <!-- Gradient fade overlays -->
                    <div class="wpd-sub-menu-fade-left"></div>
                    <div class="wpd-sub-menu-fade-right"></div>
                    <!-- Scroll control buttons -->
                    <button class="wpd-sub-menu-scroll-btn wpd-sub-menu-scroll-left" type="button" aria-label="Scroll left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="15,18 9,12 15,6"></polyline>
                        </svg>
                    </button>
                    <button class="wpd-sub-menu-scroll-btn wpd-sub-menu-scroll-right" type="button" aria-label="Scroll right">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="9,18 15,12 9,6"></polyline>
                        </svg>
                    </button>
                    <ul class="wpd-sub-menu">
                        <?php if ( $active_parent_menu_item && isset($alpha_insights_menu[$active_parent_menu_item]['children']) ) : ?>
                            <?php foreach( $alpha_insights_menu[$active_parent_menu_item]['children'] as $key => $item ) : ?>
                                <?php
                                $item_page    = $this->get_menu_item_page( $item );
                                $item_subpage = $this->get_menu_item_subpage( $item );
                                $flyout_id    = ! empty( $item['children'] ) ? 'wpd-sub-menu-flyout-' . sanitize_html_class( $key ) : '';
                                ?>
                                <li class="wpd-sub-menu-li<?php echo $flyout_id ? ' has-flyout' : ''; ?>"<?php echo $flyout_id ? ' data-flyout="' . esc_attr( $flyout_id ) . '"' : ''; ?>>
                                    <a
                                        class="wpd-sub-menu-item <?php echo esc_attr( ( $active_submenu_item == $key ) ? 'nav-tab-active' : '' ); ?> <?php echo esc_attr( implode(' ', $item['additional_classes']) ); ?>"
                                        href="<?php echo esc_url( $item['url'] ); ?>"
                                        data-page="<?php echo esc_attr( $item_page ); ?>"
                                        data-subpage="<?php echo esc_attr( $item_subpage ); ?>"
                                        <?php echo $flyout_id ? 'aria-haspopup="true" aria-expanded="false" aria-controls="' . esc_attr( $flyout_id ) . '"' : ''; ?>
                                    ><?php echo esc_html( $item['title'] ); ?></a>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                    <!-- Custom scrollbar -->
                    <div class="wpd-sub-menu-scrollbar">
                        <div class="wpd-sub-menu-scrollbar-thumb"></div>
                    </div>
                </div>
                <?php
                // Each category's reports, opened from the bar on hover or focus. They sit outside the bar, which
                // scrolls sideways and would clip them; wpd-submenu-scroll.js places them under their category.
                $current_report = $this->get_current_report_id();
                foreach ( $alpha_insights_menu[ $active_parent_menu_item ]['children'] as $key => $item ) :
                    if ( empty( $item['children'] ) ) continue;
                    ?>
                    <ul class="wpd-sub-menu-flyout" id="<?php echo esc_attr( 'wpd-sub-menu-flyout-' . sanitize_html_class( $key ) ); ?>" aria-label="<?php echo esc_attr( $item['title'] ); ?>">
                        <?php foreach ( $item['children'] as $child_key => $child ) : ?>
                            <?php $is_current = isset( $child['subpage'] ) && $current_report === $child['subpage']; ?>
                            <li><a class="wpd-sub-menu-flyout-item<?php echo $is_current ? ' is-active' : ''; ?>" href="<?php echo esc_url( $child['url'] ); ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $child['title'] ); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
                <?php endif; ?>
                <?php if ( ! empty( $tertiary_items ) ) : ?>
                    <!-- Reports in the active group -->
                    <ul class="wpd-tertiary-menu" aria-label="<?php esc_attr_e( 'Reports in this group', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">
                        <?php foreach ( $tertiary_items as $key => $item ) : ?>
                            <li>
                                <a
                                    class="wpd-tertiary-menu-item <?php echo esc_attr( ( $active_tertiary_item === $key ) ? 'is-active' : '' ); ?> <?php echo esc_attr( implode( ' ', $item['additional_classes'] ) ); ?>"
                                    href="<?php echo esc_url( $item['url'] ); ?>"
                                    <?php echo ( $active_tertiary_item === $key ) ? 'aria-current="page"' : ''; ?>
                                ><?php echo esc_html( $item['title'] ); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <!-- Empty H2 container so that admin notices are pushed here -->
        <div class="wrap"><h2></h2></div>
        <?php $menu_html = ob_get_clean();

        // Filter the menu HTML
        $menu_html = apply_filters( 'wpd_alpha_insights_menu_html', $menu_html );

        // Echo the menu HTML (post tags plus the SVG used by the menu icons)
        echo wp_kses( $menu_html, self::get_menu_allowed_html() );

    }

    /**
     * Report groups shown under Reports, in order.
     *
     * @since 6.0.0
     *
     * @return array<string, string> group key => label
     */
    public static function get_report_groups() {
        return apply_filters( 'wpd_ai_report_groups', wpdai_get_report_categories() );
    }

    /**
     * URL of a report under Reports.
     *
     * @since 6.0.0
     *
     * @param string $dashboard_id Report slug.
     * @return string
     */
    public static function get_report_url( $dashboard_id ) {
        if ( 'profit-loss-statement' === $dashboard_id ) {
            return self::get_profit_loss_url();
        }
        return admin_url( 'admin.php' ) . '?page=' . self::$sales_report_slug . '&subpage=' . rawurlencode( $dashboard_id );
    }

    /**
     * URL of the Profit & Loss page.
     *
     * @since 6.0.0
     *
     * @return string
     */
    public static function get_profit_loss_url() {
        return admin_url( 'admin.php' ) . '?page=' . self::$profit_loss_statement_slug;
    }

    /**
     * Send the P&L's old address under Reports to its own page, keeping other query arguments.
     * Template previews stay under Reports.
     *
     * @since 6.0.0
     *
     * @return void
     */
    public function redirect_old_profit_loss_url() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
        if ( wp_doing_ajax() || empty( $_GET['page'] ) || self::$sales_report_slug !== $_GET['page'] ) return;
        if ( empty( $_GET['subpage'] ) || 'profit-loss-statement' !== $_GET['subpage'] || ! empty( $_GET['template'] ) ) return;
        $args = array_map( 'sanitize_text_field', wp_unslash( array_diff_key( $_GET, array( 'page' => 1, 'subpage' => 1 ) ) ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), self::get_profit_loss_url() ) );
        exit;
    }

    /**
     * Build the Reports children: one entry per group with its reports, then Manage Reports.
     *
     * @since 6.0.0
     *
     * @return array
     */
    private function build_report_menu_children() {

        $groups    = self::get_report_groups();
        $elsewhere = wpdai_get_reports_shown_elsewhere();
        $grouped   = array_fill_keys( array_keys( $groups ), array() );

        // Reports that ad modules own are hidden when the module is off.
        $module_reports = array(
            'facebook'   => 'meta_ads',
            'google-ads' => 'google_ads',
        );

        foreach ( wpdai_get_installed_react_reports() as $report ) {

            if ( empty( $report['dashboard_id'] ) ) continue;
            $dashboard_id = $report['dashboard_id'];

            // Reports follow their "Appear in menu" setting.
            if ( isset( $report['appear_in_menu'] ) && ! $report['appear_in_menu'] ) continue;

            // Pro reports are hidden in the free version
            if ( ! empty( $report['pro_report'] ) && ! WPD_AI_PRO ) continue;

            if ( isset( $module_reports[ $dashboard_id ] ) && ! wpdai_is_module_enabled( $module_reports[ $dashboard_id ] ) ) continue;

            if ( in_array( $dashboard_id, $elsewhere, true ) ) continue;

            $group = wpdai_get_report_category( $report );
            if ( ! isset( $grouped[ $group ] ) ) $group = wpdai_get_default_report_category();
            if ( ! isset( $grouped[ $group ] ) ) continue;

            $grouped[ $group ][ $dashboard_id ] = array(
                'title'              => isset( $report['name'] ) ? $report['name'] : $dashboard_id,
                'url'                => self::get_report_url( $dashboard_id ),
                'page'               => self::$sales_report_slug,
                'subpage'            => $dashboard_id,
                'icon'               => null,
                'additional_classes' => array(),
            );

        }

        $children = array();

        $grouped = apply_filters( 'wpd_ai_grouped_report_menu_items', $grouped );

        foreach ( $groups as $group_key => $label ) {
            if ( empty( $grouped[ $group_key ] ) ) continue;
            $first = reset( $grouped[ $group_key ] );
            $children[ 'group_' . $group_key ] = array(
                'title'              => $label,
                'url'                => $first['url'],
                'page'               => self::$sales_report_slug,
                'subpage'            => $first['subpage'],
                'icon'               => null,
                'additional_classes' => array(),
                'children'           => $grouped[ $group_key ],
            );
        }

        // Manage Reports comes last: the categories are what people come here for.
        $children['all_reports'] = array(
            'title'              => __( 'Manage Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
            'url'                => admin_url( 'admin.php' ) . '?page=' . self::$sales_report_slug . '&subpage=manage-reports',
            'page'               => self::$sales_report_slug,
            'subpage'            => 'manage-reports',
            'icon'               => null,
            'additional_classes' => array(),
        );

        return $children;

    }

    /**
     * Register the alpha insights menu
     *
     * @since 4.8.0
     */
    public function register_alpha_insights_menu() {

        // Return cached menu if available (prevents excessive regeneration)
        if ( $this->menu_cache !== null ) {
            return $this->menu_cache;
        }

        $settings_base = admin_url( 'admin.php') . '?page=' . self::$settings_slug;

        $alpha_insights_menu = array(

            // Dashboard
            self::$dashboard_slug => array(
                'title' => __( 'Dashboard', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'url'   => admin_url( 'admin.php') . '?page=' . self::$dashboard_slug,
                'icon'  => 'dashboard',
                'additional_classes' => array(),
                'menu_order' => 5,
                'children' => array(),
            ),

            // Profit & Loss: the store's bottom line, on its own page
            self::$profit_loss_statement_slug => array(
                'title' => __( 'Profit & Loss', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'url'   => self::get_profit_loss_url(),
                'icon'  => 'profit_loss',
                'additional_classes' => array(),
                'menu_order' => 7,
                'children' => array(),
            ),

            // Reports
            self::$sales_report_slug => array(
                'title' => __( 'Reports', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'url'   => admin_url( 'admin.php') . '?page=' . self::$sales_report_slug . '&subpage=manage-reports',
                'icon'  => 'reports',
                'additional_classes' => array(),
                'menu_order' => 10,
                'children' => $this->build_report_menu_children(),
            ),

            // Costs
            self::$cost_of_goods_slug => array(
                'title' => __( 'Costs', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'url'   => admin_url( 'admin.php') . '?page=' . self::$cost_of_goods_slug,
                'icon'  => 'costs',
                'additional_classes' => array(),
                'menu_order' => 40,
                'children' => array(
                    'cost_of_goods_manager' => array(
                        'title' => __( 'Cost Of Goods', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => admin_url( 'admin.php') . '?page=' . self::$cost_of_goods_slug,
                        'page'  => self::$cost_of_goods_slug,
                        'subpage' => '',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 10,
                    ),
                    // Cost settings (fees, shipping and other costs): last, after the expense screens
                    'fees_and_other_costs' => array(
                        'title' => __( 'Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => $settings_base . '&subpage=costs',
                        'page'  => self::$settings_slug,
                        'subpage' => 'costs',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 900,
                    ),
                )
            ),

            // Settings
            self::$settings_slug => array(
                'title' => __( 'Settings', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'url'   => $settings_base . '&subpage=general-settings',
                'icon'  => 'settings',
                'additional_classes' => array(),
                'menu_order' => 70,
                'children' => array(
                    'general_settings' => array(
                        'title' => __( 'General', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => $settings_base . '&subpage=general-settings',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 10,
                    ),
                    'tracking_settings' => array(
                        'title' => __( 'Tracking', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => $settings_base . '&subpage=tracking',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 15,
                    ),
                    'ai_settings' => array(
                        'title' => __( 'AI', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => $settings_base . '&subpage=ai',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 18,
                    ),
                    'integrations' => array(
                        'title' => __( 'Modules', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => $settings_base . '&subpage=integrations',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 20,
                    ),
                    'email_settings' => array(
                        'title' => __( 'Emails', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => $settings_base . '&subpage=email',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 30,
                    ),
                    'debug_settings' => array(
                        'title' => __( 'Tools', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                        'url'   => $settings_base . '&subpage=debug',
                        'icon'  => null,
                        'additional_classes' => array(),
                        'menu_order' => 50,
                    ),
                )
            ),

            // Help (opens the documentation panel)
            self::$about_help_slug => array(
                'title' => __( 'Help', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'aria_label' => __( 'Help and documentation', 'alpha-insights-sales-report-builder-analytics-for-woocommerce'),
                'url'   => '#help',
                'icon'  => 'help',
                'additional_classes' => array('additional-items', 'wpd-help-menu-item'),
                'menu_order' => 900,
                'children' => array()
            )
        );

        // Apply filters to allow customization
        $alpha_insights_menu = apply_filters( 'wpd_alpha_insights_menu_items', $alpha_insights_menu );

        // Sort menu items by menu_order (lowest first)
        uasort( $alpha_insights_menu, function( $a, $b ) {
            $menu_order_a = isset( $a['menu_order'] ) ? intval( $a['menu_order'] ) : 999;
            $menu_order_b = isset( $b['menu_order'] ) ? intval( $b['menu_order'] ) : 999;

            return $menu_order_a - $menu_order_b;
        } );

        // Sort children items by menu_order if they have it (report groups keep their own order)
        foreach ( $alpha_insights_menu as $key => $menu_item ) {
            if ( self::$sales_report_slug === $key ) {
                continue;
            }
            if ( isset( $menu_item['children'] ) && is_array( $menu_item['children'] ) && ! empty( $menu_item['children'] ) ) {
                uasort( $alpha_insights_menu[$key]['children'], function( $a, $b ) {
                    $menu_order_a = isset( $a['menu_order'] ) ? intval( $a['menu_order'] ) : 999;
                    $menu_order_b = isset( $b['menu_order'] ) ? intval( $b['menu_order'] ) : 999;

                    return $menu_order_a - $menu_order_b;
                } );
            }
        }

        // Cache the menu to prevent regeneration on subsequent calls
        $this->menu_cache = $alpha_insights_menu;

        // Return the filtered and sorted alpha insights menu
        return $alpha_insights_menu;

    }

    /**
     * Get the active parent menu item
     *
     * @since 4.8.0
     */
    private function get_active_parent_menu_item() {

        // Currently only supports the page parameter, all our main menu items are in the page parameter
        $menu_item_key = ( ! empty($_GET['page']) ) ? sanitize_text_field( $_GET['page'] ) : null;
        $subpage       = ( ! empty($_GET['subpage']) ) ? sanitize_text_field( $_GET['subpage'] ) : '';

        // Pages that now sit under another menu item
        $aliases = self::get_page_aliases();
        if ( $menu_item_key && isset( $aliases[ $menu_item_key ] ) ) {
            $menu_item_key = $aliases[ $menu_item_key ];
        }

        // Fees & Other Costs is a settings screen shown under Costs
        if ( $menu_item_key === self::$settings_slug && 'costs' === $subpage ) {
            $menu_item_key = self::$cost_of_goods_slug;
        }

        // Check if the menu item key is a valid menu item key
        if ( ! in_array($menu_item_key, array_keys($this->register_alpha_insights_menu())) ) {
            $menu_item_key = null;
        }

        // Filter result
        $menu_item_key = apply_filters( 'wpd_alpha_insights_active_parent_menu_item', $menu_item_key );

        // Return Result
        return $menu_item_key;
    }

    /**
     * The report being viewed, from the page and subpage.
     *
     * @since 6.0.0
     *
     * @return string|null Report slug, or null on the Manage Reports screen.
     */
    private function get_current_report_id() {

        $page    = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $subpage = isset( $_GET['subpage'] ) ? sanitize_text_field( wp_unslash( $_GET['subpage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if ( $page === self::$profit_loss_statement_slug ) {
            return 'profit-loss-statement';
        }

        if ( '' === $subpage || 'manage-reports' === $subpage ) {
            return null;
        }

        return $subpage;

    }

    /**
     * Parse the admin page slug from a menu item definition.
     *
     * @since 5.0.0
     *
     * @param array $item Menu item definition.
     * @return string
     */
    private function get_menu_item_page( $item ) {
        if ( isset( $item['page'] ) ) {
            return $item['page'];
        }

        if ( empty( $item['url'] ) ) {
            return '';
        }

        $query = wp_parse_url( $item['url'], PHP_URL_QUERY );
        if ( ! $query ) {
            return '';
        }

        parse_str( $query, $params );

        return isset( $params['page'] ) ? $params['page'] : '';
    }

    /**
     * Parse the subpage slug from a menu item definition.
     *
     * @since 5.0.0
     *
     * @param array $item Menu item definition.
     * @return string
     */
    private function get_menu_item_subpage( $item ) {
        if ( array_key_exists( 'subpage', $item ) ) {
            return $item['subpage'];
        }

        if ( empty( $item['url'] ) ) {
            return '';
        }

        $query = wp_parse_url( $item['url'], PHP_URL_QUERY );
        if ( ! $query ) {
            return '';
        }

        parse_str( $query, $params );

        return isset( $params['subpage'] ) ? $params['subpage'] : '';
    }

    /**
     * Get the active submenu item
     *
     * @since 4.8.0
     *
     * @param string $parent_menu_item_key The parent menu item key
     * @return string|null The active submenu item key or null if none found
     */
    private function get_active_submenu_item( $parent_menu_item_key ) {

        // If no parent menu item, return null
        if ( ! $parent_menu_item_key ) {
            return null;
        }

        // Get the full menu structure
        $menu = $this->register_alpha_insights_menu();

        // If parent has no children, return null
        if ( ! isset($menu[$parent_menu_item_key]['children']) || empty($menu[$parent_menu_item_key]['children']) ) {
            return null;
        }

        $children = $menu[$parent_menu_item_key]['children'];
        $current_page = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : '';
        $current_subpage = isset($_GET['subpage']) ? sanitize_text_field($_GET['subpage']) : '';

        // Reports: the active item is the group holding the current report
        if ( $parent_menu_item_key === self::$sales_report_slug ) {
            $report_id = $this->get_current_report_id();
            if ( null === $report_id ) {
                return isset( $children['all_reports'] ) ? 'all_reports' : null;
            }
            foreach ( $children as $key => $child ) {
                if ( ! empty( $child['children'] ) && isset( $child['children'][ $report_id ] ) ) {
                    return $key;
                }
            }
            return apply_filters( 'wpd_alpha_insights_active_submenu_item', null, $parent_menu_item_key, $children );
        }

        // Settings screens that belong to another tab
        if ( $current_page === self::$settings_slug ) {
            if ( '' === $current_subpage ) {
                $current_subpage = 'general-settings';
            }
            if ( in_array( $current_subpage, array( 'facebook', 'google-ads' ), true ) && isset( $children['integrations'] ) ) {
                return 'integrations';
            }
        }

        // The expense manager opens on its dashboard
        if ( $current_page === self::$manage_expenses_slug && '' === $current_subpage ) {
            $current_subpage = 'dashboard';
        }

        // Default to the first child subpage when landing on a parent page without one.
        if ( '' === $current_subpage && $current_page === $parent_menu_item_key ) {
            $first_child = reset( $children );
            if ( $first_child ) {
                $current_subpage = $this->get_menu_item_subpage( $first_child );
            }
        }

        foreach ( $children as $key => $child ) {
            $child_page    = $this->get_menu_item_page( $child );
            $child_subpage = $this->get_menu_item_subpage( $child );

            if ( $child_page === $current_page && $child_subpage === $current_subpage ) {
                return $key;
            }
        }

        // Direct subpage key match (legacy fallback).
        if ( ! empty( $current_subpage ) && isset( $children[ $current_subpage ] ) ) {
            return $current_subpage;
        }

        // Default to first child if on parent page without subpage
        if ( empty($current_subpage) && $current_page === $parent_menu_item_key ) {
            return array_key_first($children);
        }

        // Filter result to allow customization
        $submenu_item_key = apply_filters( 'wpd_alpha_insights_active_submenu_item', null, $parent_menu_item_key, $children );

        return $submenu_item_key;

    }

    /**
     * The active item in the third row (the report being viewed).
     *
     * @since 6.0.0
     *
     * @param array $items Third-row items keyed by report slug.
     * @return string|null
     */
    private function get_active_tertiary_item( $items ) {
        $report_id = $this->get_current_report_id();
        return ( null !== $report_id && isset( $items[ $report_id ] ) ) ? $report_id : null;
    }

    /**
     * Lucide icons (https://lucide.dev, ISC licence) used in the top menu, keyed by menu icon name.
     *
     * @since 6.0.0
     *
     * @return array Icon name => inner SVG markup.
     */
    public static function get_menu_icons() {
        return array(
            'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
            'profit_loss' => '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
            'reports' => '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
            'costs' => '<path d="M12 17V7"/><path d="M16 8h-6a2 2 0 0 0 0 4h4a2 2 0 0 1 0 4H8"/><path d="M4 3a1 1 0 0 1 1-1 1.3 1.3 0 0 1 .7.2l.933.6a1.3 1.3 0 0 0 1.4 0l.934-.6a1.3 1.3 0 0 1 1.4 0l.933.6a1.3 1.3 0 0 0 1.4 0l.933-.6a1.3 1.3 0 0 1 1.4 0l.934.6a1.3 1.3 0 0 0 1.4 0l.933-.6A1.3 1.3 0 0 1 19 2a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1 1.3 1.3 0 0 1-.7-.2l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.934.6a1.3 1.3 0 0 1-1.4 0l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-1.4 0l-.934-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-.7.2 1 1 0 0 1-1-1z"/>',
            'inventory' => '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><polyline points="3.29 7 12 12 20.71 7"/><path d="m7.5 4.27 9 5.15"/>',
            'experiments' => '<path d="M14 2v6a2 2 0 0 0 .245.96l5.51 10.08A2 2 0 0 1 18 22H6a2 2 0 0 1-1.755-2.96l5.51-10.08A2 2 0 0 0 10 8V2"/><path d="M6.453 15h11.094"/><path d="M8.5 2h7"/>',
            'settings' => '<path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915"/><circle cx="12" cy="12" r="3"/>',
            'help' => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
            'upgrade' => '<path d="M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z"/><path d="M20 2v4"/><path d="M22 4h-4"/><circle cx="4" cy="20" r="2"/>',
        );
    }

    /**
     * Allowed HTML for the menu: post tags plus the SVG elements of the menu icons.
     *
     * @since 6.0.0
     *
     * @return array wp_kses allowed HTML.
     */
    public static function get_menu_allowed_html() {
        $shape = array(
            'd'      => true,
            'x'      => true,
            'y'      => true,
            'rx'     => true,
            'ry'     => true,
            'cx'     => true,
            'cy'     => true,
            'r'      => true,
            'width'  => true,
            'height' => true,
            'points' => true,
            'x1'     => true,
            'y1'     => true,
            'x2'     => true,
            'y2'     => true,
        );

        $post = wp_kses_allowed_html( 'post' );

        return array_merge(
            $post,
            array(
                // Report categories open a list of their reports.
                'a'        => array_merge( isset( $post['a'] ) ? $post['a'] : array(), array( 'aria-haspopup' => true, 'aria-expanded' => true, 'aria-controls' => true ) ),
                'svg'      => array(
                    'class'           => true,
                    'xmlns'           => true,
                    'width'           => true,
                    'height'          => true,
                    'viewbox'         => true,
                    'fill'            => true,
                    'stroke'          => true,
                    'stroke-width'    => true,
                    'stroke-linecap'  => true,
                    'stroke-linejoin' => true,
                    'aria-hidden'     => true,
                    'focusable'       => true,
                ),
                'path'     => $shape,
                'rect'     => $shape,
                'circle'   => $shape,
                'line'     => $shape,
                'polyline' => $shape,
                'polygon'  => $shape,
            )
        );
    }

    /**
     * Markup for a top menu icon. Accepts a Lucide icon name from get_menu_icons(),
     * or a dashicons class for items added by other code.
     *
     * @since 6.0.0
     *
     * @param string $icon Icon name.
     * @return string HTML, or an empty string when there is no icon.
     */
    public static function get_menu_icon_html( $icon ) {
        if ( ! is_string( $icon ) || '' === $icon ) {
            return '';
        }
        if ( 0 === strpos( $icon, 'dashicons-' ) ) {
            return '<span class="wpd-menu-icon wpd-menu-icon-dashicon dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
        }
        $icons = self::get_menu_icons();
        if ( ! isset( $icons[ $icon ] ) ) {
            return '';
        }
        return '<svg class="wpd-menu-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $icon ] . '</svg>';
    }

    /**
     * Get all third level menus data
     * Returns menu items that have more than 1 child (for dropdown functionality)
     *
     * @since 4.8.0
     *
     * @return array Array of third level menus keyed by parent slug
     */
    public function get_all_third_level_menus_data() {

        $menu = $this->register_alpha_insights_menu();
        $third_level_menus = array();

        foreach ( $menu as $parent_slug => $parent_item ) {

            // Skip if no children or only 1 child
            if ( ! isset($parent_item['children']) || ! is_array($parent_item['children']) || count($parent_item['children']) <= 1 ) {
                continue;
            }

            // Format children for response
            $formatted_children = array();
            foreach ( $parent_item['children'] as $child_key => $child_item ) {

                // Validate item structure
                if ( ! isset($child_item['title']) || ! isset($child_item['url']) ) {
                    continue;
                }

                $formatted_children[] = array(
                    'key'   => sanitize_text_field($child_key),
                    'title' => sanitize_text_field($child_item['title']),
                    'url'   => esc_url($child_item['url'])
                );
            }

            // Only add if we have valid formatted children
            if ( ! empty($formatted_children) ) {
                $third_level_menus[$parent_slug] = array(
                    'parent_title' => sanitize_text_field($parent_item['title']),
                    'parent_url'   => esc_url($parent_item['url']),
                    'children'     => $formatted_children
                );
            }
        }

        return $third_level_menus;

    }

    /**
     * AJAX handler to get all third-level menu items
     * Returns all menu items that have children in a single request
     *
     * @since 4.8.0
     *
     * @return void (outputs JSON)
     */
    public function get_all_third_level_menus_ajax() {

        // Verify nonce
        if ( ! isset($_POST['nonce']) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), WPD_AI_AJAX_NONCE_ACTION ) ) {
            wp_send_json_error( array( 'message' => 'Invalid nonce' ) );
            return;
        }

        // ✅ Add authorization check
        if ( ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
            wp_send_json_error( array( 'message' => 'Unauthorized access' ) );
            return;
        }

        // Get all third level menus
        $third_level_menus = $this->get_all_third_level_menus_data();

        // Return the data
        if ( empty($third_level_menus) ) {
            wp_send_json_success( array( 'menus' => array() ) );
        } else {
            wp_send_json_success( array( 'menus' => $third_level_menus ) );
        }

    }

}

// Init
new WPDAI_Admin_Menu();
