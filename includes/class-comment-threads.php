<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How the comment list is arranged, with no WordPress calls so it can be
 * tested on its own.
 *
 * Comments are grouped into threads (a top-level comment and every reply
 * under it, however deep). Threads with the latest activity come first: a
 * new reply to an old comment brings its thread back up. Inside a thread
 * the replies are one flat list, oldest first, and a reply to a reply names
 * the person it answers.
 */
final class CommentThreads {

	/** Threads shown before "Show more comments". */
	public const THREADS_SHOWN = 5;

	/** Threads each "Show more comments" adds. */
	public const THREADS_STEP = 10;

	/** Replies shown in a thread before "Show N more replies". */
	public const REPLIES_SHOWN = 2;

	/**
	 * Arrange comments into threads.
	 *
	 * @param array<int,array{id:int,parent:int,time:int,name:string}> $comments Every comment to show, any order.
	 * @return array<int,array{id:int,latest:int,replies:array<int,array{id:int,replying_to:string}>}>
	 */
	public static function arrange( array $comments ): array {
		$by = [];
		foreach ( $comments as $c ) {
			$by[ (int) $c['id'] ] = $c;
		}

		$root_of = static function ( int $id ) use ( $by ): int {
			$seen = [];
			while ( isset( $by[ $id ] ) && (int) $by[ $id ]['parent'] > 0 && isset( $by[ (int) $by[ $id ]['parent'] ] ) && ! isset( $seen[ $id ] ) ) {
				$seen[ $id ] = true;
				$id          = (int) $by[ $id ]['parent'];
			}
			return $id;
		};

		$threads = [];
		foreach ( $by as $id => $c ) {
			$root = $root_of( $id );
			if ( ! isset( $threads[ $root ] ) ) {
				$threads[ $root ] = [
					'id'      => $root,
					'latest'  => 0,
					'replies' => [],
				];
			}
			$threads[ $root ]['latest'] = max( $threads[ $root ]['latest'], (int) $c['time'] );
			if ( $id === $root ) {
				continue;
			}
			$parent                        = (int) $c['parent'];
			$threads[ $root ]['replies'][] = [
				'id'          => $id,
				'time'        => (int) $c['time'],
				'replying_to' => $parent !== $root && isset( $by[ $parent ] ) ? (string) $by[ $parent ]['name'] : '',
			];
		}

		foreach ( $threads as &$thread ) {
			usort(
				$thread['replies'],
				static fn( array $a, array $b ): int => [ $a['time'], $a['id'] ] <=> [ $b['time'], $b['id'] ]
			);
			$thread['replies'] = array_map(
				static fn( array $r ): array => [
					'id'          => $r['id'],
					'replying_to' => $r['replying_to'],
				],
				$thread['replies']
			);
		}
		unset( $thread );

		$threads = array_values( $threads );
		usort(
			$threads,
			static function ( array $a, array $b ) use ( $by ): int {
				return [ $b['latest'], (int) ( $by[ $b['id'] ]['time'] ?? 0 ), $b['id'] ] <=> [ $a['latest'], (int) ( $by[ $a['id'] ]['time'] ?? 0 ), $a['id'] ];
			}
		);
		return $threads;
	}

	/**
	 * Up to two letters for an avatar: the first letter of the first two
	 * words, or the first two letters of a single word. Pure.
	 */
	public static function initials( string $name ): string {
		$words = preg_split( '/[\s._-]+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY ) ?: [];
		if ( [] === $words ) {
			return '?';
		}
		$letters = count( $words ) > 1
			? mb_substr( $words[0], 0, 1 ) . mb_substr( $words[1], 0, 1 )
			: mb_substr( $words[0], 0, 1 );
		return mb_strtoupper( $letters );
	}

	/**
	 * "Oct 18" this year, "Oct 18, 2025" before. Pure.
	 *
	 * @param int    $time      Unix time of the comment.
	 * @param int    $now       Unix time now.
	 * @param string $time_zone The site's time zone.
	 */
	public static function short_date( int $time, int $now, string $time_zone = 'UTC' ): string {
		try {
			$tz = new \DateTimeZone( '' !== $time_zone ? $time_zone : 'UTC' );
		} catch ( \Exception $e ) {
			$tz = new \DateTimeZone( 'UTC' );
		}
		$date      = ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( $tz );
		$this_year = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->format( 'Y' );
		return $date->format( 'Y' ) === $this_year ? $date->format( 'M j' ) : $date->format( 'M j, Y' );
	}

	/**
	 * The owner tags for a member's garage, one per model they own: "R1S
	 * owner", "R2 owner". The default vehicle's model comes first, the rest
	 * in the order they were added, each model once. Empty when the garage is
	 * empty. Pure.
	 *
	 * @param array{vehicles:array<int,array<string,mixed>>,default:string} $garage Garage::stored().
	 * @param array<string,array<string,mixed>>                             $models Vehicles::models().
	 * @return string[]
	 */
	public static function owner_badges( array $garage, array $models ): array {
		$vehicles = array_values( (array) ( $garage['vehicles'] ?? [] ) );
		$default  = (string) ( $garage['default'] ?? '' );
		usort(
			$vehicles,
			static fn( $a, $b ): int => (int) ( (string) ( $b['id'] ?? '' ) === $default ) <=> (int) ( (string) ( $a['id'] ?? '' ) === $default )
		);
		$out = [];
		foreach ( $vehicles as $vehicle ) {
			$slug  = (string) ( $vehicle['model'] ?? '' );
			$label = isset( $models[ $slug ]['label'] ) ? (string) $models[ $slug ]['label'] : '';
			if ( '' === $label ) {
				continue;
			}
			/* translators: %s: vehicle model, like R2 */
			$tag = sprintf( __( '%s owner', 'riviantrackr-passkeys' ), $label );
			if ( ! in_array( $tag, $out, true ) ) {
				$out[] = $tag;
			}
		}
		return $out;
	}

	/**
	 * The role tag before a commenter's owner tags: "Author" for the post's
	 * author, "Admin" for a site admin, '' for everyone else. Pure.
	 */
	public static function role_tag( bool $is_post_author, bool $is_admin ): string {
		if ( $is_post_author ) {
			return __( 'Author', 'riviantrackr-passkeys' );
		}
		return $is_admin ? __( 'Admin', 'riviantrackr-passkeys' ) : '';
	}

	/**
	 * Whether a newly approved reply should email the person it answers.
	 * Pure.
	 *
	 * @param bool   $opted_in       The parent comment asked for reply emails.
	 * @param string $parent_email   Email on the parent comment.
	 * @param string $reply_email    Email on the reply.
	 * @param bool   $parent_is_post_author The parent is by the post's author, who is emailed about every comment.
	 * @param bool   $already_sent   This reply already sent its email.
	 */
	public static function should_notify( bool $opted_in, string $parent_email, string $reply_email, bool $parent_is_post_author, bool $already_sent ): bool {
		$parent_email = strtolower( trim( $parent_email ) );
		return $opted_in
			&& ! $already_sent
			&& ! $parent_is_post_author
			&& '' !== $parent_email
			&& false !== filter_var( $parent_email, FILTER_VALIDATE_EMAIL )
			&& strtolower( trim( $reply_email ) ) !== $parent_email;
	}

	/**
	 * A reply's text for the email: tags gone, whitespace tidied, cut at a
	 * word near $max characters. Pure.
	 */
	public static function excerpt( string $text, int $max = 400 ): string {
		$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Pure helper; comment text has no script or style blocks.
		$text = trim( (string) preg_replace( '/[ \t]+/', ' ', (string) preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max );
		$space = mb_strrpos( $cut, ' ' );
		return rtrim( false !== $space && $space > $max * 0.6 ? mb_substr( $cut, 0, $space ) : $cut, " ,.;:\n" ) . '…';
	}
}
