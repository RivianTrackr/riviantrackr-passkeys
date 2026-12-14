<?php
declare(strict_types=1);

/**
 * The passkey setup page shows its card whether or not the page content
 * carries the shortcode.
 */
final class SetupPageIntegrationTest extends IntegrationTestCase {

	/**
	 * Render a page's content the way the theme does: main query, in the loop.
	 */
	private function render_page( int $page_id ): string {
		$this->go_to( (string) get_permalink( $page_id ) );
		$this->assertTrue( have_posts() );
		the_post();
		$html = (string) apply_filters( 'the_content', get_the_content() );
		wp_reset_postdata();
		return $html;
	}

	public function test_an_empty_setup_page_still_shows_the_card(): void {
		$page = $this->page_with( '', 'passkey-setup' );
		$this->set_settings( [ 'setup_page_id' => $page ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$html = $this->render_page( $page );

		$this->assertStringContainsString( 'data-rtpk-setup-page', $html );
		$this->assertStringContainsString( 'Create a passkey', $html );
	}

	public function test_signed_out_visitors_on_an_empty_page_get_the_sign_in_state(): void {
		$page = $this->page_with( '', 'passkey-setup' );
		$this->set_settings( [ 'setup_page_id' => $page ] );

		$html = $this->render_page( $page );

		$this->assertStringContainsString( 'is-signed-out', $html );
	}

	public function test_a_page_with_the_shortcode_shows_the_card_once(): void {
		$page = $this->page_with( '[riviantrackr_passkey_setup]', 'passkey-setup' );
		$this->set_settings( [ 'setup_page_id' => $page ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$html = $this->render_page( $page );

		$this->assertSame( 1, substr_count( $html, 'data-rtpk-setup-page' ) );
	}

	public function test_other_pages_are_left_alone(): void {
		$setup = $this->page_with( '', 'passkey-setup' );
		$other = $this->page_with( 'Hello', 'about' );
		$this->set_settings( [ 'setup_page_id' => $setup ] );

		$html = $this->render_page( $other );

		$this->assertStringNotContainsString( 'data-rtpk-setup-page', $html );
	}

	public function test_nothing_is_added_without_a_setup_page(): void {
		$page = $this->page_with( '', 'passkey-setup' );
		$this->set_settings( [ 'setup_page_id' => 0 ] );

		$html = $this->render_page( $page );

		$this->assertStringNotContainsString( 'data-rtpk-setup-page', $html );
	}
}
