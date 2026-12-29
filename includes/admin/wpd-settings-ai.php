<?php
/**
 * Settings Page - AI
 *
 * Connecting AI apps (Claude, ChatGPT, Cursor and others) to the store's figures through the MCP server, and
 * who may use it. A core feature since 6.0; until then it was the AI Agents module.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

$wpd_ai_mcp = class_exists( 'WPDAI_Integrations_Manager' ) ? WPDAI_Integrations_Manager::get_instance()->get_integration( 'ai-agents' ) : null;
?>
<div class="wpd-integrations-manager">
	<div class="wpd-wrapper">
		<div class="wpd-section-heading wpd-inline">
			<?php esc_html_e( 'AI', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>
			<?php if ( $wpd_ai_mcp ) : ?>
			<span class="wpd-integrations-header-actions pull-right">
				<?php submit_button( __( 'Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'primary pull-right', 'submit', false ); ?>
				<a href="<?php echo esc_url( $wpd_ai_mcp->get_docs_url() ); ?>" class="button button-secondary pull-right" target="_blank" rel="noopener noreferrer" style="margin-right: 5px;"><?php esc_html_e( 'Documentation', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></a>
			</span>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( $wpd_ai_mcp ) : ?>
		<div class="wpd-wrapper wpd-integration-settings-wrapper">
			<?php $wpd_ai_mcp->render_settings(); ?>
		</div>
		<div class="wpd-inline">
			<?php submit_button( __( 'Save Changes', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 'primary pull-right', 'submit', false ); ?>
		</div>
	<?php else : ?>
		<div class="wpd-wrapper">
			<p class="wpd-meta"><?php esc_html_e( 'AI settings could not be loaded.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
		</div>
	<?php endif; ?>
</div>
