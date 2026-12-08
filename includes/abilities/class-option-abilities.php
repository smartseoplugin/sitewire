<?php
/**
 * WordPress options, with protection for secrets and important settings.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Option abilities.
 */
final class Option_Abilities extends Base {

	/**
	 * Options that need confirm=true to change or delete.
	 *
	 * @return string[]
	 */
	private static function protected_options() {
		global $wpdb;
		$list = array( 'siteurl', 'home', 'active_plugins', 'template', 'stylesheet', 'default_role', 'users_can_register', 'admin_email', 'permalink_structure', 'cron', 'rewrite_rules', 'db_version', 'initial_db_version', 'WPLANG', 'blog_public', 'show_on_front', 'page_on_front', $wpdb->prefix . 'user_roles' );
		/**
		 * Filters options that need confirm=true before Sitewire changes them.
		 *
		 * @param string[] $list Option names.
		 */
		return (array) apply_filters( 'sitewire_protected_options', $list );
	}

	/**
	 * Is this option completely off limits (Sitewire's own settings)?
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private static function is_locked( $name ) {
		$name = strtolower( $name );
		foreach ( array( 'sitewire_', '_transient_sitewire_', '_transient_timeout_sitewire_', '_transient_sw_rl_', '_transient_timeout_sw_rl_' ) as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this option on the protected list (needs confirm=true)? Names are compared
	 * without case, because the database matches option names without case.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private static function is_protected( $name ) {
		return in_array( strtolower( $name ), array_map( 'strtolower', self::protected_options() ), true );
	}

	/**
	 * The option name from the input, trimmed the same way WordPress trims it
	 * when saving, so the checks and the write always see the same name.
	 *
	 * @param array $input Input.
	 * @return string
	 */
	private static function option_name( array $input ) {
		return isset( $input['name'] ) && is_scalar( $input['name'] ) ? trim( (string) $input['name'] ) : '';
	}

	/**
	 * Does the name look like a secret? Its value is hidden when read.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private static function is_secret( $name ) {
		return (bool) preg_match( '/(secret|passw|token|api_?key|private_?key|_salt$|_key$|license_key|auth_key|nonce_key|logged_in_key)/i', $name );
	}

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		$perm = static function () {
			return self::can( 'manage_options' );
		};
		return array(
			'list-options'  => array(
				'label'       => 'List options',
				'description' => 'Find option names (with size and autoload flag), optionally by a search word. Does not return values; use get-option.',
				'readonly'    => true,
				'input'       => array(
					'search' => self::str( 'Part of the option name, e.g. "woocommerce".' ),
					'limit'  => self::int( 'Max results, 1-200. Default 100.', array( 'minimum' => 1, 'maximum' => 200 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'list_options' ),
			),
			'get-option'    => array(
				'label'       => 'Get an option',
				'description' => 'Read one option value. Values of secret-looking options (keys, passwords, tokens) are hidden.',
				'readonly'    => true,
				'required'    => array( 'name' ),
				'input'       => array( 'name' => self::str( 'Option name.' ) ),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'get_option' ),
			),
			'update-option' => array(
				'label'       => 'Update an option',
				'description' => 'Set an option value. Important options (siteurl, home, active_plugins, template, user roles...) need confirm=true. Use dry_run=true to see the current and new value first.',
				'required'    => array( 'name', 'value' ),
				'destructive' => true,
				'idempotent'  => true,
				'input'       => array(
					'name'     => self::str( 'Option name.' ),
					'value'    => self::any( 'New value (string, number, boolean, array or object).' ),
					'autoload' => self::bool( 'Load on every page (only used when the option is new).' ),
					'confirm'  => self::bool( 'Required for important options.' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'update_option' ),
			),
			'delete-option' => array(
				'label'       => 'Delete an option',
				'description' => 'Delete an option. Important options need confirm=true. Use dry_run=true first.',
				'required'    => array( 'name' ),
				'destructive' => true,
				'input'       => array(
					'name'    => self::str( 'Option name.' ),
					'confirm' => self::bool( 'Required for important options.' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'delete_option' ),
			),
		);
	}

	/**
	 * List option names.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_options( array $input ) {
		global $wpdb;
		$limit  = min( 200, max( 1, (int) self::arg( $input, 'limit', 100 ) ) );
		$search = (string) self::arg( $input, 'search', '' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( '' !== $search ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS size, autoload FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT %d", '%' . $wpdb->esc_like( $search ) . '%', $wpdb->esc_like( '_transient' ) . '%', $limit ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS size, autoload FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT %d", $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', $limit ), ARRAY_A );
		}
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'name'      => $row['option_name'],
				'size'      => (int) $row['size'],
				'autoload'  => $row['autoload'],
				'protected' => self::is_protected( $row['option_name'] ) || self::is_locked( $row['option_name'] ),
			);
		}
		return array( 'options' => $out );
	}

	/**
	 * Read an option.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_option( array $input ) {
		$name = self::option_name( $input );
		if ( self::is_locked( $name ) ) {
			return new \WP_Error( 'sitewire_locked', 'Sitewire settings can only be changed in WP Admin → Settings → Sitewire.' );
		}
		$sentinel = '__sitewire_missing__';
		$value    = get_option( $name, $sentinel );
		if ( $sentinel === $value ) {
			return new \WP_Error( 'sitewire_not_found', 'No option with that name.' );
		}
		if ( self::is_secret( $name ) ) {
			return array(
				'name'   => $name,
				'value'  => '[hidden: looks like a secret]',
				'hidden' => true,
			);
		}
		return array(
			'name'      => $name,
			'value'     => $value,
			'protected' => self::is_protected( $name ),
		);
	}

	/**
	 * Shared checks for update/delete.
	 *
	 * @param array $input Input.
	 * @return true|\WP_Error
	 */
	private static function check_writable( array $input ) {
		$name = self::option_name( $input );
		if ( '' === $name ) {
			return new \WP_Error( 'sitewire_bad_name', 'Send an option name.' );
		}
		if ( self::is_locked( $name ) ) {
			return new \WP_Error( 'sitewire_locked', 'Sitewire settings can only be changed in WP Admin → Settings → Sitewire.' );
		}
		if ( self::is_protected( $name ) && empty( $input['confirm'] ) && ! self::is_dry_run( $input ) ) {
			return new \WP_Error( 'sitewire_confirm_needed', 'This is an important option. Check with dry_run=true, then repeat with confirm=true.' );
		}
		return true;
	}

	/**
	 * Update an option.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function update_option( array $input ) {
		$ok = self::check_writable( $input );
		if ( true !== $ok ) {
			return $ok;
		}
		$name = self::option_name( $input );
		$old  = get_option( $name, null );
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run(
				'set option "' . $name . '"',
				array(
					'current_value' => self::is_secret( $name ) ? '[hidden]' : $old,
					'new_value'     => $input['value'],
				)
			);
		}
		$autoload = array_key_exists( 'autoload', $input ) ? (bool) $input['autoload'] : null;
		$changed  = update_option( $name, $input['value'], $autoload );
		return array(
			'message' => $changed ? 'Option "' . $name . '" updated.' : 'Option "' . $name . '" already had this value.',
			'changed' => (bool) $changed,
		);
	}

	/**
	 * Delete an option.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function delete_option( array $input ) {
		$ok = self::check_writable( $input );
		if ( true !== $ok ) {
			return $ok;
		}
		$name = self::option_name( $input );
		if ( null === get_option( $name, null ) ) {
			return new \WP_Error( 'sitewire_not_found', 'No option with that name.' );
		}
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( 'delete option "' . $name . '"' );
		}
		delete_option( $name );
		return array( 'message' => 'Option "' . $name . '" deleted.' );
	}
}
