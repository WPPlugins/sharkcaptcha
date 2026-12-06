<?php
/**
 * Remove everything SharkCaptcha stored. Runs when the plugin is deleted
 * from the Plugins screen (not on deactivation).
 *
 * @package SharkCaptcha
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sharkcaptcha_keys       = array( 'sharkcaptcha_settings' );
$sharkcaptcha_transients = array( 'sharkcaptcha_last_unreachable', 'sharkcaptcha_test_result' );

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $sharkcaptcha_site_id ) {
		switch_to_blog( $sharkcaptcha_site_id );
		array_map( 'delete_option', $sharkcaptcha_keys );
		array_map( 'delete_transient', $sharkcaptcha_transients );
		restore_current_blog();
	}
} else {
	array_map( 'delete_option', $sharkcaptcha_keys );
	array_map( 'delete_transient', $sharkcaptcha_transients );
}
