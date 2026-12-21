<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\Notifications;
use RivianTrackr\Passkeys\Settings;

final class NotificationsTest extends TestCase {

	protected function setUp(): void {
		rtpk_test_reset();
		$GLOBALS['rtpk_test_users']                = [];
		$GLOBALS['rtpk_test_comment_ids']          = [];
		$GLOBALS['rtpk_test_deleted_comment_meta'] = [];
		unset( $GLOBALS['rtpk_test_filter_hooks'][ Notifications::FILTER ] );
	}

	public function test_normalize_drops_bad_items_and_sorts_by_order(): void {
		$set   = static fn(): bool => true;
		$items = Notifications::normalize(
			[
				[ 'id' => 'replies', 'label' => 'Comment replies', 'set' => $set, 'order' => 30, 'on' => 1 ],
				[ 'id' => 'No Label', 'set' => $set ],
				[ 'id' => 'nocallback', 'label' => 'No callback' ],
				'not an array',
				[ 'id' => 'Weekly', 'label' => ' RivianTrackr Weekly ', 'desc' => ' Fridays ', 'set' => $set, 'order' => 10 ],
				[ 'id' => 'replies', 'label' => 'Duplicate', 'set' => $set ],
				[ 'id' => 'requests', 'label' => 'Owner requests', 'set' => $set, 'order' => 30, 'error' => 'Could not check.' ],
			]
		);

		$this->assertSame( [ 'weekly', 'replies', 'requests' ], array_keys( $items ), 'sorted by order, ties keep their place' );
		$this->assertSame( 'RivianTrackr Weekly', $items['weekly']['label'] );
		$this->assertSame( 'Fridays', $items['weekly']['desc'] );
		$this->assertFalse( $items['weekly']['on'] );
		$this->assertTrue( $items['replies']['on'] );
		$this->assertSame( 'Comment replies', $items['replies']['label'], 'the first item with an id wins' );
		$this->assertSame( 'Could not check.', $items['requests']['error'] );
		$this->assertArrayNotHasKey( 'order', $items['weekly'] );
		$this->assertSame( [], Notifications::normalize( 'nope' ) );
	}

	public function test_choices_keep_a_known_value_and_draw_buttons(): void {
		$item = [
			'id'      => 'summary',
			'label'   => 'Summary',
			'set'     => static fn(): bool => true,
			'value'   => 'weekly',
			'choices' => [
				'off'    => [ 'label' => 'Off', 'desc' => 'Nothing.' ],
				'weekly' => [ 'label' => 'Weekly', 'desc' => 'Mondays.' ],
				'broken' => 'nope',
			],
		];
		$items = Notifications::normalize( [ $item, [ 'id' => 'one', 'choices' => [ 'a' => [ 'label' => 'A' ] ] ] + $item, [ 'id' => 'odd', 'value' => 'hourly' ] + $item ] );
		$this->assertSame( [ 'off', 'weekly' ], array_keys( $items['summary']['choices'] ) );
		$this->assertSame( 'weekly', $items['summary']['value'] );
		$this->assertSame( 'Mondays.', $items['summary']['desc'], 'the line follows the choice' );
		$this->assertSame( 'off', $items['odd']['value'], 'an unknown value reads as the first choice' );
		$this->assertSame( [], $items['one']['choices'], 'one choice is no choice' );

		$GLOBALS['rtpk_test_filter_hooks'][ Notifications::FILTER ] = static fn( array $items ): array => array_merge( $items, [ $item ] );
		$html = ( new Notifications( new Settings() ) )->render( new WP_User( 7 ) );
		$this->assertStringContainsString( 'data-rtpk-notify-choice="summary"', $html );
		$this->assertMatchesRegularExpression( '/value="weekly"[^>]*aria-pressed="true"/', $html );
		$this->assertMatchesRegularExpression( '/value="off"[^>]*aria-pressed="false"/', $html );
		$this->assertStringNotContainsString( 'data-rtpk-notify="summary"', $html, 'no switch beside it' );
	}

	public function test_replies_are_on_until_turned_off(): void {
		$this->assertTrue( Notifications::replies_on( 7 ) );

		$GLOBALS['rtpk_test_users'][7]     = new WP_User( 7, 'jose', 'Jose', 'jose@riviantrackr.test' );
		$GLOBALS['rtpk_test_comment_ids'] = [ 41, 42 ];
		$this->assertTrue( Notifications::set_replies( 7, false ) );
		$this->assertFalse( Notifications::replies_on( 7 ) );
		$this->assertSame( [ [ 41, 'rtpk_notify' ], [ 42, 'rtpk_notify' ] ], $GLOBALS['rtpk_test_deleted_comment_meta'], 'turning off stops reply emails on comments already left' );

		$GLOBALS['rtpk_test_deleted_comment_meta'] = [];
		Notifications::set_replies( 7, true );
		$this->assertTrue( Notifications::replies_on( 7 ) );
		$this->assertSame( [], $GLOBALS['rtpk_test_deleted_comment_meta'] );
	}

	public function test_items_include_comment_replies_and_filter_items(): void {
		$GLOBALS['rtpk_test_filter_hooks'][ Notifications::FILTER ] = static function ( array $items, WP_User $user ): array {
			$items[] = [
				'id'    => 'newsletter',
				'label' => 'RivianTrackr Weekly',
				'on'    => 7 === $user->ID,
				'set'   => static fn(): bool => true,
				'order' => 10,
			];
			return $items;
		};
		$items = ( new Notifications( new Settings() ) )->items( new WP_User( 7 ) );

		$this->assertSame( [ 'newsletter', 'comment_replies' ], array_keys( $items ) );
		$this->assertTrue( $items['newsletter']['on'] );
		$this->assertTrue( $items['comment_replies']['on'] );
	}

	public function test_render_lists_switches_and_the_alerts_card(): void {
		$html = ( new Notifications( new Settings() ) )->render( new WP_User( 7 ) );

		$this->assertStringContainsString( 'data-rtpk-notify="comment_replies"', $html );
		$this->assertStringContainsString( "checked='checked'", $html );
		$this->assertStringContainsString( 'jose@riviantrackr.test', $html );
		$this->assertStringContainsString( 'data-rt-alerts hidden', $html, 'the site script shows the news alerts card where push works' );
		$this->assertStringContainsString( 'always come through', $html );
	}

	public function test_manage_line(): void {
		$this->assertSame( '<p class="rtpk-notify__link">Reply emails are off. <a href="#notifications">Manage emails</a></p>', Notifications::manage_line( 'Reply emails', false ) );
		$this->assertStringContainsString( 'Email updates are on.', Notifications::manage_line( 'Email updates', true ) );
	}
}
