<?php
/**
 * Simple fixed-window rate limits for Sitewire's REST routes.
 *
 * @package Sitewire
 */

namespace Sitewire;

defined( 'ABSPATH' ) || exit;

/**
 * Rate limiter (object cache when available, otherwise one small transient).
 */
final class Rate_Limiter {

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'check' ), 1, 3 );
	}

	/**
	 * Limits per route: [ route prefix, max hits, window seconds, per user? ].
	 *
	 * @return array
	 */
	private static function rules() {
		$mcp_limit = (int) Settings::get( 'rate_limit', 120 );
		$rules     = array(
			array( '/sitewire/v1/oauth/register', 10, HOUR_IN_SECONDS, false ),
			array( '/sitewire/v1/oauth/token', 30, MINUTE_IN_SECONDS, false ),
			array( '/sitewire/v1/upload/', 20, MINUTE_IN_SECONDS, false ),
		);
		if ( $mcp_limit > 0 ) {
			$rules[] = array( '/sitewire/mcp', $mcp_limit, MINUTE_IN_SECONDS, true );
		}
		/**
		 * Filters Sitewire rate limit rules.
		 *
		 * @param array $rules List of [ route prefix, max hits, window seconds, per user ].
		 */
		return apply_filters( 'sitewire_rate_limit_rules', $rules );
	}

	/**
	 * Check the limit before the route runs.
	 *
	 * @param mixed            $result  Pre-dispatch result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function check( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}
		$route = $request->get_route();
		if ( 0 !== strpos( $route, '/sitewire/' ) ) {
			return $result;
		}

		foreach ( self::rules() as $rule ) {
			list( $prefix, $max, $window, $per_user ) = $rule;
			if ( 0 !== strpos( $route, $prefix ) ) {
				continue;
			}
			$who = ( $per_user && get_current_user_id() ) ? 'u' . get_current_user_id() : 'ip' . self::client_ip();
			if ( ! self::hit( $prefix . '|' . $who, (int) $max, (int) $window ) ) {
				$response = new \WP_REST_Response(
					array(
						'code'    => 'sitewire_rate_limited',
						'message' => __( 'Too many requests. Please wait a moment and try again.', 'sitewire' ),
						'data'    => array( 'status' => 429 ),
					),
					429
				);
				$response->header( 'Retry-After', (string) $window );
				return $response;
			}
			break;
		}
		return $result;
	}

	/**
	 * Count one hit. Returns false when the limit is reached.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $max    Max hits per window.
	 * @param int    $window Window length in seconds.
	 * @return bool
	 */
	public static function hit( $bucket, $max, $window ) {
		$slot = (int) floor( time() / max( 1, $window ) );
		$key  = 'sitewire_rl_' . md5( $bucket . '|' . $slot );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'sitewire', $window );
			$count = (int) wp_cache_incr( $key, 1, 'sitewire' );
			return $count <= $max;
		}

		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Visitor IP (REMOTE_ADDR only; proxies can be handled with the filter).
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filters the client IP used for rate limits and the audit log.
		 *
		 * @param string $ip IP address.
		 */
		return (string) apply_filters( 'sitewire_client_ip', $ip );
	}

	/**
	 * Expired transients are removed by WordPress's own daily job, so there is
	 * nothing to do here (and no big delete that could upset shared hosting).
	 */
	public static function cleanup() {
	}
}
