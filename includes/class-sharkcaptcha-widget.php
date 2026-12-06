<?php
/**
 * Renders the widget and loads its script only on pages that show it.
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * Widget markup and script loading.
 */
class SharkCaptcha_Widget {

	/**
	 * The widget markup. Loads the scripts on first use, in the footer, so
	 * pages without a protected form never fetch anything from CDNShark.
	 *
	 * @param string $context Short name of the form, for styling hooks.
	 * @return string HTML.
	 */
	public static function html( $context = '' ) {
		self::enqueue();

		$html = sprintf(
			'<div class="sharkcaptcha" data-sitekey="%1$s" data-theme="%2$s"%3$s></div>',
			esc_attr( SharkCaptcha_Settings::sitekey() ),
			esc_attr( SharkCaptcha_Settings::theme() ),
			'' !== $context ? ' data-sharkcaptcha-context="' . esc_attr( $context ) . '"' : ''
		);

		/**
		 * Filter the widget markup.
		 *
		 * @param string $html    Widget HTML.
		 * @param string $context Form name (login, register, comments, cf7, ...).
		 */
		$html = (string) apply_filters( 'sharkcaptcha_widget_html', $html, $context );

		// Sanitized after the filter, so a filter cannot add scripts or event
		// handlers to the forms this markup is placed in.
		return wp_kses( $html, self::allowed_html() );
	}

	/**
	 * The tags and attributes the widget markup may contain.
	 *
	 * @return array wp_kses() allowed-HTML list.
	 */
	public static function allowed_html() {
		$attrs = array(
			'class'  => true,
			'id'     => true,
			'style'  => true,
			'data-*' => true,
		);

		return array(
			'div'  => $attrs,
			'span' => $attrs,
		);
	}

	/**
	 * Echo the widget, with a little spacing for forms that have none.
	 *
	 * @param string $context Short name of the form.
	 */
	public static function render( $context = '' ) {
		echo wp_kses(
			'<div class="sharkcaptcha-wrap" style="margin:12px 0;">' . self::html( $context ) . '</div>',
			self::allowed_html()
		);
	}

	/**
	 * Load the SharkCaptcha widget and this plugin's small helper.
	 */
	public static function enqueue() {
		if ( wp_script_is( 'sharkcaptcha', 'enqueued' ) ) {
			return;
		}

		// The widget is SharkCaptcha's hosted script (like reCAPTCHA or Turnstile):
		// it talks to the service, so it is loaded from the service. Its version is
		// managed there; no ?ver= so browsers and the CDN cache it as served.
		wp_enqueue_script(
			'sharkcaptcha',
			SHARKCAPTCHA_SERVICE_URL . '/captcha/v1/api',
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- versioned by the service.
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_enqueue_script(
			'sharkcaptcha-wp',
			SHARKCAPTCHA_URL . 'assets/js/sharkcaptcha-wp.js',
			array(),
			SHARKCAPTCHA_VERSION,
			true
		);
	}
}
