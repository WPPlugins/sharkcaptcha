<?php
/**
 * Settings → SharkCaptcha.
 *
 * @package SharkCaptcha
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin settings page.
 */
class SharkCaptcha_Admin {

	const PAGE        = 'sharkcaptcha';
	const TEST_RESULT = 'sharkcaptcha_test_result';

	/** Register admin hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_sharkcaptcha_test', array( __CLASS__, 'handle_test' ) );
		// Test the keys every time the settings are saved.
		add_action( 'update_option_' . SharkCaptcha_Settings::OPTION, array( __CLASS__, 'test_after_save' ) );
		add_action( 'add_option_' . SharkCaptcha_Settings::OPTION, array( __CLASS__, 'test_after_save' ) );
	}

	/** Menu entry. */
	public static function menu() {
		add_options_page(
			__( 'SharkCaptcha', 'sharkcaptcha' ),
			__( 'SharkCaptcha', 'sharkcaptcha' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/** Settings API registration. */
	public static function register() {
		register_setting(
			self::PAGE,
			SharkCaptcha_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SharkCaptcha_Settings', 'sanitize' ),
				'default'           => SharkCaptcha_Settings::defaults(),
			)
		);
	}

	/** Run the connection test after a save, for the page to show. */
	public static function test_after_save() {
		if ( ! SharkCaptcha_Settings::is_configured() ) {
			delete_transient( self::TEST_RESULT );
			return;
		}

		set_transient(
			self::TEST_RESULT,
			SharkCaptcha_Verifier::test_connection( SharkCaptcha_Settings::sitekey(), SharkCaptcha_Settings::secret() ),
			HOUR_IN_SECONDS
		);
	}

	/** "Test connection" button. */
	public static function handle_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sharkcaptcha' ), 403 );
		}
		check_admin_referer( 'sharkcaptcha_test' );

		self::test_after_save();

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/** The settings page. */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = SharkCaptcha_Settings::all();
		$test     = get_transient( self::TEST_RESULT );
		$outage   = get_transient( SharkCaptcha_Verifier::LAST_ERROR );
		$disabled = defined( 'SHARKCAPTCHA_DISABLE' ) && SHARKCAPTCHA_DISABLE;
		$option   = SharkCaptcha_Settings::OPTION;
		$groups   = array();

		foreach ( SharkCaptcha_Settings::forms() as $key => $form ) {
			$groups[ $form['group'] ][ $key ] = $form['label'];
		}

		$installed = array(
			'WordPress'      => true,
			'WooCommerce'    => SharkCaptcha_WooCommerce::active(),
			'Contact Form 7' => defined( 'WPCF7_VERSION' ),
			'WPForms'        => function_exists( 'wpforms' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SharkCaptcha', 'sharkcaptcha' ); ?></h1>
			<p><?php esc_html_e( 'Free human verification for your forms: no image puzzles, no tracking cookies.', 'sharkcaptcha' ); ?></p>

			<?php if ( $disabled ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'SharkCaptcha is switched off by SHARKCAPTCHA_DISABLE in wp-config.php. Remove that line to protect your forms again.', 'sharkcaptcha' ); ?>
				</p></div>
			<?php endif; ?>

			<?php if ( ! SharkCaptcha_Settings::is_configured() ) : ?>
				<div class="notice notice-info inline"><p>
					<?php
					printf(
						wp_kses(
							/* translators: %s: link to CDNShark signup */
							__( 'To start, <a href="%s" target="_blank" rel="noopener">create a free CDNShark account</a>, add this site under <strong>CAPTCHA</strong>, then paste the site key and secret below. Free accounts include 5 sites.', 'sharkcaptcha' ),
							array(
								'a'      => array(
									'href'   => array(),
									'target' => array(),
									'rel'    => array(),
								),
								'strong' => array(),
							)
						),
						esc_url( 'https://cdnshark.com/register?source=wordpress' )
					);
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( is_array( $test ) ) : ?>
				<div class="notice <?php echo $test['ok'] ? 'notice-success' : 'notice-error'; ?> inline"><p>
					<?php echo esc_html( $test['message'] ); ?>
				</p></div>
			<?php endif; ?>

			<?php if ( is_array( $outage ) && ! empty( $outage['time'] ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					printf(
						/* translators: 1: date and time, 2: reason */
						esc_html__( 'On %1$s SharkCaptcha could not check a form (%2$s). Forms were handled according to "If CDNShark can\'t be reached" below.', 'sharkcaptcha' ),
						esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $outage['time'] ) ),
						esc_html( $outage['reason'] )
					);
					?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>

				<h2><?php esc_html_e( 'Keys', 'sharkcaptcha' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sharkcaptcha-sitekey"><?php esc_html_e( 'Site key', 'sharkcaptcha' ); ?></label></th>
						<td>
							<?php if ( SharkCaptcha_Settings::from_constant( 'sitekey' ) ) : ?>
								<code><?php echo esc_html( SharkCaptcha_Settings::sitekey() ); ?></code>
								<p class="description"><?php esc_html_e( 'Set by SHARKCAPTCHA_SITEKEY in wp-config.php.', 'sharkcaptcha' ); ?></p>
							<?php else : ?>
								<input type="text" class="regular-text code" id="sharkcaptcha-sitekey" name="<?php echo esc_attr( $option ); ?>[sitekey]" value="<?php echo esc_attr( $settings['sitekey'] ); ?>" placeholder="sck_..." autocomplete="off">
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sharkcaptcha-secret"><?php esc_html_e( 'Secret', 'sharkcaptcha' ); ?></label></th>
						<td>
							<?php if ( SharkCaptcha_Settings::from_constant( 'secret' ) ) : ?>
								<em><?php esc_html_e( 'Set by SHARKCAPTCHA_SECRET in wp-config.php.', 'sharkcaptcha' ); ?></em>
							<?php else : ?>
								<input type="password" class="regular-text code" id="sharkcaptcha-secret" name="<?php echo esc_attr( $option ); ?>[secret]" value="" placeholder="<?php echo '' !== $settings['secret'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'sharkcaptcha' ) : 'scs_...'; ?>" autocomplete="new-password">
								<p class="description"><?php esc_html_e( 'Kept on your server only; never shown to visitors.', 'sharkcaptcha' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Protected forms', 'sharkcaptcha' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $groups as $group => $forms ) : ?>
						<tr>
							<th scope="row">
								<?php echo esc_html( $group ); ?>
								<?php if ( empty( $installed[ $group ] ) ) : ?>
									<br><span class="description"><?php esc_html_e( '(not installed)', 'sharkcaptcha' ); ?></span>
								<?php endif; ?>
							</th>
							<td><fieldset>
								<?php foreach ( $forms as $key => $label ) : ?>
									<label style="display:block;margin-bottom:4px;">
										<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[forms][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings['forms'][ $key ] ) ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset></td>
						</tr>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Options', 'sharkcaptcha' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sharkcaptcha-theme"><?php esc_html_e( 'Theme', 'sharkcaptcha' ); ?></label></th>
						<td>
							<select id="sharkcaptcha-theme" name="<?php echo esc_attr( $option ); ?>[theme]">
								<option value="auto" <?php selected( $settings['theme'], 'auto' ); ?>><?php esc_html_e( 'Auto (follows the visitor\'s light/dark setting)', 'sharkcaptcha' ); ?></option>
								<option value="light" <?php selected( $settings['theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'sharkcaptcha' ); ?></option>
								<option value="dark" <?php selected( $settings['theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'sharkcaptcha' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Logged-in users', 'sharkcaptcha' ); ?></th>
						<td><label>
							<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[skip_logged_in]" value="1" <?php checked( ! empty( $settings['skip_logged_in'] ) ); ?>>
							<?php esc_html_e( 'Don\'t ask logged-in users (comments, contact forms, checkout)', 'sharkcaptcha' ); ?>
						</label></td>
					</tr>
					<tr>
						<th scope="row"><label for="sharkcaptcha-ips"><?php esc_html_e( 'Never ask these IPs', 'sharkcaptcha' ); ?></label></th>
						<td>
							<textarea id="sharkcaptcha-ips" class="large-text code" rows="3" name="<?php echo esc_attr( $option ); ?>[allow_ips]"><?php echo esc_textarea( $settings['allow_ips'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One IP address per line, e.g. your office. Exact addresses only.', 'sharkcaptcha' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'If CDNShark can\'t be reached', 'sharkcaptcha' ); ?></th>
						<td><fieldset>
							<label style="display:block;margin-bottom:4px;">
								<input type="radio" name="<?php echo esc_attr( $option ); ?>[unreachable]" value="open" <?php checked( $settings['unreachable'], 'open' ); ?>>
								<?php esc_html_e( 'Let forms through (recommended: you can always log in)', 'sharkcaptcha' ); ?>
							</label>
							<label style="display:block;">
								<input type="radio" name="<?php echo esc_attr( $option ); ?>[unreachable]" value="closed" <?php checked( $settings['unreachable'], 'closed' ); ?>>
								<?php esc_html_e( 'Block forms until it is back', 'sharkcaptcha' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'A failed check by a visitor is always refused; this only covers our service being down.', 'sharkcaptcha' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'XML-RPC', 'sharkcaptcha' ); ?></th>
						<td><label>
							<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[block_xmlrpc]" value="1" <?php checked( ! empty( $settings['block_xmlrpc'] ) ); ?>>
							<?php esc_html_e( 'Block XML-RPC (xmlrpc.php) completely', 'sharkcaptcha' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Disables XML-RPC logins and removes the system.multicall and pingback methods. These bypass the login CAPTCHA and are a common brute-force amplifier and pingback-DDoS vector. Leave this off if you use Jetpack or the WordPress mobile app, which need XML-RPC.', 'sharkcaptcha' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Username discovery', 'sharkcaptcha' ); ?></th>
						<td><label>
							<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[block_user_enum]" value="1" <?php checked( ! empty( $settings['block_user_enum'] ) ); ?>>
							<?php esc_html_e( 'Hide usernames from public pages', 'sharkcaptcha' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Blocks the ways an attacker lists your usernames before a brute-force run: the public REST users list (/wp-json/wp/v2/users), the users sitemap, and ?author=N scans. Logged-in users and application-password API clients are unaffected.', 'sharkcaptcha' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Login lockout', 'sharkcaptcha' ); ?></th>
						<td><fieldset>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[lockout]" value="1" <?php checked( ! empty( $settings['lockout'] ) ); ?>>
								<?php esc_html_e( 'Temporarily block an IP after repeated failed logins', 'sharkcaptcha' ); ?>
							</label>
							<label style="display:block;margin-bottom:4px;">
								<?php esc_html_e( 'Lock after', 'sharkcaptcha' ); ?>
								<input type="number" min="1" max="100" step="1" class="small-text" name="<?php echo esc_attr( $option ); ?>[lockout_max]" value="<?php echo esc_attr( $settings['lockout_max'] ); ?>">
								<?php esc_html_e( 'failed attempts', 'sharkcaptcha' ); ?>
							</label>
							<label style="display:block;">
								<?php esc_html_e( 'Block for', 'sharkcaptcha' ); ?>
								<input type="number" min="1" max="1440" step="1" class="small-text" name="<?php echo esc_attr( $option ); ?>[lockout_minutes]" value="<?php echo esc_attr( $settings['lockout_minutes'] ); ?>">
								<?php esc_html_e( 'minutes', 'sharkcaptcha' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Covers the wp-login.php and WooCommerce sign-in forms, and keeps working even if our verification service is briefly unreachable. Allowlisted IPs above are never locked out.', 'sharkcaptcha' ); ?></p>
						</fieldset></td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php if ( SharkCaptcha_Settings::is_configured() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:-8px;">
					<input type="hidden" name="action" value="sharkcaptcha_test">
					<?php wp_nonce_field( 'sharkcaptcha_test' ); ?>
					<?php submit_button( __( 'Test connection', 'sharkcaptcha' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Locked out?', 'sharkcaptcha' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: PHP code to add to wp-config.php */
					esc_html__( 'Add %s to wp-config.php to switch SharkCaptcha off, log in, fix the settings, then remove the line.', 'sharkcaptcha' ),
					'<code>define( \'SHARKCAPTCHA_DISABLE\', true );</code>'
				);
				?>
			</p>

			<div class="card" style="max-width:640px;">
				<h2 class="title"><?php esc_html_e( 'Also from CDNShark', 'sharkcaptcha' ); ?></h2>
				<p><?php esc_html_e( 'SharkCaptcha is made by CDNShark. The same account also gives you a global CDN with DDoS protection, managed DNS, S3-compatible storage and more.', 'sharkcaptcha' ); ?></p>
				<p><a href="<?php echo esc_url( 'https://cdnshark.com/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See what CDNShark does', 'sharkcaptcha' ); ?></a></p>
			</div>
		</div>
		<?php
	}
}
