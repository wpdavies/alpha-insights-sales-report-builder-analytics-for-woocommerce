<?php
/**
 * Registers a dedicated "Alpha Insights" MCP server with the MCP Adapter.
 *
 * The abilities also appear in the adapter's default server, next to WooCommerce's, because they
 * are marked mcp.public. This server lists them directly as tools, with instructions that tell
 * the agent how to use them.
 *
 * @package Alpha Insights
 * @since 5.18.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_MCP_Server {

	/**
	 * Server ID.
	 */
	const SERVER_ID = 'alpha-insights';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'mcp_adapter_init', array( __CLASS__, 'register_server' ) );
	}

	/**
	 * Create the server, when the integration is on and the adapter has what we need.
	 *
	 * @param object $adapter WP\MCP\Core\McpAdapter instance.
	 * @return void
	 */
	public static function register_server( $adapter ) {

		if ( ! WPDAI_MCP::is_enabled() || ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) ) {
			return;
		}

		$transport = 'WP\MCP\Transport\HttpTransport';
		if ( ! class_exists( $transport ) ) {
			return;
		}

		$error_handler         = class_exists( 'WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler' ) ? 'WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler' : null;
		$observability_handler = class_exists( 'WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler' ) ? 'WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler' : null;

		try {
			$result = $adapter->create_server(
				self::SERVER_ID,
				WPDAI_MCP::SERVER_NAMESPACE,
				WPDAI_MCP::SERVER_ROUTE,
				__( 'Alpha Insights', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				self::get_instructions(),
				defined( 'WPD_AI_VER' ) ? (string) WPD_AI_VER : '1.0.0',
				array( $transport ),
				$error_handler,
				$observability_handler,
				WPDAI_MCP_Abilities::get_tool_names(),
				WPDAI_MCP_Abilities::get_resource_names(),
				array()
			);

			if ( is_wp_error( $result ) ) {
				wpdai_write_log( 'MCP server could not be created: ' . $result->get_error_message(), 'mcp' );
			}
		} catch ( Throwable $e ) {
			wpdai_write_log( 'MCP server could not be created: ' . $e->getMessage(), 'mcp' );
		}

	}

	/**
	 * Instructions sent to the agent when it connects.
	 *
	 * @return string
	 */
	public static function get_instructions() {

		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';

		$lines = array(
			__( 'Alpha Insights is a WooCommerce analytics and profit tracking plugin. Its data tools are read-only and return the same figures as the Alpha Insights reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			__( 'Workflow: call alpha-insights/list-entities first, then alpha-insights/describe-entity for the entities you need, then alpha-insights/query. Use alpha-insights/get-filter-options for valid filter values. For profit questions, alpha-insights/profit-loss gives the P&L statement directly.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			__( 'Keep requests small: totals are the default and the cheapest. Add data_by_date, categorized_data or data_table only when needed, use fields to pick keys, and page data tables with limit and offset. Avoid comparison unless the user asks for one; it runs the query twice.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			__( 'If meta.incomplete is true, the figures are partial: the server ran low on memory, or some orders were still being calculated in the background (meta.errors says which). Say so, then retry with a shorter date range, or in a few minutes for uncalculated orders.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			/* translators: %s: currency code */
			sprintf( __( 'Money values are in the store currency (%s). Dates are YYYY-MM-DD in the site timezone, and date_to is inclusive.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $currency ),
			__( 'Definitions: total order cost = cost of goods + custom product costs + shipping costs + payment gateway fees + custom order costs. Gross profit = net revenue - total order cost. Net profit = gross profit - operating expenses. Refunds adjust revenue and costs on the refund date.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			__( 'The user\'s saved Report Builder reports are available through alpha-insights/list-reports and alpha-insights/get-report.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		);

		/**
		 * Filters the instructions the Alpha Insights MCP server sends to agents.
		 *
		 * @since 5.18.0
		 * @param string[] $lines Instruction paragraphs.
		 */
		$lines = (array) apply_filters( 'wpd_ai_mcp_server_instructions', $lines );

		return implode( "\n\n", $lines );

	}

}
