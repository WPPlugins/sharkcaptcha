<?php
/**
 * Contact Form 7.
 *
 * Every form gets the widget just above its submit button, or wherever the
 * form author placed a [sharkcaptcha] tag. A failed check marks the submission
 * as spam, so CF7 shows its usual "could not send" message.
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * Contact Form 7 integration.
 */
class SharkCaptcha_CF7 {

	/**
	 * Register hooks when CF7 is active and protection is on.
	 */
	public static function init() {
		if ( ! defined( 'WPCF7_VERSION' ) || ! SharkCaptcha_Settings::protects( 'cf7' ) ) {
			return;
		}

		add_action( 'wpcf7_init', array( __CLASS__, 'register_tag' ) );
		add_filter( 'wpcf7_form_elements', array( __CLASS__, 'insert_widget' ), 20, 1 );
		add_filter( 'wpcf7_spam', array( __CLASS__, 'check' ), 9, 1 );
	}

	/** [sharkcaptcha] form tag, for authors who want to choose the position. */
	public static function register_tag() {
		if ( function_exists( 'wpcf7_add_form_tag' ) ) {
			wpcf7_add_form_tag( 'sharkcaptcha', array( __CLASS__, 'tag_html' ) );
		}
	}

	/**
	 * Markup for the [sharkcaptcha] tag.
	 *
	 * @return string
	 */
	public static function tag_html() {
		return SharkCaptcha_Widget::html( 'cf7' );
	}

	/**
	 * Add the widget above the submit button when the form has no tag.
	 *
	 * @param string $elements Rendered form fields.
	 * @return string
	 */
	public static function insert_widget( $elements ) {
		if ( false !== strpos( $elements, 'class="sharkcaptcha"' ) ) {
			return $elements; // Placed with [sharkcaptcha].
		}

		$widget  = SharkCaptcha_Widget::html( 'cf7' );
		$updated = preg_replace_callback(
			'/<(?:input|button)\b[^>]*\bwpcf7-submit\b[^>]*>/i',
			function ( $found ) use ( $widget ) {
				return $widget . $found[0];
			},
			$elements,
			1,
			$count
		);

		// No recognisable submit button: append, so the form is never unprotected.
		return $count > 0 && is_string( $updated ) ? $updated : $elements . $widget;
	}

	/**
	 * Mark the submission as spam when the check fails.
	 *
	 * @param bool $spam Spam verdict so far.
	 * @return bool
	 */
	public static function check( $spam ) {
		if ( $spam || SharkCaptcha_Core::skip_for_user() ) {
			return $spam;
		}

		return is_wp_error( SharkCaptcha_Verifier::verify_request() );
	}
}
