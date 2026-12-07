<?php
/**
 * Audit log: one small row for every ability call (who, what, when, result).
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Writes and reads the audit log.
 */
final class Audit_Log {

	/**
	 * Keys whose values are never written to the log.
	 */
	const SECRET_KEYS = '/(pass(word)?|secret|token|api[_-]?key|private[_-]?key|authorization)/i';

	/**
	 * Hooks.
	 */
	public static function boot() {
		// Abilities from other plugins, run through the Sitewire endpoint.
		add_action( 'wp_after_execute_ability', array( __CLASS__, 'log_foreign_ability' ), 10, 3 );
	}

	/**
	 * Log a successful call to an ability that Sitewire does not own, when it ran
	 * through the Sitewire MCP endpoint. Sitewire's own abilities log themselves.
	 *
	 * @param string $name   Ability name.
	 * @param mixed  $input  Input.
	 * @param mixed  $result Result.
	 */
	public static function log_foreign_ability( $name, $input, $result ) {
		if ( 0 === strpos( $name, 'sitewire/' ) || 0 === strpos( $name, 'mcp-adapter/' ) ) {
			return;
		}
		if ( ! Mcp_Server::is_sitewire_request( '/mcp' ) ) {
			return;
		}
		unset( $result );
		self::record( $name, 'success', $input, '', 0, false );
	}

	/**
	 * Insert one log row.
	 *
	 * @param string $ability     Ability name.
	 * @param string $status      success|error|denied|dry-run.
	 * @param mixed  $input       Ability input (summarised, secrets removed).
	 * @param string $message     Short message.
	 * @param int    $duration_ms Duration.
	 * @param bool   $dry_run     Was it a dry run.
	 */
	public static function record( $ability, $status, $input, $message = '', $duration_ms = 0, $dry_run = false ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Installer::table( 'log' ),
			array(
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				'user_id'       => get_current_user_id(),
				'client'        => substr( self::client_label(), 0, 190 ),
				'ability'       => substr( (string) $ability, 0, 190 ),
				'status'        => substr( (string) $status, 0, 16 ),
				'dry_run'       => $dry_run ? 1 : 0,
				'duration_ms'   => max( 0, (int) $duration_ms ),
				'input_summary' => self::summarize( $input ),
				'message'       => substr( wp_strip_all_tags( (string) $message ), 0, 490 ),
				'ip'            => substr( Rate_Limiter::client_ip(), 0, 45 ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Describe who is calling: OAuth client, Application Password or other.
	 *
	 * @return string
	 */
	public static function client_label() {
		$client = OAuth\Bearer_Auth::current_client_name();
		if ( '' !== $client ) {
			return 'OAuth: ' . $client;
		}
		if ( function_exists( 'rest_get_authenticated_app_password' ) ) {
			$uuid = rest_get_authenticated_app_password();
			if ( $uuid && class_exists( 'WP_Application_Passwords' ) ) {
				$item = \WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid );
				return 'App password: ' . ( isset( $item['name'] ) ? $item['name'] : $uuid );
			}
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'WP-CLI';
		}
		return is_user_logged_in() ? 'Browser session' : 'Anonymous';
	}

	/**
	 * Turn the input into a short, secret-free JSON string (max ~1000 characters).
	 *
	 * @param mixed $input Input.
	 * @return string
	 */
	public static function summarize( $input ) {
		$json = wp_json_encode( self::shrink( $input, 0 ) );
		if ( ! is_string( $json ) ) {
			return '';
		}
		return strlen( $json ) > 1000 ? substr( $json, 0, 997 ) . '...' : $json;
	}

	/**
	 * Shorten long strings and hide secrets.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Depth.
	 * @return mixed
	 */
	private static function shrink( $value, $depth ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			if ( $depth > 3 ) {
				return '[...]';
			}
			$out = array();
			$i   = 0;
			foreach ( (array) $value as $key => $item ) {
				if ( ++$i > 20 ) {
					$out['...'] = 'more';
					break;
				}
				$out[ $key ] = ( is_string( $key ) && preg_match( self::SECRET_KEYS, $key ) ) ? '[hidden]' : self::shrink( $item, $depth + 1 );
			}
			return $out;
		}
		if ( is_string( $value ) && strlen( $value ) > 200 ) {
			return substr( $value, 0, 200 ) . '... (' . strlen( $value ) . ' chars)';
		}
		return $value;
	}

	/**
	 * Read log rows for the admin screen.
	 *
	 * @param int    $page     Page number (1-based).
	 * @param int    $per_page Rows per page.
	 * @param string $status   Optional status filter.
	 * @return array{rows: array, total: int}
	 */
	public static function query( $page = 1, $per_page = 50, $status = '' ) {
		global $wpdb;
		$table  = Installer::table( 'log' );
		$offset = max( 0, ( $page - 1 ) * $per_page );

		if ( '' !== $status ) {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $status, $per_page, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
			// phpcs:enable
		}
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Empty the log (one statement).
	 */
	public static function clear() {
		global $wpdb;
		$table = Installer::table( 'log' );
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}
}
