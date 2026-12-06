<?php
/**
 * Plugin Name:       SharkCaptcha - Bot Protection for Login, Comments & Forms
 * Plugin URI:        https://cdnshark.com/sharkcaptcha/wordpress
 * Description:       CAPTCHA for WordPress login, registration, comments, WooCommerce, Contact Form 7 and WPForms. No image puzzles, no tracking cookies.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            CDNShark
 * Author URI:        https://cdnshark.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sharkcaptcha
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

define( 'SHARKCAPTCHA_VERSION', '1.0.2' );
define( 'SHARKCAPTCHA_FILE', __FILE__ );
define( 'SHARKCAPTCHA_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHARKCAPTCHA_URL', plugin_dir_url( __FILE__ ) );

/*
 * The service the widget and verification talk to. Overridable in wp-config.php
 * for testing; site owners never need to change it.
 */
if ( ! defined( 'SHARKCAPTCHA_SERVICE_URL' ) ) {
	define( 'SHARKCAPTCHA_SERVICE_URL', 'https://captcha.cdnshark.com' );
}

require_once SHARKCAPTCHA_DIR . 'includes/class-sharkcaptcha-settings.php';
require_once SHARKCAPTCHA_DIR . 'includes/class-sharkcaptcha-verifier.php';
require_once SHARKCAPTCHA_DIR . 'includes/class-sharkcaptcha-widget.php';
require_once SHARKCAPTCHA_DIR . 'includes/class-sharkcaptcha-admin.php';
require_once SHARKCAPTCHA_DIR . 'includes/integrations/class-sharkcaptcha-core.php';
require_once SHARKCAPTCHA_DIR . 'includes/integrations/class-sharkcaptcha-woocommerce.php';
require_once SHARKCAPTCHA_DIR . 'includes/integrations/class-sharkcaptcha-cf7.php';
require_once SHARKCAPTCHA_DIR . 'includes/integrations/class-sharkcaptcha-wpforms.php';

/**
 * Wire everything up once all plugins are loaded, so the WooCommerce, Contact
 * Form 7 and WPForms integrations can tell whether those plugins are active.
 */
function sharkcaptcha_boot() {
	if ( is_admin() ) {
		SharkCaptcha_Admin::init();
	}

	// Emergency switch: define( 'SHARKCAPTCHA_DISABLE', true ); in wp-config.php.
	if ( defined( 'SHARKCAPTCHA_DISABLE' ) && SHARKCAPTCHA_DISABLE ) {
		return;
	}

	// Nothing to protect with until both keys are set.
	if ( ! SharkCaptcha_Settings::is_configured() ) {
		return;
	}

	SharkCaptcha_Core::init();
	SharkCaptcha_WooCommerce::init();
	SharkCaptcha_CF7::init();
	SharkCaptcha_WPForms::init();
}
add_action( 'plugins_loaded', 'sharkcaptcha_boot' );

/**
 * Suggested text for the site's privacy policy (Settings → Privacy).
 */
function sharkcaptcha_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	$host = wp_parse_url( SHARKCAPTCHA_SERVICE_URL, PHP_URL_HOST );
	$text = sprintf(
		/* translators: %s: the CAPTCHA service hostname, e.g. captcha.cdnshark.com */
		__( 'Some forms on this site (such as login, registration, comments and contact forms) are protected by SharkCaptcha, a service of CDNShark. When one of these forms is shown, your browser fetches a small challenge from %s and solves it, so your IP address, browser details and the address of the page reach CDNShark. When you submit the form, this site sends CDNShark a one-time token to check that the challenge was solved. SharkCaptcha sets no cookies. See the CDNShark privacy policy: https://cdnshark.com/policy/privacy', 'sharkcaptcha' ),
		$host
	);

	wp_add_privacy_policy_content( 'SharkCaptcha', wpautop( esc_html( $text ) ) );
}
add_action( 'admin_init', 'sharkcaptcha_privacy_policy_content' );

/**
 * "Settings" link on the Plugins screen.
 *
 * @param string[] $links Existing action links.
 * @return string[]
 */
function sharkcaptcha_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=sharkcaptcha' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'sharkcaptcha' ) . '</a>' );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'sharkcaptcha_action_links' );
