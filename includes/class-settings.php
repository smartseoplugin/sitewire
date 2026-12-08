<?php
/**
 * Plugin settings, stored in one small option row.
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Read and write Sitewire settings.
 */
final class Settings {

	const OPTION = 'sitewire_settings';

	/**
	 * Which groups are on for a new install (kept free of translations, so it is
	 * safe to read before WordPress loads translations).
	 */
	const DEFAULT_GROUPS = array(
		'site'    => true,
		'content' => true,
		'menus'   => true,
		'media'   => true,
		'seo'     => true,
		'options' => true,
		'files'   => true,
		'users'   => false,
		'code'    => false,
	);

	/**
	 * Cached settings for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Ability groups that can be switched on and off.
	 *
	 * @return array<string, array{label:string, description:string, risk:string}>
	 */
	public static function groups() {
		$groups = array(
			'site'    => array(
				'label'       => __( 'Site information', 'sitewire' ),
				'description' => __( 'Read WordPress, PHP, theme and plugin details so the AI understands your site.', 'sitewire' ),
				'risk'        => 'low',
			),
			'content' => array(
				'label'       => __( 'Posts and pages', 'sitewire' ),
				'description' => __( 'List, read, create, update and delete posts, pages and other post types.', 'sitewire' ),
				'risk'        => 'medium',
			),
			'menus'   => array(
				'label'       => __( 'Menus', 'sitewire' ),
				'description' => __( 'Read and change classic navigation menus and menu locations.', 'sitewire' ),
				'risk'        => 'medium',
			),
			'media'   => array(
				'label'       => __( 'Media uploads', 'sitewire' ),
				'description' => __( 'Create a short-lived, one-time link for uploading a file into the Media Library.', 'sitewire' ),
				'risk'        => 'medium',
			),
			'seo'     => array(
				'label'       => __( 'Yoast SEO', 'sitewire' ),
				'description' => __( 'Read and update Yoast SEO titles, descriptions and other SEO fields. Only works when Yoast SEO is active.', 'sitewire' ),
				'risk'        => 'medium',
			),
			'options' => array(
				'label'       => __( 'Site options', 'sitewire' ),
				'description' => __( 'Read and change WordPress options. Important options (site URL, active plugins, theme...) need an extra "confirm" flag. Secrets are hidden.', 'sitewire' ),
				'risk'        => 'high',
			),
			'files'   => array(
				'label'       => __( 'Files', 'sitewire' ),
				'description' => __( 'Read, list, write, edit and delete files. wp-admin, wp-includes and wp-config.php are always blocked. PHP files can only be written in the sandbox, and only when "Run PHP code" is on.', 'sitewire' ),
				'risk'        => 'high',
			),
			'users'   => array(
				'label'       => __( 'Users', 'sitewire' ),
				'description' => __( 'List, create, update and delete users. You can never change your own role or delete yourself through Sitewire.', 'sitewire' ),
				'risk'        => 'high',
			),
			'code'    => array(
				'label'       => __( 'Run PHP code (administrators only)', 'sitewire' ),
				'description' => __( 'Run PHP code on your site and write PHP files in the crash-safe sandbox folder. Very powerful: only turn this on if you trust every connected AI client.', 'sitewire' ),
				'risk'        => 'critical',
			),
		);

		// The WordPress.org build has no PHP sandbox: no "Run PHP code" group, and no PHP file writes.
		if ( ! self::has_code_feature() && isset( $groups['files'] ) ) {
			$groups['files']['description'] = __( 'Read, list, write, edit and delete files. wp-admin, wp-includes and wp-config.php are always blocked. PHP files can never be written.', 'sitewire' );
		}
		// Groups whose code is not in this build (the WordPress.org build has content tools only).
		foreach ( array_keys( $groups ) as $key ) {
			if ( ! self::group_available( $key ) ) {
				unset( $groups[ $key ] );
			}
		}
		return $groups;
	}

	/**
	 * Is the code for an ability group included in this build?
	 *
	 * @param string $group Group key.
	 * @return bool
	 */
	public static function group_available( $group ) {
		$classes = Abilities\Registry::GROUPS;
		if ( ! isset( $classes[ $group ] ) || ! class_exists( $classes[ $group ] ) ) {
			return false;
		}
		return 'code' !== $group || self::has_code_feature();
	}

	/**
	 * Does this copy of Sitewire include the PHP sandbox ("Run PHP code")?
	 * The GitHub build does; the WordPress.org build leaves those files out.
	 *
	 * @return bool
	 */
	public static function has_code_feature() {
		return class_exists( __NAMESPACE__ . '\\Sandbox' ) && class_exists( __NAMESPACE__ . '\\Abilities\\Code_Abilities' );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'groups'               => self::DEFAULT_GROUPS,
			'read_only'            => false,
			'allow_registration'   => true,
			'allow_cimd'           => false,
			'rate_limit'           => 120,
			'log_retention_days'   => 30,
			'sandbox_autoload'     => true,
			'allow_default_server' => false,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved    = get_option( self::OPTION, array() );
			$saved    = is_array( $saved ) ? $saved : array();
			$defaults = self::defaults();
			$merged   = array_merge( $defaults, $saved );

			$merged['groups'] = array_merge( $defaults['groups'], isset( $saved['groups'] ) && is_array( $saved['groups'] ) ? $saved['groups'] : array() );
			self::$cache      = $merged;
		}
		return self::$cache;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Is an ability group switched on?
	 *
	 * @param string $group Group key.
	 * @return bool
	 */
	public static function group_enabled( $group ) {
		if ( ! self::group_available( $group ) ) {
			return false;
		}
		$groups  = self::get( 'groups', array() );
		$enabled = ! empty( $groups[ $group ] );

		if ( 'code' === $group && $enabled ) {
			$enabled = self::code_allowed_by_config();
		}

		/**
		 * Filters whether a Sitewire ability group is enabled.
		 *
		 * @param bool   $enabled Enabled or not.
		 * @param string $group   Group key.
		 */
		return (bool) apply_filters( 'sitewire_group_enabled', $enabled, $group );
	}

	/**
	 * Code execution is never allowed when the site owner set DISALLOW_FILE_MODS
	 * or the SITEWIRE_DISABLE_CODE constant in wp-config.php.
	 *
	 * @return bool
	 */
	public static function code_allowed_by_config() {
		if ( ! self::has_code_feature() ) {
			return false;
		}
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return false;
		}
		if ( defined( 'SITEWIRE_DISABLE_CODE' ) && SITEWIRE_DISABLE_CODE ) {
			return false;
		}
		return true;
	}

	/**
	 * File writes are blocked when DISALLOW_FILE_MODS is set.
	 *
	 * @return bool
	 */
	public static function file_writes_allowed_by_config() {
		return ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
	}

	/**
	 * Clean user input from the settings form.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array( 'groups' => array() );

		foreach ( array_keys( self::DEFAULT_GROUPS ) as $key ) {
			$clean['groups'][ $key ] = ! empty( $input['groups'][ $key ] );
		}
		foreach ( array( 'read_only', 'allow_registration', 'allow_cimd', 'sandbox_autoload', 'allow_default_server' ) as $flag ) {
			$clean[ $flag ] = ! empty( $input[ $flag ] );
		}
		$clean['rate_limit']         = isset( $input['rate_limit'] ) ? max( 0, min( 10000, absint( $input['rate_limit'] ) ) ) : $defaults['rate_limit'];
		$clean['log_retention_days'] = isset( $input['log_retention_days'] ) ? max( 1, min( 365, absint( $input['log_retention_days'] ) ) ) : $defaults['log_retention_days'];

		self::$cache = null;
		return $clean;
	}

	/**
	 * Forget the per-request cache (after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Capability a user needs to connect an AI client and use the MCP endpoint.
	 *
	 * @return string
	 */
	public static function connect_capability() {
		/**
		 * Filters the capability needed to connect AI clients to Sitewire.
		 *
		 * @param string $capability Default 'manage_options' (administrators).
		 */
		return (string) apply_filters( 'sitewire_connect_capability', 'manage_options' );
	}
}
