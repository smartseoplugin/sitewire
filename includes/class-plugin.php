<?php
/**
 * Main plugin class: wires every part together.
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Boots Sitewire.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the single instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Hook everything up.
	 */
	private function boot() {
		Installer::maybe_upgrade();

		// Crash-safe sandbox loader runs as early as possible (not in the WordPress.org build).
		if ( Settings::has_code_feature() ) {
			Sandbox::boot();
		}

		// OAuth discovery documents (/.well-known/...) are answered before WordPress routing.
		OAuth\Discovery::boot();
		OAuth\Bearer_Auth::boot();
		OAuth\Rest_Routes::boot();
		OAuth\Consent::boot();

		Mcp_Server::boot();
		Rate_Limiter::boot();
		Audit_Log::boot();
		Abilities\Registry::boot();
		Abilities\Media_Abilities::boot_upload_route();

		if ( is_admin() ) {
			Admin\Settings_Page::boot();
		}

		add_action( Installer::CRON_HOOK, array( Installer::class, 'daily_cleanup' ) );
		add_action( 'plugins_loaded', array( $this, 'load_mcp_adapter' ), 5 );
	}

	/**
	 * Start the MCP Adapter (bundled copy or the stand-alone plugin).
	 */
	public function load_mcp_adapter() {
		if ( ! class_exists( 'WP\\MCP\\Core\\McpAdapter' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_adapter_notice' ) );
			return;
		}
		\WP\MCP\Core\McpAdapter::instance();
	}

	/**
	 * Notice shown when neither the bundled adapter nor the plugin is available.
	 */
	public function missing_adapter_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Sitewire cannot start its MCP server because the MCP Adapter library is missing. Install Sitewire from a release ZIP (it includes everything), or run "composer install" in the plugin folder.', 'sitewire' );
		echo '</p></div>';
	}

	/**
	 * Is the Abilities API available (WordPress 6.9+)?
	 *
	 * @return bool
	 */
	public static function has_abilities_api() {
		return function_exists( 'wp_register_ability' );
	}
}
