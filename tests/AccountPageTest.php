<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\AccountPage;
use RivianTrackr\Passkeys\ChallengeStore;
use RivianTrackr\Passkeys\CredentialStore;
use RivianTrackr\Passkeys\ProfileManager;
use RivianTrackr\Passkeys\RateLimiter;
use RivianTrackr\Passkeys\RestController;
use RivianTrackr\Passkeys\Settings;
use RivianTrackr\Passkeys\WebAuthnService;

final class AccountPageTest extends TestCase {

	private AccountPage $page;

	protected function setUp(): void {
		rtpk_test_reset();
		$settings   = new Settings();
		$store      = new CredentialStore();
		$rest       = new RestController( $settings, $store, new ChallengeStore(), new RateLimiter(), new WebAuthnService( $settings, $store ) );
		$this->page = new AccountPage( $settings, $store, new ProfileManager( $settings, $store, $rest ) );
	}

	public function test_default_tabs_depend_on_what_the_tire_guide_offers(): void {
		$this->assertSame( [ 'overview', 'garage', 'checklists', 'reviews', 'favorites', 'comments', 'profile', 'security', 'notifications', 'data' ], AccountPage::default_tab_ids( true, true ) );
		$this->assertSame( [ 'overview', 'garage', 'checklists', 'reviews', 'comments', 'profile', 'security', 'notifications', 'data' ], AccountPage::default_tab_ids( true, false ), 'an older tire guide without favourites' );
		$this->assertSame( [ 'overview', 'garage', 'checklists', 'favorites', 'comments', 'profile', 'security', 'notifications', 'data' ], AccountPage::default_tab_ids( false, true ) );
		$this->assertSame( [ 'overview', 'garage', 'checklists', 'comments', 'profile', 'security', 'notifications', 'data' ], AccountPage::default_tab_ids( false, false ), 'the garage does not need the tire guide' );
	}

	public function test_tabs_fall_into_sidebar_groups(): void {
		$render = static fn(): string => '';
		$tabs   = AccountPage::normalize_tabs(
			[
				[ 'id' => 'overview', 'label' => 'Overview', 'render' => $render ],
				[ 'id' => 'garage', 'label' => 'Garage', 'render' => $render ],
				[ 'id' => 'reviews', 'label' => 'Reviews', 'render' => $render ],
				[ 'id' => 'favorites', 'label' => 'Saved tires', 'render' => $render ],
				[ 'id' => 'wheels', 'label' => 'Wheels', 'render' => $render ],
				[ 'id' => 'comments', 'label' => 'Comments', 'render' => $render ],
				[ 'id' => 'profile', 'label' => 'Profile', 'render' => $render ],
				[ 'id' => 'orders', 'label' => 'Orders', 'group' => 'rivian', 'render' => $render ],
				[ 'id' => 'newsletter', 'label' => 'Newsletter', 'render' => $render ],
				[ 'id' => 'data', 'label' => 'Your data', 'render' => $render ],
			]
		);
		$groups = AccountPage::group_tabs( $tabs );

		$this->assertSame( [ '', 'rivian', 'tires', 'site', 'account' ], array_column( $groups, 'id' ) );
		$this->assertSame( '', $groups[0]['label'], 'Overview sits alone, unlabelled' );
		$this->assertSame( 'Tires', $groups[2]['label'] );
		$this->assertSame( [ 'garage', 'orders' ], array_keys( $groups[1]['tabs'] ), 'an explicit group wins' );
		$this->assertSame( [ 'reviews', 'favorites', 'wheels' ], array_keys( $groups[2]['tabs'] ), 'an unknown tab joins the group before it' );
		$this->assertSame( [ 'comments', 'newsletter' ], array_keys( $groups[3]['tabs'] ), 'the newsletter plugin tab is on the site' );
		$this->assertSame( [ 'profile', 'data' ], array_keys( $groups[4]['tabs'] ) );
	}

	public function test_tabs_are_built_from_the_defaults(): void {
		$with    = $this->page->tabs( true, true );
		$without = $this->page->tabs( false, false );

		$this->assertSame( AccountPage::default_tab_ids( true, true ), array_keys( $with ) );
		$this->assertSame( AccountPage::default_tab_ids( false, false ), array_keys( $without ) );
		$this->assertSame( 'Reviews', $with['reviews']['label'] );
		$this->assertStringContainsString( '<svg', $with['security']['icon'] );
		$this->assertTrue( is_callable( $with['profile']['render'] ) );
	}

	public function test_filter_can_add_remove_and_reorder_tabs(): void {
		$GLOBALS['rtpk_test_filter_hooks'][ AccountPage::FILTER ] = static function ( array $tabs ): array {
			$tabs = array_values( array_filter( $tabs, static fn( array $t ): bool => 'comments' !== $t['id'] ) );
			array_splice(
				$tabs,
				1,
				0,
				[
					[
						'id'     => 'Orders',
						'label'  => 'Orders',
						'render' => static fn(): string => '<p>orders</p>',
					],
				]
			);
			return $tabs;
		};

		$tabs = $this->page->tabs( false, false );
		$this->assertSame( [ 'overview', 'orders', 'garage', 'checklists', 'profile', 'security', 'notifications', 'data' ], array_keys( $tabs ), 'id is slugified, comments removed, orders inserted' );
		$this->assertSame( '', $tabs['orders']['icon'] );
		$this->assertSame( '<p>orders</p>', call_user_func( $tabs['orders']['render'] ) );
	}

	public function test_normalize_drops_invalid_entries_and_duplicates(): void {
		$render = static fn(): string => '';
		$out    = AccountPage::normalize_tabs(
			[
				'not-an-array',
				[ 'id' => '', 'label' => 'No id', 'render' => $render ],
				[ 'id' => 'nolabel', 'label' => '  ', 'render' => $render ],
				[ 'id' => 'norender', 'label' => 'No render' ],
				[ 'id' => 'badrender', 'label' => 'Bad', 'render' => 'not_a_function_xyz' ],
				[ 'id' => 'ok', 'label' => 'OK', 'render' => $render, 'icon' => '<svg/>' ],
				[ 'id' => 'ok', 'label' => 'Duplicate', 'render' => $render ],
			]
		);
		$this->assertSame( [ 'ok' ], array_keys( $out ) );
		$this->assertSame( 'OK', $out['ok']['label'] );
		$this->assertSame( '<svg/>', $out['ok']['icon'] );
	}

	public function test_your_data_tab_is_last_with_its_own_icon(): void {
		$tabs = $this->page->tabs( false, false );
		$this->assertSame( 'Your data', $tabs['data']['label'] );
		$this->assertStringContainsString( '<svg', $tabs['data']['icon'] );
		$this->assertNotSame( AccountPage::icon( 'dot' ), $tabs['data']['icon'] );
	}

	public function test_email_change_notices(): void {
		$this->assertNull( AccountPage::email_notice( '' ) );
		$this->assertNull( AccountPage::email_notice( 'other' ) );
		$this->assertSame( 'success', AccountPage::email_notice( 'changed' )['type'] );
		$this->assertSame( 'error', AccountPage::email_notice( 'invalid' )['type'] );
	}

	public function test_icons_and_stars_are_inline_svg(): void {
		$this->assertStringStartsWith( '<svg', AccountPage::icon( 'heart' ) );
		$this->assertStringContainsString( 'aria-hidden="true"', AccountPage::icon( 'unknown-name' ) );

		$stars = AccountPage::stars( 3.5 );
		$this->assertSame( 3, substr_count( $stars, 'is-full' ) );
		$this->assertSame( 1, substr_count( $stars, 'is-half' ) );
		$this->assertSame( 1, substr_count( $stars, 'is-empty' ) );
	}

	public function test_checklists_tab_shows_progress_issues_and_link(): void {
		\RivianTrackr\Passkeys\Checklists::save(
			7,
			'delivery',
			[
				'items'  => [ 'vin', 'paint' ],
				'issues' => [ [ 'id' => 'glass', 'label' => 'Windshield <has> no chips', 'note' => 'Small chip, passenger side' ] ],
				'total'  => 39,
				'title'  => 'Rivian delivery checklist',
				'path'   => '/delivery-checklist/',
			],
			1000
		);
		$html = $this->page->render_checklists( new WP_User( 7 ), [] );
		$this->assertStringContainsString( 'Rivian delivery checklist', $html );
		$this->assertStringContainsString( '2 of 39 checked', $html );
		$this->assertStringContainsString( 'width:5%', $html );
		$this->assertStringContainsString( '1 issue flagged', $html );
		$this->assertStringContainsString( 'Small chip, passenger side', $html );
		$this->assertStringContainsString( '/delivery-checklist/', $html );
		$this->assertStringNotContainsString( '<has>', $html );

		$empty = $this->page->render_checklists( new WP_User( 8 ), [] );
		$this->assertStringContainsString( 'Start the delivery checklist', $empty );
		$this->assertStringContainsString( 'https://riviantrackr.test/delivery-checklist/', $empty );
	}
}
