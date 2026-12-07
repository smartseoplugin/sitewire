<?php
/**
 * Site and environment information.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

use Sitewire\Sandbox;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Site context ability.
 */
final class Site_Abilities extends Base {

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'get-site-info' => array(
				'label'       => 'Get site information',
				'description' => 'Start here. Returns WordPress and PHP versions, site URLs, active theme, plugins, post types, menus locations, the signed-in user and which Sitewire ability groups are on. Use it to understand the site before changing anything.',
				'readonly'    => true,
				'input'       => array(
					'include_plugins' => self::bool( 'Include the list of installed plugins (default true).' ),
				),
				'permission'  => static function () {
					return self::can( 'read' );
				},
				'execute'     => array( __CLASS__, 'site_info' ),
			),
		);
	}

	/**
	 * Build the site summary.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function site_info( array $input ) {
		global $wpdb, $wp_version;
		$theme = wp_get_theme();
		$user  = wp_get_current_user();

		$info = array(
			'site'        => array(
				'name'          => get_bloginfo( 'name' ),
				'description'   => get_bloginfo( 'description' ),
				'home_url'      => home_url(),
				'site_url'      => site_url(),
				'admin_url'     => admin_url(),
				'language'      => get_locale(),
				'timezone'      => wp_timezone_string(),
				'multisite'     => is_multisite(),
				'permalinks'    => (string) get_option( 'permalink_structure' ),
				'front_page'    => array(
					'show_on_front'  => get_option( 'show_on_front' ),
					'page_on_front'  => (int) get_option( 'page_on_front' ),
					'page_for_posts' => (int) get_option( 'page_for_posts' ),
				),
				'environment'   => wp_get_environment_type(),
				'search_engine' => '1' === (string) get_option( 'blog_public' ) ? 'visible' : 'discouraged',
			),
			'software'    => array(
				'wordpress' => $wp_version,
				'php'       => PHP_VERSION,
				'database'  => method_exists( $wpdb, 'db_server_info' ) ? $wpdb->db_server_info() : '',
				'server'    => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
				'memory'    => WP_MEMORY_LIMIT,
				'debug'     => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'sitewire'  => SITEWIRE_VERSION,
				'mcp_adapter' => defined( 'WP_MCP_VERSION' ) ? WP_MCP_VERSION : '',
			),
			'theme'       => array(
				'name'        => $theme->get( 'Name' ),
				'version'     => $theme->get( 'Version' ),
				'stylesheet'  => get_stylesheet(),
				'template'    => get_template(),
				'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
				'path'        => get_stylesheet_directory(),
				'menu_locations' => get_registered_nav_menus(),
			),
			'post_types'  => array_values(
				array_map(
					static function ( $type ) {
						return array(
							'name'         => $type->name,
							'label'        => $type->label,
							'hierarchical' => (bool) $type->hierarchical,
						);
					},
					get_post_types( array( 'show_ui' => true ), 'objects' )
				)
			),
			'current_user' => array(
				'id'           => (int) $user->ID,
				'login'        => $user->user_login,
				'display_name' => $user->display_name,
				'roles'        => array_values( (array) $user->roles ),
			),
			'sitewire'    => array(
				'enabled_groups' => array_keys( array_filter( Settings::get( 'groups', array() ) ) ),
				'read_only'      => (bool) Settings::get( 'read_only' ),
				'sandbox_folder' => Settings::group_enabled( 'code' ) ? Sandbox::dir() : null,
				'yoast_active'   => defined( 'WPSEO_VERSION' ),
				'paths'          => array(
					'wordpress_root' => ABSPATH,
					'wp_content'     => WP_CONTENT_DIR,
				),
			),
		);

		if ( false !== self::arg( $input, 'include_plugins', true ) && self::can( 'activate_plugins' ) === true ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = array();
			foreach ( get_plugins() as $file => $data ) {
				$plugins[] = array(
					'file'    => $file,
					'name'    => $data['Name'],
					'version' => $data['Version'],
					'active'  => is_plugin_active( $file ),
				);
			}
			$info['plugins'] = $plugins;
		}

		return $info;
	}
}
