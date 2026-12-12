<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\Totp;
use RivianTrackr\Passkeys\TwoStep;

final class TwoStepTest extends TestCase {

	private const NOW = 1765500000;

	protected function setUp(): void {
		rtpk_test_reset();
	}

	/** Turn it on for user 7 and return [secret, backup codes]. */
	private function turn_on(): array {
		$setup = TwoStep::start_setup( new WP_User( 7 ), self::NOW );
		$secret = Totp::base32_decode( $setup['key'] );
		$codes  = TwoStep::enable( 7, Totp::code( $secret, Totp::step( self::NOW ) ), self::NOW );
		$this->assertIsArray( $codes );
		return [ $secret, $codes ];
	}

	public function test_setup_needs_a_good_first_code(): void {
		$setup = TwoStep::start_setup( new WP_User( 7 ), self::NOW );
		$this->assertMatchesRegularExpression( '/^([A-Z2-7]{4} )+[A-Z2-7]{4}$/', $setup['key'] );
		$this->assertStringStartsWith( 'otpauth://totp/RivianTrackr:jose%40riviantrackr.test?secret=', $setup['uri'] );
		$this->assertFalse( TwoStep::is_enabled( 7 ) );

		$wrong = TwoStep::enable( 7, '000000', self::NOW );
		$this->assertInstanceOf( WP_Error::class, $wrong );
		$this->assertFalse( TwoStep::is_enabled( 7 ) );
	}

	public function test_setup_times_out(): void {
		$setup  = TwoStep::start_setup( new WP_User( 7 ), self::NOW );
		$secret = Totp::base32_decode( $setup['key'] );
		$later  = self::NOW + TwoStep::SETUP_TTL + 1;
		$result = TwoStep::enable( 7, Totp::code( $secret, Totp::step( $later ) ), $later );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rtpk_two_step_setup_expired', $result->get_error_code() );
	}

	public function test_turned_on_with_backup_codes_and_secret_is_not_stored_plain(): void {
		[ $secret, $codes ] = $this->turn_on();
		$this->assertTrue( TwoStep::is_enabled( 7 ) );
		$this->assertCount( 10, $codes );
		$status = TwoStep::status( 7 );
		$this->assertSame( self::NOW, $status['since'] );
		$this->assertSame( 10, $status['codes_left'] );

		$stored = $GLOBALS['rtpk_test_usermeta'][7][ TwoStep::META ];
		$this->assertStringNotContainsString( Totp::base32_encode( $secret ), serialize( $stored ) );
		$this->assertStringNotContainsString( $codes[0], serialize( $stored ) );
		$this->assertSame( $secret, TwoStep::open( $stored['secret'] ) );
		$this->assertArrayNotHasKey( TwoStep::SETUP_META, $GLOBALS['rtpk_test_usermeta'][7] );
	}

	public function test_app_code_works_once(): void {
		[ $secret ] = $this->turn_on();
		$later = self::NOW + 90;
		$code  = Totp::code( $secret, Totp::step( $later ) );
		$this->assertTrue( TwoStep::check( 7, $code, $later ) );
		$this->assertFalse( TwoStep::check( 7, $code, $later ), 'replayed' );
		$this->assertFalse( TwoStep::check( 7, '123456', $later + 30 ) );
	}

	public function test_the_setup_code_cannot_sign_in(): void {
		[ $secret ] = $this->turn_on();
		$this->assertFalse( TwoStep::check( 7, Totp::code( $secret, Totp::step( self::NOW ) ), self::NOW ) );
	}

	public function test_backup_code_is_used_up(): void {
		[ , $codes ] = $this->turn_on();
		$this->assertTrue( TwoStep::check( 7, strtoupper( $codes[3] ), self::NOW ) );
		$this->assertFalse( TwoStep::check( 7, $codes[3], self::NOW ) );
		$this->assertSame( 9, TwoStep::status( 7 )['codes_left'] );
		$this->assertFalse( TwoStep::check( 7, 'abcd-efgh', self::NOW ) );
	}

	public function test_new_codes_replace_the_old_ones(): void {
		[ , $old ] = $this->turn_on();
		$new = TwoStep::new_codes( 7 );
		$this->assertCount( 10, $new );
		$this->assertFalse( TwoStep::check( 7, $old[0], self::NOW ) );
		$this->assertTrue( TwoStep::check( 7, $new[0], self::NOW ) );
	}

	public function test_disable_clears_everything(): void {
		[ $secret ] = $this->turn_on();
		TwoStep::disable( 7 );
		$this->assertFalse( TwoStep::is_enabled( 7 ) );
		$this->assertFalse( TwoStep::check( 7, Totp::code( $secret, Totp::step( self::NOW + 60 ) ), self::NOW + 60 ) );
	}

	public function test_tampered_secret_fails_closed(): void {
		$this->turn_on();
		$GLOBALS['rtpk_test_usermeta'][7][ TwoStep::META ]['secret'] = TwoStep::seal( 'x' ) . 'AA';
		$this->assertFalse( TwoStep::check( 7, '123456', self::NOW + 60 ) );
		$this->assertNull( TwoStep::open( 'not-base64!' ) );
	}

	public function test_decide(): void {
		$this->assertSame( 'pass', TwoStep::decide( false, false, true, true ), 'no password sign-in (cookie, failed password)' );
		$this->assertSame( 'pass', TwoStep::decide( true, true, true, false ), 'application password' );
		$this->assertSame( 'pass', TwoStep::decide( true, false, false, true ), 'two-step off' );
		$this->assertSame( 'ask', TwoStep::decide( true, false, true, true ) );
		$this->assertSame( 'refuse', TwoStep::decide( true, false, true, false ), 'XML-RPC or a plugin calling wp_signon()' );
	}
}
