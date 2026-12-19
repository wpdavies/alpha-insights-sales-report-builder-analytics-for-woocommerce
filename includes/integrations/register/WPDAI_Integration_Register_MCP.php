<?php
/**
 * AI Agents (MCP) integration: settings, setup guide and status.
 *
 * @package Alpha Insights
 * @since 5.18.0
 * @author WPDavies
 * @link https://wpdavies.dev/
 */
defined( 'ABSPATH' ) || exit;

require_once WPD_AI_PATH . 'includes/integrations/WPDAI_Integration_Base.php';

class WPDAI_Integration_Register_MCP extends WPDAI_Integration_Base {

	/**
	 * AJAX action for the connection test.
	 */
	const TEST_ACTION = 'wpd_ai_mcp_test_connection';

	/**
	 * AJAX action that creates a connection (an Application Password) for the current user.
	 */
	const CONNECT_ACTION = 'wpd_ai_mcp_connect';

	/**
	 * AJAX action that revokes one of the current user's connections.
	 */
	const REVOKE_ACTION = 'wpd_ai_mcp_revoke';

	/**
	 * app_id stored on Application Passwords created by the Connect button, to list them as connections.
	 */
	const APP_ID = '6d3f2a1e-9b4c-4e7a-8f2d-5a1c3b7e9d04';

	/**
	 * {@inheritdoc}
	 */
	public function setup_hooks() {
		parent::setup_hooks();
		add_action( 'wp_ajax_' . self::TEST_ACTION, array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_' . self::CONNECT_ACTION, array( $this, 'ajax_connect' ) );
		add_action( 'wp_ajax_' . self::REVOKE_ACTION, array( $this, 'ajax_revoke' ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'ai-agents';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label() {
		return __( 'AI Agents (MCP)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Let AI assistants read your Alpha Insights data through a secure, read-only MCP server', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_pro() {
		return false;
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_enabled() {
		return class_exists( 'WPDAI_MCP' ) && WPDAI_MCP::is_enabled();
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_docs_url() {
		return wpdai_wpdavies_url( '/documentation/alpha-insights/integrations/ai-agents-mcp/setting-up-ai-agents/', 'Alpha Insights AI Agents Documentation', 'documentation' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function render_settings() {

		if ( ! class_exists( 'WPDAI_MCP' ) ) {
			return;
		}

		$settings       = WPDAI_MCP::get_settings();
		$capability     = WPDAI_MCP::get_required_capability();
		$eligible_users = get_users(
			array(
				'capability' => $capability,
				'orderby'    => 'display_name',
				'number'     => 200,
				'fields'     => array( 'ID', 'display_name', 'user_login', 'user_email' ),
			)
		);
		$current_user   = wp_get_current_user();
		$server_url     = WPDAI_MCP::get_server_url();
		$default_url    = WPDAI_MCP::get_default_server_url();
		$log            = array_slice( WPDAI_MCP::get_access_log(), 0, 20 );
		$checks         = $this->get_status_checks();
		$blocker        = $this->get_connect_blocker();
		$connections    = $this->get_connections( (int) $current_user->ID );
		$is_allowed     = in_array( (int) $current_user->ID, $settings['allowed_users'], true );
		$nonce          = wp_create_nonce( WPD_AI_AJAX_NONCE_ACTION );
		?>
		<table class="wpd-table fixed widefat">
			<thead>
				<tr>
					<th colspan="2"><?php esc_html_e( 'AI Agents (MCP)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td colspan="2">
						<p style="margin-top: 0;"><?php esc_html_e( 'AI assistants such as Claude, Cursor and VS Code can read your Alpha Insights data through the Model Context Protocol (MCP): sales, profit and loss, costs, customers, products, traffic, advertising, expenses and your saved reports, with the same figures as your reports.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
						<p><?php esc_html_e( 'Access is read-only. Agents sign in as a WordPress user with an Application Password, and only the users you allow below can connect. The Alpha Insights tools also appear in the MCP Adapter\'s default server, next to WooCommerce\'s own tools, so one connection can cover both.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
					</td>
				</tr>

				<?php // Status ?>
				<tr>
					<td>
						<label><?php esc_html_e( 'Requirements', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<div class="wpd-meta"><?php esc_html_e( 'Everything here needs a green tick before agents can connect.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
					</td>
					<td>
						<ul style="margin: 0;">
							<?php foreach ( $checks as $check ) : ?>
								<li style="margin-bottom: 8px;">
									<span class="dashicons <?php echo esc_attr( $check['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>" style="color: <?php echo esc_attr( $check['ok'] ? '#00a32a' : '#d63638' ); ?>;"></span>
									<strong><?php echo esc_html( $check['label'] ); ?></strong>
									<?php if ( ! empty( $check['message'] ) ) : ?>
										<div class="wpd-meta" style="margin-left: 24px;"><?php echo wp_kses_post( $check['message'] ); ?></div>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</td>
				</tr>

				<?php // Settings ?>
				<tr>
					<td>
						<label><?php esc_html_e( 'Enable AI agent access', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<div class="wpd-meta"><?php esc_html_e( 'Turns the Alpha Insights abilities and MCP server on. When off, every request is refused.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
					</td>
					<td>
						<input type="hidden" name="wpd_ai_mcp_settings[present]" value="1">
						<?php wpdai_checkbox( 'wpd_ai_mcp_settings[enabled]', $settings['enabled'], __( 'Allow AI agents to read Alpha Insights data', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ); ?>
					</td>
				</tr>
				<tr>
					<td>
						<label><?php esc_html_e( 'Allowed users', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<div class="wpd-meta"><?php esc_html_e( 'Only these users can connect an agent. An agent sees everything Alpha Insights reports, including profit and customer details, so allow only people you trust with that data.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
						<div class="wpd-meta">
							<?php
							/* translators: %s: capability name */
							printf( esc_html__( 'Users need the %s capability to appear here.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), '<code>' . esc_html( $capability ) . '</code>' );
							?>
						</div>
					</td>
					<td>
						<?php if ( empty( $eligible_users ) ) : ?>
							<p><?php esc_html_e( 'No users have the required capability.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
						<?php else : ?>
							<?php foreach ( $eligible_users as $user ) : ?>
								<?php
								$field_id = 'wpd_ai_mcp_user_' . (int) $user->ID;
								$checked  = in_array( (int) $user->ID, $settings['allowed_users'], true );
								?>
								<div style="margin-bottom: 6px;">
									<label for="<?php echo esc_attr( $field_id ); ?>">
										<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="wpd_ai_mcp_settings[allowed_users][]" value="<?php echo esc_attr( $user->ID ); ?>" <?php checked( $checked ); ?>>
										<?php echo esc_html( $user->display_name ); ?>
										<span class="wpd-meta">(<?php echo esc_html( $user->user_login ); ?>)</span>
									</label>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td>
						<label><?php esc_html_e( 'Rate limit', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<div class="wpd-meta"><?php esc_html_e( 'Most requests one user can make per minute. Large queries are heavy on the server, so keep this modest.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
					</td>
					<td>
						<input class="wpd-input" type="number" min="1" max="1000" step="1" name="wpd_ai_mcp_settings[rate_limit]" value="<?php echo esc_attr( $settings['rate_limit'] ); ?>" style="width: 100px;">
						<span class="wpd-meta"><?php esc_html_e( 'requests per minute', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></span>
					</td>
				</tr>

				<?php // Setup guide ?>
				<tr>
					<td>
						<label><?php esc_html_e( 'Step 1: Connect an AI client', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<div class="wpd-meta"><?php esc_html_e( 'Click Connect to create a sign-in for your AI client, then copy the setup for your client below. Alpha Insights creates a WordPress Application Password for your user and fills it in for you.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
						<div class="wpd-meta" style="margin-top: 8px;"><?php esc_html_e( 'Create one connection for each client or computer, so you can revoke each on its own. The agent gets your user\'s access.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
						<div class="wpd-meta" style="margin-top: 8px;"><strong><?php esc_html_e( 'Alpha Insights server', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></strong><br><code><?php echo esc_html( $server_url ); ?></code></div>
						<div class="wpd-meta" style="margin-top: 8px;"><strong><?php esc_html_e( 'Default server (Alpha Insights + WooCommerce)', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></strong><br><code><?php echo esc_html( $default_url ); ?></code></div>
					</td>
					<td>
						<div class="wpd-ai-mcp-setup" data-nonce="<?php echo esc_attr( $nonce ); ?>">
							<p>
								<label>
									<?php esc_html_e( 'Connection name', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?><br>
									<input type="text" class="wpd-input wpd-ai-mcp-name" value="<?php esc_attr_e( 'Claude Code', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?>" maxlength="60" autocomplete="off" form="wpd-ai-mcp-no-form" style="width: 260px;">
								</label>
							</p>
							<p>
								<label>
									<?php esc_html_e( 'Server', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?><br>
									<select class="wpd-input wpd-ai-mcp-server" form="wpd-ai-mcp-no-form">
										<option value="<?php echo esc_attr( $server_url ); ?>"><?php esc_html_e( 'Alpha Insights only', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
										<option value="<?php echo esc_attr( $default_url ); ?>"><?php esc_html_e( 'Default server: Alpha Insights + WooCommerce', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></option>
									</select>
								</label>
							</p>
							<p>
								<button type="button" class="button button-primary wpd-ai-mcp-connect" <?php disabled( '' !== $blocker ); ?>><?php esc_html_e( 'Connect an AI client', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
							</p>
							<?php if ( '' !== $blocker ) : ?>
								<p class="wpd-meta" style="color: #d63638;"><?php echo esc_html( $blocker ); ?></p>
							<?php elseif ( ! $is_allowed ) : ?>
								<p class="wpd-meta"><?php esc_html_e( 'Connecting adds you to Allowed users.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
							<?php endif; ?>
							<div class="wpd-ai-mcp-connect-status" style="display: none; margin: 10px 0; padding: 10px 12px; border-left: 4px solid #00a32a; background: #f0f6f0;"></div>

							<details class="wpd-ai-mcp-manual" style="margin-top: 10px;">
								<summary class="wpd-meta" style="cursor: pointer;"><?php esc_html_e( 'Use an existing Application Password instead', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></summary>
								<p class="wpd-meta"><?php esc_html_e( 'Paste an Application Password you created in your WordPress profile. It stays in this browser tab and is never saved or sent.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
								<p>
									<label>
										<?php esc_html_e( 'Username', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?><br>
										<input type="text" class="wpd-input wpd-ai-mcp-username" value="<?php echo esc_attr( $current_user->user_login ); ?>" autocomplete="off" form="wpd-ai-mcp-no-form" style="width: 260px;">
									</label>
								</p>
								<p>
									<label>
										<?php esc_html_e( 'Application Password', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?><br>
										<input type="password" class="wpd-input wpd-ai-mcp-password" value="" autocomplete="new-password" form="wpd-ai-mcp-no-form" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" style="width: 260px;">
									</label>
								</p>
							</details>

							<?php foreach ( $this->get_client_snippets() as $snippet ) : ?>
								<div style="margin-top: 16px;">
									<strong><?php echo esc_html( $snippet['label'] ); ?></strong>
									<div class="wpd-meta"><?php echo wp_kses_post( $snippet['help'] ); ?></div>
									<textarea class="wpd-input wpd-ai-mcp-snippet" readonly rows="<?php echo esc_attr( $snippet['rows'] ); ?>" style="width: 100%; font-family: monospace; font-size: 12px;" form="wpd-ai-mcp-no-form" data-template="<?php echo esc_attr( $snippet['template'] ); ?>"></textarea>
									<button type="button" class="button button-small wpd-ai-mcp-copy"><?php esc_html_e( 'Copy', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
								</div>
							<?php endforeach; ?>
						</div>
					</td>
				</tr>
				<tr>
					<td>
						<label><?php esc_html_e( 'Your connections', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<div class="wpd-meta"><?php esc_html_e( 'AI clients connected with your user. Revoke one to sign that client out straight away.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
					</td>
					<td>
						<p class="wpd-ai-mcp-no-connections" <?php echo empty( $connections ) ? '' : 'style="display: none;"'; ?>><?php esc_html_e( 'No connections yet.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
						<table class="widefat striped wpd-ai-mcp-log wpd-ai-mcp-connections" <?php echo empty( $connections ) ? 'style="display: none;"' : ''; ?>>
							<thead>
								<tr>
									<th><?php esc_html_e( 'Name', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Created', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Last used', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $connections as $connection ) : ?>
									<tr data-uuid="<?php echo esc_attr( $connection['uuid'] ); ?>">
										<td><?php echo esc_html( $connection['name'] ); ?></td>
										<td><?php echo esc_html( $connection['created'] ); ?></td>
										<td><?php echo esc_html( $connection['last_used'] ); ?></td>
										<td><button type="button" class="button button-small wpd-ai-mcp-revoke"><?php esc_html_e( 'Revoke', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p class="wpd-meta"><?php esc_html_e( 'You can also see and revoke Application Passwords in your WordPress profile.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<td>
						<label><?php esc_html_e( 'Step 2: Test', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<div class="wpd-meta"><?php esc_html_e( 'This runs the Alpha Insights tools as you, on this server, and checks the MCP endpoints exist.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></div>
					</td>
					<td>
						<button type="button" class="button button-secondary wpd-ai-mcp-test" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Test connection', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></button>
						<ul class="wpd-ai-mcp-test-results" style="margin-top: 10px;"></ul>
						<p class="wpd-meta"><?php esc_html_e( 'Then ask your agent something like: "Using Alpha Insights, what was my net profit last month, and how does it compare with the month before?"', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
					</td>
				</tr>

				<?php // Access log ?>
				<tr>
					<td colspan="2">
						<label><?php esc_html_e( 'Recent agent requests', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></label>
						<?php
						/* translators: %d: number of requests kept */
						echo '<div class="wpd-meta">' . esc_html( sprintf( __( 'The last %d requests made through the Alpha Insights abilities.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), 20 ) ) . '</div>';
						?>
						<?php if ( empty( $log ) ) : ?>
							<p><?php esc_html_e( 'No requests yet.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></p>
						<?php else : ?>
							<style>.wpd-ai-mcp-log th, .wpd-ai-mcp-log td { padding: 6px 8px !important; line-height: 1.4; }</style>
							<table class="widefat striped wpd-ai-mcp-log" style="margin-top: 8px;">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Time', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'User', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Tool', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Details', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Seconds', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Result', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $log as $entry ) : ?>
										<?php
										$user    = ! empty( $entry['user_id'] ) ? get_userdata( (int) $entry['user_id'] ) : false;
										$details = array();
										if ( ! empty( $entry['detail'] ) && is_array( $entry['detail'] ) ) {
											foreach ( $entry['detail'] as $key => $value ) {
												$details[] = $key . ': ' . $value;
											}
										}
										?>
										<tr>
											<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ); ?></td>
											<td><?php echo esc_html( $user ? $user->user_login : '#' . (int) $entry['user_id'] ); ?></td>
											<td><code><?php echo esc_html( $entry['ability'] ); ?></code></td>
											<td><?php echo esc_html( implode( ', ', $details ) ); ?></td>
											<td><?php echo esc_html( $entry['duration'] ); ?></td>
											<td><?php echo esc_html( 'ok' === $entry['status'] ? __( 'OK', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : $entry['status'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
		$this->render_script();

	}

	/**
	 * Requirement checks for the status list.
	 *
	 * @return array<int, array{label: string, ok: bool, message: string}>
	 */
	private function get_status_checks() {

		global $wp_version;

		$checks = array();

		// Abilities API (WordPress 6.9+)
		$abilities = WPDAI_MCP::abilities_api_available();
		$checks[]  = array(
			'label'   => __( 'WordPress Abilities API', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'ok'      => $abilities,
			/* translators: %s: installed WordPress version */
			'message' => $abilities ? '' : sprintf( esc_html__( 'Needs WordPress 6.9 or later. This site runs %s.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), esc_html( $wp_version ) ),
		);

		// MCP Adapter
		$adapter = WPDAI_MCP::adapter_available();
		$message = '';
		if ( ! $adapter ) {
			$installed = file_exists( WP_PLUGIN_DIR . '/' . WPDAI_MCP::ADAPTER_PLUGIN_FILE );
			if ( $installed && current_user_can( 'activate_plugins' ) ) {
				$message = sprintf(
					/* translators: %s: activate link */
					esc_html__( 'The MCP Adapter plugin is installed but not active. %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'<a href="' . esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( WPDAI_MCP::ADAPTER_PLUGIN_FILE ) ), 'activate-plugin_' . WPDAI_MCP::ADAPTER_PLUGIN_FILE ) ) . '">' . esc_html__( 'Activate it', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) . '</a>'
				);
			} elseif ( ! $installed && current_user_can( 'install_plugins' ) ) {
				$message = sprintf(
					/* translators: %s: install link */
					esc_html__( 'The free MCP Adapter plugin from WordPress.org serves your site\'s abilities to AI agents. WooCommerce uses it too. %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'<a href="' . esc_url( wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=mcp-adapter' ), 'install-plugin_mcp-adapter' ) ) . '">' . esc_html__( 'Install the MCP Adapter', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) . '</a>'
				);
			} else {
				$message = esc_html__( 'Ask an administrator to install and activate the MCP Adapter plugin from WordPress.org.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
			}
		}
		$checks[] = array(
			'label'   => __( 'MCP Adapter', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'ok'      => $adapter,
			'message' => $message,
		);

		// HTTPS
		$https    = function_exists( 'wp_is_using_https' ) ? wp_is_using_https() : is_ssl();
		$checks[] = array(
			'label'   => __( 'HTTPS', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'ok'      => $https,
			'message' => $https ? '' : esc_html__( 'Application Passwords are sent with every request, so use HTTPS. WordPress turns Application Passwords off on sites without it, unless the site is in local development mode.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		);

		// Turned on, with at least one user
		$settings = WPDAI_MCP::get_settings();
		$checks[] = array(
			'label'   => __( 'Access turned on', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
			'ok'      => $settings['enabled'] && ! empty( $settings['allowed_users'] ),
			'message' => $settings['enabled'] ? ( empty( $settings['allowed_users'] ) ? esc_html__( 'Allow at least one user below.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : '' ) : esc_html__( 'Tick "Allow AI agents to read Alpha Insights data" below and save.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		);

		return $checks;

	}

	/**
	 * Why the Connect button can't be used right now, or '' when it can.
	 *
	 * @return string
	 */
	private function get_connect_blocker() {

		$settings = WPDAI_MCP::get_settings();
		$user     = wp_get_current_user();

		if ( ! $settings['enabled'] ) {
			return __( 'Tick "Allow AI agents to read Alpha Insights data" above and save, then connect.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		if ( ! current_user_can( WPDAI_MCP::get_required_capability() ) ) {
			return __( 'Your user can\'t connect an AI client. Sign in as an administrator or shop manager.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		if ( ! class_exists( 'WP_Application_Passwords' ) || ! function_exists( 'wp_is_application_passwords_available_for_user' ) || ! wp_is_application_passwords_available_for_user( $user ) ) {
			return __( 'Application Passwords are not available for your user. WordPress turns them off on sites without HTTPS, and some security plugins turn them off too.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		}

		return '';

	}

	/**
	 * Application Passwords the Connect button created for a user.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array{uuid: string, name: string, created: string, last_used: string}>
	 */
	private function get_connections( $user_id ) {

		if ( ! class_exists( 'WP_Application_Passwords' ) || $user_id <= 0 ) {
			return array();
		}

		$connections = array();
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( empty( $item['app_id'] ) || self::APP_ID !== $item['app_id'] ) {
				continue;
			}
			$connections[] = $this->format_connection( $item );
		}

		usort(
			$connections,
			function( $a, $b ) {
				return $b['created_ts'] - $a['created_ts'];
			}
		);

		return $connections;

	}

	/**
	 * One Application Password, formatted for the connections list.
	 *
	 * @param array $item Application Password item.
	 * @return array{uuid: string, name: string, created: string, last_used: string, created_ts: int}
	 */
	private function format_connection( array $item ) {

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		return array(
			'uuid'       => (string) $item['uuid'],
			'name'       => (string) $item['name'],
			'created_ts' => (int) $item['created'],
			'created'    => ! empty( $item['created'] ) ? wp_date( $format, (int) $item['created'] ) : '',
			'last_used'  => ! empty( $item['last_used'] ) ? wp_date( $format, (int) $item['last_used'] ) : __( 'Not used yet', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
		);

	}

	/**
	 * Copy-ready client configurations. {url}, {username}, {password} and {basic} are filled in by script.
	 *
	 * @return array<int, array{label: string, help: string, rows: int, template: string}>
	 */
	private function get_client_snippets() {

		$proxy_config = wp_json_encode(
			array(
				'mcpServers' => array(
					'alpha-insights' => array(
						'command' => 'npx',
						'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
						'env'     => array(
							'WP_API_URL'      => '{url}',
							'WP_API_USERNAME' => '{username}',
							'WP_API_PASSWORD' => '{password}',
						),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);

		$vscode_config = wp_json_encode(
			array(
				'servers' => array(
					'alpha-insights' => array(
						'type'    => 'http',
						'url'     => '{url}',
						'headers' => array( 'Authorization' => 'Basic {basic}' ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);

		return array(
			array(
				'label'    => __( 'Claude Code', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'help'     => esc_html__( 'Run this in your terminal.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'rows'     => 2,
				'template' => 'claude mcp add --transport http alpha-insights {url} --header "Authorization: Basic {basic}"',
			),
			array(
				'label'    => __( 'Claude Desktop, Cursor and other clients', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'help'     => esc_html__( 'Add this to the client\'s MCP configuration file (claude_desktop_config.json, .cursor/mcp.json and so on). It needs Node.js, and runs the WordPress MCP proxy.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'rows'     => 14,
				'template' => (string) $proxy_config,
			),
			array(
				'label'    => __( 'VS Code', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'help'     => esc_html__( 'Add this to .vscode/mcp.json.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				'rows'     => 11,
				'template' => (string) $vscode_config,
			),
		);

	}

	/**
	 * Script for the snippets, copy buttons and connection test.
	 *
	 * @return void
	 */
	private function render_script() {
		?>
		<script>
			( function() {
				var root = document.querySelector( '.wpd-ai-mcp-setup' );
				if ( ! root ) return;

				var username = root.querySelector( '.wpd-ai-mcp-username' );
				var password = root.querySelector( '.wpd-ai-mcp-password' );
				var server   = root.querySelector( '.wpd-ai-mcp-server' );
				var strings  = <?php echo wp_json_encode( array(
					'password' => __( 'CLICK_CONNECT_FIRST', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'copied'   => __( 'Copied', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'copy'     => __( 'Copy', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'running'  => __( 'Testing…', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'failed'   => __( 'The test request failed. Check that you are still signed in, then try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'connecting' => __( 'Connecting…', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'connect'  => __( 'Connect an AI client', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'connectFailed' => __( 'The connection could not be created. Refresh the page and try again.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'revoke'   => __( 'Revoke', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					'revokeConfirm' => __( 'Revoke this connection? The AI client using it will be signed out straight away.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
				) ); ?>;
				var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
				var nonce   = root.getAttribute( 'data-nonce' );

				function post( action, data ) {
					var body = new URLSearchParams();
					body.append( 'action', action );
					body.append( 'nonce', nonce );
					Object.keys( data || {} ).forEach( function( key ) { body.append( key, data[ key ] ); } );
					return fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function( response ) { return response.json(); } );
				}

				function toBase64( value ) {
					try {
						return window.btoa( unescape( encodeURIComponent( value ) ) );
					} catch ( e ) {
						return '';
					}
				}

				function render() {
					var user = username.value.trim();
					var pass = password.value.trim();
					var values = {
						url: server.value,
						username: user,
						password: pass || strings.password,
						basic: pass ? toBase64( user + ':' + pass ) : 'CLICK_CONNECT_FIRST'
					};
					root.querySelectorAll( '.wpd-ai-mcp-snippet' ).forEach( function( textarea ) {
						textarea.value = textarea.getAttribute( 'data-template' ).replace( /\{(url|username|password|basic)\}/g, function( match, key ) {
							return values[ key ];
						} );
					} );
				}

				[ username, password ].forEach( function( input ) { input.addEventListener( 'input', render ); } );
				server.addEventListener( 'change', render );
				render();

				// Connect: create an Application Password and fill it into the snippets.
				var connect = root.querySelector( '.wpd-ai-mcp-connect' );
				var status  = root.querySelector( '.wpd-ai-mcp-connect-status' );
				var nameInput = root.querySelector( '.wpd-ai-mcp-name' );
				var connectionsTable = document.querySelector( '.wpd-ai-mcp-connections' );
				var noConnections = document.querySelector( '.wpd-ai-mcp-no-connections' );

				function showStatus( message, ok ) {
					status.style.display = 'block';
					status.style.borderLeftColor = ok ? '#00a32a' : '#d63638';
					status.style.background = ok ? '#f0f6f0' : '#fcf0f1';
					status.textContent = message;
				}

				function addConnectionRow( connection ) {
					if ( ! connectionsTable ) return;
					var row = document.createElement( 'tr' );
					row.setAttribute( 'data-uuid', connection.uuid );
					[ connection.name, connection.created, connection.last_used ].forEach( function( text ) {
						var cell = document.createElement( 'td' );
						cell.textContent = text;
						row.appendChild( cell );
					} );
					var cell = document.createElement( 'td' );
					var button = document.createElement( 'button' );
					button.type = 'button';
					button.className = 'button button-small wpd-ai-mcp-revoke';
					button.textContent = strings.revoke;
					cell.appendChild( button );
					row.appendChild( cell );
					connectionsTable.querySelector( 'tbody' ).insertBefore( row, connectionsTable.querySelector( 'tbody' ).firstChild );
					connectionsTable.style.display = '';
					if ( noConnections ) noConnections.style.display = 'none';
				}

				if ( connect ) {
					connect.addEventListener( 'click', function() {
						connect.disabled = true;
						connect.textContent = strings.connecting;
						post( <?php echo wp_json_encode( self::CONNECT_ACTION ); ?>, { name: nameInput ? nameInput.value : '' } )
							.then( function( response ) {
								if ( ! response || ! response.success ) {
									showStatus( response && response.data && response.data.message ? response.data.message : strings.connectFailed, false );
									return;
								}
								username.value = response.data.username;
								password.value = response.data.password;
								render();
								showStatus( response.data.message, true );
								addConnectionRow( response.data.connection );
								var first = root.querySelector( '.wpd-ai-mcp-snippet' );
								if ( first ) first.scrollIntoView( { behavior: 'smooth', block: 'center' } );
							} )
							.catch( function() { showStatus( strings.connectFailed, false ); } )
							.then( function() {
								connect.disabled = false;
								connect.textContent = strings.connect;
							} );
					} );
				}

				// Revoke a connection.
				document.addEventListener( 'click', function( event ) {
					var button = event.target.closest ? event.target.closest( '.wpd-ai-mcp-revoke' ) : null;
					if ( ! button ) return;
					var row = button.closest( 'tr' );
					if ( ! row || ! window.confirm( strings.revokeConfirm ) ) return;
					button.disabled = true;
					post( <?php echo wp_json_encode( self::REVOKE_ACTION ); ?>, { uuid: row.getAttribute( 'data-uuid' ) } )
						.then( function( response ) {
							if ( response && response.success ) {
								var body = row.parentNode;
								row.parentNode.removeChild( row );
								if ( body && ! body.children.length ) {
									connectionsTable.style.display = 'none';
									if ( noConnections ) noConnections.style.display = '';
								}
							} else {
								button.disabled = false;
								window.alert( response && response.data && response.data.message ? response.data.message : strings.failed );
							}
						} )
						.catch( function() { button.disabled = false; } );
				} );

				root.querySelectorAll( '.wpd-ai-mcp-copy' ).forEach( function( button ) {
					button.addEventListener( 'click', function() {
						var textarea = button.previousElementSibling;
						var done = function() {
							button.textContent = strings.copied;
							setTimeout( function() { button.textContent = strings.copy; }, 1500 );
						};
						if ( navigator.clipboard && window.isSecureContext ) {
							navigator.clipboard.writeText( textarea.value ).then( done );
						} else {
							textarea.select();
							document.execCommand( 'copy' );
							done();
						}
					} );
				} );

				var test = document.querySelector( '.wpd-ai-mcp-test' );
				var results = document.querySelector( '.wpd-ai-mcp-test-results' );
				if ( test && results ) {
					test.addEventListener( 'click', function() {
						results.innerHTML = '';
						var item = document.createElement( 'li' );
						item.textContent = strings.running;
						results.appendChild( item );

						var body = new URLSearchParams();
						body.append( 'action', <?php echo wp_json_encode( self::TEST_ACTION ); ?> );
						body.append( 'nonce', test.getAttribute( 'data-nonce' ) );

						fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: body } )
							.then( function( response ) { return response.json(); } )
							.then( function( response ) {
								results.innerHTML = '';
								var checks = response && response.data && response.data.checks ? response.data.checks : [];
								if ( ! checks.length ) {
									checks = [ { ok: false, label: response && response.data && response.data.message ? response.data.message : strings.failed } ];
								}
								checks.forEach( function( check ) {
									var li = document.createElement( 'li' );
									var icon = document.createElement( 'span' );
									icon.className = 'dashicons ' + ( check.ok ? 'dashicons-yes-alt' : 'dashicons-warning' );
									icon.style.color = check.ok ? '#00a32a' : '#d63638';
									li.appendChild( icon );
									li.appendChild( document.createTextNode( ' ' + check.label ) );
									results.appendChild( li );
								} );
							} )
							.catch( function() {
								results.innerHTML = '';
								var li = document.createElement( 'li' );
								li.textContent = strings.failed;
								results.appendChild( li );
							} );
					} );
				}
			} )();
		</script>
		<?php
	}

	/**
	 * Run the abilities in-process as the current user and check the MCP routes.
	 *
	 * @return void
	 */
	public function ajax_test_connection() {

		if ( ! wpdai_verify_ajax_request() ) {
			return;
		}

		$checks = array();
		$add    = function( $ok, $label ) use ( &$checks ) {
			$checks[] = array(
				'ok'    => (bool) $ok,
				'label' => $label,
			);
		};

		if ( ! WPDAI_MCP::abilities_api_available() ) {
			$add( false, __( 'This WordPress has no Abilities API. Update to WordPress 6.9 or later.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			wp_send_json_success( array( 'checks' => $checks ) );
		}

		// Permission, with the reason when refused.
		$permission = WPDAI_MCP::check_permission();
		if ( is_wp_error( $permission ) ) {
			$add( false, $permission->get_error_message() );
		} else {
			$add( true, __( 'You are allowed to use the Alpha Insights tools.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		}

		// Abilities registered and runnable.
		$list = function_exists( 'wp_get_ability' ) ? wp_get_ability( WPDAI_MCP::NAMESPACE_PREFIX . '/list-entities' ) : null;
		if ( ! $list ) {
			$add( false, __( 'The Alpha Insights abilities are not registered.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		} elseif ( true === $permission ) {
			$entities = $list->execute( array() );
			if ( is_wp_error( $entities ) ) {
				$add( false, $entities->get_error_message() );
			} else {
				/* translators: %d: number of entities */
				$add( true, sprintf( __( 'list-entities returned %d entities.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), isset( $entities['entities'] ) ? count( $entities['entities'] ) : 0 ) );

				$query = wp_get_ability( WPDAI_MCP::NAMESPACE_PREFIX . '/query' );
				$probe = WPDAI_MCP_Schema::is_registered( 'orders' ) ? 'orders' : ( isset( $entities['entities'][0]['entity'] ) ? $entities['entities'][0]['entity'] : '' );
				if ( $query && $probe ) {
					$result = $query->execute(
						array(
							'entities'    => array( $probe ),
							'date_preset' => 'last_7_days',
						)
					);
					if ( is_wp_error( $result ) ) {
						$add( false, $result->get_error_message() );
					} else {
						/* translators: 1: entity, 2: seconds */
						$add( true, sprintf( __( 'A 7-day %1$s query ran in %2$s seconds.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $probe, isset( $result['meta']['execution_time'] ) ? $result['meta']['execution_time'] : '?' ) );
					}
				}
			}
		}

		// MCP endpoints.
		if ( ! WPDAI_MCP::adapter_available() ) {
			$add( false, __( 'The MCP Adapter is not active, so there is no MCP endpoint yet. The REST endpoints under wp-abilities/v1 still work.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		} else {
			$routes = rest_get_server()->get_routes();
			$own    = '/' . WPDAI_MCP::SERVER_NAMESPACE . '/' . WPDAI_MCP::SERVER_ROUTE;
			$add( isset( $routes[ $own ] ), isset( $routes[ $own ] ) ? __( 'The Alpha Insights MCP server is online.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'The Alpha Insights MCP server is not registered. Check that access is turned on and saved.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
			$add( isset( $routes['/mcp/mcp-adapter-default-server'] ), isset( $routes['/mcp/mcp-adapter-default-server'] ) ? __( 'The default MCP server is online.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'The default MCP server is not registered. Another plugin may have turned it off.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );
		}

		// Application Passwords.
		$app_passwords = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
		$add( $app_passwords, $app_passwords ? __( 'Application Passwords are available.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) : __( 'Application Passwords are not available on this site, so agents cannot sign in.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) );

		wp_send_json_success( array( 'checks' => $checks ) );

	}

	/**
	 * Create a connection: an Application Password for the current user, returned once.
	 *
	 * @return void
	 */
	public function ajax_connect() {

		if ( ! wpdai_verify_ajax_request( null, WPDAI_MCP::get_required_capability() ) ) {
			return;
		}

		$blocker = $this->get_connect_blocker();
		if ( '' !== $blocker ) {
			wp_send_json_error( array( 'message' => $blocker ) );
		}

		$user = wp_get_current_user();

		// Connecting your own account is consent to use it, so add the user to the allowed list.
		$settings = WPDAI_MCP::get_settings();
		if ( ! in_array( (int) $user->ID, $settings['allowed_users'], true ) ) {
			$settings['allowed_users'][] = (int) $user->ID;
			update_option( WPDAI_MCP::OPTION, $settings );
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$name = '' !== trim( $name ) ? mb_substr( trim( $name ), 0, 60 ) : __( 'AI agent', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' );
		/* translators: %s: connection name entered by the user */
		$name = sprintf( __( 'Alpha Insights: %s', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ), $name );
		if ( WP_Application_Passwords::application_name_exists_for_user( $user->ID, $name ) ) {
			$name .= ' (' . wp_date( 'Y-m-d H:i:s' ) . ')';
		}

		$created = WP_Application_Passwords::create_new_application_password(
			$user->ID,
			array(
				'name'   => $name,
				'app_id' => self::APP_ID,
			)
		);

		if ( is_wp_error( $created ) ) {
			wp_send_json_error( array( 'message' => $created->get_error_message() ) );
		}

		list( $password, $item ) = $created;

		wp_send_json_success(
			array(
				'username'   => $user->user_login,
				'password'   => WP_Application_Passwords::chunk_password( $password ),
				'connection' => $this->format_connection( $item ),
				'message'    => sprintf(
					/* translators: %s: username */
					__( 'Connected as %s. Copy the setup for your AI client below. The password is shown only this once: if you lose it, create another connection.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ),
					$user->user_login
				),
			)
		);

	}

	/**
	 * Revoke one of the current user's connections.
	 *
	 * @return void
	 */
	public function ajax_revoke() {

		if ( ! wpdai_verify_ajax_request( null, WPDAI_MCP::get_required_capability() ) ) {
			return;
		}

		$uuid = isset( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$user = wp_get_current_user();

		if ( '' === $uuid || ! class_exists( 'WP_Application_Passwords' ) ) {
			wp_send_json_error( array( 'message' => __( 'Connection not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
		}

		$item = WP_Application_Passwords::get_user_application_password( $user->ID, $uuid );
		if ( ! $item || empty( $item['app_id'] ) || self::APP_ID !== $item['app_id'] ) {
			wp_send_json_error( array( 'message' => __( 'Connection not found.', 'alpha-insights-sales-report-builder-analytics-for-woocommerce' ) ) );
		}

		$deleted = WP_Application_Passwords::delete_application_password( $user->ID, $uuid );
		if ( is_wp_error( $deleted ) ) {
			wp_send_json_error( array( 'message' => $deleted->get_error_message() ) );
		}

		wp_send_json_success( array( 'uuid' => $uuid ) );

	}

	/**
	 * {@inheritdoc}
	 */
	public function save_settings( $saved ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the settings form handler before this filter runs.
		if ( ! isset( $_POST['wpd_ai_mcp_settings'] ) || ! is_array( $_POST['wpd_ai_mcp_settings'] ) || empty( $_POST['wpd_ai_mcp_settings']['present'] ) ) {
			return $saved;
		}

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return $saved;
		}

		$posted     = wp_unslash( $_POST['wpd_ai_mcp_settings'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		$capability = WPDAI_MCP::get_required_capability();

		// Keep only users who still hold the capability.
		$allowed = array();
		if ( isset( $posted['allowed_users'] ) && is_array( $posted['allowed_users'] ) ) {
			foreach ( array_unique( array_map( 'absint', $posted['allowed_users'] ) ) as $user_id ) {
				if ( $user_id && user_can( $user_id, $capability ) ) {
					$allowed[] = $user_id;
				}
			}
		}

		$settings = array(
			'enabled'       => ! empty( $posted['enabled'] ),
			'allowed_users' => $allowed,
			'rate_limit'    => isset( $posted['rate_limit'] ) ? max( 1, min( 1000, absint( $posted['rate_limit'] ) ) ) : 60,
		);

		$saved['AI Agents (MCP)'] = update_option( WPDAI_MCP::OPTION, $settings );

		return $saved;

	}

}
