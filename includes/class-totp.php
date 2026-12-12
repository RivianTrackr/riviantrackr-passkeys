<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Time-based one-time codes (RFC 6238: SHA-1, 30-second steps, 6 digits),
 * the kind every authenticator app reads from a QR code, plus the one-time
 * backup codes that stand in when the phone is gone. Pure functions.
 */
final class Totp {

	public const DIGITS = 6;
	public const PERIOD = 30;

	/** Steps either side of now that still count (clock drift). */
	public const WINDOW = 1;

	public const BACKUP_COUNT = 10;

	/** Base32 alphabet (RFC 4648). */
	private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	/** Backup code alphabet: no 0/o, 1/l/i, so codes read back cleanly. */
	private const BACKUP_CHARS = 'abcdefghjkmnpqrstuvwxyz23456789';

	/** A new 160-bit secret, as raw bytes. */
	public static function new_secret(): string {
		return random_bytes( 20 );
	}

	public static function base32_encode( string $bytes ): string {
		$bits = '';
		foreach ( str_split( $bytes ) as $char ) {
			$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= self::B32[ bindec( str_pad( $chunk, 5, '0', STR_PAD_RIGHT ) ) ];
		}
		return '' === $bytes ? '' : $out;
	}

	/**
	 * Decode Base32, ignoring case, spaces, dashes and padding. Null when a
	 * character is outside the alphabet.
	 */
	public static function base32_decode( string $text ): ?string {
		$text = strtoupper( (string) preg_replace( '/[\s=-]+/', '', $text ) );
		$bits = '';
		foreach ( str_split( $text ) as $char ) {
			if ( '' === $char ) {
				continue;
			}
			$pos = strpos( self::B32, $char );
			if ( false === $pos ) {
				return null;
			}
			$bits .= str_pad( decbin( $pos ), 5, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$out .= chr( (int) bindec( $byte ) );
			}
		}
		return $out;
	}

	/** The step a Unix time falls in. */
	public static function step( int $time ): int {
		return intdiv( $time, self::PERIOD );
	}

	/**
	 * The code for a step (RFC 4226 dynamic truncation).
	 *
	 * @param string $secret Raw secret bytes.
	 * @param int    $step   Time step.
	 * @param int    $digits Code length.
	 */
	public static function code( string $secret, int $step, int $digits = self::DIGITS ): string {
		$hash   = hash_hmac( 'sha1', pack( 'J', $step ), $secret, true );
		$offset = ord( $hash[19] ) & 0x0f;
		$value  = ( ( ord( $hash[ $offset ] ) & 0x7f ) << 24 )
			| ( ord( $hash[ $offset + 1 ] ) << 16 )
			| ( ord( $hash[ $offset + 2 ] ) << 8 )
			| ord( $hash[ $offset + 3 ] );
		return str_pad( (string) ( $value % ( 10 ** $digits ) ), $digits, '0', STR_PAD_LEFT );
	}

	/**
	 * Check a code against now ± WINDOW steps. Returns the step it matched,
	 * or null. A step at or before $last_step never matches again, so a code
	 * that was already used (or an older one) is turned away.
	 *
	 * @param string $secret    Raw secret bytes.
	 * @param string $code      What the member typed.
	 * @param int    $time      Unix time.
	 * @param int    $last_step The last step that signed in, or 0.
	 */
	public static function verify( string $secret, string $code, int $time, int $last_step = 0 ): ?int {
		$code = self::clean_code( $code );
		if ( null === $code || '' === $secret ) {
			return null;
		}
		$now = self::step( $time );
		for ( $i = -self::WINDOW; $i <= self::WINDOW; $i++ ) {
			$step = $now + $i;
			if ( $step <= $last_step ) {
				continue;
			}
			if ( hash_equals( self::code( $secret, $step ), $code ) ) {
				return $step;
			}
		}
		return null;
	}

	/** Six digits after dropping spaces, or null. */
	public static function clean_code( string $code ): ?string {
		$code = (string) preg_replace( '/\s+/', '', $code );
		return 1 === preg_match( '/^\d{' . self::DIGITS . '}$/', $code ) ? $code : null;
	}

	/**
	 * The otpauth:// link an authenticator app reads from the QR code.
	 *
	 * @param string $secret  Raw secret bytes.
	 * @param string $account Shown under the issuer in the app (the member's email).
	 * @param string $issuer  The site's name.
	 */
	public static function uri( string $secret, string $account, string $issuer ): string {
		$issuer = trim( str_replace( ':', '', $issuer ) );
		$label  = rawurlencode( $issuer ) . ':' . rawurlencode( trim( $account ) );
		return 'otpauth://totp/' . $label . '?' . http_build_query(
			[
				'secret' => self::base32_encode( $secret ),
				'issuer' => $issuer,
				'digits' => self::DIGITS,
				'period' => self::PERIOD,
			],
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Fresh backup codes, shown once, like "k7mq-x2pa".
	 *
	 * @return string[]
	 */
	public static function new_backup_codes( int $count = self::BACKUP_COUNT ): array {
		$codes = [];
		$max   = strlen( self::BACKUP_CHARS ) - 1;
		$made  = 0;
		while ( $made < $count ) {
			$code = '';
			for ( $i = 0; $i < 8; $i++ ) {
				$code .= self::BACKUP_CHARS[ random_int( 0, $max ) ];
			}
			$codes[ $code ] = substr( $code, 0, 4 ) . '-' . substr( $code, 4 );
			$made           = count( $codes );
		}
		return array_values( $codes );
	}

	/** Lowercase, spaces and dashes dropped: what backup codes are hashed from. */
	public static function clean_backup_code( string $code ): string {
		return strtolower( (string) preg_replace( '/[\s-]+/', '', $code ) );
	}

	/** Whether the input looks like a backup code rather than an app code. */
	public static function is_backup_code( string $code ): bool {
		return 1 === preg_match( '/^[' . self::BACKUP_CHARS . ']{8}$/', self::clean_backup_code( $code ) );
	}
}
