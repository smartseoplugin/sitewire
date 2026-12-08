<?php
/**
 * OAuth discovery documents (RFC 9728 and RFC 8414), served at /.well-known/.
 *
 * @package Sitewire
 */

namespace Sitewire\OAuth;

use Sitewire\Mcp_Server;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and serves the metadata MCP clients use to find the sign-in pages.
 */
final class Discovery {

	const SCOPE = 'mcp';

	/**
	 * Answer /.well-known/ requests before WordPress routing (WordPress would 404 them).
	 */
	public static function boot() {
		// setup_theme: rewrite rules exist (needed by rest_url) but the theme is not loaded yet.
		add_action( 'setup_theme', array( __CLASS__, 'maybe_serve' ), 0 );
	}

	/**
	 * The issuer: the site address without a trailing slash.
	 *
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	/**
	 * Where the protected-resource document lives. For sites at the domain root this
	 * is the standard /.well-known/ address; for sites in a sub-folder we use the REST
	 * copy, because the domain root is outside WordPress.
	 *
	 * @param string $which 'gateway' or 'tools' (see Mcp_Server::endpoint_url()).
	 * @return string
	 */
	public static function protected_resource_url( $which = 'gateway' ) {
		$home_path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( '' === trim( $home_path, '/' ) && '' !== self::origin() ) {
			$mcp_path = (string) wp_parse_url( Mcp_Server::endpoint_url( $which ), PHP_URL_PATH );
			return self::origin() . '/.well-known/oauth-protected-resource' . untrailingslashit( $mcp_path );
		}
		$url = rest_url( 'sitewire/v1/oauth/protected-resource' );
		return 'tools' === $which ? add_query_arg( 'endpoint', 'tools', $url ) : $url;
	}

	/**
	 * Scheme and host of the site ('' if the site address cannot be read).
	 *
	 * @return string
	 */
	private static function origin() {
		$parts = wp_parse_url( home_url() );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return $parts['scheme'] . '://' . $parts['host'] . $port;
	}

	/**
	 * RFC 9728 protected resource metadata. The "resource" must be the exact MCP
	 * address the app connected to, so each address gets its own document.
	 *
	 * @param string $which 'gateway' or 'tools'.
	 * @return array
	 */
	public static function protected_resource( $which = 'gateway' ) {
		return array(
			'resource'                 => untrailingslashit( Mcp_Server::endpoint_url( $which ) ),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => array( self::SCOPE ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => 'Sitewire: ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * RFC 8414 authorization server metadata.
	 *
	 * @return array
	 */
	public static function authorization_server() {
		$meta = array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => rest_url( 'sitewire/v1/oauth/authorize' ),
			'token_endpoint'                        => rest_url( 'sitewire/v1/oauth/token' ),
			'revocation_endpoint'                   => rest_url( 'sitewire/v1/oauth/revoke' ),
			'response_types_supported'              => array( 'code' ),
			'response_modes_supported'              => array( 'query' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'revocation_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'scopes_supported'                      => array( self::SCOPE ),
			'authorization_response_iss_parameter_supported' => true,
		);
		if ( Settings::get( 'allow_registration', true ) ) {
			$meta['registration_endpoint'] = rest_url( 'sitewire/v1/oauth/register' );
		}
		if ( Rest_Routes::cimd_enabled() ) {
			$meta['client_id_metadata_document_supported'] = true;
		}
		return $meta;
	}

	/**
	 * Serve a well-known document if this request asks for one.
	 */
	public static function maybe_serve() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path      = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$home_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/.well-known/' ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}
		if ( ! preg_match( '#^/\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)(/.*)?$#', $path, $m ) ) {
			return;
		}

		if ( 'oauth-protected-resource' === $m[1] ) {
			$suffix = isset( $m[2] ) ? $m[2] : '';
			$doc    = self::protected_resource( preg_match( '#/mcp/tools/?$#', $suffix ) ? 'tools' : 'gateway' );
		} else {
			$doc = self::authorization_server();
		}
		self::send_json( $doc );
	}

	/**
	 * Send a JSON document and stop.
	 *
	 * @param array $doc Document.
	 */
	private static function send_json( array $doc ) {
		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Methods: GET, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type, Authorization, Mcp-Protocol-Version' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'X-Robots-Tag: noindex' );
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
			status_header( 204 );
			exit;
		}
		echo wp_json_encode( $doc, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		exit;
	}
}
