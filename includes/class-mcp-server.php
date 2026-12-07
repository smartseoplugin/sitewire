<?php
/**
 * The MCP endpoint, created with the official MCP Adapter.
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the two Sitewire MCP addresses:
 *
 * - /wp-json/sitewire/mcp        Three gateway tools (discover, get info, execute). Small tool list.
 * - /wp-json/sitewire/mcp/tools  Every Sitewire ability as its own tool, with read-only and
 *                                destructive hints. ChatGPT and Codex then only ask before changes.
 */
final class Mcp_Server {

	const SERVER_ID       = 'sitewire';
	const TOOLS_SERVER_ID = 'sitewire-tools';
	const NAMESPACE       = 'sitewire';
	const ROUTE           = 'mcp';
	const TOOLS_ROUTE     = 'mcp/tools';

	/**
	 * The three gateway tools from the MCP Adapter.
	 */
	const TOOLS = array(
		'mcp-adapter/discover-abilities',
		'mcp-adapter/get-ability-info',
		'mcp-adapter/execute-ability',
	);

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'mcp_adapter_init', array( __CLASS__, 'create_server' ) );
		add_filter( 'mcp_adapter_tool_name', array( __CLASS__, 'short_tool_name' ), 10, 2 );

		// Keep the adapter's per-user session row small (shared hosting friendly).
		add_filter( 'mcp_adapter_session_max_per_user', array( __CLASS__, 'max_sessions' ) );
		add_filter( 'mcp_adapter_session_activity_update_interval', array( __CLASS__, 'activity_interval' ) );

		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'maybe_block_default_server' ), 5, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'add_auth_challenge' ), 20, 3 );
		add_filter( 'rest_allowed_cors_headers', array( __CLASS__, 'cors_allowed_headers' ) );
		add_filter( 'rest_exposed_cors_headers', array( __CLASS__, 'cors_exposed_headers' ) );
	}

	/**
	 * Create both servers on the adapter's init hook.
	 *
	 * @param \WP\MCP\Core\McpAdapter $adapter Adapter.
	 */
	public static function create_server( $adapter ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		self::add_server(
			$adapter,
			self::SERVER_ID,
			self::ROUTE,
			sprintf( 'Sitewire (%s)', $site ),
			'Tools for managing the WordPress site "' . $site . '". First call mcp-adapter-discover-abilities to list what you can do, then mcp-adapter-get-ability-info for the input of one ability, then mcp-adapter-execute-ability to run it. Abilities that change things accept dry_run=true to preview. New posts are drafts unless you set a status. Every call is logged.',
			self::TOOLS
		);

		self::add_server(
			$adapter,
			self::TOOLS_SERVER_ID,
			self::TOOLS_ROUTE,
			sprintf( 'Sitewire tools (%s)', $site ),
			'Tools for managing the WordPress site "' . $site . '". Start with get-site-info for context. Read tools (list-*, get-*) change nothing. Tools that change or delete things accept dry_run=true to preview. New posts are drafts unless you set a status. Every call is logged.',
			self::direct_tools()
		);
	}

	/**
	 * Create one server.
	 *
	 * @param \WP\MCP\Core\McpAdapter $adapter      Adapter.
	 * @param string                  $id           Server ID.
	 * @param string                  $route        Route inside the sitewire namespace.
	 * @param string                  $name         Server name.
	 * @param string                  $instructions Instructions for the AI app.
	 * @param string[]                $tools        Ability names to expose as tools.
	 */
	private static function add_server( $adapter, $id, $route, $name, $instructions, array $tools ) {
		$result = $adapter->create_server(
			$id,
			self::NAMESPACE,
			$route,
			$name,
			$instructions,
			SITEWIRE_VERSION,
			array( \WP\MCP\Transport\HttpTransport::class ),
			\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
			\WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler::class,
			$tools,
			array(),
			array(),
			array( __CLASS__, 'transport_permission' )
		);

		if ( is_wp_error( $result ) && function_exists( 'error_log' ) ) {
			error_log( 'Sitewire: could not create MCP server ' . $id . ': ' . $result->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Names of the Sitewire abilities that are switched on (each becomes a tool).
	 *
	 * @return string[]
	 */
	public static function direct_tools() {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}
		$names = array();
		foreach ( wp_get_abilities() as $ability ) {
			$name = $ability->get_name();
			if ( 0 === strpos( $name, self::NAMESPACE . '/' ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Drop the "sitewire-" prefix from tool names (AI apps already show the server name),
	 * so "sitewire/list-posts" becomes the tool "list-posts".
	 *
	 * @param string $name    Tool name.
	 * @param object $ability Ability.
	 * @return string
	 */
	public static function short_tool_name( $name, $ability ) {
		if ( is_object( $ability ) && method_exists( $ability, 'get_name' ) && 0 === strpos( $ability->get_name(), self::NAMESPACE . '/' ) ) {
			return substr( $ability->get_name(), strlen( self::NAMESPACE ) + 1 );
		}
		return $name;
	}

	/**
	 * Who may use the endpoint: a signed-in user (OAuth token, Application Password
	 * or cookie) who has the connect capability.
	 *
	 * @return bool
	 */
	public static function transport_permission() {
		return is_user_logged_in() && current_user_can( Settings::connect_capability() ); // phpcs:ignore WordPress.WP.Capabilities.Undetermined
	}

	/**
	 * Full URL of an MCP address.
	 *
	 * @param string $which 'gateway' (/mcp) or 'tools' (/mcp/tools).
	 * @return string
	 */
	public static function endpoint_url( $which = 'gateway' ) {
		return rest_url( self::NAMESPACE . '/' . ( 'tools' === $which ? self::TOOLS_ROUTE : self::ROUTE ) );
	}

	/**
	 * Which address does a REST route belong to?
	 *
	 * @param string $route Route, for example /sitewire/mcp/tools.
	 * @return string 'tools' or 'gateway'.
	 */
	public static function which_endpoint( $route ) {
		$route = untrailingslashit( (string) $route );
		$tools = '/' . self::NAMESPACE . '/' . self::TOOLS_ROUTE;
		return ( $route === $tools || 0 === strpos( $route, $tools . '/' ) ) ? 'tools' : 'gateway';
	}

	/**
	 * Is the current HTTP request aimed at a Sitewire REST route?
	 *
	 * Works before WordPress parses the request, so it can be used during authentication.
	 *
	 * @param string $suffix Route after /sitewire, for example '/mcp'. Empty matches any Sitewire route.
	 * @return bool
	 */
	public static function is_sitewire_request( $suffix = '/mcp' ) {
		$target = '/' . self::NAMESPACE . $suffix;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) {
			$route = '/' . ltrim( wp_unslash( $_GET['rest_route'] ), '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return self::route_matches( $route, $target );
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		// Do not call rest_url() here: this can run before WordPress sets up rewrite rules.
		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
		$pos    = strpos( $path, $prefix );
		if ( false === $pos ) {
			return false;
		}
		return self::route_matches( '/' . substr( $path, $pos + strlen( $prefix ) ), $target );
	}

	/**
	 * Route match helper.
	 *
	 * @param string $route  Route.
	 * @param string $target Target prefix.
	 * @return bool
	 */
	private static function route_matches( $route, $target ) {
		$route = untrailingslashit( $route );
		return $route === $target || 0 === strpos( $route, $target . '/' );
	}

	/**
	 * Max MCP sessions per user.
	 *
	 * @return int
	 */
	public static function max_sessions() {
		return 10;
	}

	/**
	 * Update session activity at most every 5 minutes.
	 *
	 * @return int
	 */
	public static function activity_interval() {
		return 5 * MINUTE_IN_SECONDS;
	}

	/**
	 * Block the adapter's shared default endpoint unless the owner allows it, so all
	 * access goes through Sitewire's endpoint (with its rate limit and audit log).
	 *
	 * @param mixed            $result  Pre-dispatch result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function maybe_block_default_server( $result, $server, $request ) {
		if ( null !== $result || Settings::get( 'allow_default_server' ) ) {
			return $result;
		}
		if ( 0 === strpos( $request->get_route(), '/mcp/mcp-adapter-default-server' ) ) {
			return new \WP_Error(
				'sitewire_default_server_disabled',
				__( 'This endpoint is turned off. Use the Sitewire endpoint instead (Sitewire settings show the address).', 'sitewire' ),
				array( 'status' => 403 )
			);
		}
		return $result;
	}

	/**
	 * Add the OAuth challenge header to 401 answers from the MCP endpoint, so MCP
	 * clients can discover how to sign in (RFC 9728).
	 *
	 * @param \WP_HTTP_Response $response Response.
	 * @param \WP_REST_Server   $server   Server.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_HTTP_Response
	 */
	public static function add_auth_challenge( $response, $server, $request ) {
		$route = '/' . self::NAMESPACE . '/' . self::ROUTE;
		if ( 0 !== strpos( $request->get_route(), $route ) || 401 !== $response->get_status() ) {
			return $response;
		}
		$which  = self::which_endpoint( $request->get_route() );
		$header = sprintf( 'Bearer resource_metadata="%s", scope="%s"', OAuth\Discovery::protected_resource_url( $which ), OAuth\Discovery::SCOPE );
		if ( OAuth\Bearer_Auth::had_invalid_token() ) {
			$header .= ', error="invalid_token", error_description="The access token is invalid or expired"';
		}
		$response->header( 'WWW-Authenticate', $header );
		return $response;
	}

	/**
	 * Allow MCP headers in browser-based clients.
	 *
	 * @param string[] $headers Headers.
	 * @return string[]
	 */
	public static function cors_allowed_headers( $headers ) {
		return array_unique( array_merge( $headers, array( 'Authorization', 'Mcp-Session-Id', 'Mcp-Protocol-Version', 'Mcp-Method', 'Mcp-Name', 'Last-Event-ID' ) ) );
	}

	/**
	 * Let browser-based clients read MCP headers.
	 *
	 * @param string[] $headers Headers.
	 * @return string[]
	 */
	public static function cors_exposed_headers( $headers ) {
		return array_unique( array_merge( $headers, array( 'Mcp-Session-Id', 'WWW-Authenticate', 'Retry-After' ) ) );
	}
}
