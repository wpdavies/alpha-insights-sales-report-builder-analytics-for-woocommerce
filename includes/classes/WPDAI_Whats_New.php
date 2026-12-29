<?php
/**
 * The one-time "What's new in 6.0" card on the Dashboard and Manage Reports, for stores that came from 5.x.
 *
 * Each user sees it until they dismiss it. New stores never see it: there is nothing to compare with.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Whats_New {

	/** Set by the 6.0 database upgrade to the 5.x version it came from. */
	const UPGRADED_OPTION = 'wpd_ai_upgraded_from_5';

	/** User meta: the user closed the card. */
	const DISMISSED_META = 'wpd_ai_whats_new_6_dismissed';

	/** admin-post action that closes it. */
	const DISMISS_ACTION = 'wpd_ai_dismiss_whats_new';

	/**
	 * Hook the dismiss link.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * Whether the current user should see the card.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! get_option( self::UPGRADED_OPTION ) || ! is_user_logged_in() ) {
			return false;
		}
		if ( function_exists( 'wpdai_is_user_authorized_to_use_alpha_insights' ) && ! wpdai_is_user_authorized_to_use_alpha_insights() ) {
			return false;
		}
		return ! get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
	}

	/**
	 * Print the card, when the user should see it.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! self::should_show() ) {
			return;
		}

		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		$docs_url    = function_exists( 'wpdai_wpdavies_url' )
			? wpdai_wpdavies_url( '/documentation/alpha-insights/getting-started/whats-new-in-alpha-insights-6/', 'Alpha Insights 6.0 - What\'s New', 'documentation' )
			: 'https://wpdavies.dev/documentation/alpha-insights/getting-started/whats-new-in-alpha-insights-6/';
		$ai_url      = class_exists( 'WPDAI_MCP' ) && method_exists( 'WPDAI_MCP', 'get_settings_url' ) ? WPDAI_MCP::get_settings_url() : '';
		$tools_url   = function_exists( 'wpdai_admin_page_url' ) ? wpdai_admin_page_url( 'settings-tools' ) : '';
		$can_restore = current_user_can( 'manage_options' ) && class_exists( 'WPDAI_Report_Store' ) && WPDAI_Report_Store::get_v5_backups();
		// The same release is 6.0 in Pro and 3.0 in the free version.
		$is_pro  = defined( 'WPD_AI_PRO' ) && WPD_AI_PRO;
		$release = $is_pro ? '6.0' : '3.0';
		/* translators: %s: version number, such as 6.0 */
		$heading = sprintf( __( 'What\'s new in Alpha Insights %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $release );
		?>
		<div class="wpd-whats-new" role="region" aria-label="<?php echo esc_attr( $heading ); ?>">
			<style>
				.wpd-whats-new { position: relative; margin: 24px 40px 0; padding: 20px 56px 20px 24px; background: #fff; border: 1px solid #e5e7eb; border-left: 4px solid rgb(19, 143, 221); border-radius: 12px; color: #4b5563; font-size: 14px; line-height: 1.55; }
				@media (max-width: 782px) { .wpd-whats-new { margin: 16px 12px 0; } }
				.wpd-whats-new h2 { margin: 0 0 8px; color: #111827; font-size: 17px; font-weight: 500; }
				.wpd-whats-new ul { margin: 0 0 12px; padding-left: 18px; list-style: disc; }
				.wpd-whats-new li { margin: 0 0 4px; }
				.wpd-whats-new a { color: rgb(19, 143, 221); }
				.wpd-whats-new-actions { display: flex; flex-wrap: wrap; gap: 16px; }
				.wpd-whats-new-close { position: absolute; top: 14px; right: 14px; display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 6px; color: #6b7280 !important; text-decoration: none; font-size: 20px; line-height: 1; }
				.wpd-whats-new-close:hover, .wpd-whats-new-close:focus-visible { background: #f3f4f6; color: #111827 !important; }
			</style>
			<h2><?php echo esc_html( $heading ); ?></h2>
			<ul>
				<li><?php esc_html_e( 'Reports are rebuilt: they load faster, and every widget can be edited, resized and moved on the page. Your reports were converted for you.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'This Dashboard is new: the store\'s health at a glance, with a checklist for anything that needs setting up.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></li>
				<li><?php echo $is_pro ? esc_html__( 'Ask AI: ask questions about a report in plain words, or connect an AI app to your store\'s figures.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : esc_html__( 'Ask AI: connect an AI app such as Claude to your store\'s figures, with prompts for each report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Default reports now update when we improve them. A report with an update shows a banner, and you choose whether to take it.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></li>
			</ul>
			<div class="wpd-whats-new-actions">
				<a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Read what\'s new', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
				<?php if ( $ai_url ) : ?>
					<a href="<?php echo esc_url( $ai_url ); ?>"><?php esc_html_e( 'Set up Ask AI', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
				<?php endif; ?>
				<?php if ( $can_restore && $tools_url ) : ?>
					<a href="<?php echo esc_url( $tools_url ); ?>"><?php esc_html_e( 'Restore a previous report layout', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</div>
			<a class="wpd-whats-new-close" href="<?php echo esc_url( $dismiss_url ); ?>" title="<?php esc_attr_e( 'Close', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>">
				<span aria-hidden="true">&times;</span><span class="screen-reader-text"><?php esc_html_e( 'Close what\'s new', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
			</a>
		</div>
		<?php
	}

	/**
	 * admin-post: close the card for the current user, then go back.
	 *
	 * @return void
	 */
	public static function dismiss() {
		check_admin_referer( self::DISMISS_ACTION );
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), self::DISMISSED_META, time() );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}
}

WPDAI_Whats_New::register();
