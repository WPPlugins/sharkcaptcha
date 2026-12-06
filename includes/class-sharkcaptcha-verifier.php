<?php
/**
 * Server-side verification of SharkCaptcha tokens.
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks the token a form submitted with CDNShark's /captcha/siteverify.
 */
class SharkCaptcha_Verifier {

	/** Name of the hidden field the widget adds to the form. */
	const FIELD = 'sharkcaptcha_token';

	/** Transient holding the last time the service could not be reached. */
	const LAST_ERROR = 'sharkcaptcha_last_unreachable';

	/**
	 * Verdicts already reached in this request, keyed by token. WordPress runs
	 * several hooks for one submission (e.g. lost password), and a token can
	 * only be verified once: asking twice would fail as "replayed".
	 *
	 * @var array<string, true|WP_Error>
	 */
	private static $verdicts = array();

	/**
	 * Verify the token in the current POST request.
	 *
	 * @return true|WP_Error True to let the form through.
	 */
	public static function verify_request() {
		if ( self::is_exempt() ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the token is the check; forms keep their own nonces.
		$token = isset( $_POST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) : '';

		return self::verify( $token );
	}

	/**
	 * Verify one token.
	 *
	 * @param string $token Token from the widget.
	 * @return true|WP_Error
	 */
	public static function verify( $token ) {
		$token = (string) $token;

		if ( '' === $token ) {
			return self::refusal();
		}

		if ( isset( self::$verdicts[ $token ] ) ) {
			return self::$verdicts[ $token ];
		}

		$response = wp_remote_post(
			SHARKCAPTCHA_SERVICE_URL . '/captcha/siteverify',
			array(
				'timeout' => 5,
				'body'    => array(
					'secret' => SharkCaptcha_Settings::secret(),
					'token'  => $token,
				),
			)
		);

		self::$verdicts[ $token ] = self::verdict( $response );

		return self::$verdicts[ $token ];
	}

	/**
	 * Turn the HTTP response into a verdict.
	 *
	 * @param array|WP_Error $response Result of wp_remote_post().
	 * @return true|WP_Error
	 */
	private static function verdict( $response ) {
		if ( is_wp_error( $response ) ) {
			return self::unreachable( $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		// Our side is down, overloaded or rate-limiting: not the visitor's fault.
		if ( $status >= 500 || 429 === $status || ! is_array( $body ) ) {
			return self::unreachable( 'HTTP ' . $status );
		}

		if ( isset( $body['success'] ) && true === $body['success'] ) {
			return true;
		}

		$codes = isset( $body['error-codes'] ) && is_array( $body['error-codes'] ) ? $body['error-codes'] : array();

		// A wrong or suspended key is the owner's problem, not the visitor's:
		// treat it like an outage so a typo in the settings cannot lock the
		// owner out of wp-admin, and show it on the settings page.
		if ( array_intersect( $codes, array( 'invalid-secret', 'site-suspended' ) ) ) {
			return self::unreachable( implode( ', ', $codes ) );
		}

		return self::refusal();
	}

	/**
	 * The error shown to a visitor whose check failed.
	 *
	 * @return WP_Error
	 */
	private static function refusal() {
		return new WP_Error(
			'sharkcaptcha_failed',
			__( 'Please complete the "Verify you are human" check and try again.', 'sharkcaptcha' )
		);
	}

	/**
	 * The service could not give an answer. Remember it for the settings page,
	 * then follow the owner's choice: let the form through (default) or refuse.
	 *
	 * @param string $reason What went wrong.
	 * @return true|WP_Error
	 */
	private static function unreachable( $reason ) {
		set_transient(
			self::LAST_ERROR,
			array(
				'time'   => time(),
				'reason' => substr( (string) $reason, 0, 200 ),
			),
			WEEK_IN_SECONDS
		);

		if ( 'closed' === SharkCaptcha_Settings::get( 'unreachable' ) ) {
			return new WP_Error(
				'sharkcaptcha_unavailable',
				__( 'The human verification service is not available right now. Please try again in a few minutes.', 'sharkcaptcha' )
			);
		}

		return true;
	}

	/**
	 * Requests that never need a check: allowlisted IPs.
	 *
	 * @return bool
	 */
	private static function is_exempt() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return '' !== $ip && in_array( $ip, SharkCaptcha_Settings::allowed_ips(), true );
	}

	/**
	 * Check both keys from the settings page.
	 *
	 * The site key is checked the way visitors' browsers will use it: a
	 * challenge request sent with this site's address as its Origin, so a
	 * wrong key or a domain that does not match the one set at CDNShark shows
	 * up here instead of as a login form that refuses everyone.
	 *
	 * The secret is checked with a dummy token: "invalid-secret" means a wrong
	 * secret, any token error means the secret is good.
	 *
	 * @param string $sitekey Site key to test.
	 * @param string $secret  Secret to test.
	 * @return array{ok: bool, message: string}
	 */
	public static function test_connection( $sitekey, $secret ) {
		$site = self::test_sitekey( $sitekey );
		if ( ! $site['ok'] ) {
			return $site;
		}

		$response = wp_remote_post(
			SHARKCAPTCHA_SERVICE_URL . '/captcha/siteverify',
			array(
				'timeout' => 10,
				'body'    => array(
					'secret' => (string) $secret,
					'token'  => 'connection-test',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				/* translators: %s: error message from WordPress HTTP API */
				'message' => sprintf( __( 'Could not reach CDNShark: %s', 'sharkcaptcha' ), $response->get_error_message() ),
			);
		}

		$body  = json_decode( wp_remote_retrieve_body( $response ), true );
		$codes = is_array( $body ) && isset( $body['error-codes'] ) && is_array( $body['error-codes'] ) ? $body['error-codes'] : array();

		if ( in_array( 'invalid-secret', $codes, true ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'CDNShark does not recognise this secret. Copy it again from your CDNShark dashboard (CAPTCHA → your site).', 'sharkcaptcha' ),
			);
		}

		if ( in_array( 'site-suspended', $codes, true ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'This CAPTCHA site is suspended. Please contact CDNShark support.', 'sharkcaptcha' ),
			);
		}

		if ( ! is_array( $body ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array(
				'ok'      => false,
				/* translators: %d: HTTP status code */
				'message' => sprintf( __( 'Unexpected answer from CDNShark (HTTP %d). Please try again later.', 'sharkcaptcha' ), (int) wp_remote_retrieve_response_code( $response ) ),
			);
		}

		return array(
			'ok'      => true,
			'message' => __( 'Connected: CDNShark accepted your site key and secret for this site.', 'sharkcaptcha' ),
		);
	}

	/**
	 * Ask for a challenge as this site's pages will.
	 *
	 * @param string $sitekey Site key to test.
	 * @return array{ok: bool, message: string}
	 */
	private static function test_sitekey( $sitekey ) {
		$origin   = home_url();
		$response = wp_remote_get(
			add_query_arg( 'sitekey', rawurlencode( (string) $sitekey ), SHARKCAPTCHA_SERVICE_URL . '/captcha/challenge' ),
			array(
				'timeout' => 10,
				'headers' => array(
					'Origin' => $origin,
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				/* translators: %s: error message from WordPress HTTP API */
				'message' => sprintf( __( 'Could not reach CDNShark: %s', 'sharkcaptcha' ), $response->get_error_message() ),
			);
		}

		$body  = json_decode( wp_remote_retrieve_body( $response ), true );
		$error = is_array( $body ) && isset( $body['error'] ) ? (string) $body['error'] : '';

		// The challenge endpoint always exists, so a 404 can only mean an unknown
		// key. The CDN in front of it may swap the JSON body for an HTML error
		// page, so the status is all there is to go on.
		if ( 'unknown-sitekey' === $error || 404 === (int) wp_remote_retrieve_response_code( $response ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'CDNShark does not recognise this site key, or the site is switched off. Copy it again from your CDNShark dashboard.', 'sharkcaptcha' ),
			);
		}

		if ( 'domain-not-allowed' === $error ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: this site's hostname */
					__( 'This site key is not set up for %s. In your CDNShark dashboard, set the CAPTCHA site\'s domain to this site\'s domain (or leave it empty).', 'sharkcaptcha' ),
					wp_parse_url( $origin, PHP_URL_HOST )
				),
			);
		}

		if ( 'site-suspended' === $error ) {
			return array(
				'ok'      => false,
				'message' => __( 'This CAPTCHA site is suspended. Please contact CDNShark support.', 'sharkcaptcha' ),
			);
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! isset( $body['challenge'] ) ) {
			return array(
				'ok'      => false,
				/* translators: %d: HTTP status code */
				'message' => sprintf( __( 'Unexpected answer from CDNShark (HTTP %d). Please try again later.', 'sharkcaptcha' ), (int) wp_remote_retrieve_response_code( $response ) ),
			);
		}

		return array(
			'ok'      => true,
			'message' => '',
		);
	}
}
