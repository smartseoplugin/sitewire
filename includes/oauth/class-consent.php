<?php
/**
 * The "Allow this app to connect?" screen.
 *
 * Runs on wp-admin/admin-post.php, so WordPress handles sign-in for us.
 *
 * @package Sitewire
 */

namespace Sitewire\OAuth;

use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Consent screen and decision handler.
 */
final class Consent {

	const ACTION = 'sitewire_authorize';

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'send_to_login' ) );
	}

	/**
	 * Not signed in: go to the login page and come back here afterwards.
	 */
	public static function send_to_login() {
		$params = self::params();
		$back   = add_query_arg( array_map( 'rawurlencode', array_merge( array( 'action' => self::ACTION ), $params ) ), admin_url( 'admin-post.php' ) );
		wp_safe_redirect( wp_login_url( $back ) );
		exit;
	}

	/**
	 * OAuth parameters from the request (GET on first view, POST on decision).
	 *
	 * @return array
	 */
	private static function params() {
		$keys = array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' );
		$out  = array();
		foreach ( $keys as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
			if ( isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ) {
				$out[ $key ] = self::sanitize_param( $key, wp_unslash( $_REQUEST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_param().
			}
		}
		return $out;
	}

	/**
	 * Sanitize one OAuth parameter. validate_authorize() then checks each value
	 * strictly (for example, the redirect_uri must match a registered one exactly).
	 *
	 * @param string $key   Parameter name.
	 * @param string $value Raw value (unslashed).
	 * @return string
	 */
	public static function sanitize_param( $key, $value ) {
		$value = substr( (string) $value, 0, 1000 );
		switch ( $key ) {
			case 'code_challenge':
				return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $value );
			case 'client_id':
				if ( 0 !== strpos( $value, 'https://' ) ) {
					return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $value );
				}
				return esc_url_raw( $value, array( 'https' ) );
			case 'redirect_uri':
			case 'resource':
				$scheme = strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );
				if ( ! preg_match( '/^[a-z][a-z0-9+.-]*$/', $scheme ) ) {
					return '';
				}
				return esc_url_raw( $value, array( $scheme ) );
			default:
				// response_type, code_challenge_method, state, scope.
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Show the screen (GET) or act on the decision (POST).
	 */
	public static function handle() {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );

		$params = self::params();
		// A client metadata document is only downloaded for a signed-in user who may connect apps.
		$check = Rest_Routes::validate_authorize( $params, current_user_can( Settings::connect_capability() ) ); // phpcs:ignore WordPress.WP.Capabilities.Undetermined

		if ( is_wp_error( $check ) ) {
			$data = $check->get_error_data();
			if ( ! empty( $data['redirect'] ) ) {
				self::redirect_back( $data['redirect_uri'], array( 'error' => $check->get_error_code(), 'error_description' => $check->get_error_message(), 'state' => $data['state'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}
			self::page( __( 'Connection request not valid', 'sitewire' ), '<p>' . esc_html( $check->get_error_message() ) . '</p>' );
		}

		if ( ! current_user_can( Settings::connect_capability() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Undetermined
			self::page( __( 'Not allowed', 'sitewire' ), '<p>' . esc_html__( 'Your account is not allowed to connect AI apps to this site. Please ask a site administrator.', 'sitewire' ) . '</p>' );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' === $method ) {
			self::decide( $check );
		}
		self::render( $check, $params );
	}

	/**
	 * Process Approve / Deny.
	 *
	 * @param array $check Validated request.
	 */
	private static function decide( array $check ) {
		$client_id = $check['client']['client_id'];
		check_admin_referer( 'sitewire_authorize_' . $client_id );

		$decision = isset( $_POST['sitewire_decision'] ) ? sanitize_key( wp_unslash( $_POST['sitewire_decision'] ) ) : '';
		if ( 'approve' !== $decision ) {
			self::redirect_back(
				$check['redirect_uri'],
				array(
					'error'             => 'access_denied',
					'error_description' => 'The user denied the request.',
					'state'             => $check['state'],
				)
			);
		}

		$code = Store::create_token(
			'code',
			$client_id,
			get_current_user_id(),
			Store::CODE_TTL,
			array(
				'code_challenge' => $check['code_challenge'],
				'redirect_uri'   => $check['redirect_uri'],
				'resource'       => $check['resource'],
				'scope'          => $check['scope'],
			)
		);
		if ( ! $code ) {
			self::page( __( 'Something went wrong', 'sitewire' ), '<p>' . esc_html__( 'Could not save the approval. Please try again.', 'sitewire' ) . '</p>' );
		}

		self::redirect_back(
			$check['redirect_uri'],
			array(
				'code'  => $code,
				'state' => $check['state'],
			)
		);
	}

	/**
	 * Send the browser back to the client app.
	 *
	 * @param string $uri    Registered redirect URI.
	 * @param array  $params Query parameters.
	 */
	private static function redirect_back( $uri, array $params ) {
		$params['iss'] = Discovery::issuer();
		// The URI was matched against the client's registered list, so an external redirect is expected here.
		header( 'Location: ' . Rest_Routes::append_query( $uri, $params ), true, 302 );
		exit;
	}

	/**
	 * Render the consent screen.
	 *
	 * @param array $check  Validated request.
	 * @param array $params Original parameters (sent back on submit).
	 */
	private static function render( array $check, array $params ) {
		$client   = $check['client'];
		$user     = wp_get_current_user();
		$redirect = wp_parse_url( $check['redirect_uri'] );
		$dest     = isset( $redirect['host'] ) ? $redirect['host'] : ( isset( $redirect['scheme'] ) ? $redirect['scheme'] . '://' : $check['redirect_uri'] );
		$name     = '' !== $client['client_name'] ? $client['client_name'] : $client['client_id'];

		ob_start();
		?>
		<p class="sw-lead">
			<?php
			printf(
				/* translators: 1: app name, 2: site name */
				esc_html__( '%1$s wants to connect to %2$s.', 'sitewire' ),
				'<strong>' . esc_html( $name ) . '</strong>',
				'<strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong>'
			);
			?>
		</p>
		<ul class="sw-facts">
			<li><?php echo esc_html__( 'It will act as you:', 'sitewire' ) . ' <strong>' . esc_html( $user->user_login ) . '</strong>'; ?></li>
			<li><?php echo esc_html__( 'It can use the Sitewire abilities that are switched on in Settings → Sitewire.', 'sitewire' ); ?></li>
			<li><?php echo esc_html__( 'After you approve, you go back to:', 'sitewire' ) . ' <code>' . esc_html( $dest ) . '</code>'; ?></li>
			<li><?php esc_html_e( 'You can disconnect it at any time in Settings → Sitewire → Connections.', 'sitewire' ); ?></li>
		</ul>
		<p class="sw-warn"><?php esc_html_e( 'Only approve if you started this connection yourself, just now.', 'sitewire' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<?php foreach ( $params as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<?php wp_nonce_field( 'sitewire_authorize_' . $client['client_id'] ); ?>
			<button type="submit" name="sitewire_decision" value="approve" class="sw-btn sw-primary"><?php esc_html_e( 'Approve', 'sitewire' ); ?></button>
			<button type="submit" name="sitewire_decision" value="deny" class="sw-btn"><?php esc_html_e( 'Deny', 'sitewire' ); ?></button>
		</form>
		<?php
		self::page( __( 'Connect an AI app', 'sitewire' ), (string) ob_get_clean() );
	}

	/**
	 * Print a small stand-alone page and stop.
	 *
	 * @param string $title Title.
	 * @param string $body  Body HTML (already escaped).
	 */
	private static function page( $title, $body ) {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		wp_register_style( 'sitewire-consent', SITEWIRE_URL . 'assets/consent.css', array(), SITEWIRE_VERSION );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?> · Sitewire</title>
		<?php wp_print_styles( 'sitewire-consent' ); ?>
</head>
<body>
<main class="sw-card">
	<p class="sw-brand">Sitewire</p>
	<h1><?php echo esc_html( $title ); ?></h1>
		<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part of $body is escaped where it is built. ?>
</main>
</body>
</html>
		<?php
		exit;
	}
}
