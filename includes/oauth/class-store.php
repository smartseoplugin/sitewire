<?php
/**
 * Storage for OAuth clients and tokens. Tokens are stored only as SHA-256 hashes.
 *
 * @package Sitewire
 */

namespace Sitewire\OAuth;

use Sitewire\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Clients and tokens in two small tables.
 */
final class Store {

	const ACCESS_TTL  = HOUR_IN_SECONDS;
	const REFRESH_TTL = 30 * DAY_IN_SECONDS;
	const CODE_TTL    = 5 * MINUTE_IN_SECONDS;

	/**
	 * Token prefixes, so a token's purpose is visible.
	 */
	const PREFIX = array(
		'access'  => 'swat_',
		'refresh' => 'swrt_',
		'code'    => 'swc_',
		'upload'  => 'swup_',
	);

	/**
	 * Hash a secret value.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function hash( $value ) {
		return hash( 'sha256', (string) $value );
	}

	/**
	 * Current UTC time for the database.
	 *
	 * @param int $offset Seconds to add.
	 * @return string
	 */
	public static function now( $offset = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + $offset );
	}

	/* ---------------------------------------------------------------- Clients */

	/**
	 * Register a client.
	 *
	 * @param string   $name          Client name.
	 * @param string[] $redirect_uris Redirect URIs.
	 * @param string   $secret_hash   Hash of the client secret ('' for public clients).
	 * @param string   $type          dynamic|cimd.
	 * @param string   $client_id     Optional fixed client ID (CIMD URL).
	 * @return string|false Client ID.
	 */
	public static function create_client( $name, array $redirect_uris, $secret_hash = '', $type = 'dynamic', $client_id = '' ) {
		global $wpdb;
		if ( '' === $client_id ) {
			$client_id = 'sw_' . bin2hex( random_bytes( 16 ) );
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Installer::table( 'clients' ),
			array(
				'client_id'          => $client_id,
				'client_secret_hash' => $secret_hash,
				'client_name'        => substr( $name, 0, 200 ),
				'redirect_uris'      => wp_json_encode( array_values( $redirect_uris ) ),
				'client_type'        => $type,
				'created_at'         => self::now(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? $client_id : false;
	}

	/**
	 * Get a client row, with redirect_uris decoded.
	 *
	 * @param string $client_id Client ID.
	 * @return array|null
	 */
	public static function get_client( $client_id ) {
		global $wpdb;
		$table = Installer::table( 'clients' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_id = %s", $client_id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$uris                 = json_decode( (string) $row['redirect_uris'], true );
		$row['redirect_uris'] = is_array( $uris ) ? $uris : array();
		return $row;
	}

	/**
	 * Refresh a CIMD client's cached metadata.
	 *
	 * @param string   $client_id     Client ID URL.
	 * @param string   $name          Name.
	 * @param string[] $redirect_uris Redirect URIs.
	 */
	public static function update_client( $client_id, $name, array $redirect_uris ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Installer::table( 'clients' ),
			array(
				'client_name'   => substr( $name, 0, 200 ),
				'redirect_uris' => wp_json_encode( array_values( $redirect_uris ) ),
				'created_at'    => self::now(),
			),
			array( 'client_id' => $client_id ),
			array( '%s', '%s', '%s' ),
			array( '%s' )
		);
	}

	/**
	 * Note that a client was used (at most once every 5 minutes, to keep writes rare).
	 *
	 * @param array $client Client row.
	 */
	public static function touch_client( array $client ) {
		global $wpdb;
		$last = empty( $client['last_used_at'] ) ? 0 : strtotime( $client['last_used_at'] . ' UTC' );
		if ( $last > time() - 5 * MINUTE_IN_SECONDS ) {
			return;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Installer::table( 'clients' ),
			array( 'last_used_at' => self::now() ),
			array( 'client_id' => $client['client_id'] ),
			array( '%s' ),
			array( '%s' )
		);
	}

	/**
	 * Delete a client and all its tokens (revoke the connection).
	 *
	 * @param string $client_id Client ID.
	 */
	public static function delete_client( $client_id ) {
		global $wpdb;
		$wpdb->delete( Installer::table( 'tokens' ), array( 'client_id' => $client_id ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Installer::table( 'clients' ), array( 'client_id' => $client_id ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Clients with their connected users and active token counts.
	 *
	 * @return array
	 */
	public static function list_connections() {
		global $wpdb;
		$clients = Installer::table( 'clients' );
		$tokens  = Installer::table( 'tokens' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows  = $wpdb->get_results( "SELECT client_id, client_name, client_type, redirect_uris, created_at, last_used_at FROM {$clients} ORDER BY id DESC LIMIT 200", ARRAY_A );
		$links = $wpdb->get_results(
			$wpdb->prepare( "SELECT client_id, user_id, COUNT(*) AS n FROM {$tokens} WHERE token_type IN ('access','refresh') AND expires_at > %s GROUP BY client_id, user_id", self::now() ),
			ARRAY_A
		);
		// phpcs:enable
		$users = array();
		foreach ( (array) $links as $link ) {
			$users[ $link['client_id'] ][] = (int) $link['user_id'];
		}
		$out = array();
		foreach ( (array) $rows as $row ) {
			$row['user_ids']      = isset( $users[ $row['client_id'] ] ) ? $users[ $row['client_id'] ] : array();
			$uris                 = json_decode( (string) $row['redirect_uris'], true );
			$row['redirect_uris'] = is_array( $uris ) ? $uris : array();
			$out[]                = $row;
		}
		return $out;
	}

	/* ----------------------------------------------------------------- Tokens */

	/**
	 * Create a token and store its hash.
	 *
	 * @param string $type      access|refresh|code|upload.
	 * @param string $client_id Client ID ('' for upload links).
	 * @param int    $user_id   User ID.
	 * @param int    $ttl       Lifetime in seconds.
	 * @param array  $extra     scope, resource, code_challenge, redirect_uri.
	 * @return string|false Raw token.
	 */
	public static function create_token( $type, $client_id, $user_id, $ttl, array $extra = array() ) {
		global $wpdb;
		$raw = ( isset( self::PREFIX[ $type ] ) ? self::PREFIX[ $type ] : 'sw_' ) . bin2hex( random_bytes( 24 ) );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Installer::table( 'tokens' ),
			array(
				'token_hash'     => self::hash( $raw ),
				'token_type'     => $type,
				'client_id'      => (string) $client_id,
				'user_id'        => (int) $user_id,
				'scope'          => isset( $extra['scope'] ) ? substr( (string) $extra['scope'], 0, 100 ) : '',
				'resource'       => isset( $extra['resource'] ) ? substr( (string) $extra['resource'], 0, 255 ) : '',
				'code_challenge' => isset( $extra['code_challenge'] ) ? substr( (string) $extra['code_challenge'], 0, 128 ) : '',
				'redirect_uri'   => isset( $extra['redirect_uri'] ) ? substr( (string) $extra['redirect_uri'], 0, 500 ) : '',
				'created_at'     => self::now(),
				'expires_at'     => self::now( (int) $ttl ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? $raw : false;
	}

	/**
	 * Find a valid (not expired) token of the given type.
	 *
	 * @param string $raw  Raw token.
	 * @param string $type Token type.
	 * @return array|null
	 */
	public static function find_token( $raw, $type ) {
		global $wpdb;
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 200 ) {
			return null;
		}
		$table = Installer::table( 'tokens' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token_hash = %s AND token_type = %s AND expires_at > %s", self::hash( $raw ), $type, self::now() ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Delete one token row (single use for codes, refresh rotation, revocation).
	 *
	 * @param int $id Row ID.
	 * @return bool True when this call deleted the row.
	 */
	public static function delete_token( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( Installer::table( 'tokens' ), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete a token by its raw value (revocation endpoint).
	 *
	 * @param string $raw       Raw token.
	 * @param string $client_id Client that owns it.
	 */
	public static function revoke_raw( $raw, $client_id ) {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Installer::table( 'tokens' ),
			array(
				'token_hash' => self::hash( $raw ),
				'client_id'  => $client_id,
			),
			array( '%s', '%s' )
		);
	}
}
