<?php
declare(strict_types=1);

use RivianTrackr\Passkeys\Totp;
use RivianTrackr\Passkeys\TwoStep;

/**
 * Two-step verification against real WordPress: the account REST routes,
 * password sign-ins outside the wp-login.php form, and the code step that
 * starts the session.
 */
final class TwoStepIntegrationTest extends IntegrationTestCase {

	private int $member;

	public function set_up(): void {
		parent::set_up();
		$this->member = (int) self::factory()->user->create(
			[
				'role'       => 'subscriber',
				'user_login' => 'jose',
				'user_email' => 'jose@example.org',
				'user_pass'  => 'correct horse battery',
			]
		);
	}

	/** Turn two-step on directly and return the raw secret. */
	private function turn_on( int $last_step = 0 ): string {
		$secret = Totp::new_secret();
		update_user_meta(
			$this->member,
			TwoStep::META,
			[
				'secret'    => TwoStep::seal( $secret ),
				'since'     => time(),
				'last_step' => $last_step,
				'codes'     => [ TwoStep::hash_code( 'abcd-efgh' ) ],
			]
		);
		return $secret;
	}

	/** A pending code screen, as the password step leaves it. */
	private function pending( array $data ): string {
		$token = bin2hex( random_bytes( 32 ) );
		set_transient( 'rtpk_2s_' . hash( 'sha256', $token ), $data + [ 'uid' => $this->member, 'remember' => false, 'redirect' => '', 'interim' => false, 'tries' => 0 ], 600 );
		return $token;
	}

	public function test_account_routes_turn_it_on_and_off(): void {
		wp_set_current_user( $this->member );

		$setup = $this->rest( 'POST', 'account/two-step/setup' );
		$this->assertSame( 200, $setup->get_status(), wp_json_encode( $setup->get_data() ) );
		$secret = Totp::base32_decode( $setup->get_data()['key'] );
		$this->assertStringStartsWith( 'otpauth://totp/', $setup->get_data()['uri'] );

		$this->assertSame( 400, $this->rest( 'POST', 'account/two-step/enable', [ 'code' => '000000' ] )->get_status() );
		$on = $this->rest( 'POST', 'account/two-step/enable', [ 'code' => Totp::code( $secret, Totp::step( time() ) ) ] );
		$this->assertSame( 200, $on->get_status(), wp_json_encode( $on->get_data() ) );
		$this->assertCount( 10, $on->get_data()['codes'] );
		$this->assertTrue( TwoStep::is_enabled( $this->member ) );

		$this->assertSame( 400, $this->rest( 'POST', 'account/two-step/disable', [ 'code' => 'zzzz-zzzz' ] )->get_status() );
		$off = $this->rest( 'POST', 'account/two-step/disable', [ 'code' => $on->get_data()['codes'][0] ] );
		$this->assertSame( 200, $off->get_status(), wp_json_encode( $off->get_data() ) );
		$this->assertFalse( TwoStep::is_enabled( $this->member ) );
	}

	public function test_account_routes_need_a_signed_in_member(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'POST', 'account/two-step/setup' )->get_status() );
		$this->assertSame( 401, $this->rest( 'POST', 'account/two-step/disable', [ 'code' => '123456' ] )->get_status() );
	}

	public function test_password_alone_is_refused_outside_the_sign_in_form(): void {
		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'jose', 'correct horse battery' ), 'two-step off' );

		$this->turn_on();
		$result = wp_authenticate( 'jose', 'correct horse battery' );
		$this->assertWPError( $result );
		$this->assertSame( 'rtpk_two_step_required', $result->get_error_code() );

		$wrong = wp_authenticate( 'jose', 'wrong' );
		$this->assertWPError( $wrong );
		$this->assertSame( 'incorrect_password', $wrong->get_error_code() );
	}

	public function test_a_good_code_starts_the_session_and_follows_redirect_to(): void {
		$secret = $this->turn_on();
		$token  = $this->pending( [ 'redirect' => home_url( '/account/' ) ] );
		$logins = did_action( 'wp_login' );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = [
			'rtpk_token' => $token,
			'rtpk_code'  => Totp::code( $secret, Totp::step( time() ) ),
		];
		$location = $this->expect_redirect(
			function (): void {
				$this->plugin_two_step()->handle_code();
			}
		);

		$this->assertSame( home_url( '/account/' ), $location );
		$this->assertSame( $this->member, get_current_user_id() );
		$this->assertSame( $logins + 1, did_action( 'wp_login' ) );
		$this->assertFalse( get_transient( 'rtpk_2s_' . hash( 'sha256', $token ) ), 'the code screen is single use' );
	}

	public function test_a_backup_code_also_signs_in(): void {
		$this->turn_on();
		$token = $this->pending( [] );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = [
			'rtpk_token' => $token,
			'rtpk_code'  => 'ABCD EFGH',
		];
		$this->expect_redirect(
			function (): void {
				$this->plugin_two_step()->handle_code();
			}
		);
		$this->assertSame( $this->member, get_current_user_id() );
		$this->assertSame( 0, TwoStep::status( $this->member )['codes_left'] );
	}

	public function test_get_goes_back_to_sign_in(): void {
		$location = $this->expect_redirect(
			function (): void {
				$this->plugin_two_step()->handle_code();
			}
		);
		$this->assertSame( wp_login_url(), $location );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_an_invite_link_does_not_sign_in_a_member_with_two_step(): void {
		$this->turn_on();
		$invites = $this->plugin_property( 'invites' );
		$token   = $invites->create_token( get_userdata( $this->member ) );
		$logins  = did_action( 'wp_login' );

		$_GET = [
			'uid'         => (string) $this->member,
			'rtpk_invite' => $token,
		];
		$location = $this->expect_redirect(
			function (): void {
				$this->plugin_property( 'setup_page' )->handle();
			}
		);

		$this->assertStringStartsWith( wp_login_url(), $location );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( $logins, did_action( 'wp_login' ) );
	}

	/** @return mixed */
	private function plugin_property( string $name ) {
		$prop = new ReflectionProperty( $this->plugin(), $name );
		return $prop->getValue( $this->plugin() );
	}

	private function plugin_two_step(): TwoStep {
		$prop = new ReflectionProperty( $this->plugin(), 'two_step' );
		return $prop->getValue( $this->plugin() );
	}
}
