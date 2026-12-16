<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the account page's Overview tab shows: the member's Rivians and
 * checklists, a few counts and their latest activity on the site.
 *
 * Other plugins add to it with two filters, both passed the member:
 *
 *   riviantrackr_passkeys_overview_stats    — [ tab, value, label, icon, order ]
 *     `icon` is an AccountPage::icon() name or inline SVG; `tab` must be a
 *     tab on the page or the stat is dropped.
 *   riviantrackr_passkeys_overview_activity — [ verb, title, url, meta, time ]
 *     `time` is a Unix timestamp. The newest few are shown.
 *
 * A third, riviantrackr_passkeys_overview_hints, gets the "While you're here"
 * links ([ id, lead, link, url ]) before they are joined into one sentence.
 */
final class Overview {

	public const STATS_FILTER    = 'riviantrackr_passkeys_overview_stats';
	public const ACTIVITY_FILTER = 'riviantrackr_passkeys_overview_activity';
	public const HINTS_FILTER    = 'riviantrackr_passkeys_overview_hints';
	/** User meta: when the member hid the "While you're here" line. */
	public const HINTS_HIDDEN_META = 'riviantrackr_passkeys_hints_hidden';
	public const ACTIVITY_MAX      = 5;

	/**
	 * A garage vehicle as one row: the nickname (or year and model) as the
	 * title, then year and model, generation and the first wheel set. Pure.
	 *
	 * @param array<string,mixed> $vehicle Garage::describe().
	 * @return array{title:string,meta:string,is_default:bool}
	 */
	public static function vehicle_row( array $vehicle ): array {
		$nickname = trim( (string) ( $vehicle['nickname'] ?? '' ) );
		$label    = (string) ( $vehicle['label'] ?? '' );
		$parts    = [];
		if ( '' !== $nickname && '' !== $label ) {
			$parts[] = $label;
		}
		if ( '' !== (string) ( $vehicle['generation_label'] ?? '' ) ) {
			$parts[] = (string) $vehicle['generation_label'];
		}
		$sets = array_values( (array) ( $vehicle['wheels'] ?? [] ) );
		if ( [] !== $sets ) {
			$first = (array) $sets[0];
			$wheel = '' !== (string) ( $first['custom_name'] ?? '' ) ? (string) $first['custom_name'] : (string) ( $first['name'] ?? '' );
			if ( '' === $wheel ) {
				$wheel = (string) ( $first['size'] ?? '' );
			}
			if ( '' !== $wheel ) {
				$parts[] = count( $sets ) > 1
					/* translators: 1: wheel name, 2: number of other wheel sets */
					? sprintf( _n( '%1$s and %2$d more set', '%1$s and %2$d more sets', count( $sets ) - 1, 'riviantrackr-passkeys' ), $wheel, count( $sets ) - 1 )
					: $wheel;
			}
		}
		return [
			'title'      => '' !== $nickname ? $nickname : $label,
			'meta'       => implode( ' · ', $parts ),
			'is_default' => ! empty( $vehicle['is_default'] ),
		];
	}

	/**
	 * A checklist as one row: its title and "31 of 40 checked", plus flagged
	 * problems. Pure.
	 *
	 * @param string              $id   List id, the fallback title.
	 * @param array<string,mixed> $checklist Checklists::clean_row().
	 * @return array{title:string,meta:string}
	 */
	public static function checklist_row( string $id, array $checklist ): array {
		$done   = count( (array) ( $checklist['items'] ?? [] ) );
		$total  = (int) ( $checklist['total'] ?? 0 ) > 0 ? max( $done, (int) $checklist['total'] ) : 0;
		$issues = count( (array) ( $checklist['issues'] ?? [] ) );
		$parts  = [
			$total > 0
				/* translators: 1: ticked items, 2: all items */
				? sprintf( __( '%1$d of %2$d checked', 'riviantrackr-passkeys' ), $done, $total )
				/* translators: %d: ticked items */
				: sprintf( _n( '%d checked', '%d checked', $done, 'riviantrackr-passkeys' ), $done ),
		];
		if ( $issues > 0 ) {
			/* translators: %d: flagged problems */
			$parts[] = sprintf( _n( '%d problem flagged', '%d problems flagged', $issues, 'riviantrackr-passkeys' ), $issues );
		}
		$title = trim( (string) ( $checklist['title'] ?? '' ) );
		return [
			'title' => '' !== $title ? $title : $id,
			'meta'  => implode( ' · ', $parts ),
		];
	}

	/**
	 * Stats with a value, on a tab the page has, in order. Pure.
	 *
	 * @param mixed    $stats Filtered stats.
	 * @param string[] $tabs  Tab ids on the page.
	 * @return array<int,array{tab:string,value:string,label:string,icon:string}>
	 */
	public static function normalize_stats( $stats, array $tabs ): array {
		$out = [];
		foreach ( is_array( $stats ) ? $stats : [] as $i => $stat ) {
			if ( ! is_array( $stat ) ) {
				continue;
			}
			$tab   = (string) ( $stat['tab'] ?? '' );
			$label = (string) ( $stat['label'] ?? '' );
			if ( '' === $label || ! in_array( $tab, $tabs, true ) || ! is_scalar( $stat['value'] ?? null ) ) {
				continue;
			}
			$out[] = [
				'tab'   => $tab,
				'value' => (string) $stat['value'],
				'label' => $label,
				'icon'  => (string) ( $stat['icon'] ?? '' ),
				'order' => (int) ( $stat['order'] ?? 50 ),
				'i'     => (int) $i,
			];
		}
		usort( $out, static fn( array $a, array $b ): int => [ $a['order'], $a['i'] ] <=> [ $b['order'], $b['i'] ] );
		return array_map(
			static fn( array $s ): array => array_diff_key(
				$s,
				[
					'order' => 0,
					'i'     => 0,
				]
			),
			$out
		);
	}

	/**
	 * The newest activity items with a title and a time. Pure.
	 *
	 * @param mixed $items Filtered items.
	 * @return array<int,array{verb:string,title:string,url:string,meta:string,time:int}>
	 */
	public static function normalize_activity( $items, int $limit = self::ACTIVITY_MAX ): array {
		$out = [];
		foreach ( is_array( $items ) ? $items : [] as $i => $item ) {
			if ( ! is_array( $item ) || '' === (string) ( $item['title'] ?? '' ) || (int) ( $item['time'] ?? 0 ) <= 0 ) {
				continue;
			}
			$out[] = [
				'verb'  => (string) ( $item['verb'] ?? '' ),
				'title' => (string) $item['title'],
				'url'   => (string) ( $item['url'] ?? '' ),
				'meta'  => (string) ( $item['meta'] ?? '' ),
				'time'  => (int) $item['time'],
				'i'     => (int) $i,
			];
		}
		usort( $out, static fn( array $a, array $b ): int => [ $b['time'], $a['i'] ] <=> [ $a['time'], $b['i'] ] );
		return array_map( static fn( array $s ): array => array_diff_key( $s, [ 'i' => 0 ] ), array_slice( $out, 0, max( 0, $limit ) ) );
	}

	/**
	 * The "While you're here" links that still apply: review your tires
	 * until the first review, owner requests until the first vote, the
	 * delivery checklist until a checklist is started. A link shows only
	 * when its count is on the page (the plugin behind it is on). Pure
	 * apart from home_url().
	 *
	 * @param array<int,array{tab:string,value:string}> $stats Overview::normalize_stats().
	 * @param string[]                                  $tabs  Tab ids on the page.
	 * @param array<string,mixed>                       $lists Checklists::stored().
	 * @return array<int,array{id:string,lead:string,link:string,url:string}>
	 */
	public static function hints( array $stats, array $tabs, array $lists ): array {
		$counts = [];
		foreach ( $stats as $stat ) {
			$counts[ (string) $stat['tab'] ] = (int) preg_replace( '/\D/', '', (string) $stat['value'] );
		}
		$out = [];
		if ( 0 === ( $counts['reviews'] ?? null ) ) {
			$out[] = [
				'id'   => 'reviews',
				'lead' => '',
				'link' => __( 'review your tires', 'riviantrackr-passkeys' ),
				'url'  => home_url( '/rivian-tire-guide/' ),
			];
		}
		if ( 0 === ( $counts['requests'] ?? null ) ) {
			$out[] = [
				'id'   => 'requests',
				'lead' => __( 'vote on', 'riviantrackr-passkeys' ),
				'link' => __( 'owner requests', 'riviantrackr-passkeys' ),
				'url'  => home_url( '/requests/' ),
			];
		}
		if ( in_array( 'checklists', $tabs, true ) && [] === $lists ) {
			$out[] = [
				'id'   => 'checklist',
				'lead' => __( 'try the', 'riviantrackr-passkeys' ),
				'link' => __( 'delivery checklist', 'riviantrackr-passkeys' ),
				'url'  => home_url( '/delivery-checklist/' ),
			];
		}
		return $out;
	}

	/** Whether the member hid the "While you're here" line. */
	public static function hints_hidden( int $user_id ): bool {
		return (int) get_user_meta( $user_id, self::HINTS_HIDDEN_META, true ) > 0;
	}

	/** Hides the "While you're here" line for good, on every device. */
	public static function hide_hints( int $user_id, ?int $now = null ): void {
		update_user_meta( $user_id, self::HINTS_HIDDEN_META, $now ?? time() );
	}

	/**
	 * Hints with a link and a URL, at most three. Pure.
	 *
	 * @param mixed $hints Filtered hints.
	 * @return array<int,array{id:string,lead:string,link:string,url:string}>
	 */
	public static function normalize_hints( $hints ): array {
		$out = [];
		foreach ( is_array( $hints ) ? $hints : [] as $hint ) {
			if ( ! is_array( $hint ) || '' === (string) ( $hint['link'] ?? '' ) || '' === (string) ( $hint['url'] ?? '' ) ) {
				continue;
			}
			$out[] = [
				'id'   => (string) ( $hint['id'] ?? '' ),
				'lead' => (string) ( $hint['lead'] ?? '' ),
				'link' => (string) $hint['link'],
				'url'  => (string) $hint['url'],
			];
		}
		return array_slice( $out, 0, 3 );
	}

	/**
	 * Joins escaped hint parts into a list: "a", "a or b", "a, b or c". Pure
	 * apart from translation. The result is HTML.
	 *
	 * @param string[] $parts Escaped HTML parts.
	 */
	public static function join_hints( array $parts ): string {
		$parts = array_values( $parts );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		/* translators: 1: earlier items joined by commas, 2: the last item */
		return sprintf( esc_html__( '%1$s or %2$s', 'riviantrackr-passkeys' ), implode( ', ', $parts ), $last );
	}

	// ---- data -----------------------------------------------------------

	/**
	 * The built-in counts: comments, reviews and saved tires.
	 *
	 * @param \WP_User $user The member.
	 * @param string[] $tabs Tab ids on the page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function own_stats( \WP_User $user, array $tabs ): array {
		$stats = [
			[
				'tab'   => 'comments',
				'icon'  => 'comment',
				'value' => number_format_i18n( self::comment_count( $user->ID ) ),
				'label' => __( 'Comments', 'riviantrackr-passkeys' ),
				'order' => 10,
			],
		];
		if ( in_array( 'reviews', $tabs, true ) ) {
			$stats[] = [
				'tab'   => 'reviews',
				'icon'  => 'star',
				'value' => number_format_i18n( TireGuide::review_count( $user->ID ) ),
				'label' => __( 'Reviews', 'riviantrackr-passkeys' ),
				'order' => 30,
			];
		}
		if ( in_array( 'favorites', $tabs, true ) ) {
			$stats[] = [
				'tab'   => 'favorites',
				'icon'  => 'heart',
				'value' => number_format_i18n( TireGuide::favorite_count( $user->ID ) ),
				'label' => __( 'Saved tires', 'riviantrackr-passkeys' ),
				'order' => 40,
			];
		}
		return $stats;
	}

	/**
	 * The member's latest comments, reviews and saved tires.
	 *
	 * @param \WP_User $user The member.
	 * @param string[] $tabs Tab ids on the page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function own_activity( \WP_User $user, array $tabs ): array {
		$items    = [];
		$comments = get_comments(
			[
				'user_id' => $user->ID,
				'status'  => 'approve',
				'number'  => self::ACTIVITY_MAX,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			]
		);
		foreach ( is_array( $comments ) ? $comments : [] as $c ) {
			if ( ! $c instanceof \WP_Comment ) {
				continue;
			}
			$items[] = [
				'verb'  => __( 'Commented on', 'riviantrackr-passkeys' ),
				'title' => wp_strip_all_tags( get_the_title( (int) $c->comment_post_ID ) ),
				'url'   => (string) get_comment_link( $c ),
				/* translators: %s: the start of the member's comment */
				'meta'  => sprintf( __( '“%s”', 'riviantrackr-passkeys' ), CommentThreads::excerpt( (string) $c->comment_content, 90 ) ),
				'time'  => (int) strtotime( $c->comment_date_gmt . ' UTC' ),
			];
		}

		if ( in_array( 'reviews', $tabs, true ) ) {
			$status = [
				'approved' => __( 'Approved', 'riviantrackr-passkeys' ),
				'pending'  => __( 'Waiting for approval', 'riviantrackr-passkeys' ),
				'rejected' => __( 'Not approved', 'riviantrackr-passkeys' ),
			];
			foreach ( TireGuide::reviews( $user->ID, self::ACTIVITY_MAX ) as $review ) {
				$stars   = (int) round( (float) $review['rating'] );
				$items[] = [
					'verb'  => __( 'Reviewed', 'riviantrackr-passkeys' ),
					'title' => (string) $review['tire'],
					'url'   => (string) $review['url'],
					/* translators: 1: review status, 2: star rating */
					'meta'  => sprintf( _n( '%1$s · %2$d star', '%1$s · %2$d stars', $stars, 'riviantrackr-passkeys' ), $status[ $review['status'] ] ?? '', $stars ),
					'time'  => self::local_time( (string) $review['date'] ),
				];
			}
		}

		if ( in_array( 'favorites', $tabs, true ) ) {
			foreach ( array_slice( TireGuide::favorites( $user->ID ), 0, self::ACTIVITY_MAX ) as $tire ) {
				$items[] = [
					'verb'  => __( 'Saved', 'riviantrackr-passkeys' ),
					'title' => (string) $tire['tire'],
					'url'   => (string) $tire['url'],
					'meta'  => (string) $tire['size'],
					'time'  => self::local_time( (string) $tire['saved_at'] ),
				];
			}
		}
		return $items;
	}

	private static function comment_count( int $user_id ): int {
		return (int) get_comments(
			[
				'user_id' => $user_id,
				'status'  => 'approve',
				'count'   => true,
			]
		);
	}

	/** A MySQL date in the site's time zone (the Tire Guide's) as a timestamp. */
	private static function local_time( string $date ): int {
		if ( '' === $date ) {
			return 0;
		}
		try {
			return ( new \DateTimeImmutable( $date, wp_timezone() ) )->getTimestamp();
		} catch ( \Exception $e ) {
			return 0;
		}
	}
}
