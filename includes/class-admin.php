<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Passkeys screen.
 */
final class Admin {

	public const PAGE_SLUG = 'riviantrackr-passkeys';

	public function __construct(
		private Settings $settings,
		private CredentialStore $store,
		private SignupService $signup
	) {}

	public function register_hooks(): void {
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( RTPK_FILE ), [ $this, 'action_links' ] );
	}

	public function register_settings(): void {
		register_setting(
			'riviantrackr_passkeys',
			Settings::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this->settings, 'sanitize' ],
				'default'           => [],
			]
		);
		register_setting(
			'riviantrackr_passkeys',
			SignupService::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this->signup, 'sanitize' ],
				'default'           => [],
			]
		);
	}

	public function add_menu(): void {
		add_options_page(
			__( 'Passkeys', 'riviantrackr-passkeys' ),
			__( 'Passkeys', 'riviantrackr-passkeys' ),
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render' ]
		);
	}

	public function enqueue( string $hook ): void {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'rtpk-admin', RTPK_URL . 'assets/passkeys-admin' . RTPK_ASSET_SUFFIX . '.css', [], Helpers::asset_version( 'assets/passkeys-admin' . RTPK_ASSET_SUFFIX . '.css' ) );
	}

	/**
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'riviantrackr-passkeys' ) . '</a>' );
		return $links;
	}

	/**
	 * Published-pages <select> for the Pages section.
	 */
	private function pages_dropdown( string $field_name, string $id, int $selected ): string {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Returned with echo => 0; wp_dropdown_pages() escapes its own output.
		return (string) wp_dropdown_pages(
			[
				'name'              => $field_name,
				'id'                => $id,
				'class'             => 'rtpk-input rtpk-select',
				'selected'          => $selected,
				'show_option_none'  => __( '— Not set —', 'riviantrackr-passkeys' ),
				'option_none_value' => '0',
				'echo'              => 0,
			]
		);
		// phpcs:enable
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$o        = $this->settings->all();
		$totals   = $this->store->totals();
		$s        = $this->signup->options();
		$s_name   = SignupService::OPTION;
		$pending  = $this->signup->pending_count();
		$roles    = get_editable_roles();
		$is_https = str_starts_with( home_url( '/' ), 'https://' ) || 'localhost' === Helpers::default_rp_id();
		$rp_id    = $this->settings->rp_id();
		$origins  = $this->settings->allowed_origins();
		$name     = Settings::OPTION;
		?>
		<div class="wrap rtpk-settings-wrap">
			<div class="rtpk-header">
				<h1><?php esc_html_e( 'Passkeys', 'riviantrackr-passkeys' ); ?></h1>
				<p><?php esc_html_e( 'Passwordless, phishing-resistant sign-in with WebAuthn / FIDO2.', 'riviantrackr-passkeys' ); ?></p>
			</div>

			<?php settings_errors( Settings::OPTION ); ?>
			<?php settings_errors( SignupService::OPTION ); ?>

			<div class="rtpk-status-card <?php echo $is_https ? 'is-active' : 'is-warning'; ?>">
				<div class="rtpk-status-icon" aria-hidden="true"><?php echo $is_https ? '&#10003;' : '&#9888;'; ?></div>
				<div class="rtpk-status-content">
					<?php if ( $is_https ) : ?>
						<h3><?php esc_html_e( 'Ready', 'riviantrackr-passkeys' ); ?></h3>
						<p>
							<?php
							printf(
								/* translators: 1: relying party ID, 2: number of passkeys, 3: number of users */
								esc_html__( 'Relying party %1$s · %2$s passkeys registered by %3$s users.', 'riviantrackr-passkeys' ),
								'<code>' . esc_html( $rp_id ) . '</code>',
								'<strong>' . (int) $totals['credentials'] . '</strong>',
								'<strong>' . (int) $totals['users'] . '</strong>'
							);
							?>
						</p>
					<?php else : ?>
						<h3><?php esc_html_e( 'HTTPS required', 'riviantrackr-passkeys' ); ?></h3>
						<p><?php esc_html_e( 'Browsers only allow passkeys on secure origins. Your site address must start with https:// for passkeys to work.', 'riviantrackr-passkeys' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'riviantrackr_passkeys' ); ?>

				<div class="rtpk-section">
					<div class="rtpk-section-header">
						<h2><?php esc_html_e( 'Relying party', 'riviantrackr-passkeys' ); ?></h2>
						<p><?php esc_html_e( 'How your site identifies itself to authenticators. Changing the ID invalidates every existing passkey.', 'riviantrackr-passkeys' ); ?></p>
					</div>
					<div class="rtpk-section-body">
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-rp-name"><?php esc_html_e( 'Display name', 'riviantrackr-passkeys' ); ?></label>
							<input type="text" id="rtpk-rp-name" class="rtpk-input" name="<?php echo esc_attr( $name ); ?>[rp_name]" value="<?php echo esc_attr( (string) $o['rp_name'] ); ?>">
							<p class="rtpk-field-description"><?php esc_html_e( 'Shown by the browser and password manager when a passkey is created.', 'riviantrackr-passkeys' ); ?></p>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-rp-id"><?php esc_html_e( 'Relying party ID', 'riviantrackr-passkeys' ); ?></label>
							<input type="text" id="rtpk-rp-id" class="rtpk-input" name="<?php echo esc_attr( $name ); ?>[rp_id]" value="<?php echo esc_attr( (string) $o['rp_id'] ); ?>" placeholder="<?php echo esc_attr( Helpers::default_rp_id() ); ?>">
							<p class="rtpk-field-description">
								<?php
								printf(
									/* translators: %s: default domain */
									esc_html__( 'Leave blank to use %s. Set a parent domain (for example riviantrackr.com) only if passkeys must also work on subdomains.', 'riviantrackr-passkeys' ),
									'<code>' . esc_html( Helpers::default_rp_id() ) . '</code>'
								);
								?>
							</p>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-origins"><?php esc_html_e( 'Additional allowed origins', 'riviantrackr-passkeys' ); ?></label>
							<textarea id="rtpk-origins" class="rtpk-input rtpk-textarea" rows="3" name="<?php echo esc_attr( $name ); ?>[allowed_origins]" placeholder="https://app.example.com"><?php echo esc_textarea( (string) $o['allowed_origins'] ); ?></textarea>
							<p class="rtpk-field-description">
								<?php
								printf(
									/* translators: %s: list of origins */
									esc_html__( 'One per line. Responses are accepted only from these exact origins. Currently: %s', 'riviantrackr-passkeys' ),
									'<code>' . esc_html( implode( ', ', $origins ) ) . '</code>'
								);
								?>
							</p>
						</div>
					</div>
				</div>

				<div class="rtpk-section">
					<div class="rtpk-section-header">
						<h2><?php esc_html_e( 'Sign-in experience', 'riviantrackr-passkeys' ); ?></h2>
					</div>
					<div class="rtpk-section-body">
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Passkey button on the login form', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Adds “Sign in with a passkey” to wp-login.php and to forms rendered with wp_login_form().', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[login_button]" value="1" <?php checked( ! empty( $o['login_button'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Show passkey button', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Browser autofill (conditional UI)', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Offers saved passkeys directly in the username field’s autofill menu, with no button press required.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[conditional_ui]" value="1" <?php checked( ! empty( $o['conditional_ui'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Enable autofill', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-uv"><?php esc_html_e( 'User verification', 'riviantrackr-passkeys' ); ?></label>
							<select id="rtpk-uv" class="rtpk-input rtpk-select" name="<?php echo esc_attr( $name ); ?>[user_verification]">
								<option value="preferred" <?php selected( $o['user_verification'], 'preferred' ); ?>><?php esc_html_e( 'Preferred — ask for biometrics or PIN when available', 'riviantrackr-passkeys' ); ?></option>
								<option value="required" <?php selected( $o['user_verification'], 'required' ); ?>><?php esc_html_e( 'Required — reject passkeys that did not verify the user', 'riviantrackr-passkeys' ); ?></option>
							</select>
							<p class="rtpk-field-description"><?php esc_html_e( '“Required” is the strongest setting but blocks some older security keys without a PIN.', 'riviantrackr-passkeys' ); ?></p>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-timeout"><?php esc_html_e( 'Prompt timeout (seconds)', 'riviantrackr-passkeys' ); ?></label>
							<input type="number" id="rtpk-timeout" class="rtpk-input rtpk-input--short" min="30" max="300" step="5" name="<?php echo esc_attr( $name ); ?>[timeout]" value="<?php echo (int) $o['timeout']; ?>">
							<p class="rtpk-field-description"><?php esc_html_e( 'How long the browser waits for the user to complete the prompt. 30–300.', 'riviantrackr-passkeys' ); ?></p>
						</div>
					</div>
				</div>

				<div class="rtpk-section" id="rtpk-pages-settings">
					<div class="rtpk-section-header">
						<h2><?php esc_html_e( 'Pages', 'riviantrackr-passkeys' ); ?></h2>
						<p>
							<?php
							printf(
								/* translators: 1: login shortcode, 2: signup shortcode, 3: password reset shortcode, 4: passkey setup shortcode, 5: account shortcode */
								esc_html__( 'Replace the standard wp-login.php screens with pages of your own. Create pages containing %1$s, %2$s, %3$s and %4$s, pick them below, then turn on the redirect. A page containing %5$s gives members a front-end account page instead of the dashboard.', 'riviantrackr-passkeys' ),
								'<code>[riviantrackr_login]</code>',
								'<code>[riviantrackr_signup]</code>',
								'<code>[riviantrackr_password_reset]</code>',
								'<code>[riviantrackr_passkey_setup]</code>',
								'<code>[riviantrackr_account]</code>'
							);
							?>
						</p>
					</div>
					<div class="rtpk-section-body">
						<div class="rtpk-field-row">
							<div class="rtpk-field-grid">
								<div>
									<label class="rtpk-field-label" for="rtpk-login-page"><?php esc_html_e( 'Sign-in page', 'riviantrackr-passkeys' ); ?></label>
									<?php echo $this->pages_dropdown( $name . '[login_page_id]', 'rtpk-login-page', (int) $o['login_page_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its output. ?>
									<p class="rtpk-field-description"><?php esc_html_e( 'The page holding [riviantrackr_login]. wp_login_url() and “Sign in” links point here.', 'riviantrackr-passkeys' ); ?></p>
								</div>
								<div>
									<label class="rtpk-field-label" for="rtpk-register-page"><?php esc_html_e( 'Join page', 'riviantrackr-passkeys' ); ?></label>
									<?php echo $this->pages_dropdown( $name . '[register_page_id]', 'rtpk-register-page', (int) $o['register_page_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its output. ?>
									<p class="rtpk-field-description"><?php esc_html_e( 'The page holding [riviantrackr_signup]. Linked as “Create an account” on the sign-in page while signups are allowed.', 'riviantrackr-passkeys' ); ?></p>
								</div>
								<div>
									<label class="rtpk-field-label" for="rtpk-reset-page"><?php esc_html_e( 'Password reset page', 'riviantrackr-passkeys' ); ?></label>
									<?php echo $this->pages_dropdown( $name . '[reset_page_id]', 'rtpk-reset-page', (int) $o['reset_page_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its output. ?>
									<p class="rtpk-field-description"><?php esc_html_e( 'The page holding [riviantrackr_password_reset]. “Lost your password?” links and the emailed reset link lead here while the redirect below is on.', 'riviantrackr-passkeys' ); ?></p>
								</div>
								<div>
									<label class="rtpk-field-label" for="rtpk-setup-page"><?php esc_html_e( 'Passkey setup page', 'riviantrackr-passkeys' ); ?></label>
									<?php echo $this->pages_dropdown( $name . '[setup_page_id]', 'rtpk-setup-page', (int) $o['setup_page_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its output. ?>
									<p class="rtpk-field-description"><?php esc_html_e( 'The page holding [riviantrackr_passkey_setup]. Invitation links and new signups land here once signed in. While unset, the setup screen shows on wp-login.php.', 'riviantrackr-passkeys' ); ?></p>
								</div>
							</div>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-account-page"><?php esc_html_e( 'Account page', 'riviantrackr-passkeys' ); ?></label>
							<?php echo $this->pages_dropdown( $name . '[account_page_id]', 'rtpk-account-page', (int) $o['account_page_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its output. ?>
							<p class="rtpk-field-description"><?php esc_html_e( 'The page holding [riviantrackr_account]. Once set, members without editing rights land here after signing in (password or passkey) instead of the dashboard, and it becomes the default destination after passkey setup and signup when those fields are blank. Exclude it from full-page caching.', 'riviantrackr-passkeys' ); ?></p>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Hide the admin bar for members without editing rights', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Subscribers see the site without the WordPress toolbar. Editors and administrators keep it. Only applies while an account page is set.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[hide_admin_bar]" value="1" <?php checked( ! empty( $o['hide_admin_bar'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Hide the admin bar for members', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Add an “Account” link to the main menu', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Appends an Account item to the theme’s first registered menu location for signed-in members. Leave off if you add the page to a menu yourself under Appearance → Menus.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[account_menu_item]" value="1" <?php checked( ! empty( $o['account_menu_item'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Add an Account menu item', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Invite commenters to sign in or join', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Signed-out visitors see a “Join the conversation” card at the top of the comment form with Create a free account (while signups are allowed and a join page is set) and Sign in. When Settings → Discussion requires an account to comment, the card replaces “You must be logged in to post a comment”. Either way the visitor comes back to the post’s comment form afterwards, through passkey setup for new members.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[comment_prompt]" value="1" <?php checked( ! empty( $o['comment_prompt'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Show the sign-in card on comment forms', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Use the plugin’s comment layout', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Replaces the theme’s comment section: the form first, threads with the latest activity first (five, then Show more comments), two replies per thread before Show more replies, initials or the member’s photo instead of Gravatar, an Author tag on your comments, an owner tag from the member’s garage, and an “Email me when someone replies” box. Signed-out visitors get a one-line Sign in link instead of the card above.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[comment_layout]" value="1" <?php checked( ! empty( $o['comment_layout'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Use the plugin’s comment layout', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Ask for a tire review after a vehicle is added', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Emails a member 24 hours after they add a Rivian to their garage, with a link to review its tires in the Tire Guide. Sent once per vehicle, and not for tires they already reviewed. Members can turn it off under Notifications in My account. Vehicles added while this is off are never emailed about.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[tire_review_email]" value="1" <?php checked( ! empty( $o['tire_review_email'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Send the tire review email', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Let members delete their own account', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'The account page’s “Your data” tab removes the account immediately for members without editing rights (after they type their username). Off, or for editors and administrators, it files a standard erasure request under Tools → Erase Personal Data for you to approve instead. Data export requests always go to Tools → Export Personal Data.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[self_delete]" value="1" <?php checked( ! empty( $o['self_delete'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Allow self-service account deletion', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Send wp-login.php visitors to these pages', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Anyone opening the standard login, registration or password reset screen lands on the pages above, and a wrong password returns them to the sign-in page with a message. A screen without a page chosen, plus logout, post passwords and the passkey landing pages, stays on wp-login.php. The standard form is always reachable at wp-login.php?reauth=1.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[redirect_wp_login]" value="1" <?php checked( ! empty( $o['redirect_wp_login'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Redirect wp-login.php to the custom pages', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Brand the remaining wp-login.php screens', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'Restyles whatever still shows on wp-login.php (logout, the passkey setup and expired-signup screens while no setup or join page is chosen, password reset while no reset page is chosen) in the site’s dark palette with a gold button, and shows your logo instead of the WordPress one. The logo comes from Users → Passkey invitations, then the theme’s custom logo, then the site icon.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[brand_wp_login]" value="1" <?php checked( ! empty( $o['brand_wp_login'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Brand wp-login.php', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
					</div>
				</div>

				<div class="rtpk-section" id="rtpk-signup-settings">
					<div class="rtpk-section-header">
						<h2><?php esc_html_e( 'Open signup', 'riviantrackr-passkeys' ); ?></h2>
						<p><?php esc_html_e( 'Let visitors create an account without turning on “Anyone can register”. They enter an email, click the link we send, and only then is the user created, signed in and taken to passkey setup.', 'riviantrackr-passkeys' ); ?></p>
					</div>
					<div class="rtpk-section-body">
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Allow signups', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description">
									<?php
									printf(
										/* translators: 1: shortcode, 2: number of pending signups */
										esc_html__( 'Shows the %1$s form and accepts requests. %2$s', 'riviantrackr-passkeys' ),
										'<code>[riviantrackr_signup]</code>',
										'<strong>' . esc_html( sprintf( /* translators: %d: number of pending signups */ _n( '%d link is waiting to be clicked.', '%d links are waiting to be clicked.', $pending, 'riviantrackr-passkeys' ), $pending ) ) . '</strong>'
									);
									?>
								</p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $s_name ); ?>[enabled]" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Allow signups', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
						<div class="rtpk-field-row">
							<div class="rtpk-field-grid">
								<div>
									<label class="rtpk-field-label" for="rtpk-signup-role"><?php esc_html_e( 'Role for new members', 'riviantrackr-passkeys' ); ?></label>
									<select id="rtpk-signup-role" class="rtpk-input rtpk-select" name="<?php echo esc_attr( $s_name ); ?>[role]">
										<?php foreach ( $roles as $slug => $role ) : ?>
											<?php if ( 'administrator' !== $slug ) : ?>
												<option value="<?php echo esc_attr( (string) $slug ); ?>" <?php selected( $s['role'], $slug ); ?>><?php echo esc_html( translate_user_role( (string) $role['name'] ) ); ?></option>
											<?php endif; ?>
										<?php endforeach; ?>
									</select>
								</div>
								<div>
									<label class="rtpk-field-label" for="rtpk-signup-expiry"><?php esc_html_e( 'Link expires after', 'riviantrackr-passkeys' ); ?></label>
									<div class="rtpk-input-suffix">
										<input type="number" id="rtpk-signup-expiry" class="rtpk-input rtpk-input--short" min="1" max="168" name="<?php echo esc_attr( $s_name ); ?>[expiry_hours]" value="<?php echo (int) $s['expiry_hours']; ?>">
										<span><?php esc_html_e( 'hours', 'riviantrackr-passkeys' ); ?></span>
									</div>
								</div>
							</div>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-signup-continue"><?php esc_html_e( 'After passkey setup, send new members to', 'riviantrackr-passkeys' ); ?></label>
							<input type="url" id="rtpk-signup-continue" class="rtpk-input rtpk-input--wide" name="<?php echo esc_attr( $s_name ); ?>[continue_url]" value="<?php echo esc_attr( (string) $s['continue_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>">
							<p class="rtpk-field-description"><?php esc_html_e( 'Must be a page on this site. Leave blank for the home page.', 'riviantrackr-passkeys' ); ?></p>
						</div>
						<div class="rtpk-field-row">
							<div class="rtpk-field-grid">
								<div>
									<label class="rtpk-field-label" for="rtpk-turnstile-site"><?php esc_html_e( 'Cloudflare Turnstile site key', 'riviantrackr-passkeys' ); ?></label>
									<input type="text" id="rtpk-turnstile-site" class="rtpk-input" name="<?php echo esc_attr( $s_name ); ?>[turnstile_site_key]" value="<?php echo esc_attr( (string) $s['turnstile_site_key'] ); ?>" autocomplete="off" spellcheck="false">
								</div>
								<div>
									<label class="rtpk-field-label" for="rtpk-turnstile-secret"><?php esc_html_e( 'Turnstile secret key', 'riviantrackr-passkeys' ); ?></label>
									<input type="password" id="rtpk-turnstile-secret" class="rtpk-input" name="<?php echo esc_attr( $s_name ); ?>[turnstile_secret_key]" value="<?php echo esc_attr( (string) $s['turnstile_secret_key'] ); ?>" autocomplete="new-password" spellcheck="false">
								</div>
							</div>
							<p class="rtpk-field-description">
								<?php
								printf(
									/* translators: %s: link to the Cloudflare dashboard */
									esc_html__( 'Optional but recommended. Create a free widget at %s for this domain and paste both keys. Leave both blank to skip the check; the hidden field, timing check, rate limits and blocked domains still apply.', 'riviantrackr-passkeys' ),
									'<a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener noreferrer">dash.cloudflare.com → Turnstile</a>'
								);
								?>
							</p>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-signup-domains"><?php esc_html_e( 'Also block these email domains', 'riviantrackr-passkeys' ); ?></label>
							<textarea id="rtpk-signup-domains" class="rtpk-input rtpk-textarea" rows="3" name="<?php echo esc_attr( $s_name ); ?>[blocked_domains]" placeholder="example.com"><?php echo esc_textarea( (string) $s['blocked_domains'] ); ?></textarea>
							<p class="rtpk-field-description">
								<?php
								printf(
									/* translators: %d: number of built-in blocked domains */
									esc_html__( 'One per line. Subdomains are blocked too. %d well-known throwaway providers are already refused.', 'riviantrackr-passkeys' ),
									(int) DisposableDomains::built_in_count()
								);
								?>
							</p>
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-signup-subject"><?php esc_html_e( 'Verification email subject', 'riviantrackr-passkeys' ); ?></label>
							<input type="text" id="rtpk-signup-subject" class="rtpk-input rtpk-input--wide" name="<?php echo esc_attr( $s_name ); ?>[subject]" value="<?php echo esc_attr( (string) $s['subject'] ); ?>">
						</div>
						<div class="rtpk-field-row">
							<label class="rtpk-field-label" for="rtpk-signup-body"><?php esc_html_e( 'Verification email message', 'riviantrackr-passkeys' ); ?></label>
							<textarea id="rtpk-signup-body" class="rtpk-input rtpk-input--wide rtpk-textarea rtpk-textarea--tall" rows="7" name="<?php echo esc_attr( $s_name ); ?>[body]"><?php echo esc_textarea( (string) $s['body'] ); ?></textarea>
							<p class="rtpk-field-description">
								<?php esc_html_e( 'Plain text, same formatting rules as the invitation email. Uses the logo, colours and from address set under Users → Passkey invitations. Placeholders:', 'riviantrackr-passkeys' ); ?>
								<code>{name}</code> <code>{site}</code> <code>{link}</code> <code>{expires}</code> <code>{login_url}</code>
							</p>
						</div>
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Email the site admin about each new member', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'The standard WordPress “New User Registration” notice, sent once the link is clicked.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $s_name ); ?>[notify_admin]" value="1" <?php checked( ! empty( $s['notify_admin'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Notify admin', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
					</div>
				</div>

				<div class="rtpk-section">
					<div class="rtpk-section-header">
						<h2><?php esc_html_e( 'Data', 'riviantrackr-passkeys' ); ?></h2>
					</div>
					<div class="rtpk-section-body">
						<div class="rtpk-field-row rtpk-field-row--toggle">
							<div>
								<span class="rtpk-field-label"><?php esc_html_e( 'Keep passkeys when the plugin is deleted', 'riviantrackr-passkeys' ); ?></span>
								<p class="rtpk-field-description"><?php esc_html_e( 'By default the credentials table and settings are removed on uninstall.', 'riviantrackr-passkeys' ); ?></p>
							</div>
							<label class="rtpk-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[preserve_data]" value="1" <?php checked( ! empty( $o['preserve_data'] ) ); ?>>
								<span class="rtpk-toggle__track"><span class="rtpk-toggle__thumb"></span></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Preserve data on uninstall', 'riviantrackr-passkeys' ); ?></span>
							</label>
						</div>
					</div>
				</div>

				<div class="rtpk-actions">
					<?php submit_button( __( 'Save changes', 'riviantrackr-passkeys' ), 'rtpk-btn rtpk-btn--primary', 'submit', false ); ?>
				</div>
			</form>

			<div class="rtpk-section">
				<div class="rtpk-section-header">
					<h2><?php esc_html_e( 'Invite members', 'riviantrackr-passkeys' ); ?></h2>
					<p><?php esc_html_e( 'Email members who have no passkey yet with a personal one-tap setup link.', 'riviantrackr-passkeys' ); ?></p>
				</div>
				<div class="rtpk-section-body">
					<div class="rtpk-field-row rtpk-field-row--actions">
						<a class="button rtpk-btn rtpk-btn--secondary" href="<?php echo esc_url( InviteAdmin::page_url() ); ?>"><?php esc_html_e( 'Open passkey invitations', 'riviantrackr-passkeys' ); ?></a>
					</div>
				</div>
			</div>

			<div class="rtpk-section rtpk-section--help">
				<div class="rtpk-section-header">
					<h2><?php esc_html_e( 'Shortcodes', 'riviantrackr-passkeys' ); ?></h2>
				</div>
				<div class="rtpk-section-body">
					<div class="rtpk-field-row">
						<code>[riviantrackr_passkeys]</code>
						<p class="rtpk-field-description"><?php esc_html_e( 'Passkey manager for the signed-in member on a front-end account page. Dark theme by default; add theme="light" for light backgrounds.', 'riviantrackr-passkeys' ); ?></p>
					</div>
					<div class="rtpk-field-row">
						<code>[riviantrackr_login redirect="/" theme="dark"]</code>
						<p class="rtpk-field-description"><?php esc_html_e( 'Full sign-in form for your own login page: passkey button, username and password, “Lost your password?” and “Create an account”. Shows failure and logout messages. Dark theme by default; add theme="light" for light backgrounds.', 'riviantrackr-passkeys' ); ?></p>
					</div>
					<div class="rtpk-field-row">
						<code>[riviantrackr_passkey_login redirect="/my-account/"]</code>
						<p class="rtpk-field-description"><?php esc_html_e( 'Stand-alone “Sign in with a passkey” button for custom login pages. Hidden for signed-in visitors.', 'riviantrackr-passkeys' ); ?></p>
					</div>
					<div class="rtpk-field-row">
						<code>[riviantrackr_account theme="dark"]</code>
						<p class="rtpk-field-description"><?php esc_html_e( 'Tabbed member account page: overview, profile, security (passkeys, password, sign out other devices), tire reviews and saved tires when the Rivian Tire Guide is active, comments. Dark theme by default; add theme="light" for light backgrounds. Pick the page above as the Account page.', 'riviantrackr-passkeys' ); ?></p>
					</div>
					<div class="rtpk-field-row">
						<code>[riviantrackr_signup]</code>
						<p class="rtpk-field-description"><?php esc_html_e( 'Verify-first signup form (email + name). Dark theme by default; add theme="light" for light backgrounds. Requires “Allow signups” above.', 'riviantrackr-passkeys' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
