<?php
/**
 * WordPress core forms: login, registration, lost password, reset password,
 * comments.
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * Core form integration.
 */
class SharkCaptcha_Core {

	/**
	 * Register hooks for the forms the owner switched on.
	 */
	public static function init() {
		if ( SharkCaptcha_Settings::protects( 'login' ) ) {
			add_action( 'login_form', array( __CLASS__, 'render_login' ) );
			// wp_login_form() (login widgets, block themes) has no action, only this filter.
			add_filter( 'login_form_middle', array( __CLASS__, 'login_form_middle' ) );
			add_filter( 'authenticate', array( __CLASS__, 'check_login' ), 99, 3 );
		}

		if ( SharkCaptcha_Settings::protects( 'register' ) ) {
			add_action( 'register_form', array( __CLASS__, 'render_register' ) );
			add_filter( 'registration_errors', array( __CLASS__, 'check_register' ), 10, 1 );
		}

		if ( SharkCaptcha_Settings::protects( 'lostpassword' ) ) {
			add_action( 'lostpassword_form', array( __CLASS__, 'render_lostpassword' ) );
		}
		// Also WooCommerce's lost-password form goes through retrieve_password(),
		// so one handler decides for both (see check_lostpassword()).
		add_action( 'lostpassword_post', array( __CLASS__, 'check_lostpassword' ), 10, 1 );

		if ( SharkCaptcha_Settings::protects( 'resetpass' ) ) {
			add_action( 'resetpass_form', array( __CLASS__, 'render_resetpass' ) );
			add_action( 'validate_password_reset', array( __CLASS__, 'check_resetpass' ), 10, 1 );
		}

		if ( SharkCaptcha_Settings::protects( 'comments' ) ) {
			add_filter( 'comment_form_submit_field', array( __CLASS__, 'comment_field' ), 10, 1 );
			add_filter( 'preprocess_comment', array( __CLASS__, 'check_comment' ), 1, 1 );
		}

		// XML-RPC has no form and no widget, so the login CAPTCHA never sees it:
		// xmlrpc.php system.multicall batches password guesses in one request,
		// bypassing every login control. When the owner switches it on, close
		// the endpoint off entirely.
		if ( SharkCaptcha_Settings::blocks_xmlrpc() ) {
			self::block_xmlrpc();
		}

		// Username / author enumeration is how an attacker turns "some site" into
		// "log in as sharkadmin". Hide the public lists and refuse ?author=N scans.
		if ( SharkCaptcha_Settings::blocks_user_enum() ) {
			add_filter( 'rest_endpoints', array( __CLASS__, 'hide_user_rest_routes' ) );
			add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'drop_users_sitemap' ), 10, 2 );
			add_action( 'init', array( __CLASS__, 'block_author_scan' ) );
		}

		// Login lockout runs even when the login CAPTCHA is off: it is the
		// backstop for the verifier failing open, and covers wp-login.php and
		// WooCommerce's My Account form (both reach the authenticate filter).
		if ( SharkCaptcha_Settings::locks_logins() ) {
			// Last on the filter, so a lock wins even if an earlier authenticate
			// filter already accepted the right password.
			add_filter( 'authenticate', array( __CLASS__, 'enforce_lockout' ), PHP_INT_MAX, 3 );
			add_action( 'wp_login_failed', array( __CLASS__, 'count_failed_login' ), 10, 1 );
			add_action( 'wp_login', array( __CLASS__, 'clear_login_failures' ), 10, 1 );
		}
	}

	/**
	 * Shut XML-RPC down: disable the authenticated methods (wp.getUsersBlogs
	 * and friends, the ones brute-force tools call) and strip the multicall
	 * amplifier and pingback from what the endpoint advertises.
	 */
	private static function block_xmlrpc() {
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', array( __CLASS__, 'strip_xmlrpc_methods' ) );
	}

	/**
	 * Remove the methods used to amplify brute force and reflection.
	 *
	 * @param array $methods Advertised XML-RPC methods.
	 * @return array
	 */
	public static function strip_xmlrpc_methods( $methods ) {
		unset(
			$methods['system.multicall'],
			$methods['pingback.ping'],
			$methods['pingback.extensions.getPingbacks']
		);

		return $methods;
	}

	/**
	 * Hide the REST users endpoint from callers who cannot already list users.
	 * /wp-json/wp/v2/users is unauthenticated by default and returns every
	 * author's login slug — instant user enumeration. /users/me and
	 * authenticated access stay: calling current_user_can() here first makes
	 * WordPress resolve the request's own credentials (cookie or application
	 * password), so a genuine admin or API client is not shut out.
	 *
	 * @param array $endpoints REST route map.
	 * @return array
	 */
	public static function hide_user_rest_routes( $endpoints ) {
		if ( current_user_can( 'list_users' ) ) {
			return $endpoints;
		}

		foreach ( array( '/wp/v2/users', '/wp/v2/users/(?P<id>[\d]+)' ) as $route ) {
			unset( $endpoints[ $route ] );
		}

		return $endpoints;
	}

	/**
	 * Drop the users provider from wp-sitemap.xml — another public list of
	 * author slugs.
	 *
	 * @param mixed  $provider The provider, or false to skip it.
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public static function drop_users_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Refuse ?author=N scans. A numeric author query exists only to map a user
	 * ID to a login name (WordPress 301s it to /author/{login}), so an anonymous
	 * visitor gets a 404 instead. Logged-in users and wp-admin are untouched.
	 */
	public static function block_author_scan() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public GET, no form to protect; we only detect an enumeration scan.
		$author = isset( $_GET['author'] ) ? sanitize_text_field( wp_unslash( $_GET['author'] ) ) : '';

		if ( '' !== $author && preg_match( '/^\d+$/', $author ) ) {
			wp_die(
				esc_html__( 'Not found.', 'sharkcaptcha' ),
				'',
				array( 'response' => 404 )
			);
		}
	}

	/**
	 * Refuse a login from an IP that is currently locked out. Runs last on the
	 * authenticate filter so it overrides a correct password — the point is to
	 * stop a guessing run even if it eventually guesses right. Scope matches
	 * count_failed_login(), so REST/XML-RPC traffic is left to its own controls.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Submitted username.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public static function enforce_lockout( $user, $username, $password ) {
		unset( $password );

		if ( ! self::lockout_scope() || '' === (string) $username ) {
			return $user;
		}

		$ip = self::client_ip();
		if ( self::ip_exempt( $ip ) || false === get_transient( self::lock_key( $ip ) ) ) {
			return $user;
		}

		$minutes = SharkCaptcha_Settings::lockout_minutes();

		return new WP_Error(
			'sharkcaptcha_locked',
			sprintf(
				/* translators: %d: number of minutes */
				_n(
					'Too many failed sign-in attempts. Please wait %d minute and try again.',
					'Too many failed sign-in attempts. Please wait %d minutes and try again.',
					$minutes,
					'sharkcaptcha'
				),
				$minutes
			)
		);
	}

	/**
	 * Count a failed login against its source IP and arm the lock once the
	 * threshold is reached. The counter and the lock share one window, so a run
	 * of failures that stops is forgotten after that window.
	 *
	 * @param string $username Attempted username (unused; we key on IP).
	 */
	public static function count_failed_login( $username ) {
		unset( $username );

		if ( ! self::lockout_scope() ) {
			return;
		}

		$ip = self::client_ip();
		if ( self::ip_exempt( $ip ) ) {
			return;
		}

		$window = SharkCaptcha_Settings::lockout_minutes() * MINUTE_IN_SECONDS;
		$count  = (int) get_transient( self::fail_key( $ip ) ) + 1;

		set_transient( self::fail_key( $ip ), $count, $window );

		if ( $count >= SharkCaptcha_Settings::lockout_max() ) {
			set_transient( self::lock_key( $ip ), time(), $window );
		}
	}

	/**
	 * Clear an IP's failure count and lock after a successful login.
	 *
	 * @param string $user_login Login name (unused; we key on IP).
	 */
	public static function clear_login_failures( $user_login ) {
		unset( $user_login );

		$ip = self::client_ip();
		if ( '' === $ip ) {
			return;
		}

		delete_transient( self::fail_key( $ip ) );
		delete_transient( self::lock_key( $ip ) );
	}

	/**
	 * Only interactive browser logins are locked: wp-login.php and WooCommerce
	 * My Account both POST through the authenticate filter. REST (application
	 * passwords) and XML-RPC are excluded — XML-RPC has its own block — so a
	 * lockout is neither tripped by nor applied to API clients.
	 *
	 * @return bool
	 */
	private static function lockout_scope() {
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}

		return 'POST' === self::method();
	}

	/**
	 * The client IP, read the same way as the allowlist (REMOTE_ADDR): behind
	 * the CDN the origin is handed the real client address there.
	 *
	 * @return string
	 */
	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Is this IP missing, or on the allowlist (never challenged, never locked)?
	 *
	 * @param string $ip Client IP.
	 * @return bool
	 */
	private static function ip_exempt( $ip ) {
		return '' === $ip || in_array( $ip, SharkCaptcha_Settings::allowed_ips(), true );
	}

	/**
	 * Transient key for an IP's recent failure count.
	 *
	 * @param string $ip Client IP.
	 * @return string
	 */
	private static function fail_key( $ip ) {
		return 'sharkcaptcha_lo_f_' . md5( $ip );
	}

	/**
	 * Transient key marking an IP as locked out.
	 *
	 * @param string $ip Client IP.
	 * @return string
	 */
	private static function lock_key( $ip ) {
		return 'sharkcaptcha_lo_b_' . md5( $ip );
	}

	/**
	 * Is this request the wp-login.php screen (not WooCommerce, XML-RPC, REST)?
	 *
	 * @return bool
	 */
	private static function on_wp_login() {
		return isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'];
	}

	/** Widget on wp-login.php. */
	public static function render_login() {
		SharkCaptcha_Widget::render( 'login' );
	}

	/**
	 * Widget inside wp_login_form().
	 *
	 * @param string $content Existing markup.
	 * @return string
	 */
	public static function login_form_middle( $content ) {
		return $content . SharkCaptcha_Widget::html( 'login' );
	}

	/**
	 * Check logins posted to wp-login.php (which is also where wp_login_form()
	 * posts). Application passwords, XML-RPC and REST are left alone: they
	 * cannot show a widget. WooCommerce logins are checked by its integration.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Submitted username.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public static function check_login( $user, $username, $password ) {
		unset( $password );

		if ( ! self::on_wp_login() || 'POST' !== self::method() || '' === (string) $username ) {
			return $user;
		}

		$result = SharkCaptcha_Verifier::verify_request();

		return is_wp_error( $result ) ? $result : $user;
	}

	/** Widget on the wp-login.php registration form. */
	public static function render_register() {
		SharkCaptcha_Widget::render( 'register' );
	}

	/**
	 * Check wp-login.php registrations.
	 *
	 * @param WP_Error $errors Errors so far.
	 * @return WP_Error
	 */
	public static function check_register( $errors ) {
		if ( ! self::on_wp_login() ) {
			return $errors; // WooCommerce registrations are checked by its integration.
		}

		return self::add_error( $errors, SharkCaptcha_Verifier::verify_request() );
	}

	/** Widget on the wp-login.php lost-password form. */
	public static function render_lostpassword() {
		SharkCaptcha_Widget::render( 'lostpassword' );
	}

	/**
	 * Check lost-password requests, from wp-login.php or WooCommerce My Account.
	 *
	 * @param WP_Error $errors Errors so far (passed by reference semantics: an object).
	 */
	public static function check_lostpassword( $errors ) {
		if ( ! $errors instanceof WP_Error ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its own nonce; we only read which form this is.
		$from_woocommerce = isset( $_POST['wc_reset_password'] );

		if ( self::on_wp_login() && SharkCaptcha_Settings::protects( 'lostpassword' ) ) {
			self::add_error( $errors, SharkCaptcha_Verifier::verify_request() );
		} elseif ( $from_woocommerce && SharkCaptcha_Settings::protects( 'wc_lostpassword' ) && SharkCaptcha_WooCommerce::active() ) {
			self::add_error( $errors, SharkCaptcha_Verifier::verify_request() );
		}
	}

	/** Widget on the wp-login.php reset-password form. */
	public static function render_resetpass() {
		SharkCaptcha_Widget::render( 'resetpass' );
	}

	/**
	 * Check the new-password form on wp-login.php (only when it is submitted).
	 *
	 * @param WP_Error $errors Errors so far.
	 */
	public static function check_resetpass( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- core checks the reset key; we only detect a submission.
		if ( ! self::on_wp_login() || ! isset( $_POST['pass1'] ) || ! $errors instanceof WP_Error ) {
			return;
		}

		self::add_error( $errors, SharkCaptcha_Verifier::verify_request() );
	}

	/**
	 * Widget just above the comment submit button.
	 *
	 * @param string $submit_field Submit button markup.
	 * @return string
	 */
	public static function comment_field( $submit_field ) {
		if ( self::skip_for_user() ) {
			return $submit_field;
		}

		return SharkCaptcha_Widget::html( 'comments' ) . $submit_field;
	}

	/**
	 * Check new comments. Pingbacks, trackbacks, logged-in users (when the
	 * owner chose to skip them) and moderators replying from wp-admin pass.
	 *
	 * @param array $commentdata Comment being saved.
	 * @return array
	 */
	public static function check_comment( $commentdata ) {
		$type = isset( $commentdata['comment_type'] ) ? $commentdata['comment_type'] : '';

		if ( in_array( $type, array( 'pingback', 'trackback' ), true ) ) {
			return $commentdata;
		}

		if ( self::skip_for_user() || ( wp_doing_ajax() && current_user_can( 'moderate_comments' ) ) ) {
			return $commentdata;
		}

		// Only comments posted through the front-end form.
		if ( ! isset( $GLOBALS['pagenow'] ) || 'wp-comments-post.php' !== $GLOBALS['pagenow'] ) {
			return $commentdata;
		}

		$result = SharkCaptcha_Verifier::verify_request();
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				esc_html__( 'Comment not posted', 'sharkcaptcha' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		return $commentdata;
	}

	/**
	 * Logged-in visitors skip the check when the owner chose so.
	 *
	 * @return bool
	 */
	public static function skip_for_user() {
		return is_user_logged_in() && SharkCaptcha_Settings::get( 'skip_logged_in' );
	}

	/**
	 * Merge a verdict into a WP_Error collection.
	 *
	 * @param WP_Error      $errors  Collection.
	 * @param true|WP_Error $verdict Result of verification.
	 * @return WP_Error
	 */
	public static function add_error( $errors, $verdict ) {
		if ( is_wp_error( $verdict ) ) {
			$errors->add( $verdict->get_error_code(), $verdict->get_error_message() );
		}

		return $errors;
	}

	/**
	 * HTTP method of the current request.
	 *
	 * @return string
	 */
	private static function method() {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	}
}
