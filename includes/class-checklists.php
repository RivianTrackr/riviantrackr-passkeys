<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checklists a member ticks on the site (the delivery-day checklist first),
 * kept on their account so the ticks follow them between devices.
 *
 * The checklist pages themselves are plain HTML that every visitor gets,
 * saving ticks in the browser. For members, `window.riviantrackrChecklists`
 * (printed in the head, members only, since members are not served from page
 * caches) gives those pages the REST endpoint and nonce:
 *
 *   GET  account/checklists/{list}  → { items: [ids], updated }
 *   POST account/checklists/{list}  { items: [ids] } replaces the ticked items
 *
 * Stored in one user meta entry: list id → { items, updated }. A list with
 * nothing ticked is dropped. List and item ids are short slugs.
 */
final class Checklists {

	public const META      = 'riviantrackr_passkeys_checklists';
	public const SCRIPT    = 'riviantrackr-checklists';
	public const MAX_LISTS = 10;
	public const MAX_ITEMS = 200;
	public const ID_REGEX  = '[a-z0-9][a-z0-9_-]{0,39}';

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
	 * Every list the member has, cleaned.
	 *
	 * @return array<string,array{items:string[],updated:int}>
	 */
	public static function stored( int $user_id ): array {
		$raw = get_user_meta( $user_id, self::META, true );
		$out = [];
		foreach ( is_array( $raw ) ? $raw : [] as $list => $row ) {
			if ( ! is_string( $list ) || ! self::valid_id( $list ) || ! is_array( $row ) ) {
				continue;
			}
			$items = self::clean_items( $row['items'] ?? [] );
			if ( [] !== $items ) {
				$out[ $list ] = [
					'items'   => $items,
					'updated' => (int) ( $row['updated'] ?? 0 ),
				];
			}
		}
		return $out;
	}

	/**
	 * @return array{items:string[],updated:int}
	 */
	public static function get( int $user_id, string $list_id ): array {
		return self::stored( $user_id )[ $list_id ] ?? [
			'items'   => [],
			'updated' => 0,
		];
	}

	/**
	 * Replace a list's ticked items. An empty list is removed. When a new
	 * list would go past MAX_LISTS, the least recently updated one goes.
	 *
	 * @param int      $user_id The member.
	 * @param string   $list_id A valid list id.
	 * @param string[] $items   Ticked item ids.
	 * @param int|null $now     Timestamp, for tests.
	 * @return array{items:string[],updated:int}
	 */
	public static function save( int $user_id, string $list_id, array $items, ?int $now = null ): array {
		$lists = self::stored( $user_id );
		$row   = [
			'items'   => self::clean_items( $items ),
			'updated' => $now ?? time(),
		];

		if ( [] === $row['items'] ) {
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
		return $row;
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
							'value' => $list,
						],
						[
							'name'  => __( 'Ticked items', 'riviantrackr-passkeys' ),
							'value' => implode( ', ', $row['items'] ),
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
