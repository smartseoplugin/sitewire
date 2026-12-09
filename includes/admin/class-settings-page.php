<?php
/**
 * Settings → Sitewire screen.
 *
 * @package Sitewire
 */

namespace Sitewire\Admin;

use Sitewire\Abilities\Registry;
use Sitewire\Audit_Log;
use Sitewire\Mcp_Server;
use Sitewire\OAuth\Discovery;
use Sitewire\OAuth\Store;
use Sitewire\Plugin;
use Sitewire\Sandbox;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen with four tabs: Connect, Abilities, Connections, Activity log.
 */
final class Settings_Page {

	const SLUG = 'sitewire';

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_sitewire_revoke', array( __CLASS__, 'revoke' ) );
		add_action( 'admin_post_sitewire_clear_log', array( __CLASS__, 'clear_log' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SITEWIRE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy).
	 */
	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Sitewire stores this data in your own database only. It does not send it anywhere.', 'sitewire' ) . '</p>';
		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'sitewire' ) . ' </strong>';
		$text .= esc_html__( 'When a site user connects an AI assistant (for example Claude or ChatGPT) to this website, we keep a record of the connected app and an activity log of each action the assistant takes: the user account, the app name, the action, whether it worked, the time and the IP address the request came from. This log is used for security and is kept for up to 30 days unless an administrator changes this. It is not shared with anyone.', 'sitewire' ) . '</p>';
		wp_add_privacy_policy_content( 'Sitewire', wp_kses_post( $text ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		add_options_page( __( 'Sitewire', 'sitewire' ), __( 'Sitewire', 'sitewire' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Settings API registration (handles the nonce for the settings form).
	 */
	public static function register_setting() {
		register_setting(
			'sitewire',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * CSS and JS for our screen only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'sitewire-admin', SITEWIRE_URL . 'assets/admin.css', array(), SITEWIRE_VERSION );
		wp_enqueue_script( 'sitewire-admin', SITEWIRE_URL . 'assets/admin.js', array(), SITEWIRE_VERSION, true );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'sitewire' ) . '</a>' );
		return $links;
	}

	/**
	 * Screen URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra args.
	 * @return string
	 */
	private static function url( $tab = 'connect', array $args = array() ) {
		$base = array(
			'page' => self::SLUG,
			'tab'  => $tab,
		);
		return add_query_arg( array_merge( $base, $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Disconnect a client.
	 */
	public static function revoke() {
		$client_id = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		check_admin_referer( 'sitewire_revoke_' . $client_id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sitewire' ) );
		}
		Store::delete_client( $client_id );
		wp_safe_redirect( self::url( 'connections', array( 'revoked' => 1 ) ) );
		exit;
	}

	/**
	 * Empty the activity log.
	 */
	public static function clear_log() {
		check_admin_referer( 'sitewire_clear_log' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sitewire' ) );
		}
		Audit_Log::clear();
		wp_safe_redirect( self::url( 'activity', array( 'cleared' => 1 ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'connect'     => __( 'Connect', 'sitewire' ),
			'abilities'   => __( 'Abilities & safety', 'sitewire' ),
			'connections' => __( 'Connections', 'sitewire' ),
			'activity'    => __( 'Activity log', 'sitewire' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connect'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'connect';
		?>
		<div class="wrap sitewire">
			<h1><?php esc_html_e( 'Sitewire', 'sitewire' ); ?> <span class="sw-version"><?php echo esc_html( SITEWIRE_VERSION ); ?></span></h1>
			<p class="sw-intro"><?php esc_html_e( 'Sitewire turns this site into an MCP server, so AI assistants like Claude, ChatGPT and Codex can read and manage it. Everything they do is limited by your WordPress role and the switches on this screen, and every action is logged.', 'sitewire' ); ?></p>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="sw-panel">
				<?php
				switch ( $tab ) {
					case 'abilities':
						self::tab_abilities();
						break;
					case 'connections':
						self::tab_connections();
						break;
					case 'activity':
						self::tab_activity();
						break;
					default:
						self::tab_connect();
				}
				?>
			</div>
			<p class="sw-credit">
				<?php
				printf(
					/* translators: %s: link to the Smart Leading Solutions LLC website */
					esc_html__( 'Sitewire is made by %s.', 'sitewire' ),
					'<a href="https://smartleading.net/" target="_blank" rel="noopener">Smart Leading Solutions LLC</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * A copyable code line.
	 *
	 * @param string $text Text.
	 */
	private static function copy_box( $text ) {
		?>
		<div class="sw-copy<?php echo false !== strpos( $text, "\n" ) ? ' sw-copy-multi' : ''; ?>">
			<code><?php echo esc_html( $text ); ?></code>
			<button type="button" class="button sw-copy-btn" data-copy="<?php echo esc_attr( $text ); ?>"><?php esc_html_e( 'Copy', 'sitewire' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Health checks shown on the Connect tab.
	 *
	 * @return array[] [ ok (true, false, or null for "note"), label, help ]
	 */
	private static function checks() {
		$at_root = '' === trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		return array(
			array( Plugin::has_abilities_api(), __( 'WordPress Abilities API (WordPress 6.9 or newer)', 'sitewire' ), __( 'Update WordPress to 6.9 or newer.', 'sitewire' ) ),
			array( class_exists( 'WP\\MCP\\Core\\McpAdapter' ), __( 'MCP Adapter library loaded', 'sitewire' ) . ( defined( 'WP_MCP_VERSION' ) ? ' (' . WP_MCP_VERSION . ')' : '' ), __( 'Install Sitewire from a release ZIP, which includes it.', 'sitewire' ) ),
			array( '' !== (string) get_option( 'permalink_structure' ), __( 'Pretty permalinks are on', 'sitewire' ), __( 'Go to Settings → Permalinks and choose any option except "Plain".', 'sitewire' ) ),
			array( 0 === strpos( home_url(), 'https://' ), __( 'Site uses HTTPS', 'sitewire' ), __( 'Claude and ChatGPT only connect to https:// addresses.', 'sitewire' ) ),
			array( $at_root ? true : null, __( 'Site is at the domain root', 'sitewire' ), __( 'Sites in a sub-folder work, but some AI apps cannot find the sign-in pages by themselves. If connecting fails, use an Application Password instead.', 'sitewire' ) ),
		);
	}

	/**
	 * Connect tab.
	 */
	private static function tab_connect() {
		$url   = untrailingslashit( Mcp_Server::endpoint_url() );
		$tools = untrailingslashit( Mcp_Server::endpoint_url( 'tools' ) );
		$slug  = sanitize_title( get_bloginfo( 'name' ) );
		$slug  = '' !== $slug ? $slug : 'sitewire';
		?>
		<h2><?php esc_html_e( 'Your MCP server addresses', 'sitewire' ); ?></h2>
		<p><?php esc_html_e( 'Both addresses give the same abilities and use the same sign-in. They only show the tools differently. Pick the one recommended for your app.', 'sitewire' ); ?></p>
		<h3 class="sw-addr-title"><?php esc_html_e( 'Main address: for Claude and Claude Code', 'sitewire' ); ?></h3>
		<?php self::copy_box( $url ); ?>
		<p class="description"><?php esc_html_e( 'Shows 3 tools (discover, get info, run). The AI app looks up the abilities it needs. Keeps the tool list short.', 'sitewire' ); ?></p>
		<h3 class="sw-addr-title"><?php esc_html_e( 'Tools address: for ChatGPT and Codex', 'sitewire' ); ?></h3>
		<?php self::copy_box( $tools ); ?>
		<p class="description"><?php esc_html_e( 'Shows every ability as its own tool, marked "read-only" or "makes changes". ChatGPT then asks you to confirm only the tools that change something.', 'sitewire' ); ?></p>

		<table class="sw-checks">
			<?php foreach ( self::checks() as $check ) : ?>
				<tr>
					<td class="sw-check-icon">
						<?php if ( true === $check[0] ) : ?>
							<span class="sw-ok" aria-label="<?php esc_attr_e( 'OK', 'sitewire' ); ?>">&#10003;</span>
						<?php elseif ( null === $check[0] ) : ?>
							<span class="sw-info" aria-label="<?php esc_attr_e( 'Note', 'sitewire' ); ?>">i</span>
						<?php else : ?>
							<span class="sw-bad" aria-label="<?php esc_attr_e( 'Problem', 'sitewire' ); ?>">&#10005;</span>
						<?php endif; ?>
					</td>
					<td>
						<?php echo esc_html( $check[1] ); ?>
						<?php if ( true !== $check[0] ) : ?>
							<br><span class="description"><?php echo esc_html( $check[2] ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		<div class="sw-cards">
			<div class="sw-card">
				<h3><?php esc_html_e( 'Claude (claude.ai and Claude Desktop)', 'sitewire' ); ?></h3>
				<ol>
					<li><?php esc_html_e( 'Open Settings → Connectors and click "Add custom connector".', 'sitewire' ); ?></li>
					<li><?php esc_html_e( 'Give it a name and paste the main address. Leave the advanced OAuth fields empty.', 'sitewire' ); ?></li>
					<li><?php esc_html_e( 'Click Add, then Connect. Log in to WordPress if asked and click Approve.', 'sitewire' ); ?></li>
				</ol>
				<p class="description"><?php esc_html_e( 'On Team and Enterprise plans an owner may need to add the connector first.', 'sitewire' ); ?></p>
			</div>
			<div class="sw-card">
				<h3><?php esc_html_e( 'Claude Code (terminal)', 'sitewire' ); ?></h3>
				<p><?php esc_html_e( 'Run this once, then type /mcp inside Claude Code and choose Authenticate:', 'sitewire' ); ?></p>
				<?php self::copy_box( 'claude mcp add --transport http ' . $slug . ' ' . $url ); ?>
			</div>
			<div class="sw-card">
				<h3><?php esc_html_e( 'ChatGPT (chatgpt.com)', 'sitewire' ); ?></h3>
				<ol>
					<li>
						<?php
						printf(
							/* translators: %s: link to ChatGPT plugins */
							esc_html__( 'Open %s, click the + button and choose "Add custom MCP server".', 'sitewire' ),
							'<a href="https://chatgpt.com/plugins" target="_blank" rel="noopener">chatgpt.com/plugins</a>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'Give it a name. As Server URL, paste the tools address. Choose OAuth for authentication and leave the client ID and secret empty.', 'sitewire' ); ?></li>
					<li><?php esc_html_e( 'Accept the warning and click "Create as a plugin". Log in to WordPress when asked and click Approve.', 'sitewire' ); ?></li>
					<li><?php esc_html_e( 'In a chat, type @ and pick your site.', 'sitewire' ); ?></li>
				</ol>
				<p class="description"><?php esc_html_e( 'Use ChatGPT on the web to add it. If you do not see the + button, turn on Developer mode in ChatGPT settings (Apps → Advanced settings). On Business and Enterprise plans an admin may need to allow custom MCP servers first.', 'sitewire' ); ?></p>
			</div>
			<div class="sw-card">
				<h3><?php esc_html_e( 'Codex (CLI, app and IDE extension)', 'sitewire' ); ?></h3>
				<p><?php esc_html_e( 'Run these in a terminal. The second one opens your browser: log in to WordPress and click Approve.', 'sitewire' ); ?></p>
				<?php self::copy_box( 'codex mcp add ' . $slug . ' --url ' . $tools ); ?>
				<?php self::copy_box( 'codex mcp login ' . $slug ); ?>
				<p class="description"><?php esc_html_e( 'The Codex app and IDE extension read the same settings file (~/.codex/config.toml), so this sets up all of them. Type /mcp in Codex to check the connection.', 'sitewire' ); ?></p>
			</div>
			<div class="sw-card">
				<h3><?php esc_html_e( 'Other apps: Application Password', 'sitewire' ); ?></h3>
				<ol>
					<li>
						<?php
						printf(
							/* translators: %s: link to the profile screen */
							esc_html__( 'Create an Application Password in %s.', 'sitewire' ),
							'<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Users → Profile', 'sitewire' ) . '</a>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'Make the header value in a Mac or Linux terminal:', 'sitewire' ); ?></li>
				</ol>
				<?php self::copy_box( "printf '%s' 'USERNAME:APP PASSWORD' | base64" ); ?>
				<p><?php esc_html_e( 'Then send the header "Authorization: Basic RESULT". For Claude Code:', 'sitewire' ); ?></p>
				<?php self::copy_box( 'claude mcp add --transport http ' . $slug . ' ' . $url . ' --header "Authorization: Basic RESULT"' ); ?>
				<p><?php esc_html_e( 'For Codex, add this to ~/.codex/config.toml instead of using codex mcp login:', 'sitewire' ); ?></p>
				<?php self::copy_box( '[mcp_servers.' . $slug . "]\nurl = \"" . $tools . "\"\nhttp_headers = { \"Authorization\" = \"Basic RESULT\" }" ); ?>
			</div>
		</div>
		<p class="description">
			<?php
			printf(
				/* translators: %s: URL */
				esc_html__( 'Sign-in discovery document: %s', 'sitewire' ),
				'<a href="' . esc_url( Discovery::protected_resource_url() ) . '" target="_blank" rel="noopener">' . esc_html( Discovery::protected_resource_url() ) . '</a>'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Abilities tab (the settings form).
	 */
	private static function tab_abilities() {
		$settings = Settings::all();
		$catalog  = Registry::catalog();
		$name     = Settings::OPTION;
		$risk     = array(
			'low'      => __( 'Low risk', 'sitewire' ),
			'medium'   => __( 'Medium risk', 'sitewire' ),
			'high'     => __( 'High risk', 'sitewire' ),
			'critical' => __( 'Critical', 'sitewire' ),
		);
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'sitewire' ); ?>
			<h2><?php esc_html_e( 'Ability groups', 'sitewire' ); ?></h2>
			<p><?php esc_html_e( 'Switch off anything you do not need. AI apps only see the abilities of groups that are on, and each ability still checks your WordPress role.', 'sitewire' ); ?></p>
			<div class="sw-groups">
				<?php foreach ( Settings::groups() as $key => $group ) : ?>
					<?php
					$blocked = '';
					if ( 'code' === $key && ! Settings::code_allowed_by_config() ) {
						$blocked = __( 'Blocked by wp-config.php (DISALLOW_FILE_MODS or SITEWIRE_DISABLE_CODE).', 'sitewire' );
					} elseif ( 'seo' === $key && ! defined( 'WPSEO_VERSION' ) ) {
						$blocked = __( 'Yoast SEO is not active, so these abilities are hidden.', 'sitewire' );
					}
					?>
					<label class="sw-group sw-risk-<?php echo esc_attr( $group['risk'] ); ?>">
						<input type="checkbox" name="<?php echo esc_attr( $name . '[groups][' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $settings['groups'][ $key ] ) ); ?>>
						<span class="sw-group-body">
							<strong><?php echo esc_html( $group['label'] ); ?></strong>
							<span class="sw-badge"><?php echo esc_html( $risk[ $group['risk'] ] ); ?></span>
							<span class="sw-desc"><?php echo esc_html( $group['description'] ); ?></span>
							<?php if ( $blocked ) : ?>
								<span class="sw-note"><?php echo esc_html( $blocked ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $catalog[ $key ] ) ) : ?>
								<span class="sw-abilities"><?php echo esc_html( implode( ', ', array_keys( $catalog[ $key ] ) ) ); ?></span>
							<?php endif; ?>
						</span>
					</label>
				<?php endforeach; ?>
			</div>

			<h2><?php esc_html_e( 'Safety', 'sitewire' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Read-only mode', 'sitewire' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[read_only]" value="1" <?php checked( $settings['read_only'] ); ?>> <?php esc_html_e( 'Only allow abilities that read. Nothing can be changed.', 'sitewire' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'New connections', 'sitewire' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_registration]" value="1" <?php checked( $settings['allow_registration'] ); ?>> <?php esc_html_e( 'Allow AI apps to register themselves (needed for "Add custom connector"). Each connection still needs your approval.', 'sitewire' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Client metadata documents', 'sitewire' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_cimd]" value="1" <?php checked( $settings['allow_cimd'] ); ?>> <?php esc_html_e( 'Let AI apps identify themselves with a web address (client ID metadata document).', 'sitewire' ); ?></label>
						<p class="description"><?php esc_html_e( 'Off by default. When on, and you approve a new app, Sitewire downloads that app\'s small public JSON file (for example https://chatgpt.com/oauth/client.json) to read its name and return address. No site data is sent. When off, apps register themselves instead and nothing is downloaded.', 'sitewire' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="sw-rate"><?php esc_html_e( 'Rate limit', 'sitewire' ); ?></label></th>
					<td><input id="sw-rate" type="number" min="0" max="10000" class="small-text" name="<?php echo esc_attr( $name ); ?>[rate_limit]" value="<?php echo esc_attr( $settings['rate_limit'] ); ?>"> <?php esc_html_e( 'MCP requests per minute per user (0 = no limit).', 'sitewire' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="sw-keep"><?php esc_html_e( 'Keep activity log for', 'sitewire' ); ?></label></th>
					<td><input id="sw-keep" type="number" min="1" max="365" class="small-text" name="<?php echo esc_attr( $name ); ?>[log_retention_days]" value="<?php echo esc_attr( $settings['log_retention_days'] ); ?>"> <?php esc_html_e( 'days', 'sitewire' ); ?></td>
				</tr>
				<?php if ( Settings::has_code_feature() ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Sandbox files', 'sitewire' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[sandbox_autoload]" value="1" <?php checked( $settings['sandbox_autoload'] ); ?>> <?php esc_html_e( 'Load PHP files from the sandbox on every page (only while "Run PHP code" is on).', 'sitewire' ); ?></label>
						<p class="description">
							<?php
							printf(
								/* translators: %s: folder path */
								esc_html__( 'Folder: %s. A file that crashes the site is switched off automatically. Emergency stop: add define( \'SITEWIRE_SAFE_MODE\', true ); to wp-config.php.', 'sitewire' ),
								'<code>' . esc_html( Sandbox::dir() ) . '</code>'
							);
							?>
						</p>
					</td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Shared MCP Adapter endpoint', 'sitewire' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_default_server]" value="1" <?php checked( $settings['allow_default_server'] ); ?>> <?php esc_html_e( 'Also allow /wp-json/mcp/mcp-adapter-default-server. Leave off so all AI access goes through Sitewire (with its rate limit).', 'sitewire' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Connections tab.
	 */
	private static function tab_connections() {
		$rows = Store::list_connections();
		if ( isset( $_GET['revoked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Disconnected. That app must be approved again to reconnect.', 'sitewire' ) . '</p></div>';
		}
		?>
		<h2><?php esc_html_e( 'Connected AI apps (OAuth)', 'sitewire' ); ?></h2>
		<?php if ( empty( $rows ) ) : ?>
			<p><?php esc_html_e( 'No apps yet. Use the Connect tab to add one.', 'sitewire' ); ?></p>
		<?php else : ?>
			<table class="widefat striped sw-table">
				<thead><tr>
					<th><?php esc_html_e( 'App', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Returns to', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Signed in as', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Registered', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Last used', 'sitewire' ); ?></th>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'sitewire' ); ?></span></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$hosts = array();
					foreach ( $row['redirect_uris'] as $uri ) {
						$host    = wp_parse_url( $uri, PHP_URL_HOST );
						$hosts[] = $host ? $host : (string) wp_parse_url( $uri, PHP_URL_SCHEME ) . '://';
					}
					$users = array();
					foreach ( $row['user_ids'] as $uid ) {
						$u       = get_userdata( $uid );
						$users[] = $u ? $u->user_login : '#' . $uid;
					}
					?>
					<tr>
						<td><strong><?php echo esc_html( $row['client_name'] ); ?></strong><br><code class="sw-small"><?php echo esc_html( $row['client_id'] ); ?></code></td>
						<td><?php echo esc_html( implode( ', ', array_unique( $hosts ) ) ); ?></td>
						<td>
							<?php if ( $users ) : ?>
								<?php echo esc_html( implode( ', ', $users ) ); ?>
							<?php else : ?>
								<em><?php esc_html_e( 'not approved', 'sitewire' ); ?></em>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( self::local_time( $row['created_at'] ) ); ?></td>
						<td><?php echo esc_html( $row['last_used_at'] ? self::local_time( $row['last_used_at'] ) : '—' ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sw-confirm" data-confirm="<?php esc_attr_e( 'Disconnect this app?', 'sitewire' ); ?>">
								<input type="hidden" name="action" value="sitewire_revoke">
								<input type="hidden" name="client_id" value="<?php echo esc_attr( $row['client_id'] ); ?>">
								<?php wp_nonce_field( 'sitewire_revoke_' . $row['client_id'] ); ?>
								<button class="button button-link-delete"><?php esc_html_e( 'Disconnect', 'sitewire' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Apps that register but are never approved are removed automatically after a day.', 'sitewire' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Application Passwords', 'sitewire' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %s: link */
				esc_html__( 'Apps that use an Application Password are managed on each user\'s profile. Revoke them in %s.', 'sitewire' ),
				'<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Users → Profile → Application Passwords', 'sitewire' ) . '</a>'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Activity log tab.
	 */
	private static function tab_activity() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( isset( $_GET['cleared'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Activity log cleared.', 'sitewire' ) . '</p></div>';
		}
		// phpcs:enable
		$per    = 50;
		$result = Audit_Log::query( $page, $per, $status );
		$pages  = max( 1, (int) ceil( $result['total'] / $per ) );
		?>
		<div class="sw-log-tools">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="hidden" name="tab" value="activity">
				<label class="screen-reader-text" for="sw-status"><?php esc_html_e( 'Result', 'sitewire' ); ?></label>
				<select id="sw-status" name="status">
					<option value=""><?php esc_html_e( 'All results', 'sitewire' ); ?></option>
					<?php foreach ( array( 'success', 'error', 'denied', 'dry-run' ) as $s ) : ?>
						<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $status, $s ); ?>><?php echo esc_html( $s ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button"><?php esc_html_e( 'Filter', 'sitewire' ); ?></button>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sw-confirm" data-confirm="<?php esc_attr_e( 'Delete the whole activity log?', 'sitewire' ); ?>">
				<input type="hidden" name="action" value="sitewire_clear_log">
				<?php wp_nonce_field( 'sitewire_clear_log' ); ?>
				<button class="button"><?php esc_html_e( 'Clear log', 'sitewire' ); ?></button>
			</form>
		</div>
		<?php if ( empty( $result['rows'] ) ) : ?>
			<p><?php esc_html_e( 'Nothing logged yet.', 'sitewire' ); ?></p>
		<?php else : ?>
			<table class="widefat striped sw-table">
				<thead><tr>
					<th><?php esc_html_e( 'When', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Who', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Ability', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Result', 'sitewire' ); ?></th>
					<th><?php esc_html_e( 'Details', 'sitewire' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<?php $u = get_userdata( (int) $row['user_id'] ); ?>
					<tr>
						<td><?php echo esc_html( self::local_time( $row['created_at'] ) ); ?></td>
						<td><?php echo esc_html( $u ? $u->user_login : '#' . $row['user_id'] ); ?><br><span class="sw-small"><?php echo esc_html( $row['client'] ); ?></span></td>
						<td><code><?php echo esc_html( $row['ability'] ); ?></code><br><span class="sw-small"><?php echo esc_html( $row['duration_ms'] ); ?> ms</span></td>
						<td><span class="sw-status sw-status-<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( $row['status'] ); ?></span></td>
						<td class="sw-details">
							<?php if ( '' !== $row['message'] ) : ?>
								<div><?php echo esc_html( $row['message'] ); ?></div>
							<?php endif; ?>
							<code class="sw-small"><?php echo esc_html( $row['input_summary'] ); ?></code>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<p class="sw-pager">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $page,
								'total'   => $pages,
							)
						)
					);
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * UTC database time in the site's time zone.
	 *
	 * @param string $utc UTC datetime.
	 * @return string
	 */
	private static function local_time( $utc ) {
		$ts = strtotime( $utc . ' UTC' );
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '';
	}
}
