<?php
/**
 * Crash-safe sandbox for PHP written by AI clients.
 *
 * PHP files in wp-content/sitewire-sandbox/ load on every request (like small
 * plugins). If one of them crashes the site, Sitewire renames it to
 * "*.php.disabled" so the next page load works again.
 *
 * Emergency switch: add define( 'SITEWIRE_SAFE_MODE', true ); to wp-config.php
 * and no sandbox file is loaded.
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Sandbox folder, loader and crash recovery.
 */
final class Sandbox {

	const CRASH_OPTION = 'sitewire_sandbox_crashes';
	const FATAL_TYPES  = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

	/**
	 * File being loaded right now (for crash attribution).
	 *
	 * @var string|null
	 */
	private static $current = null;

	/**
	 * Temporary file used by the execute-php ability.
	 *
	 * @var string|null
	 */
	private static $runtime_file = null;

	/**
	 * Is the shutdown guard registered?
	 *
	 * @var bool
	 */
	private static $guarded = false;

	/**
	 * Sandbox folder path (no trailing slash).
	 *
	 * @return string
	 */
	public static function dir() {
		/**
		 * Filters the sandbox folder path.
		 *
		 * @param string $dir Absolute path without trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'sitewire_sandbox_dir', WP_CONTENT_DIR . '/sitewire-sandbox' ) );
	}

	/**
	 * Folder for one-off code runs.
	 *
	 * @return string
	 */
	private static function runtime_dir() {
		return self::dir() . '/.runtime';
	}

	/**
	 * Is safe mode on (no sandbox files load)?
	 *
	 * @return bool
	 */
	public static function safe_mode() {
		return defined( 'SITEWIRE_SAFE_MODE' ) && SITEWIRE_SAFE_MODE;
	}

	/**
	 * Hook the loader.
	 */
	public static function boot() {
		add_action( 'plugins_loaded', array( __CLASS__, 'load_files' ), 1 );
	}

	/**
	 * Create the folder with files that block direct web access.
	 *
	 * @return bool
	 */
	public static function ensure_dir() {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir . '/.runtime' ) ) {
			return false;
		}
		$files = array(
			'index.php'          => "<?php\n// Silence is golden.\n",
			'.runtime/index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess'          => "# Sitewire: block direct web access to sandbox files.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'web.config'         => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			'README.txt'         => "Sitewire sandbox.\nPHP files in this folder load on every request when 'Run PHP code' is on.\nIf a file crashes the site it is renamed to *.php.disabled automatically.\nEmergency stop: add define( 'SITEWIRE_SAFE_MODE', true ); to wp-config.php.\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return true;
	}

	/**
	 * Load enabled sandbox files, one at a time, with crash protection.
	 */
	public static function load_files() {
		if ( self::safe_mode() || ! Settings::group_enabled( 'code' ) || ! Settings::get( 'sandbox_autoload', true ) ) {
			return;
		}
		$files = glob( self::dir() . '/*.php' );
		if ( empty( $files ) ) {
			return;
		}
		sort( $files );
		self::guard();
		foreach ( $files as $file ) {
			if ( 'index.php' === basename( $file ) ) {
				continue;
			}
			self::$current = $file;
			try {
				include_once $file;
			} catch ( \Throwable $e ) {
				self::disable( $file, get_class( $e ) . ': ' . $e->getMessage() . ' (line ' . $e->getLine() . ')' );
			}
			self::$current = null;
		}
	}

	/**
	 * Register the shutdown handler once.
	 */
	private static function guard() {
		if ( ! self::$guarded ) {
			register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
			self::$guarded = true;
		}
	}

	/**
	 * After a fatal error, switch off the sandbox file that caused it.
	 */
	public static function on_shutdown() {
		if ( self::$runtime_file && file_exists( self::$runtime_file ) ) {
			wp_delete_file( self::$runtime_file );
		}

		$error = error_get_last();
		if ( ! $error || ! in_array( $error['type'], self::FATAL_TYPES, true ) ) {
			return;
		}

		$culprit = null;
		if ( self::$current ) {
			$culprit = self::$current;
		} elseif ( isset( $error['file'] ) && self::is_sandbox_file( $error['file'] ) && 0 !== strpos( wp_normalize_path( $error['file'] ), wp_normalize_path( self::runtime_dir() ) ) ) {
			$culprit = $error['file'];
		}

		if ( $culprit ) {
			self::disable( $culprit, $error['message'] . ' (line ' . $error['line'] . ')' );
		}
	}

	/**
	 * Is the path inside the sandbox folder?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_sandbox_file( $path ) {
		$path = wp_normalize_path( $path );
		$real = realpath( self::dir() );
		foreach ( array( self::dir(), $real ? $real : '' ) as $dir ) {
			if ( '' !== $dir && 0 === strpos( $path, trailingslashit( wp_normalize_path( $dir ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Rename a broken file to *.disabled and remember why (last 10 crashes).
	 *
	 * @param string $file   File path.
	 * @param string $reason Error message.
	 */
	public static function disable( $file, $reason ) {
		if ( file_exists( $file ) ) {
			rename( $file, $file . '.disabled' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		}
		$crashes = get_option( self::CRASH_OPTION, array() );
		$crashes = is_array( $crashes ) ? $crashes : array();
		array_unshift(
			$crashes,
			array(
				'file'   => basename( $file ),
				'reason' => substr( (string) $reason, 0, 300 ),
				'time'   => gmdate( 'c' ),
			)
		);
		update_option( self::CRASH_OPTION, array_slice( $crashes, 0, 10 ), false );
	}

	/**
	 * Sandbox files and their state.
	 *
	 * @return array
	 */
	public static function status() {
		$files = array();
		$paths = array_merge( (array) glob( self::dir() . '/*.php' ), (array) glob( self::dir() . '/*.php.disabled' ) );
		foreach ( array_filter( $paths ) as $path ) {
			$name = basename( $path );
			if ( 'index.php' === $name ) {
				continue;
			}
			$files[] = array(
				'file'     => $name,
				'enabled'  => '.php' === substr( $name, -4 ),
				'size'     => (int) filesize( $path ),
				'modified' => gmdate( 'c', (int) filemtime( $path ) ),
			);
		}
		$crashes = get_option( self::CRASH_OPTION, array() );
		return array(
			'folder'          => self::dir(),
			'safe_mode'       => self::safe_mode(),
			'autoload'        => (bool) Settings::get( 'sandbox_autoload', true ),
			'files'           => $files,
			'recent_crashes'  => is_array( $crashes ) ? $crashes : array(),
			'how_to_recover'  => "Broken files are renamed to *.php.disabled automatically. Emergency stop: define( 'SITEWIRE_SAFE_MODE', true ); in wp-config.php.",
		);
	}

	/**
	 * Turn one sandbox file on or off.
	 *
	 * @param string $name    File name (no folders).
	 * @param bool   $enabled On or off.
	 * @return true|\WP_Error
	 */
	public static function set_enabled( $name, $enabled ) {
		$name = basename( (string) $name );
		$name = preg_replace( '/\.disabled$/', '', $name );
		if ( ! preg_match( '/^[A-Za-z0-9._-]+\.php$/', $name ) || 'index.php' === $name ) {
			return new \WP_Error( 'sitewire_bad_name', 'Give a sandbox file name such as my-snippet.php.' );
		}
		$on  = self::dir() . '/' . $name;
		$off = $on . '.disabled';
		if ( $enabled && file_exists( $off ) ) {
			if ( ! rename( $off, $on ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				return new \WP_Error( 'sitewire_rename_failed', 'Could not enable the file.' );
			}
			return true;
		}
		if ( ! $enabled && file_exists( $on ) ) {
			if ( ! rename( $on, $off ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				return new \WP_Error( 'sitewire_rename_failed', 'Could not disable the file.' );
			}
			return true;
		}
		if ( file_exists( $enabled ? $on : $off ) ) {
			return true;
		}
		return new \WP_Error( 'sitewire_not_found', 'No such sandbox file.' );
	}

	/**
	 * Add a "defined( 'ABSPATH' ) || exit;" line to PHP code that lacks one, so the
	 * file does nothing when opened directly in a browser.
	 *
	 * @param string $code PHP file content.
	 * @return string
	 */
	public static function add_direct_access_guard( $code ) {
		if ( preg_match( "/defined\s*\(\s*['\"]ABSPATH['\"]\s*\)/", substr( $code, 0, 2000 ) ) ) {
			return $code;
		}
		if ( ! preg_match( '/^<\?php\b/', $code ) || preg_match( '/^\s*namespace\s+[^;{]*\{/m', $code ) ) {
			return $code;
		}
		$guard = "defined( 'ABSPATH' ) || exit;\n";
		// Keep declare() and namespace statements first, as PHP requires.
		$pattern = '/^<\?php\s*((?:\/\*.*?\*\/\s*|\/\/[^\n]*\n\s*|#[^\n]*\n\s*)*)((?:declare\s*\([^)]*\)\s*;\s*)?(?:namespace\s+[A-Za-z0-9_\\\\]+\s*;\s*)?)/s';
		if ( preg_match( $pattern, $code, $m ) ) {
			$head = $m[0];
			return $head . ( '' === trim( $m[2] ) ? '' : "\n" ) . $guard . substr( $code, strlen( $head ) );
		}
		return $code;
	}

	/**
	 * Run PHP code once, inside WordPress, and capture output and return value.
	 *
	 * The code is written to a temporary file in the sandbox and included (no eval).
	 * The file is always removed afterwards, even after a fatal error.
	 *
	 * @param string $code PHP code, with or without the opening tag.
	 * @return array|\WP_Error
	 */
	public static function run_code( $code ) {
		if ( ! self::ensure_dir() ) {
			return new \WP_Error( 'sitewire_sandbox_unwritable', 'The sandbox folder is not writable: ' . self::dir() );
		}
		$code = ltrim( (string) $code );
		$code = preg_replace( '/^<\?php\b/', '', $code );
		$body = "<?php\ndefined( 'ABSPATH' ) || exit;\n" . $code . "\n";

		$file = self::runtime_dir() . '/run-' . wp_generate_password( 16, false ) . '.php';
		if ( false === file_put_contents( $file, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new \WP_Error( 'sitewire_sandbox_unwritable', 'Could not write the temporary file.' );
		}
		self::$runtime_file = $file;
		self::guard();

		$returned = null;
		$error    = null;
		$level    = ob_get_level();
		ob_start();
		try {
			$returned = ( static function ( $sitewire_file ) {
				return include $sitewire_file;
			} )( $file );
		} catch ( \Throwable $e ) {
			$error = get_class( $e ) . ': ' . $e->getMessage() . ' on line ' . max( 0, $e->getLine() - 2 );
		}
		$output = '';
		while ( ob_get_level() > $level ) {
			$output = ob_get_clean() . $output;
		}
		wp_delete_file( $file );
		self::$runtime_file = null;

		if ( 1 === $returned && ! preg_match( '/\breturn\b/', $code ) ) {
			$returned = null;
		}

		return array(
			'output'       => strlen( $output ) > 100000 ? substr( $output, 0, 100000 ) . "\n... (output cut at 100000 characters)" : $output,
			'return_value' => self::json_safe( $returned ),
			'error'        => $error,
		);
	}

	/**
	 * Make a value safe to send as JSON.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function json_safe( $value ) {
		if ( null === $value || is_scalar( $value ) ) {
			return $value;
		}
		$json = wp_json_encode( $value );
		if ( is_string( $json ) && strlen( $json ) < 200000 ) {
			return json_decode( $json, true );
		}
		return print_r( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
	}
}
