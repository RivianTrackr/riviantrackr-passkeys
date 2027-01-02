<?php
declare(strict_types=1);

use RivianTrackr\Passkeys\Comments;
use RivianTrackr\Passkeys\Garage;
use RivianTrackr\Passkeys\Notifications;

/**
 * The plugin's comment section and reply emails on a real WordPress.
 */
final class CommentsIntegrationTest extends IntegrationTestCase {

	private int $post;
	private int $author;

	public function set_up(): void {
		parent::set_up();
		$this->author = self::factory()->user->create( [ 'role' => 'author', 'display_name' => 'Jose Castillo' ] );
		$this->post   = self::factory()->post->create( [ 'comment_status' => 'open', 'post_author' => $this->author ] );
	}

	private function add( array $args ): int {
		return (int) self::factory()->comment->create(
			$args + [
				'comment_post_ID'      => $this->post,
				'comment_approved'     => 1,
				'comment_author_email' => 'reader@example.com',
			]
		);
	}

	private function section(): string {
		$this->go_to( get_permalink( $this->post ) );
		$GLOBALS['post'] = get_post( $this->post );
		ob_start();
		comments_template();
		return (string) ob_get_clean();
	}

	public function test_the_plugin_template_replaces_the_theme_one(): void {
		$this->go_to( get_permalink( $this->post ) );
		$GLOBALS['post'] = get_post( $this->post );
		$this->assertSame( RTPK_DIR . 'templates/comments.php', apply_filters( 'comments_template', '/theme/comments.php' ) );
	}

	public function test_form_first_then_threads_by_latest_activity(): void {
		$old   = $this->add( [ 'comment_author' => 'Old', 'comment_date_gmt' => '2026-10-01 10:00:00', 'comment_date' => '2026-10-01 10:00:00' ] );
		$new   = $this->add( [ 'comment_author' => 'New', 'comment_date_gmt' => '2026-10-05 10:00:00', 'comment_date' => '2026-10-05 10:00:00' ] );
		$reply = $this->add( [ 'comment_author' => 'Late', 'comment_parent' => $old, 'comment_date_gmt' => '2026-10-09 10:00:00', 'comment_date' => '2026-10-09 10:00:00' ] );

		$html = $this->section();
		$this->assertStringContainsString( '3 comments', $html );
		$this->assertLessThan( strpos( $html, 'id="comment-' ), strpos( $html, 'id="commentform"' ), 'form first' );
		$this->assertLessThan( strpos( $html, "comment-$new\"" ), strpos( $html, "comment-$old\"" ), 'the thread with the newest reply leads' );
		$this->assertLessThan( strpos( $html, "comment-$new\"" ), strpos( $html, "comment-$reply\"" ) );
		$this->assertStringContainsString( 'name="rtpk_notify"', $html );
		$this->assertStringContainsString( 'Have an account?', $html );
		$this->assertStringNotContainsString( 'rtpk-comment-cta', $html, 'no card under the new layout' );
		$this->assertStringNotContainsString( 'gravatar.com', $html );
	}

	public function test_threads_past_five_and_replies_past_two_are_folded(): void {
		for ( $i = 1; $i <= 7; $i++ ) {
			$this->add( [ 'comment_author' => "T$i", 'comment_date_gmt' => "2026-10-0$i 10:00:00", 'comment_date' => "2026-10-0$i 10:00:00" ] );
		}
		$top = $this->add( [ 'comment_author' => 'Top', 'comment_date_gmt' => '2026-10-08 10:00:00', 'comment_date' => '2026-10-08 10:00:00' ] );
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->add( [ 'comment_author' => "R$i", 'comment_parent' => $top, 'comment_date_gmt' => "2026-10-09 1$i:00:00", 'comment_date' => "2026-10-09 1$i:00:00" ] );
		}
		$html = $this->section();
		$this->assertSame( 3, substr_count( $html, 'rtpk-thread is-folded' ) );
		$this->assertSame( 2, substr_count( $html, 'rtpk-c--reply is-folded' ) );
		$this->assertStringContainsString( 'Show 2 more replies', $html );
		$this->assertStringContainsString( '3 threads', $html );
	}

	public function test_author_and_owner_tags(): void {
		$member = self::factory()->user->create( [ 'display_name' => 'Owner' ] );
		update_user_meta(
			$member,
			Garage::META,
			[
				'vehicles' => [ [ 'id' => 'v1', 'model' => 'r2', 'year' => 2027 ], [ 'id' => 'v2', 'model' => 'r1s', 'year' => 2025 ] ],
				'default'  => 'v1',
			]
		);
		$admin = self::factory()->user->create( [ 'display_name' => 'Admin', 'role' => 'administrator' ] );
		$this->add( [ 'comment_author' => 'Jose Castillo', 'user_id' => $this->author ] );
		$this->add( [ 'comment_author' => 'Site admin', 'user_id' => $admin ] );
		$this->add( [ 'comment_author' => 'Owner', 'user_id' => $member ] );

		$html = $this->section();
		$this->assertStringContainsString( 'is-author">Author<', $html );
		$this->assertStringContainsString( 'is-author">Admin<', $html );
		$this->assertStringContainsString( '>R2 owner</span><span class="rtpk-c__tag">R1S owner<', $html, 'every model, the default first' );

		update_user_meta( $member, Comments::BADGE_META, '0' );
		$this->assertStringContainsString( '>R2 owner<', $this->section(), 'the old opt-out no longer hides tags' );
	}

	public function test_a_reply_emails_the_person_it_answers_once(): void {
		$parent = $this->add( [ 'comment_author' => 'Brad', 'comment_author_email' => 'brad@example.com' ] );
		add_comment_meta( $parent, Comments::NOTIFY_META, 1 );
		$reply = $this->add( [ 'comment_author' => 'Jeff', 'comment_author_email' => 'jeff@example.com', 'comment_parent' => $parent, 'comment_content' => 'Good point' ] );

		$list = $this->plugin()->comment_list();
		$this->assertTrue( $list->notify( $reply ) );
		$this->assertFalse( $list->notify( $reply ), 'once' );

		$mail = $this->last_mail();
		$this->assertSame( 'brad@example.com', $mail->to[0][0] );
		$this->assertSame( 'Jeff replied to your comment', $mail->subject );
		$this->assertStringContainsString( 'Good point', $mail->body );
		$this->assertStringContainsString( 'Stop these emails', $mail->body );
		// Raw values, as API mailers (WP Mail SMTP on the site) send them;
		// PHP mail() would Q-encode the long URL in the rendered header.
		$headers = array_column( tests_retrieve_phpmailer_instance()->getCustomHeaders(), 1, 0 );
		$this->assertSame( 'List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post'] ?? '' );
		$this->assertStringStartsWith( '<' . site_url( 'wp-login.php?action=rtpk-comment-unsub&c=' . $parent ), $headers['List-Unsubscribe'] ?? '' );
	}

	public function test_no_email_without_the_box_ticked(): void {
		$parent = $this->add( [ 'comment_author_email' => 'brad@example.com' ] );
		$reply  = $this->add( [ 'comment_author_email' => 'jeff@example.com', 'comment_parent' => $parent ] );
		$this->assertFalse( $this->plugin()->comment_list()->notify( $reply ) );
		$this->assertSame( [], $this->sent_mail() );
	}

	public function test_a_held_reply_emails_when_approved(): void {
		$parent = $this->add( [ 'comment_author_email' => 'brad@example.com' ] );
		add_comment_meta( $parent, Comments::NOTIFY_META, 1 );
		$reply = $this->add( [ 'comment_author_email' => 'jeff@example.com', 'comment_parent' => $parent, 'comment_approved' => 0 ] );
		$this->assertSame( [], $this->sent_mail() );

		wp_set_comment_status( $reply, 'approve' );
		$this->assertCount( 1, array_filter( $this->sent_mail(), static fn( $m ) => 'brad@example.com' === $m['to'][0][0] ) );
	}

	public function test_the_form_choices_are_saved(): void {
		$member = self::factory()->user->create();
		wp_set_current_user( $member );
		$_POST = [ 'rtpk_notify' => '1' ];
		$id    = $this->add( [ 'user_id' => $member ] );
		$this->plugin()->comment_list()->on_comment_post( $id, 1, [] );

		$this->assertSame( '1', get_comment_meta( $id, Comments::NOTIFY_META, true ) );
	}

	public function test_unsubscribe_clears_every_opt_in_for_that_address(): void {
		$a = $this->add( [ 'comment_author_email' => 'Brad@Example.com' ] );
		$b = $this->add( [ 'comment_author_email' => 'brad@example.com' ] );
		$c = $this->add( [ 'comment_author_email' => 'other@example.com' ] );
		foreach ( [ $a, $b, $c ] as $id ) {
			add_comment_meta( $id, Comments::NOTIFY_META, 1 );
		}
		$this->assertSame( Comments::unsubscribe_key( 'brad@example.com' ), Comments::unsubscribe_key( ' BRAD@example.com' ) );

		Comments::unsubscribe( 'brad@example.com' );
		$this->assertSame( '', get_comment_meta( $b, Comments::NOTIFY_META, true ) );
		$this->assertSame( '1', get_comment_meta( $c, Comments::NOTIFY_META, true ) );
	}

	public function test_a_member_hears_about_comments_on_their_post_without_private_details(): void {
		update_option( 'comments_notify', 1 );
		$member = self::factory()->user->create( [ 'role' => 'subscriber', 'user_email' => 'poster@example.com' ] );
		$post   = self::factory()->post->create( [ 'post_author' => $member, 'post_title' => 'Scheduled climate' ] );
		$id     = $this->add( [ 'comment_post_ID' => $post, 'comment_author' => 'Jeff', 'comment_author_email' => 'jeff@example.com', 'comment_author_IP' => '192.0.2.10', 'comment_content' => 'Good idea' ] );

		do_action( 'comment_post', $id, 1, [] );
		do_action( 'comment_post', $id, 1, [] );

		$mail = array_values( array_filter( $this->sent_mail(), static fn( $m ) => 'poster@example.com' === $m['to'][0][0] ) );
		$this->assertCount( 1, $mail, 'one email, and not WordPress\'s own notice as well' );
		$this->assertStringContainsString( 'Good idea', $mail[0]['body'] );
		$all = $mail[0]['header'] . $mail[0]['subject'] . $mail[0]['body'];
		$this->assertStringNotContainsString( 'jeff@example.com', $all );
		$this->assertStringNotContainsString( '192.0.2.10', $all );
	}

	public function test_a_member_can_turn_author_emails_off(): void {
		update_option( 'comments_notify', 1 );
		$member = self::factory()->user->create( [ 'role' => 'subscriber', 'user_email' => 'poster@example.com' ] );
		$post   = self::factory()->post->create( [ 'post_author' => $member ] );
		$id     = $this->add( [ 'comment_post_ID' => $post, 'comment_author_email' => 'jeff@example.com' ] );
		Notifications::set_author_comments( $member, false );

		do_action( 'comment_post', $id, 1, [] );
		$this->assertSame( [], $this->sent_mail(), 'off does not fall back to WordPress\'s notice' );
	}

	public function test_moderators_keep_the_wordpress_notice(): void {
		update_option( 'comments_notify', 1 );
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$post  = self::factory()->post->create( [ 'post_author' => $admin ] );
		$id    = $this->add( [ 'comment_post_ID' => $post, 'comment_author_email' => 'jeff@example.com' ] );
		$this->assertTrue( apply_filters( 'notify_post_author', true, $id ) );
		$this->assertFalse( $this->plugin()->comment_list()->notify_author( $id ) );
	}
}
