<?php
/**
 * WooCommerce: My Account login, registration, lost password; checkout.
 *
 * The lost-password check itself lives in SharkCaptcha_Core::check_lostpassword(),
 * because WooCommerce's form goes through the same core hook.
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce integration.
 */
class SharkCaptcha_WooCommerce {

	/**
	 * Is WooCommerce running?
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Register hooks for the forms the owner switched on.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}

		if ( SharkCaptcha_Settings::protects( 'wc_login' ) ) {
			add_action( 'woocommerce_login_form', array( __CLASS__, 'render_login' ) );
			add_filter( 'woocommerce_process_login_errors', array( __CLASS__, 'check' ), 10, 1 );
		}

		if ( SharkCaptcha_Settings::protects( 'wc_register' ) ) {
			add_action( 'woocommerce_register_form', array( __CLASS__, 'render_register' ) );
			add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'check' ), 10, 1 );
		}

		if ( SharkCaptcha_Settings::protects( 'wc_lostpassword' ) ) {
			add_action( 'woocommerce_lostpassword_form', array( __CLASS__, 'render_lostpassword' ) );
		}

		if ( SharkCaptcha_Settings::protects( 'wc_checkout' ) ) {
			add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render_checkout' ) );
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'check_checkout' ), 10, 2 );
		}
	}

	/** Widget on the My Account login form. */
	public static function render_login() {
		SharkCaptcha_Widget::render( 'wc_login' );
	}

	/** Widget on the My Account registration form. */
	public static function render_register() {
		SharkCaptcha_Widget::render( 'wc_register' );
	}

	/** Widget on the My Account lost-password form. */
	public static function render_lostpassword() {
		SharkCaptcha_Widget::render( 'wc_lostpassword' );
	}

	/**
	 * Widget above the Place order button. Checkout is classic-shortcode only;
	 * the block-based checkout is not covered yet.
	 */
	public static function render_checkout() {
		if ( SharkCaptcha_Core::skip_for_user() ) {
			return;
		}
		SharkCaptcha_Widget::render( 'wc_checkout' );
	}

	/**
	 * Check login or registration (both filters pass a WP_Error to add to).
	 *
	 * @param WP_Error $errors Errors so far.
	 * @return WP_Error
	 */
	public static function check( $errors ) {
		if ( ! $errors instanceof WP_Error ) {
			return $errors;
		}

		return SharkCaptcha_Core::add_error( $errors, SharkCaptcha_Verifier::verify_request() );
	}

	/**
	 * Check checkout.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Errors so far.
	 */
	public static function check_checkout( $data, $errors ) {
		unset( $data );

		if ( SharkCaptcha_Core::skip_for_user() || ! $errors instanceof WP_Error ) {
			return;
		}

		SharkCaptcha_Core::add_error( $errors, SharkCaptcha_Verifier::verify_request() );
	}
}
