<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends GA4's recommended `sign_up` event (method `email`) once per new
 * member, so it can be marked as a key event.
 *
 * The account is created when the member clicks the emailed signup link on
 * wp-login.php, where Site Kit's tag doesn't load. So the
 * riviantrackr_passkeys_signup_verified action leaves a one-day cookie, and
 * a small footer script on the next front-end page sends the event through
 * Site Kit's `gtag` and clears the cookie. The cookie is read in the
 * browser, so cached pages work too.
 */
final class Analytics {

	public const COOKIE = 'rtpk_ga';
	public const EVENT  = 'sign_up';

	public function register_hooks(): void {
		add_action( 'riviantrackr_passkeys_signup_verified', [ $this, 'queue' ], 5 );
		add_action( 'wp_footer', [ $this, 'script' ], 100 );
	}

	/**
	 * Leave the cookie for the new member's next page.
	 */
	public function queue(): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			'1',
			[
				'expires'  => time() + DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			]
		);
	}

	/**
	 * The footer script: fire once when the cookie is there, then clear it.
	 */
	public static function script_js(): string {
		return "(function(){if(!/(?:^|; )" . self::COOKIE . "=/.test(document.cookie)){return;}document.cookie='" . self::COOKIE . "=; Max-Age=0; path=/; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');if(typeof window.gtag==='function'){window.gtag('event','" . self::EVENT . "',{method:'email'});}})();";
	}

	public function script(): void {
		if ( is_admin() ) {
			return;
		}
		echo '<script>' . self::script_js() . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed string built from class constants.
	}
}
