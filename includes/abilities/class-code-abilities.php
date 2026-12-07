<?php
/**
 * Run PHP code and manage the sandbox. Administrators only; off by default.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

use Sitewire\Sandbox;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Code abilities.
 */
final class Code_Abilities extends Base {

	/**
	 * Only when the settings toggle is on and wp-config.php allows it.
	 *
	 * @return bool
	 */
	public static function available() {
		return Settings::code_allowed_by_config();
	}

	/**
	 * Administrators only (super admins on multisite).
	 *
	 * @return true|\WP_Error
	 */
	public static function permission() {
		if ( ! Settings::group_enabled( 'code' ) ) {
			return new \WP_Error( 'sitewire_code_off', '"Run PHP code" is switched off in Settings → Sitewire.' );
		}
		if ( is_multisite() ? ! is_super_admin() : ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'sitewire_forbidden', 'Only administrators can run PHP code.' );
		}
		return true;
	}

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		$perm = array( __CLASS__, 'permission' );
		return array(
			'execute-php'         => array(
				'label'       => 'Run PHP code',
				'description' => 'Run PHP code once inside WordPress (all WordPress functions are available). Returns what the code printed, its return value and any error. Use "return $value;" to send data back. For code that should run on every page, write a file in the sandbox with write-file instead.',
				'required'    => array( 'code' ),
				'destructive' => true,
				'input'       => array(
					'code' => self::str( 'PHP code, with or without the opening <?php tag.' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'execute_php' ),
			),
			'sandbox-status'      => array(
				'label'       => 'Sandbox status',
				'description' => 'Show the sandbox folder, its PHP files (on or off) and recent crashes. Sandbox PHP files load on every page like small plugins; a file that crashes the site is switched off automatically.',
				'readonly'    => true,
				'permission'  => $perm,
				'execute'     => array( Sandbox::class, 'status' ),
			),
			'sandbox-toggle-file' => array(
				'label'       => 'Switch a sandbox file on or off',
				'description' => 'Turn a sandbox PHP file on (load it on every page) or off (rename to .php.disabled).',
				'required'    => array( 'file', 'enabled' ),
				'idempotent'  => true,
				'input'       => array(
					'file'    => self::str( 'File name, e.g. my-snippet.php.' ),
					'enabled' => self::bool( 'true = on, false = off.' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'toggle' ),
			),
		);
	}

	/**
	 * Run code.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function execute_php( array $input ) {
		$code = (string) $input['code'];
		if ( self::is_dry_run( $input ) ) {
			try {
				token_get_all( "<?php\n" . preg_replace( '/^\s*<\?php\b/', '', $code ), TOKEN_PARSE );
			} catch ( \ParseError $e ) {
				return new \WP_Error( 'sitewire_php_syntax', 'PHP syntax error: ' . $e->getMessage() . ' on line ' . max( 1, $e->getLine() - 1 ) );
			}
			return self::dry_run( 'run ' . strlen( $code ) . ' bytes of PHP (syntax is OK)' );
		}
		$result = Sandbox::run_code( $code );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( null !== $result['error'] ) {
			return new \WP_Error( 'sitewire_php_error', $result['error'] . ( '' !== $result['output'] ? "\nOutput before the error:\n" . $result['output'] : '' ) );
		}
		return $result;
	}

	/**
	 * Toggle a sandbox file.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function toggle( array $input ) {
		$done = Sandbox::set_enabled( (string) $input['file'], (bool) $input['enabled'] );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return array( 'message' => basename( (string) $input['file'] ) . ' is now ' . ( $input['enabled'] ? 'on' : 'off' ) . '.' );
	}
}
