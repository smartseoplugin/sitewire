<?php
/**
 * Plugin Name:       Sitewire
 * Plugin URI:        https://github.com/smartseoplugin/sitewire
 * Description:       Turns your WordPress site into an MCP server, so AI assistants like Claude, ChatGPT and Codex can read and manage it safely. Built on the WordPress Abilities API and the official MCP Adapter.
 * Version:           0.3.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Smart Leading Solutions LLC
 * Author URI:        https://smartleading.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sitewire
 *
 * @package Sitewire
 */

defined( 'ABSPATH' ) || exit;

define( 'SITEWIRE_VERSION', '0.3.0' );
define( 'SITEWIRE_FILE', __FILE__ );
define( 'SITEWIRE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SITEWIRE_URL', plugin_dir_url( __FILE__ ) );

/*
 * Our own classes: Sitewire\OAuth\Token_Store => includes/oauth/class-token-store.php
 */
spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Sitewire\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, strlen( 'Sitewire\\' ) ) );
		$class = array_pop( $parts );
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file  = SITEWIRE_DIR . 'includes/' . $dir . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/*
 * The official MCP Adapter. If the stand-alone "MCP Adapter" plugin is active it is
 * already loaded (it loads before us), otherwise we use the copy bundled in vendor/.
 */
if ( ! class_exists( 'WP\\MCP\\Core\\McpAdapter', false ) && is_readable( SITEWIRE_DIR . 'vendor/autoload_packages.php' ) ) {
	require_once SITEWIRE_DIR . 'vendor/autoload_packages.php';
}

register_activation_hook( __FILE__, array( 'Sitewire\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Sitewire\\Installer', 'deactivate' ) );

Sitewire\Plugin::instance();
