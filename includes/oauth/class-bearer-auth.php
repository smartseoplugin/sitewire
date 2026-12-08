<?php
/**
 * Signs in requests that carry a Sitewire OAuth access token.
 *
 * Tokens only work on the Sitewire MCP endpoint, nowhere else on the site.
 *
 * @package Sitewire
 */

namespace Sitewire\OAuth;

use Sitewire\Mcp_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Bearer token authentication.
 */
final class Bearer_Auth {

	/**
	 * Client row of the token used in this request.
	 *
	 * @var array|null
	 */
	private static $client = null;

	/**
	 * A bearer token was sent but was not valid.
	 *
	 * @var bool
	 */
	private static $invalid = false;

	/**
	 * Result cache for this request.
	 *
	 * @var int|null
	 */
	private static $resolved = null;

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_filter( 'determine_current_user', array( __CLASS__, 'authenticate' ), 25 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'authentication_errors' ), 5 );
		// Our token endpoint reads "Basic" client credentials itself; stop WordPress
		// from treating them as an Application Password login.
		add_filter( 'application_password_is_api_request', array( __CLASS__, 'skip_app_passwords_on_oauth_routes' ) );
	}

	/**
	 * Read the Authorization header, also on hosts that hide it.
	 *
	 * @return string
	 */
	public static function authorization_header() {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				return trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
			}
		}
		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				if ( 'authorization' === strtolower( $name ) ) {
					return trim( sanitize_text_field( $value ) );
				}
			}
		}
		return '';
	}

	/**
	 * Resolve the user from a bearer token.
	 *
	 * @param int|false $user_id User already found by WordPress.
	 * @return int|false
	 */
	public static function authenticate( $user_id ) {
		if ( ! empty( $user_id ) ) {
			return $user_id;
		}
		if ( null !== self::$resolved ) {
			return self::$resolved ? self::$resolved : $user_id;
		}
		$header = self::authorization_header();
		if ( 0 !== stripos( $header, 'Bearer ' ) || ! Mcp_Server::is_sitewire_request( '/mcp' ) ) {
			return $user_id;
		}
		self::$resolved = 0;

		$row = Store::find_token( trim( substr( $header, 7 ) ), 'access' );
		if ( ! $row ) {
			self::$invalid = true;
			return $user_id;
		}
		$client = Store::get_client( $row['client_id'] );
		$user   = get_userdata( (int) $row['user_id'] );
		if ( ! $client || ! $user || ! Rest_Routes::resource_ok( (string) $row['resource'] ) ) {
			self::$invalid = true;
			return $user_id;
		}

		self::$client   = $client;
		self::$resolved = (int) $user->ID;
		Store::touch_client( $client );
		return self::$resolved;
	}

	/**
	 * Turn a bad token into a clean 401 (the MCP server then adds WWW-Authenticate).
	 *
	 * @param mixed $result Earlier result.
	 * @return mixed
	 */
	public static function authentication_errors( $result ) {
		if ( ! empty( $result ) || ! self::$invalid ) {
			return $result;
		}
		return new \WP_Error( 'sitewire_invalid_token', __( 'The access token is invalid or has expired.', 'sitewire' ), array( 'status' => 401 ) );
	}

	/**
	 * Do not try Application Password login on the OAuth routes.
	 *
	 * @param bool $is_api_request Whether WordPress thinks this is an API request.
	 * @return bool
	 */
	public static function skip_app_passwords_on_oauth_routes( $is_api_request ) {
		if ( $is_api_request && Mcp_Server::is_sitewire_request( '/v1/oauth' ) ) {
			return false;
		}
		return $is_api_request;
	}

	/**
	 * Did this request send an invalid token?
	 *
	 * @return bool
	 */
	public static function had_invalid_token() {
		return self::$invalid;
	}

	/**
	 * Name of the OAuth client making this request ('' if none).
	 *
	 * @return string
	 */
	public static function current_client_name() {
		if ( ! self::$client ) {
			return '';
		}
		return '' !== self::$client['client_name'] ? self::$client['client_name'] : self::$client['client_id'];
	}
}
