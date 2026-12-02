<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\Checklists;

final class ChecklistsTest extends TestCase {

	protected function setUp(): void {
		rtpk_test_reset();
	}

	public function test_clean_items_keeps_unique_slugs_in_order(): void {
		$this->assertSame(
			[ 'vin', 'paint', 'gear-tunnel' ],
			Checklists::clean_items( [ 'vin', 'paint', 'vin', 'gear-tunnel', 'Bad Id', '', 5, [ 'x' ], '-lead', str_repeat( 'a', 41 ) ] )
		);
		$this->assertSame( [], Checklists::clean_items( 'vin' ) );
	}

	public function test_clean_items_caps_the_count(): void {
		$items = array_map( static fn( int $i ): string => 'item' . $i, range( 1, Checklists::MAX_ITEMS + 20 ) );
		$this->assertCount( Checklists::MAX_ITEMS, Checklists::clean_items( $items ) );
	}

	public function test_save_and_get_round_trip(): void {
		$this->assertSame( [], Checklists::get( 7, 'delivery' )['items'] );
		$this->assertSame( 0, Checklists::get( 7, 'delivery' )['updated'] );

		$row = Checklists::save( 7, 'delivery', [ 'items' => [ 'vin', 'paint' ] ], 1000 );
		$this->assertSame( [ 'vin', 'paint' ], $row['items'] );
		$this->assertSame( 1000, $row['updated'] );
		$this->assertSame( $row, Checklists::get( 7, 'delivery' ) );
		$this->assertSame( [], Checklists::get( 8, 'delivery' )['items'], 'other members see nothing' );
	}

	public function test_saving_nothing_removes_the_list_and_the_meta(): void {
		Checklists::save( 7, 'delivery', [ 'items' => [ 'vin' ] ], 1000 );
		Checklists::save( 7, 'delivery', [ 'items' => [] ], 1001 );
		$this->assertSame( [], Checklists::stored( 7 ) );
		$this->assertArrayNotHasKey( Checklists::META, $GLOBALS['rtpk_test_usermeta'][7] ?? [] );
	}

	public function test_oldest_list_goes_past_the_cap(): void {
		for ( $i = 1; $i <= Checklists::MAX_LISTS; $i++ ) {
			Checklists::save( 7, 'list' . $i, [ 'items' => [ 'a' ] ], 1000 + $i );
		}
		Checklists::save( 7, 'list3', [ 'items' => [ 'b' ] ], 5000 );
		Checklists::save( 7, 'new', [ 'items' => [ 'a' ] ], 6000 );

		$lists = Checklists::stored( 7 );
		$this->assertCount( Checklists::MAX_LISTS, $lists );
		$this->assertArrayNotHasKey( 'list1', $lists, 'least recently updated is dropped' );
		$this->assertArrayHasKey( 'list3', $lists );
		$this->assertArrayHasKey( 'new', $lists );
	}

	public function test_stored_ignores_junk_meta(): void {
		update_user_meta( 7, Checklists::META, [ 'Bad List' => [ 'items' => [ 'a' ] ], 'ok' => [ 'items' => [ 'a', 'B' ], 'updated' => '12' ], 'empty' => [ 'items' => [] ], 'x' => 'nope' ] );
		$stored = Checklists::stored( 7 );
		$this->assertSame( [ 'ok' ], array_keys( $stored ) );
		$this->assertSame( [ 'a' ], $stored['ok']['items'] );
		$this->assertSame( 12, $stored['ok']['updated'] );
	}

	public function test_export_and_erase(): void {
		$GLOBALS['rtpk_test_users'][7] = new WP_User( 7, 'owner', 'Owner', 'owner@example.com' );
		Checklists::save( 7, 'delivery', [ 'items' => [ 'vin', 'paint' ] ], 1000 );

		$export = Checklists::export( 'owner@example.com' );
		$this->assertCount( 1, $export['data'] );
		$this->assertSame( 'checklist-delivery', $export['data'][0]['item_id'] );
		$this->assertSame( 'vin, paint', $export['data'][0]['data'][1]['value'] );

		$this->assertTrue( Checklists::erase( 'owner@example.com' )['items_removed'] );
		$this->assertSame( [], Checklists::stored( 7 ) );
		$this->assertFalse( Checklists::erase( 'owner@example.com' )['items_removed'] );
	}

	public function test_issues_are_cleaned(): void {
		$issues = Checklists::clean_issues(
			[
				[ 'id' => 'paint', 'label' => '<b>Paint</b> has no chips', 'note' => "Chip on the\r\ndriver door <script>x</script>" ],
				[ 'id' => 'paint', 'label' => 'Duplicate', 'note' => '' ],
				[ 'id' => 'Bad Id', 'label' => 'Nope', 'note' => '' ],
				[ 'id' => 'glass', 'label' => '', 'note' => 'no label' ],
				[ 'id' => 'wheels', 'label' => str_repeat( 'w', 200 ), 'note' => str_repeat( 'n', 400 ) ],
				'junk',
			]
		);
		$this->assertCount( 2, $issues );
		$this->assertSame( [ 'id' => 'paint', 'label' => 'Paint has no chips', 'note' => "Chip on the\ndriver door x" ], $issues[0] );
		$this->assertSame( Checklists::LABEL_MAX, mb_strlen( $issues[1]['label'] ) );
		$this->assertSame( Checklists::NOTE_MAX, mb_strlen( $issues[1]['note'] ) );
	}

	public function test_path_must_be_a_site_path(): void {
		$this->assertSame( '/delivery-checklist/', Checklists::clean_path( '/delivery-checklist/' ) );
		foreach ( [ 'https://evil.test/', '//evil.test/x', '/x?y=1', 'delivery', '/a b', 5 ] as $bad ) {
			$this->assertSame( '', Checklists::clean_path( $bad ) );
		}
	}

	public function test_a_list_with_only_issues_is_kept_with_its_page(): void {
		Checklists::save(
			7,
			'first-week',
			[
				'items'  => [],
				'issues' => [ [ 'id' => 'charge', 'label' => 'Home charging works', 'note' => 'Breaker trips' ] ],
				'total'  => 18,
				'title'  => 'First week checklist',
				'path'   => '/first-week-checklist/',
			],
			2000
		);
		$row = Checklists::get( 7, 'first-week' );
		$this->assertSame( 18, $row['total'] );
		$this->assertSame( 'First week checklist', $row['title'] );
		$this->assertSame( '/first-week-checklist/', $row['path'] );
		$this->assertSame( 'Breaker trips', $row['issues'][0]['note'] );

		Checklists::save( 7, 'first-week', [ 'items' => [], 'issues' => [] ], 2001 );
		$this->assertSame( [], Checklists::stored( 7 ), 'nothing ticked or flagged drops the list' );
	}

	public function test_stored_lists_newest_first(): void {
		Checklists::save( 7, 'old', [ 'items' => [ 'a' ] ], 100 );
		Checklists::save( 7, 'new', [ 'items' => [ 'a' ] ], 200 );
		$this->assertSame( [ 'new', 'old' ], array_keys( Checklists::stored( 7 ) ) );
	}

	public function test_export_includes_issues(): void {
		$GLOBALS['rtpk_test_users'][7] = new WP_User( 7, 'owner', 'Owner', 'owner@example.com' );
		Checklists::save( 7, 'delivery', [ 'items' => [ 'vin' ], 'issues' => [ [ 'id' => 'paint', 'label' => 'Paint', 'note' => 'Chip' ] ], 'title' => 'Delivery day' ], 1000 );
		$data = Checklists::export( 'owner@example.com' )['data'][0]['data'];
		$this->assertSame( 'Delivery day', $data[0]['value'] );
		$this->assertSame( 'Paint: Chip', $data[2]['value'] );
	}
}
