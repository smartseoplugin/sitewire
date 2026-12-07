<?php
/**
 * Decides which files the file abilities may touch.
 *
 * Rules:
 * - Only inside the WordPress folder (and wp-content, if it lives elsewhere).
 * - wp-admin, wp-includes and every wp-config.php are always blocked.
 * - Server config files (.htaccess, .user.ini, php.ini, web.config) cannot be written.
 * - PHP files can only be written inside the sandbox, and only when "Run PHP code" is on.
 * - Sitewire's own plugin folder cannot be written.
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Path checks for file abilities.
 */
final class Path_Guard {

	const PHP_EXT = '/\.(php\d?|phtml|phar|phps|pht|inc)$/i';

	/**
	 * Allowed root folders.
	 *
	 * @return string[]
	 */
	private static function roots() {
		$roots = array( self::real( ABSPATH ), self::real( WP_CONTENT_DIR ) );
		return array_values( array_unique( array_filter( $roots ) ) );
	}

	/**
	 * Normalised real path of an existing location.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function real( $path ) {
		$real = realpath( $path );
		return $real ? untrailingslashit( wp_normalize_path( $real ) ) : '';
	}

	/**
	 * Turn user input into a clean absolute path, without following "..".
	 *
	 * @param string $path Absolute, or relative to the WordPress folder.
	 * @return string|\WP_Error
	 */
	public static function resolve( $path ) {
		$path = trim( (string) $path );
		if ( '' === $path || false !== strpos( $path, "\0" ) ) {
			return new \WP_Error( 'sitewire_bad_path', 'Give a file path, for example wp-content/themes/my-theme/style.css.' );
		}
		$path = wp_normalize_path( $path );
		$root = self::real( ABSPATH );
		if ( ! path_is_absolute( $path ) ) {
			$path = $root . '/' . ltrim( $path, '/' );
		}

		// Collapse "." and ".." ourselves, so nothing can climb out.
		$parts = array();
		foreach ( explode( '/', $path ) as $i => $part ) {
			if ( '' === $part && 0 !== $i ) {
				continue;
			}
			if ( '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				return new \WP_Error( 'sitewire_bad_path', 'Paths with ".." are not allowed.' );
			}
			$parts[] = $part;
		}
		$path = implode( '/', $parts );

		// Resolve symlinks for the part of the path that exists.
		$existing = $path;
		$rest     = '';
		while ( '' !== $existing && ! file_exists( $existing ) ) {
			$rest     = '/' . basename( $existing ) . $rest;
			$parent   = dirname( $existing );
			$existing = $parent === $existing ? '' : $parent;
		}
		$real = '' !== $existing ? self::real( $existing ) : '';
		if ( '' === $real ) {
			return new \WP_Error( 'sitewire_bad_path', 'That path is outside the site.' );
		}
		return $real . $rest;
	}

	/**
	 * Is $path equal to or inside $dir?
	 *
	 * @param string $path Path.
	 * @param string $dir  Folder.
	 * @return bool
	 */
	private static function inside( $path, $dir ) {
		$dir = untrailingslashit( wp_normalize_path( $dir ) );
		return '' !== $dir && ( $path === $dir || 0 === strpos( $path, $dir . '/' ) );
	}

	/**
	 * Check a path for reading or listing.
	 *
	 * @param string $path Raw path.
	 * @return string|\WP_Error Absolute path.
	 */
	public static function check_read( $path ) {
		$abs = self::resolve( $path );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		$ok = false;
		foreach ( self::roots() as $root ) {
			if ( self::inside( $abs, $root ) ) {
				$ok = true;
			}
		}
		if ( ! $ok ) {
			return new \WP_Error( 'sitewire_outside', 'Only files inside the WordPress folder can be used.' );
		}
		$root = self::real( ABSPATH );
		foreach ( array( 'wp-admin', 'wp-includes' ) as $blocked ) {
			if ( self::inside( $abs, $root . '/' . $blocked ) ) {
				return new \WP_Error( 'sitewire_blocked', $blocked . ' is WordPress core and is blocked.' );
			}
		}
		if ( 'wp-config.php' === strtolower( basename( $abs ) ) ) {
			return new \WP_Error( 'sitewire_blocked', 'wp-config.php holds passwords and is always blocked.' );
		}
		return $abs;
	}

	/**
	 * Check a path for writing, editing or deleting.
	 *
	 * @param string $path Raw path.
	 * @return string|\WP_Error Absolute path.
	 */
	public static function check_write( $path ) {
		$abs = self::check_read( $path );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! Settings::file_writes_allowed_by_config() ) {
			return new \WP_Error( 'sitewire_file_mods_off', 'File changes are turned off on this site (DISALLOW_FILE_MODS in wp-config.php).' );
		}
		$name         = strtolower( basename( $abs ) );
		$has_sandbox  = Settings::has_code_feature();
		$server_files = in_array( $name, array( '.htaccess', '.user.ini', 'php.ini', 'web.config' ), true );
		$sandbox_own  = $has_sandbox && 'index.php' === $name && Sandbox::is_sandbox_file( $abs ) && ! Sandbox::is_sandbox_file( dirname( $abs ) );
		if ( $server_files || $sandbox_own ) {
			return new \WP_Error( 'sitewire_blocked', $name . ' controls the web server or WordPress itself and cannot be changed through Sitewire.' );
		}
		if ( self::inside( $abs, self::real( SITEWIRE_DIR ) ) ) {
			return new \WP_Error( 'sitewire_blocked', 'Sitewire\'s own files cannot be changed through Sitewire.' );
		}
		if ( $has_sandbox && false !== strpos( $abs, '/.runtime/' ) && Sandbox::is_sandbox_file( $abs ) ) {
			return new \WP_Error( 'sitewire_blocked', 'The sandbox .runtime folder is managed by Sitewire.' );
		}
		if ( preg_match( self::PHP_EXT, $name ) ) {
			if ( ! $has_sandbox ) {
				return new \WP_Error( 'sitewire_php_blocked', 'Sitewire cannot write PHP files: this version has no PHP sandbox.' );
			}
			if ( ! Sandbox::is_sandbox_file( $abs ) ) {
				return new \WP_Error( 'sitewire_php_outside_sandbox', 'PHP files can only be written in the sandbox folder: ' . Sandbox::dir() . ' (they load like small plugins, with crash protection).' );
			}
			if ( ! Settings::group_enabled( 'code' ) ) {
				return new \WP_Error( 'sitewire_code_off', 'Writing PHP needs "Run PHP code" to be switched on in Settings → Sitewire.' );
			}
		}
		return $abs;
	}

	/**
	 * Path relative to the WordPress folder, for friendly output.
	 *
	 * @param string $abs Absolute path.
	 * @return string
	 */
	public static function relative( $abs ) {
		$root = self::real( ABSPATH );
		return self::inside( $abs, $root ) ? ltrim( substr( $abs, strlen( $root ) ), '/' ) : $abs;
	}

	/**
	 * Is this path a PHP file?
	 *
	 * @param string $abs Path.
	 * @return bool
	 */
	public static function is_php( $abs ) {
		return (bool) preg_match( self::PHP_EXT, $abs );
	}
}
