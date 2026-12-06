<?php
/**
 * Plugin settings: one option array, with optional wp-config.php constants
 * for the keys.
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and normalises the plugin's settings.
 */
class SharkCaptcha_Settings {

	const OPTION = 'sharkcaptcha_settings';

	/**
	 * Forms that can be protected and whether each is on by default. Checkout
	 * is off: it is a high-value form and owners should choose to add a step.
	 *
	 * Kept apart from the labels in forms() so reading settings never loads
	 * translations (settings are read at plugins_loaded, before init).
	 */
	const FORM_DEFAULTS = array(
		'login'           => true,
		'register'        => true,
		'lostpassword'    => true,
		'resetpass'       => true,
		'comments'        => true,
		'wc_login'        => true,
		'wc_register'     => true,
		'wc_lostpassword' => true,
		'wc_checkout'     => false,
		'cf7'             => true,
		'wpforms'         => true,
	);

	/**
	 * Labels for the settings page (call at init or later). Same keys as
	 * FORM_DEFAULTS.
	 *
	 * @return array<string, array{label: string, group: string}>
	 */
	public static function forms() {
		return array(
			'login'           => array(
				'label' => __( 'Login', 'sharkcaptcha' ),
				'group' => 'WordPress',
			),
			'register'        => array(
				'label' => __( 'Registration', 'sharkcaptcha' ),
				'group' => 'WordPress',
			),
			'lostpassword'    => array(
				'label' => __( 'Lost password', 'sharkcaptcha' ),
				'group' => 'WordPress',
			),
			'resetpass'       => array(
				'label' => __( 'Reset password', 'sharkcaptcha' ),
				'group' => 'WordPress',
			),
			'comments'        => array(
				'label' => __( 'Comments', 'sharkcaptcha' ),
				'group' => 'WordPress',
			),
			'wc_login'        => array(
				'label' => __( 'My Account login', 'sharkcaptcha' ),
				'group' => 'WooCommerce',
			),
			'wc_register'     => array(
				'label' => __( 'My Account registration', 'sharkcaptcha' ),
				'group' => 'WooCommerce',
			),
			'wc_lostpassword' => array(
				'label' => __( 'Lost password', 'sharkcaptcha' ),
				'group' => 'WooCommerce',
			),
			'wc_checkout'     => array(
				'label' => __( 'Checkout', 'sharkcaptcha' ),
				'group' => 'WooCommerce',
			),
			'cf7'             => array(
				'label' => __( 'All forms', 'sharkcaptcha' ),
				'group' => 'Contact Form 7',
			),
			'wpforms'         => array(
				'label' => __( 'All forms', 'sharkcaptcha' ),
				'group' => 'WPForms',
			),
		);
	}

	/**
	 * Defaults for a fresh install.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'sitekey'         => '',
			'secret'          => '',
			'theme'           => 'auto',
			'forms'           => self::FORM_DEFAULTS,
			'skip_logged_in'  => true,
			'allow_ips'       => '',
			// What to do when the service cannot be reached: 'open' lets the
			// form through (an outage must never lock owners out of wp-admin),
			// 'closed' refuses it.
			'unreachable'     => 'open',
			// Block XML-RPC (xmlrpc.php) entirely. Off by default: Jetpack and
			// the WordPress mobile app need it. When on, it disables XML-RPC
			// logins and strips system.multicall / pingback — the brute-force
			// amplifier that never reaches the login CAPTCHA.
			'block_xmlrpc'    => false,
			// Hide the public lists an attacker uses to turn "some site" into a
			// named target: the /wp-json/wp/v2/users REST list, the users
			// sitemap, and ?author=N scans that leak login names. Off by default;
			// anonymous callers only — logged-in admins and API clients that can
			// list users are unaffected.
			'block_user_enum' => false,
			// Login lockout: after a run of failed logins from one IP, refuse
			// further attempts for a while. The brute-force backstop the CAPTCHA
			// cannot be when the verifier fails open (see 'unreachable').
			'lockout'         => false,
			'lockout_max'     => 5,
			'lockout_minutes' => 15,
		);
	}

	/**
	 * Stored settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$merged = array_merge( self::defaults(), $stored );

		$merged['forms'] = array_merge(
			self::defaults()['forms'],
			isset( $stored['forms'] ) && is_array( $stored['forms'] ) ? $stored['forms'] : array()
		);

		return $merged;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * The site key: the SHARKCAPTCHA_SITEKEY constant wins over the stored value.
	 *
	 * @return string
	 */
	public static function sitekey() {
		if ( defined( 'SHARKCAPTCHA_SITEKEY' ) && SHARKCAPTCHA_SITEKEY ) {
			return (string) SHARKCAPTCHA_SITEKEY;
		}

		return (string) self::get( 'sitekey' );
	}

	/**
	 * The secret: the SHARKCAPTCHA_SECRET constant wins over the stored value.
	 *
	 * @return string
	 */
	public static function secret() {
		if ( defined( 'SHARKCAPTCHA_SECRET' ) && SHARKCAPTCHA_SECRET ) {
			return (string) SHARKCAPTCHA_SECRET;
		}

		return (string) self::get( 'secret' );
	}

	/**
	 * Whether a key is set by a constant (the settings field is then read-only).
	 *
	 * @param string $which 'sitekey' or 'secret'.
	 * @return bool
	 */
	public static function from_constant( $which ) {
		$name = 'sitekey' === $which ? 'SHARKCAPTCHA_SITEKEY' : 'SHARKCAPTCHA_SECRET';

		return defined( $name ) && constant( $name );
	}

	/**
	 * Both keys present.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::sitekey() && '' !== self::secret();
	}

	/**
	 * Is protection switched on for this form?
	 *
	 * @param string $form Key from FORM_DEFAULTS.
	 * @return bool
	 */
	public static function protects( $form ) {
		$forms = self::get( 'forms' );

		return ! empty( $forms[ $form ] );
	}

	/**
	 * Should XML-RPC (xmlrpc.php) be blocked entirely? This is not a form: it
	 * has no widget, so the login CAPTCHA never covers it.
	 *
	 * @return bool
	 */
	public static function blocks_xmlrpc() {
		return (bool) self::get( 'block_xmlrpc' );
	}

	/**
	 * Should public username / author enumeration be blocked? Not a form: these
	 * are read endpoints (REST users list, users sitemap, ?author=N), with no
	 * widget to show.
	 *
	 * @return bool
	 */
	public static function blocks_user_enum() {
		return (bool) self::get( 'block_user_enum' );
	}

	/**
	 * Is login lockout switched on?
	 *
	 * @return bool
	 */
	public static function locks_logins() {
		return (bool) self::get( 'lockout' );
	}

	/**
	 * Failed logins from one IP before it is locked out (at least 1).
	 *
	 * @return int
	 */
	public static function lockout_max() {
		return max( 1, (int) self::get( 'lockout_max' ) );
	}

	/**
	 * How long a lockout lasts, in minutes (at least 1). Doubles as the window
	 * over which failures are counted.
	 *
	 * @return int
	 */
	public static function lockout_minutes() {
		return max( 1, (int) self::get( 'lockout_minutes' ) );
	}

	/**
	 * Widget theme: auto, light or dark.
	 *
	 * @return string
	 */
	public static function theme() {
		$theme = (string) self::get( 'theme' );

		return in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ? $theme : 'auto';
	}

	/**
	 * Allowlisted IP addresses (exact matches), one per line or comma separated.
	 *
	 * @return string[]
	 */
	public static function allowed_ips() {
		$raw = (string) self::get( 'allow_ips' );
		$ips = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );

		return array_values( array_filter( $ips, 'rest_is_ip_address' ) );
	}

	/**
	 * Sanitise the settings form (register_setting callback).
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$current  = self::all();
		$clean    = array();

		// Keys: keep the stored value when the field is managed by a constant
		// (it is not submitted) or left blank on purpose for the secret.
		$clean['sitekey'] = isset( $input['sitekey'] ) ? sanitize_text_field( wp_unslash( $input['sitekey'] ) ) : $current['sitekey'];
		$secret           = isset( $input['secret'] ) ? sanitize_text_field( wp_unslash( $input['secret'] ) ) : '';
		$clean['secret']  = '' !== $secret ? $secret : $current['secret'];

		$theme          = isset( $input['theme'] ) ? sanitize_key( $input['theme'] ) : 'auto';
		$clean['theme'] = in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ? $theme : 'auto';

		$clean['forms'] = array();
		foreach ( array_keys( self::FORM_DEFAULTS ) as $key ) {
			$clean['forms'][ $key ] = ! empty( $input['forms'][ $key ] );
		}

		$clean['skip_logged_in'] = ! empty( $input['skip_logged_in'] );

		$ips = isset( $input['allow_ips'] ) ? sanitize_textarea_field( wp_unslash( $input['allow_ips'] ) ) : '';
		$ips = preg_split( '/[\s,]+/', $ips, -1, PREG_SPLIT_NO_EMPTY );

		$clean['allow_ips'] = implode( "\n", array_filter( $ips, 'rest_is_ip_address' ) );

		$unreachable          = isset( $input['unreachable'] ) ? sanitize_key( $input['unreachable'] ) : 'open';
		$clean['unreachable'] = in_array( $unreachable, array( 'open', 'closed' ), true ) ? $unreachable : $defaults['unreachable'];

		$clean['block_xmlrpc'] = ! empty( $input['block_xmlrpc'] );

		$clean['block_user_enum'] = ! empty( $input['block_user_enum'] );

		$clean['lockout'] = ! empty( $input['lockout'] );

		$max                  = isset( $input['lockout_max'] ) ? absint( $input['lockout_max'] ) : $defaults['lockout_max'];
		$clean['lockout_max'] = ( $max >= 1 && $max <= 100 ) ? $max : $defaults['lockout_max'];

		$mins                     = isset( $input['lockout_minutes'] ) ? absint( $input['lockout_minutes'] ) : $defaults['lockout_minutes'];
		$clean['lockout_minutes'] = ( $mins >= 1 && $mins <= 1440 ) ? $mins : $defaults['lockout_minutes'];

		return $clean;
	}
}
