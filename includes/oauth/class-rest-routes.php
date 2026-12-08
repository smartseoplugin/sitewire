<?php
/**
 * OAuth 2.1 endpoints: client registration, authorize, token, revoke.
 *
 * @package Sitewire
 */

namespace Sitewire\OAuth;

use Sitewire\Mcp_Server;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * OAuth REST routes under /wp-json/sitewire/v1/oauth/.
 */
final class Rest_Routes {

	const NS = 'sitewire/v1';

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register routes. These are public by design: OAuth protects them with PKCE,
	 * one-time codes and the user's own sign-in and consent.
	 */
	public static function register() {
		$public = '__return_true';

		register_rest_route(
			self::NS,
			'/oauth/protected-resource',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $request ) {
					return rest_ensure_response( Discovery::protected_resource( 'tools' === $request->get_param( 'endpoint' ) ? 'tools' : 'gateway' ) );
				},
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/oauth/authorization-server',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return rest_ensure_response( Discovery::authorization_server() );
				},
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/oauth/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'register_client' ),
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/oauth/authorize',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'authorize' ),
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/oauth/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/oauth/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'revoke' ),
				'permission_callback' => $public,
			)
		);
	}

	/* ------------------------------------------------------------ Helpers */

	/**
	 * RFC 6749 style error response.
	 *
	 * @param string $error       Error code.
	 * @param string $description Description.
	 * @param int    $status      HTTP status.
	 * @return \WP_REST_Response
	 */
	private static function oauth_error( $error, $description, $status = 400 ) {
		$response = new \WP_REST_Response(
			array(
				'error'             => $error,
				'error_description' => $description,
			),
			$status
		);
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Is this redirect URI acceptable for registration?
	 * https anywhere, http only for loopback, or a private-use app scheme (RFC 8252).
	 *
	 * @param string $uri URI.
	 * @return bool
	 */
	public static function valid_redirect_uri( $uri ) {
		if ( ! is_string( $uri ) || strlen( $uri ) > 500 || false !== strpos( $uri, '#' ) ) {
			return false;
		}
		$parts = wp_parse_url( $uri );
		if ( empty( $parts['scheme'] ) ) {
			return false;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( in_array( $scheme, array( 'javascript', 'data', 'file', 'vbscript', 'about', 'blob', 'ftp' ), true ) ) {
			return false;
		}
		if ( 'https' === $scheme ) {
			return ! empty( $parts['host'] );
		}
		if ( 'http' === $scheme ) {
			return ! empty( $parts['host'] ) && self::is_loopback( $parts['host'] );
		}
		return (bool) preg_match( '/^[a-z][a-z0-9+.-]*$/', $scheme );
	}

	/**
	 * Loopback host?
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_loopback( $host ) {
		return in_array( strtolower( trim( $host, '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	/**
	 * Does the requested redirect URI match a registered one? For loopback
	 * addresses only the port may differ (RFC 8252 section 7.3); scheme, host,
	 * path and query must be the same.
	 *
	 * @param string   $requested  Requested URI.
	 * @param string[] $registered Registered URIs.
	 * @return bool
	 */
	public static function redirect_uri_matches( $requested, array $registered ) {
		if ( in_array( $requested, $registered, true ) ) {
			return true;
		}
		$req = wp_parse_url( $requested );
		if ( empty( $req['host'] ) || empty( $req['scheme'] ) || 'http' !== strtolower( $req['scheme'] ) || ! self::is_loopback( $req['host'] ) ) {
			return false;
		}
		foreach ( $registered as $uri ) {
			$reg = wp_parse_url( $uri );
			if ( ! empty( $reg['host'] ) && strtolower( $reg['host'] ) === strtolower( $req['host'] )
				&& ( isset( $reg['path'] ) ? $reg['path'] : '' ) === ( isset( $req['path'] ) ? $req['path'] : '' )
				&& ( isset( $reg['query'] ) ? $reg['query'] : '' ) === ( isset( $req['query'] ) ? $req['query'] : '' )
				&& 'http' === strtolower( (string) $reg['scheme'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add query parameters to a redirect URI (properly encoded).
	 *
	 * @param string $uri    URI.
	 * @param array  $params Parameters.
	 * @return string
	 */
	public static function append_query( $uri, array $params ) {
		$params = array_filter(
			$params,
			static function ( $v ) {
				return null !== $v && '' !== $v;
			}
		);
		return $uri . ( false === strpos( $uri, '?' ) ? '?' : '&' ) . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Find a client: registered (dynamic) or a Client ID Metadata Document URL.
	 *
	 * A metadata document is only downloaded when $allow_fetch is true (the
	 * consent screen, for a signed-in user who may connect apps) and the site
	 * owner switched on client metadata documents. The token endpoint and the
	 * public authorize address never make outgoing requests.
	 *
	 * @param string $client_id   Client ID.
	 * @param bool   $allow_fetch May download a client metadata document.
	 * @return array|null
	 */
	public static function find_client( $client_id, $allow_fetch = false ) {
		if ( ! is_string( $client_id ) || '' === $client_id || strlen( $client_id ) > 191 ) {
			return null;
		}
		$client = Store::get_client( $client_id );
		if ( 0 !== strpos( $client_id, 'https://' ) ) {
			return $client;
		}
		$fresh = $client && strtotime( $client['created_at'] . ' UTC' ) > time() - DAY_IN_SECONDS;
		if ( $fresh || ! $allow_fetch || ! self::cimd_enabled() ) {
			return $client;
		}
		$doc = self::fetch_client_metadata( $client_id );
		if ( ! $doc ) {
			return $client;
		}
		if ( $client ) {
			Store::update_client( $client_id, $doc['client_name'], $doc['redirect_uris'] );
		} else {
			Store::create_client( $doc['client_name'], $doc['redirect_uris'], '', 'cimd', $client_id );
		}
		return Store::get_client( $client_id );
	}

	/**
	 * Are client ID metadata documents switched on? Off by default: then
	 * Sitewire never downloads anything, and apps use dynamic registration.
	 *
	 * @return bool
	 */
	public static function cimd_enabled() {
		return (bool) Settings::get( 'allow_cimd', false ) && (bool) Settings::get( 'allow_registration', true );
	}

	/**
	 * Fetch a Client ID Metadata Document (the client_id is an https URL).
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	private static function fetch_client_metadata( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['path'] ) || '/' === $parts['path'] ) {
			return null;
		}
		// wp_safe_remote_get refuses private and local addresses.
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 10240,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$doc = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $doc ) || ! isset( $doc['client_id'] ) || $doc['client_id'] !== $url || empty( $doc['redirect_uris'] ) || ! is_array( $doc['redirect_uris'] ) ) {
			return null;
		}
		$uris = array_values( array_filter( array_slice( $doc['redirect_uris'], 0, 10 ), array( __CLASS__, 'valid_redirect_uri' ) ) );
		if ( empty( $uris ) ) {
			return null;
		}
		return array(
			'client_name'   => isset( $doc['client_name'] ) && is_string( $doc['client_name'] ) ? sanitize_text_field( $doc['client_name'] ) : $parts['host'],
			'redirect_uris' => $uris,
		);
	}

	/**
	 * Check an authorization request. Used by the authorize route and the consent screen.
	 *
	 * @param array $p           Request parameters.
	 * @param bool  $allow_fetch May download a client metadata document (see find_client()).
	 * @return array|\WP_Error On success: client, redirect_uri, state, code_challenge, scope, resource.
	 *                         WP_Error data has 'redirect' => false when we must not redirect back.
	 */
	public static function validate_authorize( array $p, $allow_fetch = false ) {
		$get = static function ( $key ) use ( $p ) {
			return isset( $p[ $key ] ) && is_string( $p[ $key ] ) ? $p[ $key ] : '';
		};

		$client = self::find_client( $get( 'client_id' ), $allow_fetch );
		if ( ! $client ) {
			return new \WP_Error( 'invalid_client', 'Unknown client. Remove the connector in your AI app and add it again.', array( 'redirect' => false ) );
		}

		$redirect_uri = $get( 'redirect_uri' );
		if ( '' === $redirect_uri && 1 === count( $client['redirect_uris'] ) ) {
			$redirect_uri = $client['redirect_uris'][0];
		}
		if ( '' === $redirect_uri || ! self::redirect_uri_matches( $redirect_uri, $client['redirect_uris'] ) ) {
			return new \WP_Error( 'invalid_request', 'The redirect_uri does not match the one this client registered.', array( 'redirect' => false ) );
		}

		$base = array(
			'redirect'     => true,
			'redirect_uri' => $redirect_uri,
			'state'        => $get( 'state' ),
		);
		if ( 'code' !== $get( 'response_type' ) ) {
			return new \WP_Error( 'unsupported_response_type', 'Only response_type=code is supported.', $base );
		}
		$challenge = $get( 'code_challenge' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43,128}$/', $challenge ) || 'S256' !== $get( 'code_challenge_method' ) ) {
			return new \WP_Error( 'invalid_request', 'PKCE with code_challenge_method=S256 is required.', $base );
		}
		$resource = $get( 'resource' );
		if ( '' !== $resource && ! self::resource_ok( $resource ) ) {
			return new \WP_Error( 'invalid_target', 'This server only issues tokens for its own MCP addresses.', $base );
		}

		return array(
			'client'         => $client,
			'redirect_uri'   => $redirect_uri,
			'state'          => $get( 'state' ),
			'code_challenge' => $challenge,
			'scope'          => Discovery::SCOPE,
			'resource'       => '' !== $resource ? untrailingslashit( $resource ) : untrailingslashit( Mcp_Server::endpoint_url() ),
		);
	}

	/**
	 * The resource indicator must be exactly one of this site's two MCP addresses.
	 *
	 * @param string $resource_url Resource URL.
	 * @return bool
	 */
	public static function resource_ok( $resource_url ) {
		if ( ! is_string( $resource_url ) || '' === $resource_url ) {
			return false;
		}
		$allowed = array(
			untrailingslashit( Mcp_Server::endpoint_url( 'gateway' ) ),
			untrailingslashit( Mcp_Server::endpoint_url( 'tools' ) ),
		);
		return in_array( untrailingslashit( $resource_url ), $allowed, true );
	}

	/* ------------------------------------------------------------- Routes */

	/**
	 * POST /oauth/register — Dynamic Client Registration (RFC 7591).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function register_client( \WP_REST_Request $request ) {
		if ( ! Settings::get( 'allow_registration', true ) ) {
			return self::oauth_error( 'access_denied', 'New client registration is turned off in Sitewire settings.', 403 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}
		$uris = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? array_values( $body['redirect_uris'] ) : array();
		if ( empty( $uris ) || count( $uris ) > 10 ) {
			return self::oauth_error( 'invalid_redirect_uri', 'Send 1 to 10 redirect_uris.' );
		}
		foreach ( $uris as $uri ) {
			if ( ! self::valid_redirect_uri( $uri ) ) {
				return self::oauth_error( 'invalid_redirect_uri', 'Redirect URIs must use https, http on localhost, or an app scheme.' );
			}
		}
		$grant_types = isset( $body['grant_types'] ) && is_array( $body['grant_types'] ) ? $body['grant_types'] : array( 'authorization_code', 'refresh_token' );
		if ( array_diff( $grant_types, array( 'authorization_code', 'refresh_token' ) ) ) {
			return self::oauth_error( 'invalid_client_metadata', 'Only authorization_code and refresh_token grants are supported.' );
		}

		$method = isset( $body['token_endpoint_auth_method'] ) && is_string( $body['token_endpoint_auth_method'] ) ? $body['token_endpoint_auth_method'] : 'none';
		if ( ! in_array( $method, array( 'none', 'client_secret_post', 'client_secret_basic' ), true ) ) {
			$method = 'none';
		}
		$secret = 'none' === $method ? '' : 'swcs_' . bin2hex( random_bytes( 24 ) );
		$name   = isset( $body['client_name'] ) && is_string( $body['client_name'] ) ? sanitize_text_field( $body['client_name'] ) : '';
		$name   = '' !== $name ? $name : 'MCP client';

		$client_id = Store::create_client( $name, $uris, '' === $secret ? '' : Store::hash( $secret ) );
		if ( ! $client_id ) {
			return self::oauth_error( 'server_error', 'Could not save the client.', 500 );
		}

		$out = array(
			'client_id'                  => $client_id,
			'client_id_issued_at'        => time(),
			'client_name'                => $name,
			'redirect_uris'              => $uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $method,
			'scope'                      => Discovery::SCOPE,
		);
		if ( '' !== $secret ) {
			$out['client_secret']            = $secret;
			$out['client_secret_expires_at'] = 0;
		}
		$response = new \WP_REST_Response( $out, 201 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * GET /oauth/authorize — check the request, then send the browser to the
	 * consent screen inside WordPress (which asks the user to sign in first).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function authorize( \WP_REST_Request $request ) {
		$params = $request->get_query_params();
		$check  = self::validate_authorize( $params );

		$client_id = isset( $params['client_id'] ) && is_string( $params['client_id'] ) ? $params['client_id'] : '';
		if ( is_wp_error( $check ) && 'invalid_client' === $check->get_error_code() && 0 === strpos( $client_id, 'https://' ) && self::cimd_enabled() ) {
			// New client metadata document: the consent screen downloads it once the user is signed in.
			$check = null;
		}

		if ( is_wp_error( $check ) ) {
			$data = $check->get_error_data();
			if ( empty( $data['redirect'] ) ) {
				return new \WP_Error( 'sitewire_' . $check->get_error_code(), $check->get_error_message(), array( 'status' => 400 ) );
			}
			$location = self::append_query(
				$data['redirect_uri'],
				array(
					'error'             => $check->get_error_code(),
					'error_description' => $check->get_error_message(),
					'state'             => $data['state'],
					'iss'               => Discovery::issuer(),
				)
			);
		} else {
			$keep = array();
			foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) as $key ) {
				if ( isset( $params[ $key ] ) && is_string( $params[ $key ] ) ) {
					$keep[ $key ] = Consent::sanitize_param( $key, $params[ $key ] );
				}
			}
			$location = add_query_arg( array_map( 'rawurlencode', array_merge( array( 'action' => Consent::ACTION ), $keep ) ), admin_url( 'admin-post.php' ) );
		}

		$response = new \WP_REST_Response( null, 302 );
		$response->header( 'Location', $location );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Authenticate the client at the token/revoke endpoints.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_REST_Response Client row or error response.
	 */
	private static function authenticate_client( \WP_REST_Request $request ) {
		$client_id = (string) $request->get_param( 'client_id' );
		$secret    = (string) $request->get_param( 'client_secret' );

		$header = Bearer_Auth::authorization_header();
		if ( 0 === stripos( $header, 'Basic ' ) ) {
			$decoded = base64_decode( substr( $header, 6 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false !== $decoded && false !== strpos( $decoded, ':' ) ) {
				list( $basic_id, $basic_secret ) = explode( ':', $decoded, 2 );
				$client_id                       = rawurldecode( $basic_id );
				$secret                          = rawurldecode( $basic_secret );
			}
		}

		$client = '' !== $client_id ? self::find_client( $client_id ) : null;
		if ( ! $client ) {
			return self::oauth_error( 'invalid_client', 'Unknown client.', 401 );
		}
		if ( '' !== $client['client_secret_hash'] && ! hash_equals( $client['client_secret_hash'], Store::hash( $secret ) ) ) {
			return self::oauth_error( 'invalid_client', 'Wrong client secret.', 401 );
		}
		return $client;
	}

	/**
	 * POST /oauth/token — exchange a code or refresh token for tokens.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function token( \WP_REST_Request $request ) {
		$client = self::authenticate_client( $request );
		if ( $client instanceof \WP_REST_Response ) {
			return $client;
		}

		$grant = (string) $request->get_param( 'grant_type' );

		if ( 'authorization_code' === $grant ) {
			$row = Store::find_token( (string) $request->get_param( 'code' ), 'code' );
			if ( ! $row || $row['client_id'] !== $client['client_id'] ) {
				return self::oauth_error( 'invalid_grant', 'The code is invalid, expired or already used.' );
			}
			// One-time use: whoever deletes the row first wins.
			if ( ! Store::delete_token( $row['id'] ) ) {
				return self::oauth_error( 'invalid_grant', 'The code was already used.' );
			}
			$redirect_uri = (string) $request->get_param( 'redirect_uri' );
			if ( '' !== $row['redirect_uri'] && '' !== $redirect_uri && $redirect_uri !== $row['redirect_uri'] ) {
				return self::oauth_error( 'invalid_grant', 'redirect_uri does not match.' );
			}
			$verifier = (string) $request->get_param( 'code_verifier' );
			$expected = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 requires base64url (RFC 7636).
			if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier ) || ! hash_equals( $row['code_challenge'], $expected ) ) {
				return self::oauth_error( 'invalid_grant', 'PKCE code_verifier is wrong.' );
			}
			return self::issue_tokens( $client, (int) $row['user_id'], $row['resource'] );
		}

		if ( 'refresh_token' === $grant ) {
			$row = Store::find_token( (string) $request->get_param( 'refresh_token' ), 'refresh' );
			if ( ! $row || $row['client_id'] !== $client['client_id'] || ! Store::delete_token( $row['id'] ) ) {
				return self::oauth_error( 'invalid_grant', 'The refresh token is invalid or expired. Please connect again.' );
			}
			return self::issue_tokens( $client, (int) $row['user_id'], $row['resource'] );
		}

		return self::oauth_error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}

	/**
	 * Create an access token and a refresh token.
	 *
	 * @param array  $client   Client.
	 * @param int    $user_id  User.
	 * @param string $resource_url Resource.
	 * @return \WP_REST_Response
	 */
	private static function issue_tokens( array $client, $user_id, $resource_url ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! user_can( $user, Settings::connect_capability() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Undetermined
			return self::oauth_error( 'invalid_grant', 'This user can no longer connect AI clients.' );
		}
		$extra   = array(
			'scope'    => Discovery::SCOPE,
			'resource' => $resource_url,
		);
		$access  = Store::create_token( 'access', $client['client_id'], $user_id, Store::ACCESS_TTL, $extra );
		$refresh = Store::create_token( 'refresh', $client['client_id'], $user_id, Store::REFRESH_TTL, $extra );
		if ( ! $access || ! $refresh ) {
			return self::oauth_error( 'server_error', 'Could not create tokens.', 500 );
		}
		Store::touch_client( $client );

		$response = new \WP_REST_Response(
			array(
				'access_token'  => $access,
				'token_type'    => 'Bearer',
				'expires_in'    => Store::ACCESS_TTL,
				'refresh_token' => $refresh,
				'scope'         => Discovery::SCOPE,
			),
			200
		);
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * POST /oauth/revoke — RFC 7009. Always answers 200.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function revoke( \WP_REST_Request $request ) {
		$client = self::authenticate_client( $request );
		if ( $client instanceof \WP_REST_Response ) {
			return $client;
		}
		$token = (string) $request->get_param( 'token' );
		if ( '' !== $token ) {
			Store::revoke_raw( $token, $client['client_id'] );
		}
		return new \WP_REST_Response( null, 200 );
	}
}
