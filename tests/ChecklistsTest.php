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
		$this->assertSame( [ 'items' => [], 'updated' => 0 ], Checklists::get( 7, 'delivery' ) );

		$row = Checklists::save( 7, 'delivery', [ 'vin', 'paint' ], 1000 );
		$this->assertSame( [ 'items' => [ 'vin', 'paint' ], 'updated' => 1000 ], $row );
		$this->assertSame( $row, Checklists::get( 7, 'delivery' ) );
		$this->assertSame( [ 'items' => [], 'updated' => 0 ], Checklists::get( 8, 'delivery' ), 'other members see nothing' );
	}

	public function test_saving_nothing_removes_the_list_and_the_meta(): void {
		Checklists::save( 7, 'delivery', [ 'vin' ], 1000 );
		Checklists::save( 7, 'delivery', [], 1001 );
		$this->assertSame( [], Checklists::stored( 7 ) );
		$this->assertArrayNotHasKey( Checklists::META, $GLOBALS['rtpk_test_usermeta'][7] ?? [] );
	}

	public function test_oldest_list_goes_past_the_cap(): void {
		for ( $i = 1; $i <= Checklists::MAX_LISTS; $i++ ) {
			Checklists::save( 7, 'list' . $i, [ 'a' ], 1000 + $i );
		}
		Checklists::save( 7, 'list3', [ 'b' ], 5000 );
		Checklists::save( 7, 'new', [ 'a' ], 6000 );

		$lists = Checklists::stored( 7 );
		$this->assertCount( Checklists::MAX_LISTS, $lists );
		$this->assertArrayNotHasKey( 'list1', $lists, 'least recently updated is dropped' );
		$this->assertArrayHasKey( 'list3', $lists );
		$this->assertArrayHasKey( 'new', $lists );
	}

	public function test_stored_ignores_junk_meta(): void {
		update_user_meta( 7, Checklists::META, [ 'Bad List' => [ 'items' => [ 'a' ] ], 'ok' => [ 'items' => [ 'a', 'B' ], 'updated' => '12' ], 'empty' => [ 'items' => [] ], 'x' => 'nope' ] );
		$this->assertSame( [ 'ok' => [ 'items' => [ 'a' ], 'updated' => 12 ] ], Checklists::stored( 7 ) );
	}

	public function test_export_and_erase(): void {
		$GLOBALS['rtpk_test_users'][7] = new WP_User( 7, 'owner', 'Owner', 'owner@example.com' );
		Checklists::save( 7, 'delivery', [ 'vin', 'paint' ], 1000 );

		$export = Checklists::export( 'owner@example.com' );
		$this->assertCount( 1, $export['data'] );
		$this->assertSame( 'checklist-delivery', $export['data'][0]['item_id'] );
		$this->assertSame( 'vin, paint', $export['data'][0]['data'][1]['value'] );

		$this->assertTrue( Checklists::erase( 'owner@example.com' )['items_removed'] );
		$this->assertSame( [], Checklists::stored( 7 ) );
		$this->assertFalse( Checklists::erase( 'owner@example.com' )['items_removed'] );
	}
}
