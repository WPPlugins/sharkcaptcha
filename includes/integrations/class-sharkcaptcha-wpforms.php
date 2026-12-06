<?php
/**
 * WPForms (Lite and Pro).
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * WPForms integration.
 */
class SharkCaptcha_WPForms {

	/**
	 * Register hooks when WPForms is active and protection is on.
	 */
	public static function init() {
		if ( ! function_exists( 'wpforms' ) || ! SharkCaptcha_Settings::protects( 'wpforms' ) ) {
			return;
		}

		add_action( 'wpforms_display_submit_before', array( __CLASS__, 'render' ), 10, 1 );
		add_action( 'wpforms_process', array( __CLASS__, 'check' ), 10, 3 );
	}

	/**
	 * Widget above the submit button.
	 *
	 * @param array $form_data Form settings.
	 */
	public static function render( $form_data ) {
		unset( $form_data );

		if ( SharkCaptcha_Core::skip_for_user() ) {
			return;
		}
		SharkCaptcha_Widget::render( 'wpforms' );
	}

	/**
	 * Refuse the submission when the check fails.
	 *
	 * @param array $fields    Submitted fields.
	 * @param array $entry     Raw entry.
	 * @param array $form_data Form settings.
	 */
	public static function check( $fields, $entry, $form_data ) {
		unset( $fields, $entry );

		if ( SharkCaptcha_Core::skip_for_user() ) {
			return;
		}

		$result = SharkCaptcha_Verifier::verify_request();
		if ( ! is_wp_error( $result ) ) {
			return;
		}

		$process = self::process();
		$form_id = isset( $form_data['id'] ) ? absint( $form_data['id'] ) : 0;

		if ( $process && $form_id ) {
			$process->errors[ $form_id ]['header'] = $result->get_error_message();
		}
	}

	/**
	 * WPForms' form processor, across versions (obj() in 1.7, get() in 1.8+).
	 *
	 * @return object|null
	 */
	private static function process() {
		$wpforms = wpforms();

		if ( method_exists( $wpforms, 'get' ) ) {
			$process = $wpforms->get( 'process' );
			if ( is_object( $process ) ) {
				return $process;
			}
		}

		if ( method_exists( $wpforms, 'obj' ) ) {
			$process = $wpforms->obj( 'process' );
			if ( is_object( $process ) ) {
				return $process;
			}
		}

		return isset( $wpforms->process ) && is_object( $wpforms->process ) ? $wpforms->process : null;
	}
}
