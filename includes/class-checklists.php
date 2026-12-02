<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checklists a member ticks on the site (delivery day, first week),
 * kept on their account so ticks and flagged issues follow them between
 * devices and show on the account page's Checklists tab.
 *
 * The checklist pages themselves are plain HTML that every visitor gets,
 * saving in the browser. For members, `window.riviantrackrChecklists`
 * (printed in the head, members only, since members are not served from page
 * caches) gives those pages the REST endpoint and nonce:
 *
 *   GET  account/checklists/{list}  → { items, issues, total, title, path, updated }
 *   POST account/checklists/{list}  { items, issues?, total?, title?, path? } replaces the list
 *
 * `items` are ticked item ids; `issues` are flagged items as
 * { id, label, note }. `title`, `path` and `total` describe the page so the
 * account tab can name it, link to it and show progress. Stored in one user
 * meta entry, list id → row. A list with nothing ticked or flagged is
 * dropped. List and item ids are short slugs.
 */
final class Checklists {

	public const META       = 'riviantrackr_passkeys_checklists';
	public const SCRIPT     = 'riviantrackr-checklists';
	public const MAX_LISTS  = 10;
	public const MAX_ITEMS  = 200;
	public const MAX_ISSUES = 50;
	public const LABEL_MAX  = 160;
	public const NOTE_MAX   = 300;
	public const TITLE_MAX  = 80;
	public const ID_REGEX   = '[a-z0-9][a-z0-9_-]{0,39}';

	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_bootstrap' ], 1 );
		add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'register_eraser' ] );
	}

	public static function valid_id( string $id ): bool {
		return 1 === preg_match( '/^' . self::ID_REGEX . '$/', $id );
	}

	/**
	 * Ticked item ids as sent by the browser: unique valid slugs, in the
	 * order given, at most MAX_ITEMS. Anything else is dropped. Pure.
	 *
	 * @param mixed $items Raw input.
	 * @return string[]
	 */
	public static function clean_items( $items ): array {
		$out = [];
		foreach ( is_array( $items ) ? $items : [] as $item ) {
			if ( ! is_string( $item ) || ! self::valid_id( $item ) || in_array( $item, $out, true ) ) {
				continue;
			}
			$out[] = $item;
			if ( count( $out ) >= self::MAX_ITEMS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Flagged items: unique valid ids with the item's text as the label and
	 * the member's note, both plain text and cut to length. An issue without
	 * a label is dropped. At most MAX_ISSUES.
	 *
	 * @param mixed $issues Raw input.
	 * @return array<int,array{id:string,label:string,note:string}>
	 */
	public static function clean_issues( $issues ): array {
		$out  = [];
		$seen = [];
		foreach ( is_array( $issues ) ? $issues : [] as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}
			$id    = is_string( $issue['id'] ?? null ) ? $issue['id'] : '';
			$label = self::cut( sanitize_text_field( (string) ( is_scalar( $issue['label'] ?? null ) ? $issue['label'] : '' ) ), self::LABEL_MAX );
			if ( ! self::valid_id( $id ) || isset( $seen[ $id ] ) || '' === $label ) {
				continue;
			}
			$note        = is_scalar( $issue['note'] ?? null ) ? (string) $issue['note'] : '';
			$seen[ $id ] = true;
			$out[]       = [
				'id'    => $id,
				'label' => $label,
				'note'  => self::cut( self::plain( $note ), self::NOTE_MAX ),
			];
			if ( count( $out ) >= self::MAX_ISSUES ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * A site path like `/delivery-checklist/`, or '' for anything else
	 * (full URLs, query strings, `//host`). Pure.
	 *
	 * @param mixed $path Raw input.
	 */
	public static function clean_path( $path ): string {
		$path = is_string( $path ) ? $path : '';
		return 1 === preg_match( '#^/(?!/)[A-Za-z0-9/_-]{0,120}$#', $path ) ? $path : '';
	}

	/**
	 * One stored row, cleaned, or null when nothing is ticked or flagged.
	 *
	 * @param mixed $row Raw row.
	 * @return array{items:string[],issues:array<int,array{id:string,label:string,note:string}>,total:int,title:string,path:string,updated:int}|null
	 */
	public static function clean_row( $row ): ?array {
		if ( ! is_array( $row ) ) {
			return null;
		}
		$out = [
			'items'   => self::clean_items( $row['items'] ?? [] ),
			'issues'  => self::clean_issues( $row['issues'] ?? [] ),
			'total'   => max( 0, min( self::MAX_ITEMS, (int) ( $row['total'] ?? 0 ) ) ),
			'title'   => self::cut( sanitize_text_field( (string) ( is_scalar( $row['title'] ?? null ) ? $row['title'] : '' ) ), self::TITLE_MAX ),
			'path'    => self::clean_path( $row['path'] ?? '' ),
			'updated' => (int) ( $row['updated'] ?? 0 ),
		];
		return ( [] === $out['items'] && [] === $out['issues'] ) ? null : $out;
	}

	/**
	 * Every list the member has, cleaned, most recently updated first.
	 *
	 * @return array<string,array{items:string[],issues:array<int,array{id:string,label:string,note:string}>,total:int,title:string,path:string,updated:int}>
	 */
	public static function stored( int $user_id ): array {
		$raw = get_user_meta( $user_id, self::META, true );
		$out = [];
		foreach ( is_array( $raw ) ? $raw : [] as $list => $row ) {
			$row = is_string( $list ) && self::valid_id( $list ) ? self::clean_row( $row ) : null;
			if ( null !== $row ) {
				$out[ $list ] = $row;
			}
		}
		uasort( $out, static fn( array $a, array $b ): int => $b['updated'] <=> $a['updated'] );
		return $out;
	}

	/**
	 * @return array{items:string[],issues:array<int,array{id:string,label:string,note:string}>,total:int,title:string,path:string,updated:int}
	 */
	public static function get( int $user_id, string $list_id ): array {
		return self::stored( $user_id )[ $list_id ] ?? self::empty_row();
	}

	/**
	 * Replace a list. A list with nothing ticked or flagged is removed. When
	 * a new list would go past MAX_LISTS, the least recently updated one goes.
	 *
	 * @param int                 $user_id The member.
	 * @param string              $list_id A valid list id.
	 * @param array<string,mixed> $input   items, issues, total, title, path.
	 * @param int|null            $now     Timestamp, for tests.
	 * @return array{items:string[],issues:array<int,array{id:string,label:string,note:string}>,total:int,title:string,path:string,updated:int}
	 */
	public static function save( int $user_id, string $list_id, array $input, ?int $now = null ): array {
		$lists = self::stored( $user_id );
		$row   = self::clean_row( [ 'updated' => $now ?? time() ] + $input );

		if ( null === $row ) {
			unset( $lists[ $list_id ] );
		} else {
			$lists[ $list_id ] = $row;
			if ( count( $lists ) > self::MAX_LISTS ) {
				$oldest = '';
				foreach ( $lists as $id => $other ) {
					if ( $id !== $list_id && ( '' === $oldest || $other['updated'] < $lists[ $oldest ]['updated'] ) ) {
						$oldest = $id;
					}
				}
				unset( $lists[ $oldest ] );
			}
		}

		if ( [] === $lists ) {
			delete_user_meta( $user_id, self::META );
		} else {
			update_user_meta( $user_id, self::META, $lists );
		}
		return $row ?? self::empty_row();
	}

	/**
	 * @return array{items:string[],issues:array<int,array{id:string,label:string,note:string}>,total:int,title:string,path:string,updated:int}
	 */
	private static function empty_row(): array {
		return [
			'items'   => [],
			'issues'  => [],
			'total'   => 0,
			'title'   => '',
			'path'    => '',
			'updated' => 0,
		];
	}

	/**
	 * Plain text with line breaks kept, no tags, trimmed. Pure.
	 */
	private static function plain( string $text ): string {
		$text = wp_strip_all_tags( str_replace( "\r", '', $text ) );
		$text = (string) preg_replace( "/[^\S\n]+/u", ' ', $text );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	private static function cut( string $text, int $max ): string {
		$text = trim( $text );
		return mb_strlen( $text ) > $max ? rtrim( mb_substr( $text, 0, $max ) ) : $text;
	}

	/**
	 * Members only. Signed-out visitors get nothing, so cached pages stay
	 * the same for everyone.
	 */
	public function enqueue_bootstrap(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$data = [
			'endpoint' => rest_url( RTPK_REST_NAMESPACE . '/account/checklists/' ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
		];
		wp_register_script( self::SCRIPT, false, [], RTPK_VERSION, false );
		wp_add_inline_script( self::SCRIPT, 'window.riviantrackrChecklists = ' . wp_json_encode( $data ) . ';', 'before' );
		wp_enqueue_script( self::SCRIPT );
	}

	// ---- privacy ---------------------------------------------------------

	/**
	 * @param array<string,array<string,mixed>> $exporters Registered exporters.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_exporter( $exporters ): array {
		$exporters                            = (array) $exporters;
		$exporters['riviantrackr-checklists'] = [
			'exporter_friendly_name' => __( 'RivianTrackr checklists', 'riviantrackr-passkeys' ),
			'callback'               => [ self::class, 'export' ],
		];
		return $exporters;
	}

	/**
	 * @param array<string,array<string,mixed>> $erasers Registered erasers.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_eraser( $erasers ): array {
		$erasers                            = (array) $erasers;
		$erasers['riviantrackr-checklists'] = [
			'eraser_friendly_name' => __( 'RivianTrackr checklists', 'riviantrackr-passkeys' ),
			'callback'             => [ self::class, 'erase' ],
		];
		return $erasers;
	}

	/**
	 * Personal data exporter: one item per list.
	 *
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public static function export( string $email, int $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Exporter signature.
		$user = get_user_by( 'email', $email );
		$data = [];
		if ( $user instanceof \WP_User ) {
			foreach ( self::stored( $user->ID ) as $list => $row ) {
				$data[] = [
					'group_id'    => 'riviantrackr-checklists',
					'group_label' => __( 'Checklists', 'riviantrackr-passkeys' ),
					'item_id'     => 'checklist-' . $list,
					'data'        => [
						[
							'name'  => __( 'Checklist', 'riviantrackr-passkeys' ),
							'value' => '' !== $row['title'] ? $row['title'] : $list,
						],
						[
							'name'  => __( 'Ticked items', 'riviantrackr-passkeys' ),
							'value' => implode( ', ', $row['items'] ),
						],
						[
							'name'  => __( 'Flagged issues', 'riviantrackr-passkeys' ),
							'value' => implode(
								'; ',
								array_map(
									static fn( array $issue ): string => '' !== $issue['note'] ? $issue['label'] . ': ' . $issue['note'] : $issue['label'],
									$row['issues']
								)
							),
						],
					],
				];
			}
		}
		return [
			'data' => $data,
			'done' => true,
		];
	}

	/**
	 * Personal data eraser: drops every list.
	 *
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( string $email, int $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Eraser signature.
		$user    = get_user_by( 'email', $email );
		$removed = false;
		if ( $user instanceof \WP_User && [] !== self::stored( $user->ID ) ) {
			delete_user_meta( $user->ID, self::META );
			$removed = true;
		}
		return [
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => [],
			'done'           => true,
		];
	}
}
