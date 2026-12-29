<?php
/**
 * One-off admin notice announcing AI agent access (MCP) to existing stores.
 *
 * Shown once per user, to users who can manage WooCommerce, on stores that have finished
 * onboarding (fresh installs meet it in the Integrations screen instead). It goes away when
 * dismissed, when the user opens the AI Agents screen, or when the integration is switched on.
 *
 * @package Alpha Insights
 * @since 5.18.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_MCP_Notice {

	/**
	 * User meta set once the user has dismissed or acted on the notice.
	 */
	const USER_META = 'wpd_ai_mcp_notice_dismissed';

	/**
	 * Dismiss action, for admin-ajax and admin-post.
	 */
	const ACTION = 'wpd_ai_dismiss_mcp_notice';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_dismiss_on_settings_screen' ) );
		add_action( 'admin_notices', array( __CLASS__, 'output' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_dismiss' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'post_dismiss' ) );
	}

	/**
	 * Whether the current user should see the notice.
	 *
	 * @return bool
	 */
	private static function should_show() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}

		if ( ! get_option( 'wpd_ai_onboarding_completed' ) || WPDAI_MCP::is_enabled() ) {
			return false;
		}

		if ( get_user_meta( get_current_user_id(), self::USER_META, true ) ) {
			return false;
		}

		/**
		 * Filters whether to show the one-off AI agents (MCP) notice.
		 *
		 * @since 5.18.0
		 * @param bool $show Whether to show it.
		 */
		return (bool) apply_filters( 'wpd_ai_show_mcp_notice', true );

	}

	/**
	 * Mark the notice as dismissed for the current user.
	 *
	 * @return void
	 */
	private static function dismiss() {
		update_user_meta( get_current_user_id(), self::USER_META, time() );
	}

	/**
	 * Opening Settings > AI counts as seeing the notice.
	 *
	 * @return void
	 */
	public static function maybe_dismiss_on_settings_screen() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		$page         = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$subpage      = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : '';
		$integrations = isset( $_GET['integrations'] ) ? sanitize_key( wp_unslash( $_GET['integrations'] ) ) : '';
		// phpcs:enable

		if ( ( 'ai' === $subpage || 'ai-agents' === $integrations ) && class_exists( 'WPDAI_Admin_Menu' ) && WPDAI_Admin_Menu::$settings_slug === $page && is_user_logged_in() ) {
			if ( ! get_user_meta( get_current_user_id(), self::USER_META, true ) ) {
				self::dismiss();
			}
		}

	}

	/**
	 * Print the notice.
	 *
	 * @return void
	 */
	public static function output() {

		if ( ! self::should_show() ) {
			return;
		}

		$dismiss_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::ACTION,
					'redirect' => rawurlencode( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' ),
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);

		?>
		<div class="notice notice-info is-dismissible wpd-ai-mcp-notice" data-nonce="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>">
			<p><strong><?php esc_html_e( 'Alpha Insights: connect your AI agents', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></strong></p>
			<p><?php esc_html_e( 'AI assistants like Claude, Cursor and VS Code can now read your Alpha Insights reports, profit, costs and traffic through a secure, read-only MCP server. It works alongside WooCommerce\'s own MCP abilities and is off until you switch it on.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( WPDAI_MCP::get_settings_url() ); ?>"><?php esc_html_e( 'Set up AI agent access', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
				<a class="button-link" style="margin-left: 10px;" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Not now', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
			</p>
		</div>
		<script>
			( function() {
				var notice = document.querySelector( '.wpd-ai-mcp-notice' );
				if ( ! notice ) return;
				notice.addEventListener( 'click', function( event ) {
					if ( ! event.target.classList.contains( 'notice-dismiss' ) ) return;
					var body = new URLSearchParams();
					body.append( 'action', <?php echo wp_json_encode( self::ACTION ); ?> );
					body.append( '_wpnonce', notice.getAttribute( 'data-nonce' ) );
					fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: body } );
				} );
			} )();
		</script>
		<?php

	}

	/**
	 * Dismiss through admin-ajax (the notice's close button).
	 *
	 * @return void
	 */
	public static function ajax_dismiss() {
		check_ajax_referer( self::ACTION );
		self::dismiss();
		wp_send_json_success();
	}

	/**
	 * Dismiss through admin-post (the "Not now" link), then go back.
	 *
	 * @return void
	 */
	public static function post_dismiss() {

		check_admin_referer( self::ACTION );
		self::dismiss();

		$redirect = isset( $_GET['redirect'] ) ? esc_url_raw( wp_unslash( $_GET['redirect'] ) ) : '';
		wp_safe_redirect( $redirect ? $redirect : admin_url() );
		exit;

	}

}
