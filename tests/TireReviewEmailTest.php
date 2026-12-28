<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\BrandedEmails;
use RivianTrackr\Passkeys\CredentialStore;
use RivianTrackr\Passkeys\Garage;
use RivianTrackr\Passkeys\InviteService;
use RivianTrackr\Passkeys\Notifications;
use RivianTrackr\Passkeys\Settings;
use RivianTrackr\Passkeys\TireGuide;
use RivianTrackr\Passkeys\TireReviewEmail;

require_once __DIR__ . '/TireGuideTest.php'; // The RTG_Database stub.

final class TireReviewEmailTest extends TestCase {

	/** @var string[] Sizes the member reviewed, as the fake database answers. */
	public array $reviewed = [];

	private TireReviewEmail $email;

	protected function setUp(): void {
		rtpk_test_reset();
		TireGuide::forget_tables();
		$this->reviewed  = [];
		$test            = $this;
		$GLOBALS['wpdb'] = new class( $test ) extends RTPK_Fake_Wpdb {
			public function __construct( private TireReviewEmailTest $test ) {}
			public function prepare( $query, ...$args ) {
				return vsprintf( str_replace( '%d', '%s', (string) $query ), array_map( 'strval', $args ) );
			}
			public function get_var( $query ) {
				$query = stripslashes( (string) $query );
				if ( str_contains( $query, 'SHOW TABLES' ) ) {
					return preg_match( '/wp_rtg_(ratings|tires|wheels)/', $query, $m ) ? $m[0] : null;
				}
				return str_contains( $query, 'COUNT(*)' ) && str_contains( $query, 'tire008' ) ? '5' : '0';
			}
			public function get_results( $query, $output = null ) {
				if ( str_contains( $query, 'rtg_wheels' ) ) {
					return [
						[ 'id' => '5', 'name' => '22" Sport Dark', 'stock_size' => '275/50R22', 'alt_sizes' => '', 'vehicles' => 'R1T, R1S', 'source' => 'oem' ],
						[ 'id' => '10', 'name' => '21" Liquid Tungsten', 'stock_size' => '255/55R21', 'alt_sizes' => '', 'vehicles' => 'R2', 'source' => 'oem' ],
						[ 'id' => '13', 'name' => '18" Aftermarket', 'stock_size' => '255/70R18', 'alt_sizes' => '', 'vehicles' => 'R2', 'source' => 'third_party' ],
					];
				}
				if ( str_contains( $query, 'SELECT DISTINCT t.size' ) ) {
					return array_map( static fn( string $s ): array => [ 'size' => $s ], $this->test->reviewed );
				}
				if ( str_contains( $query, '275/50R22' ) ) {
					return [
						[ 'tire_id' => 'tire155', 'brand' => 'Michelin', 'model' => 'Pilot Sport S 5', 'tags' => 'RIV, OEM', 'roamer_vehicle_count' => '12', 'image' => '' ],
						[ 'tire_id' => 'tire008', 'brand' => 'Pirelli', 'model' => 'Scorpion MS', 'tags' => 'EV Rated, RIV, OEM', 'roamer_vehicle_count' => '1051', 'image' => 'https://riviantrackr.test/ms.jpg' ],
						[ 'tire_id' => 'tire051', 'brand' => 'Michelin', 'model' => 'Defender', 'tags' => '', 'roamer_vehicle_count' => '9999', 'image' => '' ],
					];
				}
				if ( str_contains( $query, '255/55R21' ) ) {
					return [ [ 'tire_id' => 'tire232', 'brand' => 'Pirelli', 'model' => 'Scorpion MS', 'tags' => 'OEM', 'roamer_vehicle_count' => '936', 'image' => '' ] ];
				}
				return [];
			}
		};
		update_option( Settings::OPTION, [ 'tire_review_email' => true, 'account_page_id' => 9 ] );
		$GLOBALS['rtpk_test_posts'][9] = [ 'status' => 'publish', 'url' => 'https://riviantrackr.test/account/' ];
		$GLOBALS['rtpk_test_users'][7] = new WP_User( 7, 'jose', 'Jose', 'jose@example.com' );
		$settings                      = new Settings();
		$invites                       = new InviteService( $settings, new CredentialStore() );
		$this->email                   = new TireReviewEmail( $settings, $invites, new BrandedEmails( $invites ) );
	}

	private function add( string $model, array $wheels ): string {
		$id = Garage::add( 7, [ 'model' => $model, 'year' => 2027, 'generation' => 'gen1', 'nickname' => '', 'wheels' => $wheels ] );
		$this->assertContains( [ Garage::ADDED, [ 7, $id ] ], $GLOBALS['rtpk_test_actions'] );
		$this->email->on_added( 7, $id );
		return $id;
	}

	private static function wheel( int $wheel_id, string $size ): array {
		return [ 'wheel_id' => $wheel_id, 'name' => 'Wheel', 'custom_name' => '', 'size' => $size, 'label' => '' ];
	}

	public function test_off_by_default_and_then_hooks_nothing(): void {
		$this->assertFalse( ( new Settings() )->defaults()['tire_review_email'] );
		update_option( Settings::OPTION, [] );
		$GLOBALS['rtpk_test_filters'] = [];
		$settings                     = new Settings();
		$invites                      = new InviteService( $settings, new CredentialStore() );
		( new TireReviewEmail( $settings, $invites, new BrandedEmails( $invites ) ) )->register_hooks();
		$this->assertSame( [], $GLOBALS['rtpk_test_filters'] );
		$this->assertTrue( ( new Settings() )->sanitize( [ 'tire_review_email' => '1' ] )['tire_review_email'] );
	}

	public function test_a_factory_wheel_gets_its_likely_tire_a_day_later_once(): void {
		$this->add( 'r1s', [ self::wheel( 5, '275/50R22' ) ] );
		$this->assertCount( 1, $GLOBALS['rtpk_test_cron'] );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, $GLOBALS['rtpk_test_cron'][0][0], 2 );

		$this->assertTrue( $this->email->send( 7 ) );
		$mail = $GLOBALS['rtpk_test_mail'][0];
		$this->assertSame( 'jose@example.com', $mail['to'] );
		$this->assertSame( 'How are the tires on your R1S?', $mail['subject'] );
		$this->assertStringContainsString( 'You added your R1S to your garage yesterday.', $mail['message'] );
		$this->assertStringContainsString( 'Pirelli Scorpion MS', $mail['message'], 'the factory tire on the most vehicles' );
		$this->assertStringNotContainsString( 'Defender', $mail['message'] );
		$this->assertStringContainsString( '275/50R22 on your R1S', $mail['message'] );
		$this->assertStringContainsString( '5 reviews so far', $mail['message'] );
		$this->assertStringContainsString( 'tire-review/?tire=tire008&amp;utm_source=garage', $mail['message'] );
		$this->assertStringContainsString( 'Review this tire', $mail['message'] );
		$this->assertStringContainsString( 'https://riviantrackr.test/account/#notifications', $mail['message'] );
		$this->assertStringContainsString( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', implode( "\n", $mail['headers'] ) );

		$this->assertFalse( $this->email->send( 7 ), 'nothing is waiting any more' );
		$this->add( 'r1s', [ self::wheel( 5, '275/50R22' ) ] );
		$this->assertFalse( $this->email->send( 7 ), 'the same model and size is asked about once' );
		$this->assertCount( 1, $GLOBALS['rtpk_test_mail'] );
	}

	public function test_several_vehicles_make_one_email(): void {
		$this->add( 'r1s', [ self::wheel( 5, '275/50R22' ) ] );
		$this->add( 'r2', [ self::wheel( 10, '255/55R21' ) ] );
		$this->assertCount( 1, $GLOBALS['rtpk_test_cron'], 'the second vehicle moves the event' );

		$this->assertTrue( $this->email->send( 7 ) );
		$this->assertCount( 1, $GLOBALS['rtpk_test_mail'] );
		$mail = $GLOBALS['rtpk_test_mail'][0];
		$this->assertSame( 'How are the tires on your Rivians?', $mail['subject'] );
		$this->assertStringContainsString( 'tire=tire008', $mail['message'] );
		$this->assertStringContainsString( 'tire=tire232', $mail['message'] );
		$this->assertStringContainsString( 'No reviews yet. Yours would be the first.', $mail['message'] );
		$this->assertStringContainsString( '>Find your tire</a>', $mail['message'] );
	}

	public function test_unknown_tires_get_a_link_to_look_them_up(): void {
		$this->add( 'r2', [ self::wheel( 13, '255/70R18' ) ] );
		$this->assertTrue( $this->email->send( 7 ) );
		$html = $GLOBALS['rtpk_test_mail'][0]['message'];
		$this->assertStringNotContainsString( 'factory tires', $html );
		$this->assertStringContainsString( 'tire-review/?utm_source=garage', $html );

		$this->add( 'r1t', [] );
		$this->assertTrue( $this->email->send( 7 ), 'no wheels saved still gets the question' );
	}

	public function test_no_email_when_removed_reviewed_or_turned_off(): void {
		$id = $this->add( 'r1s', [ self::wheel( 5, '275/50R22' ) ] );
		Garage::remove( 7, $id );
		$this->assertFalse( $this->email->send( 7 ), 'removed within the day' );

		$this->reviewed = [ '275/50R22' ];
		$this->add( 'r1s', [ self::wheel( 5, '275/50R22' ) ] );
		$this->assertFalse( $this->email->send( 7 ), 'already reviewed a tire in that size' );
		$this->add( 'r1t', [] );
		$this->assertFalse( $this->email->send( 7 ), 'no wheels, and a review on record' );

		$this->reviewed = [];
		$this->add( 'r2', [ self::wheel( 10, '255/55R21' ) ] );
		TireReviewEmail::set( 7, false );
		$this->assertFalse( $this->email->send( 7 ), 'turned off while waiting' );
		$GLOBALS['rtpk_test_cron'] = [];
		$this->add( 'r2', [ self::wheel( 10, '255/55R21' ) ] );
		$this->assertSame( [], $GLOBALS['rtpk_test_cron'], 'turned off before adding' );
		$this->assertSame( [], $GLOBALS['rtpk_test_mail'] );
	}

	public function test_existing_garages_are_queued_once_with_their_own_wording(): void {
		$garage = static fn( string $added ): array => [
			'default'  => 'a1',
			'vehicles' => [ [ 'id' => 'a1', 'model' => 'r1s', 'year' => 2025, 'wheels' => [ self::wheel( 5, '275/50R22' ) ], 'added' => $added ] ],
		];
		$fresh  = time() - 3600;
		foreach ( range( 1, 12 ) as $id ) {
			update_user_meta( $id, Garage::META, $garage( '2026-10-19 19:34:53' ) );
		}
		update_user_meta( 12, Garage::META, $garage( gmdate( 'Y-m-d H:i:s', $fresh ) ) );
		TireReviewEmail::set( 3, false );

		$dry = TireReviewEmail::queue_existing();
		$this->assertCount( 11, $dry['queued'] );
		$this->assertSame( 1, $dry['skipped']['off'] );
		$this->assertSame( [], $GLOBALS['rtpk_test_cron'], 'a dry run queues nothing' );

		$start = time() + 7200;
		$this->assertSame( $dry['queued'], TireReviewEmail::queue_existing( false, $start )['queued'] );
		$times = array_column( $GLOBALS['rtpk_test_cron'], 0 );
		$this->assertSame( [ $start, $start ], [ $times[0], $times[9] ] );
		$this->assertSame( $fresh + DAY_IN_SECONDS, $times[10], 'a new car keeps its 24 hours' );
		$this->assertSame( 11, TireReviewEmail::queue_existing( false )['skipped']['waiting'] );

		$this->assertTrue( $this->email->send( 7 ) );
		$html = $GLOBALS['rtpk_test_mail'][0]['message'];
		$this->assertStringContainsString( 'Your R1S is in your RivianTrackr garage.', $html );
		$this->assertStringNotContainsString( 'yesterday', $html );
		$this->assertSame( 1, TireReviewEmail::queue_existing( false )['skipped']['asked'], 'never asked twice' );
	}

	public function test_notification_switch_and_unsubscribe_key(): void {
		$user = $GLOBALS['rtpk_test_users'][7];
		$item = Notifications::normalize( $this->email->notification( [], $user ) )['tire_reviews'];
		$this->assertTrue( $item['on'] );
		call_user_func( $item['set'], 7, false );
		$this->assertFalse( TireReviewEmail::is_on( 7 ) );
		$this->assertStringContainsString( 'action=rtpk-tire-review-unsub&u=7&k=' . TireReviewEmail::unsubscribe_key( $user ), TireReviewEmail::unsubscribe_url( $user ) );
		$this->assertNotSame( TireReviewEmail::unsubscribe_key( $user ), TireReviewEmail::unsubscribe_key( new WP_User( 8, 'x', 'X', 'jose@example.com' ) ) );
	}
}
