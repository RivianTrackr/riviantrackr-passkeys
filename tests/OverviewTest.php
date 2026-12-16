<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\Overview;

final class OverviewTest extends TestCase {

	public function test_vehicle_row(): void {
		$row = Overview::vehicle_row(
			[
				'nickname'         => 'Rocky',
				'label'            => '2025 R1S',
				'generation_label' => 'Gen 2',
				'wheels'           => [ [ 'name' => '21" Sport Dark', 'custom_name' => '', 'size' => '275/50R21' ] ],
				'is_default'       => true,
			]
		);
		$this->assertSame( [ 'title' => 'Rocky', 'meta' => '2025 R1S · Gen 2 · 21" Sport Dark', 'is_default' => true ], $row );

		$row = Overview::vehicle_row(
			[
				'nickname'         => '',
				'label'            => '2027 R2',
				'generation_label' => 'Gen 1',
				'wheels'           => [ [ 'name' => 'Aftermarket', 'custom_name' => 'Method 703', 'size' => '' ], [ 'name' => '20" All-Terrain', 'size' => '' ] ],
			]
		);
		$this->assertSame( '2027 R2', $row['title'], 'no nickname: year and model' );
		$this->assertSame( 'Gen 1 · Method 703 and 1 more set', $row['meta'], 'custom name wins, extra sets counted' );
		$this->assertFalse( $row['is_default'] );
	}

	public function test_checklist_row(): void {
		$this->assertSame(
			[ 'title' => 'Delivery checklist', 'meta' => '31 of 40 checked · 1 problem flagged' ],
			Overview::checklist_row( 'delivery', [ 'items' => array_fill( 0, 31, 'x' ), 'issues' => [ [ 'id' => 'a' ] ], 'total' => 40, 'title' => 'Delivery checklist' ] )
		);
		$this->assertSame(
			[ 'title' => 'first-week', 'meta' => '2 checked' ],
			Overview::checklist_row( 'first-week', [ 'items' => [ 'a', 'b' ], 'issues' => [], 'total' => 0, 'title' => '' ] )
		);
	}

	public function test_stats_keep_known_tabs_in_order(): void {
		$stats = Overview::normalize_stats(
			[
				[ 'tab' => 'reviews', 'value' => 2, 'label' => 'Reviews', 'icon' => 'star', 'order' => 30 ],
				[ 'tab' => 'requests', 'value' => '9', 'label' => 'Request votes', 'icon' => '<svg/>', 'order' => 20 ],
				[ 'tab' => 'orders', 'value' => 1, 'label' => 'Orders' ],
				[ 'tab' => 'comments', 'value' => 24, 'label' => 'Comments', 'icon' => 'comment', 'order' => 10 ],
				[ 'tab' => 'comments', 'value' => [], 'label' => 'Bad' ],
				'junk',
			],
			[ 'overview', 'comments', 'reviews', 'requests' ]
		);
		$this->assertSame( [ 'comments', 'requests', 'reviews' ], array_column( $stats, 'tab' ), 'unknown tab and bad value dropped, sorted by order' );
		$this->assertSame( '9', $stats[1]['value'] );
	}

	public function test_activity_newest_first_and_capped(): void {
		$items = [];
		foreach ( [ 5, 9, 1, 7, 3, 8 ] as $t ) {
			$items[] = [ 'verb' => 'Did', 'title' => 'T' . $t, 'time' => $t ];
		}
		$items[] = [ 'verb' => 'Did', 'title' => '', 'time' => 10 ];
		$items[] = [ 'verb' => 'Did', 'title' => 'no time', 'time' => 0 ];
		$out     = Overview::normalize_activity( $items );
		$this->assertSame( [ 'T9', 'T8', 'T7', 'T5', 'T3' ], array_column( $out, 'title' ) );
		$this->assertSame( '', $out[0]['url'] );
	}

	public function test_hints_drop_once_done(): void {
		$tabs  = [ 'overview', 'checklists', 'reviews', 'requests' ];
		$stats = [
			[ 'tab' => 'comments', 'value' => '24' ],
			[ 'tab' => 'requests', 'value' => '0' ],
			[ 'tab' => 'reviews', 'value' => '0' ],
		];
		$this->assertSame( [ 'reviews', 'requests', 'checklist' ], array_column( Overview::hints( $stats, $tabs, [] ), 'id' ), 'new member sees all three' );

		$stats[1]['value'] = '1,204';
		$stats[2]['value'] = '2';
		$this->assertSame( [ 'checklist' ], array_column( Overview::hints( $stats, $tabs, [] ), 'id' ), 'voted and reviewed' );
		$this->assertSame( [], Overview::hints( $stats, $tabs, [ 'delivery' => [ 'items' => [] ] ] ), 'checklist started' );

		$hints = Overview::hints( [ [ 'tab' => 'comments', 'value' => '0' ] ], [ 'overview' ], [] );
		$this->assertSame( [], $hints, 'no tire guide, requests board or checklists tab: nothing to suggest' );
	}

	public function test_hints_normalize_and_join(): void {
		$hints = Overview::normalize_hints(
			[
				[ 'id' => 'a', 'link' => 'one', 'url' => '/1/' ],
				[ 'id' => 'b', 'link' => '', 'url' => '/2/' ],
				'junk',
				[ 'id' => 'c', 'lead' => 'try', 'link' => 'two', 'url' => '/3/' ],
				[ 'link' => 'three', 'url' => '/4/' ],
				[ 'link' => 'four', 'url' => '/5/' ],
			]
		);
		$this->assertSame( [ 'one', 'two', 'three' ], array_column( $hints, 'link' ), 'bad rows dropped, at most three' );
		$this->assertSame( 'try', $hints[1]['lead'] );

		$this->assertSame( '', Overview::join_hints( [] ) );
		$this->assertSame( 'a', Overview::join_hints( [ 'a' ] ) );
		$this->assertSame( 'a or b', Overview::join_hints( [ 'a', 'b' ] ) );
		$this->assertSame( 'a, b or c', Overview::join_hints( [ 'a', 'b', 'c' ] ) );
	}

	public function test_hints_hide_for_good(): void {
		rtpk_test_reset();
		$this->assertFalse( Overview::hints_hidden( 7 ) );
		Overview::hide_hints( 7, 1765850000 );
		$this->assertTrue( Overview::hints_hidden( 7 ) );
		$this->assertFalse( Overview::hints_hidden( 8 ), 'only that member' );
	}
}
