<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two-step verification for password sign-ins: a code from an authenticator
 * app (or a one-time backup code) after the password. Members turn it on
 * from the account page. Passkey sign-ins never ask for it, since a passkey
 * is already two factors.
 *
 * The password form posts to wp-login.php as usual. When the password is
 * right and the member has two-step on, no cookie is set: the code screen is
 * shown on wp-login.php instead, and the session starts only after a good
 * code (action rtpk-two-step). Other password callers (XML-RPC, plugins
 * calling wp_signon()) are refused for those members; application
 * passwords still work.
 *
 * REST (logged in, cookie nonce):
 *   POST account/two-step/setup    new secret: key + otpauth link for the QR code
 *   POST account/two-step/enable   code → turns it on, answers with backup codes
 *   POST account/two-step/codes    code → new backup codes
 *   POST account/two-step/disable  code (app or backup) → turns it off
 */
final class TwoStep {

	public const META       = 'riviantrackr_passkeys_two_step';
	public const SETUP_META = 'riviantrackr_passkeys_two_step_setup';
	public const ACTION     = 'rtpk-two-step';

	/** How long the code screen stays valid after the password. */
	public const LOGIN_TTL = 600;

	/** How long a started setup waits for its first code. */
	public const SETUP_TTL = 900;

	/** Wrong codes allowed on one code screen before starting over. */
	public const MAX_TRIES = 5;

	private const TOKEN_PREFIX = 'rtpk_2s_';

	public function __construct(
		private RateLimiter $limiter,
		private Settings $settings
	) {}

	public function register_hooks(): void {
		add_filter( 'authenticate', [ $this, 'on_authenticate' ], 100, 3 );
		add_action( 'login_form_' . self::ACTION, [ $this, 'handle_code' ] );
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_action( 'show_user_profile', [ $this, 'render_profile_row' ], 20 );
		add_action( 'edit_user_profile', [ $this, 'render_profile_row' ], 20 );
		add_action( 'edit_user_profile_update', [ $this, 'save_profile_row' ] );
	}

	// ---- storage ---------------------------------------------------------

	/**
	 * Whether the member has two-step verification on.
	 */
	public static function is_enabled( int $user_id ): bool {
		$data = get_user_meta( $user_id, self::META, true );
		return is_array( $data ) && ! empty( $data['secret'] );
	}

	/**
	 * @return array{enabled:bool,since:int,codes_left:int}
	 */
	public static function status( int $user_id ): array {
		$data = get_user_meta( $user_id, self::META, true );
		if ( ! is_array( $data ) || empty( $data['secret'] ) ) {
			return [
				'enabled'    => false,
				'since'      => 0,
				'codes_left' => 0,
			];
		}
		return [
			'enabled'    => true,
			'since'      => (int) ( $data['since'] ?? 0 ),
			'codes_left' => count( (array) ( $data['codes'] ?? [] ) ),
		];
	}

	/**
	 * Start setup: a new secret, kept aside until the first good code.
	 *
	 * @return array{key:string,uri:string}
	 */
	public static function start_setup( \WP_User $user, int $now ): array {
		$secret = Totp::new_secret();
		update_user_meta(
			$user->ID,
			self::SETUP_META,
			[
				'secret'  => self::seal( $secret ),
				'expires' => $now + self::SETUP_TTL,
			]
		);
		$key = Totp::base32_encode( $secret );
		return [
			'key' => trim( chunk_split( $key, 4, ' ' ) ),
			'uri' => Totp::uri( $secret, $user->user_email, self::issuer() ),
		];
	}

	/**
	 * Finish setup with the first code from the app.
	 *
	 * @return string[]|\WP_Error Backup codes to show once.
	 */
	public static function enable( int $user_id, string $code, int $now ) {
		$setup  = get_user_meta( $user_id, self::SETUP_META, true );
		$secret = is_array( $setup ) && (int) ( $setup['expires'] ?? 0 ) > $now ? self::open( (string) ( $setup['secret'] ?? '' ) ) : null;
		if ( null === $secret ) {
			return new \WP_Error( 'rtpk_two_step_setup_expired', __( 'Setup timed out. Start again to get a new QR code.', 'riviantrackr-passkeys' ), [ 'status' => 400 ] );
		}
		$step = Totp::verify( $secret, $code, $now );
		if ( null === $step ) {
			return self::wrong_code();
		}

		$codes = Totp::new_backup_codes();
		update_user_meta(
			$user_id,
			self::META,
			[
				'secret'    => self::seal( $secret ),
				'since'     => $now,
				'last_step' => $step,
				'codes'     => self::hash_codes( $codes ),
			]
		);
		delete_user_meta( $user_id, self::SETUP_META );
		return $codes;
	}

	/**
	 * Check an app code or a backup code. A good app code can't be used
	 * twice; a good backup code is used up.
	 */
	public static function check( int $user_id, string $code, int $now ): bool {
		$data = get_user_meta( $user_id, self::META, true );
		if ( ! is_array( $data ) || empty( $data['secret'] ) ) {
			return false;
		}

		if ( Totp::is_backup_code( $code ) ) {
			$hash  = self::hash_code( $code );
			$codes = array_values( (array) ( $data['codes'] ?? [] ) );
			foreach ( $codes as $i => $stored ) {
				if ( hash_equals( (string) $stored, $hash ) ) {
					unset( $codes[ $i ] );
					$data['codes'] = array_values( $codes );
					update_user_meta( $user_id, self::META, $data );
					return true;
				}
			}
			return false;
		}

		$secret = self::open( (string) $data['secret'] );
		if ( null === $secret ) {
			return false;
		}
		$step = Totp::verify( $secret, $code, $now, (int) ( $data['last_step'] ?? 0 ) );
		if ( null === $step ) {
			return false;
		}
		$data['last_step'] = $step;
		update_user_meta( $user_id, self::META, $data );
		return true;
	}

	/**
	 * Replace the backup codes.
	 *
	 * @return string[] The new codes.
	 */
	public static function new_codes( int $user_id ): array {
		$data = get_user_meta( $user_id, self::META, true );
		if ( ! is_array( $data ) ) {
			return [];
		}
		$codes         = Totp::new_backup_codes();
		$data['codes'] = self::hash_codes( $codes );
		update_user_meta( $user_id, self::META, $data );
		return $codes;
	}

	public static function disable( int $user_id ): void {
		delete_user_meta( $user_id, self::META );
		delete_user_meta( $user_id, self::SETUP_META );
	}

	/** Encrypt a secret with a key derived from the site's auth salt. */
	public static function seal( string $raw ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $raw, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary storage.
	}

	public static function open( string $sealed ): ?string {
		$bin = base64_decode( $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary storage.
		if ( false === $bin || strlen( $bin ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$raw = sodium_crypto_secretbox_open( substr( $bin, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bin, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		return false === $raw ? null : $raw;
	}

	private static function key(): string {
		return hash( 'sha256', 'riviantrackr-passkeys-two-step|' . wp_salt( 'auth' ), true );
	}

	public static function hash_code( string $code ): string {
		return hash_hmac( 'sha256', Totp::clean_backup_code( $code ), wp_salt( 'auth' ) );
	}

	/**
	 * @param string[] $codes Plain codes.
	 * @return string[]
	 */
	private static function hash_codes( array $codes ): array {
		return array_map( [ self::class, 'hash_code' ], $codes );
	}

	private static function issuer(): string {
		$name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		return '' !== trim( $name ) ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	private static function wrong_code(): \WP_Error {
		return new \WP_Error( 'rtpk_two_step_wrong_code', __( 'That code didn’t work. Check that your phone’s clock is right and try the newest code.', 'riviantrackr-passkeys' ), [ 'status' => 400 ] );
	}

	// ---- sign-in ---------------------------------------------------------

	/**
	 * What to do with a finished authenticate run.
	 *
	 * @param bool $password_user A user was found from a username and password.
	 * @param bool $app_password  It was an application password.
	 * @param bool $enabled       The member has two-step on.
	 * @param bool $form_post     It is the wp-login.php password form.
	 * @return string pass | ask | refuse
	 */
	public static function decide( bool $password_user, bool $app_password, bool $enabled, bool $form_post ): string {
		if ( ! $password_user || $app_password || ! $enabled ) {
			return 'pass';
		}
		return $form_post ? 'ask' : 'refuse';
	}

	/**
	 * Runs on authenticate at priority 100, after the password checked out.
	 *
	 * @param \WP_User|\WP_Error|null $user     Result so far.
	 * @param string                  $username Submitted username.
	 * @param string                  $password Submitted password.
	 * @return \WP_User|\WP_Error|null
	 */
	public function on_authenticate( $user, $username = '', $password = '' ) {
		$decision = self::decide(
			$user instanceof \WP_User && '' !== (string) $username && '' !== (string) $password,
			(bool) did_action( 'application_password_did_authenticate' ),
			$user instanceof \WP_User && self::is_enabled( $user->ID ),
			self::is_login_form_post()
		);

		if ( 'refuse' === $decision ) {
			return new \WP_Error( 'rtpk_two_step_required', __( 'This account uses two-step verification. Sign in on the site’s sign-in page.', 'riviantrackr-passkeys' ) );
		}
		if ( 'ask' !== $decision ) {
			return $user;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- wp-login.php's own form; the password was just checked.
		$redirect = isset( $_REQUEST['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ), '' ) : '';
		$token    = bin2hex( random_bytes( 32 ) );
		set_transient(
			self::TOKEN_PREFIX . hash( 'sha256', $token ),
			[
				'uid'      => $user->ID,
				'remember' => ! empty( $_POST['rememberme'] ),
				'redirect' => $redirect,
				'interim'  => isset( $_REQUEST['interim-login'] ),
				'tries'    => 0,
			],
			self::LOGIN_TTL
		);
		// phpcs:enable

		$this->render_code_screen( $token, '' );
		exit;
	}

	/**
	 * Runs on login_form_rtpk-two-step: check the code and start the session.
	 */
	public function handle_code(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' !== $method ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The single-use token stands in for a nonce: it is only known to the browser that passed the password check.
		$token = isset( $_POST['rtpk_token'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( (string) $_POST['rtpk_token'] ) ) ) : '';
		$code  = isset( $_POST['rtpk_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rtpk_code'] ) ) : '';
		// phpcs:enable

		$key     = self::TOKEN_PREFIX . hash( 'sha256', (string) $token );
		$pending = '' !== $token ? get_transient( $key ) : false;
		$user    = is_array( $pending ) ? get_userdata( (int) $pending['uid'] ) : false;

		if ( ! $user instanceof \WP_User || ! self::is_enabled( $user->ID ) ) {
			delete_transient( $key );
			$this->render_start_over( __( 'That sign-in timed out. Please sign in again.', 'riviantrackr-passkeys' ) );
			exit;
		}

		if ( $this->limiter->is_limited( 'two-step-login', (string) $user->ID, 10, 15 * MINUTE_IN_SECONDS ) ) {
			delete_transient( $key );
			$this->render_start_over( __( 'Too many tries. Wait 15 minutes, then sign in again.', 'riviantrackr-passkeys' ) );
			exit;
		}

		if ( ! self::check( $user->ID, $code, time() ) ) {
			$pending['tries'] = (int) $pending['tries'] + 1;
			if ( $pending['tries'] >= self::MAX_TRIES ) {
				delete_transient( $key );
				$this->render_start_over( __( 'Too many wrong codes. Please sign in again.', 'riviantrackr-passkeys' ) );
				exit;
			}
			set_transient( $key, $pending, self::LOGIN_TTL );
			$this->render_code_screen( (string) $token, self::wrong_code()->get_error_message() );
			exit;
		}

		delete_transient( $key );
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, ! empty( $pending['remember'] ), is_ssl() );
		/** This action is documented in wp-includes/user.php */
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		if ( ! empty( $pending['interim'] ) ) {
			$GLOBALS['interim_login'] = 'success'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Tells login_header() the modal sign-in finished.
			login_header( '', '<p class="message">' . esc_html__( 'You have logged in successfully.', 'riviantrackr-passkeys' ) . '</p>' );
			echo '</div>';
			/** This action is documented in wp-login.php */
			do_action( 'login_footer' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
			echo '</body></html>';
			exit;
		}

		$requested = (string) $pending['redirect'];
		$target    = '' !== $requested ? $requested : admin_url();
		/** This filter is documented in wp-login.php */
		$target = (string) apply_filters( 'login_redirect', $target, $requested, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		if ( '' === $target || admin_url() === $target ) {
			if ( ! $user->has_cap( 'edit_posts' ) ) {
				$target = $user->has_cap( 'read' ) ? admin_url( 'profile.php' ) : home_url();
			}
		}
		wp_safe_redirect( $target );
		exit;
	}

	/** Is this the wp-login.php password form being posted? */
	private static function is_login_form_post(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Inspection only.
		if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) || ! function_exists( 'login_header' ) ) {
			return false;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method || ! isset( $_POST['log'], $_POST['pwd'] ) ) {
			return false;
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';
		// phpcs:enable
		return in_array( $action, LoginRouter::LOGIN_ACTIONS, true );
	}

	private function render_code_screen( string $token, string $error ): void {
		$errors = new \WP_Error();
		if ( '' !== $error ) {
			$errors->add( 'rtpk_two_step', esc_html( $error ) );
		}
		login_header( __( 'Two-step verification', 'riviantrackr-passkeys' ), '', $errors );
		?>
		<form name="loginform" id="loginform" class="rtpk-two-step-form" action="<?php echo esc_url( site_url( 'wp-login.php?action=' . self::ACTION, 'login_post' ) ); ?>" method="post" autocomplete="off">
			<p class="rtpk-two-step-form__lede"><?php esc_html_e( 'Enter the 6-digit code from your authenticator app.', 'riviantrackr-passkeys' ); ?></p>
			<p>
				<label for="rtpk-code"><?php esc_html_e( 'Code', 'riviantrackr-passkeys' ); ?></label>
				<input type="text" name="rtpk_code" id="rtpk-code" class="input" inputmode="numeric" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="12" required>
			</p>
			<p class="rtpk-two-step-form__hint"><?php esc_html_e( 'No phone? Enter one of your backup codes instead.', 'riviantrackr-passkeys' ); ?></p>
			<input type="hidden" name="rtpk_token" value="<?php echo esc_attr( $token ); ?>">
			<p class="submit">
				<input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify', 'riviantrackr-passkeys' ); ?>">
			</p>
		</form>
		<p id="nav"><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Start over', 'riviantrackr-passkeys' ); ?></a></p>
		<?php
		login_footer( 'rtpk-code' );
	}

	private function render_start_over( string $message ): void {
		$errors = new \WP_Error( 'rtpk_two_step', esc_html( $message ) );
		login_header( __( 'Two-step verification', 'riviantrackr-passkeys' ), '', $errors );
		?>
		<p id="nav"><a class="button button-primary button-large" href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Sign in again', 'riviantrackr-passkeys' ); ?></a></p>
		<?php
		login_footer();
	}

	// ---- account page REST -----------------------------------------------

	/**
	 * Register the account page's two-step routes.
	 */
	public function register_routes(): void {
		$ns   = RTPK_REST_NAMESPACE;
		$auth = static function () {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'rtpk_unauthorized', __( 'You must be signed in.', 'riviantrackr-passkeys' ), [ 'status' => 401 ] );
			}
			return true;
		};
		$code = [
			'code' => [
				'type'     => 'string',
				'required' => true,
			],
		];

		register_rest_route(
			$ns,
			'/account/two-step/setup',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_setup' ],
				'permission_callback' => $auth,
			]
		);
		foreach ( [ 'enable', 'codes', 'disable' ] as $route ) {
			register_rest_route(
				$ns,
				'/account/two-step/' . $route,
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'rest_' . $route ],
					'permission_callback' => $auth,
					'args'                => $code,
				]
			);
		}
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_setup() {
		$user = wp_get_current_user();
		if ( self::is_enabled( $user->ID ) ) {
			return new \WP_Error( 'rtpk_two_step_on', __( 'Two-step verification is already on.', 'riviantrackr-passkeys' ), [ 'status' => 400 ] );
		}
		if ( $this->limiter->is_limited( 'two-step-setup', (string) $user->ID, 10, HOUR_IN_SECONDS ) ) {
			return self::limited();
		}
		return rest_ensure_response( [ 'success' => true ] + self::start_setup( $user, time() ) );
	}

	/**
	 * @param \WP_REST_Request $request code.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_enable( \WP_REST_Request $request ) {
		$user = wp_get_current_user();
		if ( $this->limiter->is_limited( 'two-step-account', (string) $user->ID, 5 ) ) {
			return self::limited();
		}
		$codes = self::enable( $user->ID, (string) $request->get_param( 'code' ), time() );
		if ( is_wp_error( $codes ) ) {
			return $codes;
		}

		/**
		 * Fires after a member turned on two-step verification.
		 *
		 * @param \WP_User $user The member.
		 */
		do_action( 'riviantrackr_passkeys_two_step_enabled', $user );

		return rest_ensure_response(
			[
				'success' => true,
				'message' => __( 'Two-step verification is on.', 'riviantrackr-passkeys' ),
				'codes'   => $codes,
			]
		);
	}

	/**
	 * @param \WP_REST_Request $request code.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_codes( \WP_REST_Request $request ) {
		$user  = wp_get_current_user();
		$check = $this->check_for_account( $user, (string) $request->get_param( 'code' ) );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return rest_ensure_response(
			[
				'success' => true,
				'message' => __( 'New backup codes made. The old ones no longer work.', 'riviantrackr-passkeys' ),
				'codes'   => self::new_codes( $user->ID ),
			]
		);
	}

	/**
	 * @param \WP_REST_Request $request code.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_disable( \WP_REST_Request $request ) {
		$user  = wp_get_current_user();
		$check = $this->check_for_account( $user, (string) $request->get_param( 'code' ) );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		self::disable( $user->ID );

		/**
		 * Fires after a member turned off two-step verification.
		 *
		 * @param \WP_User $user The member.
		 */
		do_action( 'riviantrackr_passkeys_two_step_disabled', $user );

		return rest_ensure_response(
			[
				'success' => true,
				'message' => __( 'Two-step verification is off.', 'riviantrackr-passkeys' ),
			]
		);
	}

	/**
	 * @return true|\WP_Error
	 */
	private function check_for_account( \WP_User $user, string $code ) {
		if ( ! self::is_enabled( $user->ID ) ) {
			return new \WP_Error( 'rtpk_two_step_off', __( 'Two-step verification is off.', 'riviantrackr-passkeys' ), [ 'status' => 400 ] );
		}
		if ( $this->limiter->is_limited( 'two-step-account', (string) $user->ID, 5 ) ) {
			return self::limited();
		}
		return self::check( $user->ID, $code, time() ) ? true : self::wrong_code();
	}

	private static function limited(): \WP_Error {
		return new \WP_Error( 'rtpk_rate_limited', __( 'Too many attempts. Please wait a minute and try again.', 'riviantrackr-passkeys' ), [ 'status' => 429 ] );
	}

	// ---- wp-admin profile ------------------------------------------------

	/**
	 * Status on the profile screen. On someone else's profile an admin can
	 * turn it off, for a member who lost their phone and backup codes.
	 *
	 * @param \WP_User $user The profile being shown.
	 */
	public function render_profile_row( $user ): void {
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$status = self::status( $user->ID );
		$own    = get_current_user_id() === $user->ID;
		if ( $own && ! $status['enabled'] && '' === $this->settings->account_page_url() ) {
			return;
		}
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Two-step verification', 'riviantrackr-passkeys' ); ?></th>
				<td>
					<?php if ( $status['enabled'] ) : ?>
						<p>
							<?php
							printf(
								/* translators: 1: date, 2: number of backup codes */
								esc_html__( 'On since %1$s. %2$d backup codes left.', 'riviantrackr-passkeys' ),
								esc_html( date_i18n( (string) get_option( 'date_format' ), $status['since'] ) ),
								(int) $status['codes_left']
							);
							?>
						</p>
						<?php if ( ! $own && current_user_can( 'edit_user', $user->ID ) ) : ?>
							<label><input type="checkbox" name="rtpk_two_step_off" value="1"> <?php esc_html_e( 'Turn it off (they can sign in with just their password again)', 'riviantrackr-passkeys' ); ?></label>
						<?php endif; ?>
					<?php else : ?>
						<p><?php esc_html_e( 'Off.', 'riviantrackr-passkeys' ); ?></p>
					<?php endif; ?>
					<?php if ( $own && '' !== $this->settings->account_page_url() ) : ?>
						<p class="description"><a href="<?php echo esc_url( $this->settings->account_page_url() . '#security' ); ?>"><?php esc_html_e( 'Manage it on your account page', 'riviantrackr-passkeys' ); ?></a></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Runs on edit_user_profile_update; core has already checked the form's nonce.
	 *
	 * @param int $user_id The profile being saved.
	 */
	public function save_profile_row( $user_id ): void {
		$user_id = (int) $user_id;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by wp-admin/user-edit.php (update-user_{id}).
		if ( empty( $_POST['rtpk_two_step_off'] ) || get_current_user_id() === $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		self::disable( $user_id );
	}
}
