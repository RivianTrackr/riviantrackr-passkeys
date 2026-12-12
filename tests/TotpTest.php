<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\Totp;

final class TotpTest extends TestCase {

	private const RFC_SECRET = '12345678901234567890';

	/**
	 * RFC 6238 appendix B, SHA-1 column (8 digits), and the same codes cut
	 * to 6 digits as apps show them.
	 *
	 * @return array<string,array{int,string}>
	 */
	public static function rfc_vectors(): array {
		return [
			'59'         => [ 59, '94287082' ],
			'1111111109' => [ 1111111109, '07081804' ],
			'1111111111' => [ 1111111111, '14050471' ],
			'1234567890' => [ 1234567890, '89005924' ],
			'2000000000' => [ 2000000000, '69279037' ],
		];
	}

	/**
	 * @dataProvider rfc_vectors
	 */
	public function test_codes_match_rfc_6238( int $time, string $eight ): void {
		$this->assertSame( $eight, Totp::code( self::RFC_SECRET, Totp::step( $time ), 8 ) );
		$this->assertSame( substr( $eight, -6 ), Totp::code( self::RFC_SECRET, Totp::step( $time ) ) );
	}

	public function test_base32_round_trip_and_known_value(): void {
		$this->assertSame( 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', Totp::base32_encode( self::RFC_SECRET ) );
		$this->assertSame( self::RFC_SECRET, Totp::base32_decode( 'gezd gnbv gy3t qojq gezd gnbv gy3t qojq' ) );
		$secret = Totp::new_secret();
		$this->assertSame( 20, strlen( $secret ) );
		$this->assertSame( $secret, Totp::base32_decode( Totp::base32_encode( $secret ) ) );
		$this->assertNull( Totp::base32_decode( 'not base32!' ) );
	}

	public function test_verify_allows_one_step_of_drift_and_no_more(): void {
		$time = 1111111111;
		$step = Totp::step( $time );
		$this->assertSame( $step, Totp::verify( self::RFC_SECRET, Totp::code( self::RFC_SECRET, $step ), $time ) );
		$this->assertSame( $step - 1, Totp::verify( self::RFC_SECRET, Totp::code( self::RFC_SECRET, $step - 1 ), $time ) );
		$this->assertSame( $step + 1, Totp::verify( self::RFC_SECRET, Totp::code( self::RFC_SECRET, $step + 1 ), $time ) );
		$this->assertNull( Totp::verify( self::RFC_SECRET, Totp::code( self::RFC_SECRET, $step + 2 ), $time ) );
		$this->assertNull( Totp::verify( self::RFC_SECRET, Totp::code( self::RFC_SECRET, $step - 2 ), $time ) );
	}

	public function test_a_used_step_never_works_again(): void {
		$time = 1234567890;
		$step = Totp::step( $time );
		$code = Totp::code( self::RFC_SECRET, $step );
		$this->assertNull( Totp::verify( self::RFC_SECRET, $code, $time, $step ) );
		$this->assertNull( Totp::verify( self::RFC_SECRET, Totp::code( self::RFC_SECRET, $step - 1 ), $time, $step ) );
	}

	public function test_code_input_is_cleaned(): void {
		$time = 59;
		$code = Totp::code( self::RFC_SECRET, Totp::step( $time ) );
		$this->assertNotNull( Totp::verify( self::RFC_SECRET, substr( $code, 0, 3 ) . ' ' . substr( $code, 3 ), $time ) );
		$this->assertNull( Totp::verify( self::RFC_SECRET, '12345', $time ) );
		$this->assertNull( Totp::verify( self::RFC_SECRET, 'abcdef', $time ) );
	}

	public function test_uri_is_what_authenticator_apps_read(): void {
		$uri = Totp::uri( self::RFC_SECRET, 'jose@example.com', 'Rivian: Trackr' );
		$this->assertSame( 'otpauth://totp/Rivian%20Trackr:jose%40example.com?secret=GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ&issuer=Rivian%20Trackr&digits=6&period=30', $uri );
	}

	public function test_backup_codes(): void {
		$codes = Totp::new_backup_codes();
		$this->assertCount( 10, $codes );
		$this->assertCount( 10, array_unique( $codes ) );
		foreach ( $codes as $code ) {
			$this->assertMatchesRegularExpression( '/^[a-z2-9]{4}-[a-z2-9]{4}$/', $code );
			$this->assertTrue( Totp::is_backup_code( $code ) );
			$this->assertTrue( Totp::is_backup_code( strtoupper( str_replace( '-', ' ', $code ) ) ) );
		}
		$this->assertFalse( Totp::is_backup_code( '123456' ) );
	}
}
