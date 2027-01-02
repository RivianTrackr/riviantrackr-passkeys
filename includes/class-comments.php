<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's comment section, in place of the theme's comments.php
 * (Settings → Passkeys → Pages → "Use the plugin's comment layout").
 *
 * - The form comes first. Signed-out visitors get one line about signing in
 *   instead of the CommentPrompt card; members comment under their name.
 * - Threads with the latest activity come first (CommentThreads). Five show,
 *   then "Show more comments" adds ten at a time. Each thread shows two
 *   replies, then "Show N more replies". Everything is in the HTML, so the
 *   page is the same for every signed-out visitor (Cloudflare APO caches it)
 *   and search engines read every comment; the script only folds and
 *   unfolds. Without the script nothing is folded.
 * - One level of replies. A reply to a reply says who it answers.
 * - Avatars are the member's uploaded photo or plain initials, no Gravatar.
 * - "Author" on the post author's comments (or "Admin" for a site admin), then "R2 owner" for every model in a member's
 *   garage (members can hide it from the form).
 * - "Email me when someone replies": each approved reply emails the person
 *   it answers once, with a link to stop reply emails for that address.
 * - A member who posted the page (an owner request, an article) hears about
 *   new comments in the same branded email. WordPress's own notice, written
 *   for moderators, only goes to people who moderate comments.
 */
final class Comments {

	public const STYLE  = 'rtpk-comment-list';
	public const SCRIPT = 'rtpk-comment-list';

	/** Comment meta: 1 when the commenter asked for reply emails. */
	public const NOTIFY_META = 'rtpk_notify';

	/** Comment meta on a reply: its email went out. */
	public const NOTIFIED_META = 'rtpk_notified';

	/** Comment meta: the post's author was emailed about it. */
	public const AUTHOR_NOTIFIED_META = 'rtpk_author_notified';

	/** User meta: '0' when the member hid their owner tag. */
	/** Former "show my owner tag" choice; tags always show now. Removed on uninstall. */
	public const BADGE_META = 'riviantrackr_passkeys_comment_badge';

	/** The wp-login.php action that stops reply emails. */
	public const UNSUB_ACTION = 'rtpk-comment-unsub';

	/** @var array<int,array{badge:string,photo:string}> */
	private array $members = [];

	public function __construct(
		private Settings $settings,
		private SignupService $signup,
		private InviteService $invites,
		private BrandedEmails $emails
	) {}

	public function register_hooks(): void {
		// Reply emails and their stop link keep working if the layout is
		// turned off later: the opt-ins are already stored.
		add_action( 'comment_post', [ $this, 'on_comment_post' ], 20, 3 );
		add_action( 'transition_comment_status', [ $this, 'on_status_change' ], 10, 3 );
		add_action( 'login_form_' . self::UNSUB_ACTION, [ $this, 'handle_unsubscribe' ] );
		add_filter( 'notify_post_author', [ $this, 'core_notice' ], PHP_INT_MAX, 2 );

		if ( ! $this->settings->uses_comment_layout() ) {
			return;
		}
		add_filter( 'comments_template', [ $this, 'template' ], 20 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	// ---- page ------------------------------------------------------------

	/**
	 * Swap the theme's comments.php for the plugin's (comments_template).
	 *
	 * @param string $template The theme's template.
	 */
	public function template( $template ): string {
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! post_type_supports( $post->post_type, 'comments' ) ) {
			return (string) $template;
		}
		return RTPK_DIR . 'templates/comments.php';
	}

	/**
	 * Load the stylesheet in the head and the folding script in the footer
	 * on posts that show comments or a comment form.
	 */
	public function enqueue(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! post_type_supports( $post->post_type, 'comments' ) || ( ! comments_open( $post ) && ! get_comments_number( $post ) ) ) {
			return;
		}
		$css = 'assets/passkeys-comment-list' . RTPK_ASSET_SUFFIX . '.css';
		$js  = 'assets/passkeys-comment-list' . RTPK_ASSET_SUFFIX . '.js';
		wp_enqueue_style( self::STYLE, RTPK_URL . $css, [], Helpers::asset_version( $css ) );
		wp_enqueue_script(
			self::SCRIPT,
			RTPK_URL . $js,
			[],
			Helpers::asset_version( $js ),
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
		wp_localize_script(
			self::SCRIPT,
			'rtpkComments',
			[
				'step'    => CommentThreads::THREADS_STEP,
				'threads' => [
					/* translators: %d: number of comment threads not shown yet (one) */
					__( '%d thread', 'riviantrackr-passkeys' ),
					/* translators: %d: number of comment threads not shown yet (several) */
					__( '%d threads', 'riviantrackr-passkeys' ),
				],
				'fewer'   => __( 'Show fewer replies', 'riviantrackr-passkeys' ),
			]
		);
		if ( comments_open( $post ) && get_option( 'thread_comments' ) ) {
			wp_enqueue_script( 'comment-reply' );
		}
	}

	/**
	 * The whole comment section (templates/comments.php).
	 */
	public function render(): void {
		global $wp_query;
		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$comments = [];
		foreach ( (array) ( $wp_query->comments ?? [] ) as $c ) {
			if ( $c instanceof \WP_Comment && in_array( $c->comment_type, [ 'comment', '' ], true ) ) {
				$comments[ (int) $c->comment_ID ] = $c;
			}
		}
		$approved = count( array_filter( $comments, static fn( \WP_Comment $c ): bool => '1' === (string) $c->comment_approved ) );
		$threads  = CommentThreads::arrange(
			array_map(
				static fn( \WP_Comment $c ): array => [
					'id'     => (int) $c->comment_ID,
					'parent' => (int) $c->comment_parent,
					'time'   => (int) strtotime( $c->comment_date_gmt . ' UTC' ),
					'name'   => (string) $c->comment_author,
				],
				array_values( $comments )
			)
		);
		$this->prime_members( $comments );

		echo '<div id="comments" class="ct-comments is-width-constrained rtpk-comments" data-rtpk-comments>';
		// Fold before the list paints; without JavaScript nothing folds.
		echo '<script>document.currentScript.parentNode.classList.add("is-js")</script>';

		if ( $approved > 0 ) {
			echo '<div class="rtpk-comments__head">';
			/* translators: %s: number of comments */
			echo '<h2 class="rtpk-comments__title">' . esc_html( sprintf( _n( '%s comment', '%s comments', $approved, 'riviantrackr-passkeys' ), number_format_i18n( $approved ) ) ) . '</h2>';
			if ( count( $threads ) > 1 ) {
				echo '<p class="rtpk-comments__sub">' . esc_html__( 'Latest activity first', 'riviantrackr-passkeys' ) . '</p>';
			}
			echo '</div>';
		}

		if ( comments_open( $post ) ) {
			$this->form( $post );
		} elseif ( $approved > 0 ) {
			echo '<p class="rtpk-comments__closed">' . esc_html__( 'Comments are closed.', 'riviantrackr-passkeys' ) . '</p>';
		}

		if ( [] !== $threads ) {
			echo '<ol class="rtpk-comments__list">';
			foreach ( $threads as $i => $thread ) {
				$top = $comments[ $thread['id'] ] ?? null;
				if ( null === $top ) {
					continue;
				}
				echo '<li class="rtpk-thread' . ( $i >= CommentThreads::THREADS_SHOWN ? ' is-folded' : '' ) . '" data-rtpk-thread>';
				$this->comment( $top, $post, '', false, false );

				$replies = $thread['replies'];
				if ( [] !== $replies ) {
					echo '<div class="rtpk-thread__replies">';
					foreach ( $replies as $j => $reply ) {
						$c = $comments[ $reply['id'] ] ?? null;
						if ( null !== $c ) {
							$this->comment( $c, $post, $reply['replying_to'], true, $j >= CommentThreads::REPLIES_SHOWN );
						}
					}
					$hidden = count( $replies ) - CommentThreads::REPLIES_SHOWN;
					if ( $hidden > 0 ) {
						/* translators: %d: number of replies not shown */
						$label = sprintf( _n( 'Show %d more reply', 'Show %d more replies', $hidden, 'riviantrackr-passkeys' ), $hidden );
						echo '<button type="button" class="rtpk-thread__more" data-rtpk-replies aria-expanded="false" data-label="' . esc_attr( $label ) . '">'
							. '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>'
							. '<span data-rtpk-label>' . esc_html( $label ) . '</span></button>';
					}
					echo '</div>';
				}
				echo '</li>';
			}
			echo '</ol>';

			$more = count( $threads ) - CommentThreads::THREADS_SHOWN;
			if ( $more > 0 ) {
				echo '<div class="rtpk-comments__more-wrap"><button type="button" class="rtpk-comments__more" data-rtpk-more>'
					. esc_html__( 'Show more comments', 'riviantrackr-passkeys' )
					/* translators: %d: number of comment threads not shown yet */
					. ' <span class="rtpk-comments__more-count" data-rtpk-more-count>' . esc_html( sprintf( _n( '%d thread', '%d threads', $more, 'riviantrackr-passkeys' ), $more ) ) . '</span>'
					. '</button></div>';
			}
		}

		echo '</div>';
	}

	/**
	 * One comment.
	 *
	 * @param \WP_Comment $c           The comment.
	 * @param \WP_Post    $post        Its post.
	 * @param string      $replying_to Name of the person a reply to a reply answers, or ''.
	 * @param bool        $is_reply    Shown in a thread's replies.
	 * @param bool        $folded      Hidden until "Show N more replies".
	 */
	private function comment( \WP_Comment $c, \WP_Post $post, string $replying_to, bool $is_reply, bool $folded ): void {
		$id      = (int) $c->comment_ID;
		$uid     = (int) $c->user_id;
		$name    = (string) get_comment_author( $c );
		$time    = (int) strtotime( $c->comment_date_gmt . ' UTC' );
		$author  = $uid > 0 && (int) $post->post_author === $uid;
		$none    = [
			'badges' => [],
			'admin'  => false,
			'photo'  => '',
		];
		$member  = $uid > 0 ? ( $this->members[ $uid ] ?? $none ) : $none;
		$pending = '0' === (string) $c->comment_approved;

		$classes = 'rtpk-c' . ( $is_reply ? ' rtpk-c--reply' : '' ) . ( $folded ? ' is-folded' : '' ) . ( $pending ? ' is-pending' : '' );
		$size    = $is_reply ? 28 : 36;

		echo '<article id="comment-' . esc_attr( (string) $id ) . '" class="' . esc_attr( $classes ) . '">';
		if ( '' !== $member['photo'] ) {
			echo '<img class="rtpk-c__avatar" src="' . esc_url( $member['photo'] ) . '" alt="" width="' . esc_attr( (string) $size ) . '" height="' . esc_attr( (string) $size ) . '" loading="lazy" decoding="async">';
		} else {
			echo '<span class="rtpk-c__avatar" aria-hidden="true">' . esc_html( CommentThreads::initials( $name ) ) . '</span>';
		}
		echo '<div class="rtpk-c__main"><div class="rtpk-c__meta">';
		echo '<span class="rtpk-c__name">' . esc_html( $name ) . '</span>';
		$role = CommentThreads::role_tag( $author, $member['admin'] );
		if ( '' !== $role ) {
			echo '<span class="rtpk-c__tag is-author">' . esc_html( $role ) . '</span>';
		}
		foreach ( $member['badges'] as $badge ) {
			echo '<span class="rtpk-c__tag">' . esc_html( $badge ) . '</span>';
		}
		echo '<a class="rtpk-c__date" href="' . esc_url( '#comment-' . $id ) . '"><time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '" title="' . esc_attr( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $time ) ) . '">'
			. esc_html( CommentThreads::short_date( $time, time(), wp_timezone_string() ) ) . '</time></a>';
		echo '</div>';

		if ( '' !== $replying_to ) {
			/* translators: %s: name of the person this reply answers */
			echo '<p class="rtpk-c__to">' . esc_html( sprintf( __( 'Replying to %s', 'riviantrackr-passkeys' ), $replying_to ) ) . '</p>';
		}
		if ( $pending ) {
			echo '<p class="rtpk-c__pending">' . esc_html__( 'Your comment is waiting for approval.', 'riviantrackr-passkeys' ) . '</p>';
		}

		/** This filter is documented in wp-includes/comment-template.php */
		$text = (string) apply_filters( 'comment_text', get_comment_text( $c ), $c, [] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
		echo '<div class="rtpk-c__body">' . wp_kses_post( $text ) . '</div>';

		$actions = '';
		if ( ! $pending ) {
			$actions .= (string) get_comment_reply_link(
				[
					'depth'      => 1,
					'max_depth'  => 2,
					'add_below'  => 'comment',
					'reply_text' => __( 'Reply', 'riviantrackr-passkeys' ),
					'login_text' => __( 'Sign in to reply', 'riviantrackr-passkeys' ),
				],
				$c,
				$post
			);
		}
		if ( current_user_can( 'edit_comment', $id ) ) {
			$actions .= '<a class="rtpk-c__edit" href="' . esc_url( (string) get_edit_comment_link( $c ) ) . '">' . esc_html__( 'Edit', 'riviantrackr-passkeys' ) . '</a>';
		}
		if ( '' !== $actions ) {
			echo '<div class="rtpk-c__actions">' . $actions . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core reply link and escaped edit link.
		}
		echo '</div></article>';
	}

	/**
	 * Owner tags and photos for the members on the page, in one meta load.
	 *
	 * @param array<int,\WP_Comment> $comments The comments.
	 */
	private function prime_members( array $comments ): void {
		$ids = array_values( array_unique( array_filter( array_map( static fn( \WP_Comment $c ): int => (int) $c->user_id, $comments ) ) ) );
		if ( [] === $ids ) {
			return;
		}
		cache_users( $ids );
		$models = Vehicles::models();
		foreach ( $ids as $uid ) {
			$this->members[ $uid ] = [
				'badges' => CommentThreads::owner_badges( Garage::stored( $uid ), $models ),
				'admin'  => user_can( $uid, 'manage_options' ),
				'photo'  => Avatars::url( $uid ),
			];
		}
	}

	/**
	 * The comment form, first in the section.
	 */
	private function form( \WP_Post $post ): void {
		$user      = wp_get_current_user();
		$signed_in = $user->exists();
		$permalink = (string) get_permalink( $post );
		$return_to = $permalink . '#respond';
		$sign_in   = wp_login_url( $return_to );
		$join      = CommentPrompt::join_link(
			$this->settings->register_page_url(),
			$this->signup->enabled(),
			get_option( 'users_can_register' ) ? wp_registration_url() : '',
			$return_to
		);
		$commenter = wp_get_current_commenter();

		// Members who turned comment replies off in My account start unticked.
		$notify = ! $signed_in || Notifications::replies_on( $user->ID );
		$extra  = '<p class="rtpk-c-form__check comment-form-rtpk-notify"><label><input type="checkbox" name="rtpk_notify" value="1"' . ( $notify ? ' checked' : '' ) . '> '
			. esc_html__( 'Email me when someone replies', 'riviantrackr-passkeys' ) . '</label></p>';

		$as = '';
		if ( $signed_in ) {
			$photo  = Avatars::url( $user->ID );
			$name   = '' !== $user->display_name ? $user->display_name : $user->user_login;
			$avatar = '' !== $photo
				? '<img class="rtpk-c__avatar" src="' . esc_url( $photo ) . '" alt="" width="32" height="32">'
				: '<span class="rtpk-c__avatar" aria-hidden="true">' . esc_html( CommentThreads::initials( $name ) ) . '</span>';
			/* translators: %s: the member's display name */
			$as = '<p class="logged-in-as rtpk-c-form__as">' . $avatar . '<span>' . sprintf( esc_html__( 'Commenting as %s', 'riviantrackr-passkeys' ), '<strong>' . esc_html( $name ) . '</strong>' ) . '</span></p>';
		}

		$link_sign_in = '<a href="' . esc_url( $sign_in ) . '">' . esc_html__( 'Sign in', 'riviantrackr-passkeys' ) . '</a>';
		$signin_line  = $signed_in ? '' : '<span class="rtpk-c-form__signin">'
			/* translators: %s: "Sign in" link */
			. sprintf( esc_html__( 'Have an account? %s to skip the name and email.', 'riviantrackr-passkeys' ), $link_sign_in ) . '</span>';

		$must = '' !== $join
			/* translators: 1: "Sign in" link, 2: "create a free account" link */
			? sprintf( esc_html__( '%1$s or %2$s to comment.', 'riviantrackr-passkeys' ), $link_sign_in, '<a href="' . esc_url( $join ) . '">' . esc_html__( 'create a free account', 'riviantrackr-passkeys' ) . '</a>' )
			/* translators: %s: "Sign in" link */
			: sprintf( esc_html__( '%s to comment.', 'riviantrackr-passkeys' ), $link_sign_in );

		$field = static fn( string $key, string $label, string $type, string $value, string $auto ): string =>
			'<p class="comment-form-' . $key . ' comment-form-field-input-' . $key . '"><label for="' . $key . '">' . esc_html( $label ) . '</label>'
			. '<input id="' . $key . '" name="' . $key . '" type="' . $type . '" value="' . esc_attr( $value ) . '" maxlength="' . ( 'email' === $key ? 100 : 245 ) . '" autocomplete="' . $auto . '" required></p>';

		$fields = [
			'author' => $field( 'author', __( 'Name', 'riviantrackr-passkeys' ), 'text', (string) $commenter['comment_author'], 'name' ),
			'email'  => $field( 'email', __( 'Email, never shown', 'riviantrackr-passkeys' ), 'email', (string) $commenter['comment_author_email'], 'email' ),
		];
		// Themes rebuild the fields on comment_form_fields (Blocksy puts the
		// textarea last and its own name, email and website fields in). Put
		// ours back, comment first, for this form only.
		$keep = static function ( $theirs ) use ( $fields ): array {
			$theirs = (array) $theirs;
			return [ 'comment' => (string) ( $theirs['comment'] ?? '' ) ] + $fields;
		};
		add_filter( 'comment_form_fields', $keep, PHP_INT_MAX );

		comment_form(
			[
				'class_container'      => 'comment-respond rtpk-c-respond',
				'class_form'           => 'comment-form rtpk-c-form',
				'title_reply'          => __( 'Add a comment', 'riviantrackr-passkeys' ),
				/* translators: %s: name of the person being replied to */
				'title_reply_to'       => __( 'Reply to %s', 'riviantrackr-passkeys' ),
				'title_reply_before'   => '<h3 id="reply-title" class="comment-reply-title rtpk-c-form__title">',
				'title_reply_after'    => '</h3>',
				'cancel_reply_link'    => __( 'Cancel', 'riviantrackr-passkeys' ),
				'comment_notes_before' => '',
				'comment_notes_after'  => '',
				'logged_in_as'         => $as,
				'must_log_in'          => '<p class="must-log-in rtpk-c-form__signin">' . $must . '</p>',
				'comment_field'        => '<p class="comment-form-comment"><label for="comment" class="screen-reader-text">' . esc_html__( 'Comment', 'riviantrackr-passkeys' ) . '</label>'
					. '<textarea id="comment" name="comment" rows="4" maxlength="65525" required placeholder="' . esc_attr__( 'What do you think?', 'riviantrackr-passkeys' ) . '"></textarea></p>',
				'fields'               => $fields,
				'class_submit'         => 'rtpk-c-form__button',
				'label_submit'         => __( 'Post comment', 'riviantrackr-passkeys' ),
				'submit_button'        => '<button name="%1$s" type="submit" id="%2$s" class="%3$s">%4$s</button>',
				'submit_field'         => str_replace( '%', '%%', $extra ) . '<p class="form-submit rtpk-c-form__submit">%1$s %2$s' . str_replace( '%', '%%', $signin_line ) . '</p>',
			],
			$post->ID
		);
		remove_filter( 'comment_form_fields', $keep, PHP_INT_MAX );
	}

	// ---- reply emails ----------------------------------------------------

	/**
	 * Store the form's choices on a new comment, and email the person it
	 * answers when it went straight through (comment_post).
	 *
	 * @param int        $comment_id The new comment.
	 * @param int|string $approved   1, 0, 'spam' or 'trash'.
	 * @param array      $data       Comment data.
	 */
	public function on_comment_post( $comment_id, $approved, $data = [] ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Hook signature.
		$comment_id = (int) $comment_id;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The comment form has no nonce for visitors; these only set the visitor's own preferences.
		if ( ! empty( $_POST['rtpk_notify'] ) ) {
			add_comment_meta( $comment_id, self::NOTIFY_META, 1, true );
		}
		// phpcs:enable
		if ( 1 === (int) $approved ) {
			$this->notify( $comment_id );
			$this->notify_author( $comment_id );
		}
	}

	/**
	 * A held reply approved later sends its email then (transition_comment_status).
	 *
	 * @param string           $new_status New status.
	 * @param string           $old_status Old status.
	 * @param \WP_Comment|null $comment    The comment.
	 */
	public function on_status_change( $new_status, $old_status, $comment ): void {
		if ( 'approved' === $new_status && 'approved' !== $old_status && $comment instanceof \WP_Comment ) {
			$this->notify( (int) $comment->comment_ID );
			$this->notify_author( (int) $comment->comment_ID );
		}
	}

	/**
	 * WordPress's "New comment on your post" notice only goes to authors who
	 * moderate comments (notify_post_author). Other authors get
	 * notify_author(). Editor notes keep their own rule.
	 *
	 * @param bool       $notify     Whether to send it.
	 * @param int|string $comment_id The comment.
	 */
	public function core_notice( $notify, $comment_id ): bool {
		$comment = get_comment( (int) $comment_id );
		if ( ! $notify || ! $comment instanceof \WP_Comment || 'note' === $comment->comment_type ) {
			return (bool) $notify;
		}
		$author = (int) get_post_field( 'post_author', (int) $comment->comment_post_ID );
		return $author > 0 && user_can( $author, 'moderate_comments' );
	}

	/**
	 * Email a member about a new comment on something they posted, once.
	 */
	public function notify_author( int $comment_id ): bool {
		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof \WP_Comment || '1' !== (string) $comment->comment_approved || ! in_array( $comment->comment_type, [ '', 'comment' ], true ) ) {
			return false;
		}
		$post   = get_post( (int) $comment->comment_post_ID );
		$author = $post instanceof \WP_Post ? get_userdata( (int) $post->post_author ) : false;
		if ( ! $author instanceof \WP_User || user_can( $author, 'moderate_comments' ) || ! self::author_gets_notice( $author )
			|| (int) $comment->user_id === (int) $author->ID
			|| ! CommentThreads::should_notify( true, (string) $author->user_email, (string) $comment->comment_author_email, false, (bool) get_comment_meta( $comment_id, self::AUTHOR_NOTIFIED_META, true ) )
		) {
			return false;
		}
		add_comment_meta( $comment_id, self::AUTHOR_NOTIFIED_META, time(), true );

		$mail = $this->author_email( $comment, $author, $post );
		return $this->invites->deliver(
			[
				'to'      => (string) $author->user_email,
				'subject' => $mail['subject'],
				'message' => $mail['html'],
				'headers' => $this->emails->headers(),
			]
		);
	}

	/**
	 * Whether a post's author hears about its comments: WordPress's notice
	 * for moderators, notify_author() for members who left it on.
	 */
	private static function author_gets_notice( \WP_User $author ): bool {
		return (bool) get_option( 'comments_notify' )
			&& ( user_can( $author, 'moderate_comments' ) || Notifications::author_comments_on( (int) $author->ID ) );
	}

	/**
	 * The email for a post's author. The commenter's name and words only,
	 * the same as the page shows.
	 *
	 * @return array{subject:string,html:string,text:string}
	 */
	public function author_email( \WP_Comment $comment, \WP_User $author, \WP_Post $post ): array {
		$title   = wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
		$account = $this->settings->account_page_url();
		return $this->invites->render_branded(
			[
				/* translators: 1: commenter's name, 2: post title */
				'subject'     => sprintf( __( '%1$s commented on “%2$s”', 'riviantrackr-passkeys' ), (string) $comment->comment_author, $title ),
				'body'        => sprintf(
					/* translators: 1: author's name, 2: commenter's name, 3: post title, 4: the comment */
					__( "Hi %1\$s,\n\n%2\$s left a comment on “%3\$s”:\n\n%4\$s", 'riviantrackr-passkeys' ),
					(string) $author->display_name,
					(string) $comment->comment_author,
					$title,
					CommentThreads::excerpt( (string) $comment->comment_content )
				),
				'link'        => (string) get_comment_link( $comment ),
				'button'      => __( 'Read the comment', 'riviantrackr-passkeys' ),
				'footnote'    => __( 'You get an email when someone comments on something you posted.', 'riviantrackr-passkeys' ),
				'unsubscribe' => '' !== $account ? $account . '#notifications' : '',
			]
		);
	}

	/**
	 * Email the person a reply answers, once, if they asked for it.
	 */
	public function notify( int $reply_id ): bool {
		$reply = get_comment( $reply_id );
		if ( ! $reply instanceof \WP_Comment || '1' !== (string) $reply->comment_approved || (int) $reply->comment_parent <= 0 ) {
			return false;
		}
		$parent = get_comment( (int) $reply->comment_parent );
		$post   = get_post( (int) $reply->comment_post_ID );
		if ( ! $parent instanceof \WP_Comment || '1' !== (string) $parent->comment_approved || ! $post instanceof \WP_Post ) {
			return false;
		}
		// The post's author hears about every comment already, so a reply to them isn't a second email.
		$author           = (int) $parent->user_id > 0 && (int) $parent->user_id === (int) $post->post_author ? get_userdata( (int) $post->post_author ) : false;
		$parent_is_author = $author instanceof \WP_User && self::author_gets_notice( $author );
		if ( ! CommentThreads::should_notify(
			(bool) get_comment_meta( (int) $parent->comment_ID, self::NOTIFY_META, true ),
			(string) $parent->comment_author_email,
			(string) $reply->comment_author_email,
			$parent_is_author,
			(bool) get_comment_meta( $reply_id, self::NOTIFIED_META, true )
		) ) {
			return false;
		}
		add_comment_meta( $reply_id, self::NOTIFIED_META, time(), true );

		$mail = $this->reply_email( $reply, $parent, $post );
		return $this->invites->deliver(
			[
				'to'      => (string) $parent->comment_author_email,
				'subject' => $mail['subject'],
				'message' => $mail['html'],
				'headers' => array_merge(
					$this->emails->headers(),
					[
						'List-Unsubscribe: <' . $mail['unsubscribe'] . '>',
						'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
					]
				),
			]
		);
	}

	/**
	 * The reply email.
	 *
	 * @return array{subject:string,html:string,text:string,unsubscribe:string}
	 */
	public function reply_email( \WP_Comment $reply, \WP_Comment $answered, \WP_Post $post ): array {
		$unsubscribe = self::unsubscribe_url( (int) $answered->comment_ID, (string) $answered->comment_author_email );
		$rendered    = $this->invites->render_branded(
			[
				/* translators: %s: name of the person who replied */
				'subject'     => sprintf( __( '%s replied to your comment', 'riviantrackr-passkeys' ), (string) $reply->comment_author ),
				'body'        => sprintf(
					/* translators: 1: commenter's name, 2: replier's name, 3: post title, 4: the reply */
					__( "Hi %1\$s,\n\n%2\$s replied to your comment on “%3\$s”:\n\n%4\$s", 'riviantrackr-passkeys' ),
					(string) $answered->comment_author,
					(string) $reply->comment_author,
					wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
					CommentThreads::excerpt( (string) $reply->comment_content )
				),
				'link'        => (string) get_comment_link( $reply ),
				'button'      => __( 'Read the reply', 'riviantrackr-passkeys' ),
				'footnote'    => __( 'You asked for an email when someone replies to your comment.', 'riviantrackr-passkeys' ),
				'unsubscribe' => $unsubscribe,
			]
		);
		return $rendered + [ 'unsubscribe' => $unsubscribe ];
	}

	/**
	 * The signed link that stops reply emails for a comment's address.
	 */
	public static function unsubscribe_url( int $comment_id, string $email ): string {
		return add_query_arg(
			[
				'action' => self::UNSUB_ACTION,
				'c'      => $comment_id,
				'k'      => self::unsubscribe_key( $email ),
			],
			site_url( 'wp-login.php', 'login' )
		);
	}

	public static function unsubscribe_key( string $email ): string {
		return substr( hash_hmac( 'sha256', 'rtpk-comment-unsub|' . strtolower( trim( $email ) ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Handle wp-login.php?action=rtpk-comment-unsub. A GET shows a button (mail
	 * scanners open links); a POST, from that button or the mail app's
	 * one-click unsubscribe, stops reply emails for every comment with that
	 * address.
	 */
	public function handle_unsubscribe(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- The HMAC key in the link is the authorisation.
		$cid = isset( $_REQUEST['c'] ) ? absint( wp_unslash( $_REQUEST['c'] ) ) : 0;
		$key = isset( $_REQUEST['k'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['k'] ) ) : '';
		// phpcs:enable
		$comment = $cid > 0 ? get_comment( $cid ) : null;
		$email   = $comment instanceof \WP_Comment ? (string) $comment->comment_author_email : '';
		$valid   = '' !== $email && '' !== $key && hash_equals( self::unsubscribe_key( $email ), $key );
		$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		nocache_headers();
		if ( ! $valid ) {
			login_header( __( 'Reply emails', 'riviantrackr-passkeys' ), '', new \WP_Error( 'rtpk_unsub', esc_html__( 'This link doesn’t work. It may have been copied only in part.', 'riviantrackr-passkeys' ) ) );
			login_footer();
			exit;
		}

		if ( 'POST' === $method ) {
			self::unsubscribe( $email );
			login_header( __( 'Reply emails', 'riviantrackr-passkeys' ), '<p class="message">' . esc_html__( 'Done. You won’t get reply emails at this address any more. Tick the box again on a new comment to turn them back on for it.', 'riviantrackr-passkeys' ) . '</p>' );
			echo '<p id="nav"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the site', 'riviantrackr-passkeys' ) . '</a></p>';
			login_footer();
			exit;
		}

		login_header( __( 'Reply emails', 'riviantrackr-passkeys' ), '<p class="message">' . esc_html__( 'Stop emails when someone replies to your comments?', 'riviantrackr-passkeys' ) . '</p>' );
		echo '<form method="post" action="' . esc_url( self::unsubscribe_url( $cid, $email ) ) . '"><p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Stop reply emails', 'riviantrackr-passkeys' ) . '</button></p></form>';
		login_footer();
		exit;
	}

	/**
	 * Turn reply emails off for every comment with this address.
	 *
	 * @return int Comments changed.
	 */
	public static function unsubscribe( string $email ): int {
		$ids = get_comments(
			[
				'author_email' => $email,
				'meta_key'     => self::NOTIFY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small set, on a rare request.
				'fields'       => 'ids',
				'status'       => 'all',
				'number'       => 0,
			]
		);
		foreach ( (array) $ids as $id ) {
			delete_comment_meta( (int) $id, self::NOTIFY_META );
		}
		// A member who stops them from an email has them off in My account too.
		$user = get_user_by( 'email', $email );
		if ( $user instanceof \WP_User ) {
			update_user_meta( $user->ID, Notifications::REPLY_META, '0' );
		}
		return count( (array) $ids );
	}
}
