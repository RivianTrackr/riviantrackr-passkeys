<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\CommentThreads;
use RivianTrackr\Passkeys\Settings;

final class CommentThreadsTest extends TestCase {

	protected function setUp(): void {
		rtpk_test_reset();
	}

	private static function c( int $id, int $parent, int $time, string $name = '' ): array {
		return [ 'id' => $id, 'parent' => $parent, 'time' => $time, 'name' => '' !== $name ? $name : "N$id" ];
	}

	public function test_threads_with_the_latest_activity_come_first(): void {
		$threads = CommentThreads::arrange(
			[
				self::c( 1, 0, 100 ),
				self::c( 2, 0, 200 ),
				self::c( 3, 0, 300 ),
				self::c( 4, 1, 400 ), // A new reply lifts the oldest thread to the top.
			]
		);
		$this->assertSame( [ 1, 3, 2 ], array_column( $threads, 'id' ) );
		$this->assertSame( 400, $threads[0]['latest'] );
	}

	public function test_ties_fall_back_to_the_newer_comment(): void {
		$threads = CommentThreads::arrange( [ self::c( 5, 0, 100 ), self::c( 6, 0, 100 ) ] );
		$this->assertSame( [ 6, 5 ], array_column( $threads, 'id' ) );
	}

	public function test_replies_flatten_to_one_level_oldest_first_and_say_who_they_answer(): void {
		$threads = CommentThreads::arrange(
			[
				self::c( 10, 0, 100, 'Jeff' ),
				self::c( 12, 11, 300, 'Danny' ),
				self::c( 11, 10, 200, 'Josiah' ),
				self::c( 13, 12, 400, 'Jose' ),
			]
		);
		$this->assertCount( 1, $threads );
		$this->assertSame(
			[
				[ 'id' => 11, 'replying_to' => '' ],
				[ 'id' => 12, 'replying_to' => 'Josiah' ],
				[ 'id' => 13, 'replying_to' => 'Danny' ],
			],
			$threads[0]['replies']
		);
	}

	public function test_a_reply_whose_parent_is_missing_starts_its_own_thread(): void {
		$threads = CommentThreads::arrange( [ self::c( 20, 99, 100 ), self::c( 21, 20, 200 ) ] );
		$this->assertSame( [ 20 ], array_column( $threads, 'id' ) );
		$this->assertSame( 21, $threads[0]['replies'][0]['id'] );
	}

	public function test_a_parent_loop_does_not_hang(): void {
		$threads = CommentThreads::arrange( [ self::c( 30, 31, 100 ), self::c( 31, 30, 200 ) ] );
		$ids     = array_merge( array_column( $threads, 'id' ), ...array_map( static fn( $t ) => array_column( $t['replies'], 'id' ), $threads ) );
		sort( $ids );
		$this->assertSame( [ 30, 31 ], $ids, 'every comment shows once' );
	}

	public function test_initials(): void {
		$this->assertSame( 'JC', CommentThreads::initials( 'Jose Castillo' ) );
		$this->assertSame( 'B', CommentThreads::initials( 'Brad' ) );
		$this->assertSame( 'DT', CommentThreads::initials( 'Danny T Smith' ) );
		$this->assertSame( 'É', CommentThreads::initials( 'élodie' ) );
		$this->assertSame( '?', CommentThreads::initials( '  ' ) );
	}

	public function test_short_date_adds_the_year_only_for_past_years(): void {
		$now = strtotime( '2026-12-11 12:00:00 UTC' );
		$this->assertSame( 'Oct 18', CommentThreads::short_date( strtotime( '2026-10-18 15:00:00 UTC' ), $now, 'UTC' ) );
		$this->assertSame( 'Oct 18, 2025', CommentThreads::short_date( strtotime( '2025-10-18 15:00:00 UTC' ), $now, 'UTC' ) );
		$this->assertSame( 'Oct 18', CommentThreads::short_date( strtotime( '2026-10-19 01:55:00 UTC' ), $now, 'America/New_York' ), 'in the site time zone' );
		$this->assertSame( 'Oct 19', CommentThreads::short_date( strtotime( '2026-10-19 01:55:00 UTC' ), $now, 'not/a-zone' ), 'bad zone falls back to UTC' );
	}

	public function test_owner_badges_name_every_model_default_first(): void {
		$models = [ 'r2' => [ 'label' => 'R2' ], 'r1t' => [ 'label' => 'R1T' ], 'r1s' => [ 'label' => 'R1S' ] ];
		$garage = [
			'vehicles' => [ [ 'id' => 'a', 'model' => 'r1t' ], [ 'id' => 'b', 'model' => 'r2' ], [ 'id' => 'c', 'model' => 'r1t' ], [ 'id' => 'd', 'model' => 'r1s' ] ],
			'default'  => 'b',
		];
		$this->assertSame( [ 'R2 owner', 'R1T owner', 'R1S owner' ], CommentThreads::owner_badges( $garage, $models ), 'default first, each model once' );
		$this->assertSame( [], CommentThreads::owner_badges( [ 'vehicles' => [], 'default' => '' ], $models ), 'empty garage' );
		$this->assertSame( [], CommentThreads::owner_badges( [ 'vehicles' => [ [ 'id' => 'a', 'model' => 'gone' ] ], 'default' => 'a' ], $models ), 'unknown model' );
	}

	public function test_role_tag(): void {
		$this->assertSame( 'Author', CommentThreads::role_tag( true, true ) );
		$this->assertSame( 'Author', CommentThreads::role_tag( true, false ) );
		$this->assertSame( 'Admin', CommentThreads::role_tag( false, true ) );
		$this->assertSame( '', CommentThreads::role_tag( false, false ) );
	}

	public function test_should_notify(): void {
		$this->assertTrue( CommentThreads::should_notify( true, 'a@example.com', 'b@example.com', false, false ) );
		$this->assertFalse( CommentThreads::should_notify( false, 'a@example.com', 'b@example.com', false, false ), 'not opted in' );
		$this->assertFalse( CommentThreads::should_notify( true, 'A@Example.com ', 'a@example.com', false, false ), 'replying to yourself' );
		$this->assertFalse( CommentThreads::should_notify( true, 'a@example.com', 'b@example.com', true, false ), 'post author gets core notice' );
		$this->assertFalse( CommentThreads::should_notify( true, 'a@example.com', 'b@example.com', false, true ), 'once' );
		$this->assertFalse( CommentThreads::should_notify( true, 'not-an-email', 'b@example.com', false, false ) );
	}

	public function test_excerpt_strips_tags_and_cuts_at_a_word(): void {
		$this->assertSame( 'Hello & welcome', CommentThreads::excerpt( '<p>Hello &amp; <b>welcome</b></p>' ) );
		$long = str_repeat( 'word ', 100 );
		$out  = CommentThreads::excerpt( $long, 40 );
		$this->assertStringEndsWith( 'word…', $out );
		$this->assertLessThanOrEqual( 41, mb_strlen( $out ) );
	}

	public function test_the_layout_setting_is_on_by_default_and_can_be_turned_off(): void {
		$this->assertTrue( ( new Settings() )->uses_comment_layout() );
		$this->assertFalse( ( new Settings() )->sanitize( [] )['comment_layout'] );
		$this->assertTrue( ( new Settings() )->sanitize( [ 'comment_layout' => '1' ] )['comment_layout'] );
	}
}
