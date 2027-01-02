<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Notifications tab of the account page: one switch for each email the
 * site can send a member, plus the browser's news alerts.
 *
 * Other plugins add their emails through the
 * `riviantrackr_passkeys_notifications` filter. Each item is an array:
 *
 * - `id`     slug, unique
 * - `label`  short name ("RivianTrackr Weekly")
 * - `desc`   one line on when it is sent
 * - `on`     whether the member gets it now
 * - `set`    callable( int $user_id, bool $on ): true|\WP_Error
 * - `error`  optional: shown instead of the switch when `on` is unknown
 * - `order`  optional: lower comes first (default 50)
 *
 * An email with more than on and off ("Off, Daily, Weekly") passes these
 * instead of `on`:
 *
 * - `choices` array of value => [ `label`, `desc` ], in order; `desc` shows
 *             while that choice is picked
 * - `value`   the member's current choice (an unknown one reads as the first)
 * - `set`     callable( int $user_id, string $value ): true|\WP_Error
 *
 * Check `Notifications::CHOICES` before adding one: older versions of this
 * plugin would draw it as a switch.
 *
 * Switches and choices save as they change (REST POST account/notifications).
 */
final class Notifications {

	public const FILTER = 'riviantrackr_passkeys_notifications';

	/** Items may carry `choices` (1.20.0 and later). */
	public const CHOICES = true;

	/** User meta: '0' when the member turned comment reply emails off. */
	public const REPLY_META = 'riviantrackr_passkeys_reply_emails';

	/** User meta: '0' when the member turned emails about comments on their posts off. */
	public const AUTHOR_META = 'riviantrackr_passkeys_author_comment_emails';

	public function __construct( private Settings $settings ) {}

	public function register_hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		register_rest_route(
			RTPK_REST_NAMESPACE,
			'/account/notifications',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_set' ],
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => [
					'id'    => [
						'type'     => 'string',
						'required' => true,
					],
					'on'    => [
						'type' => 'boolean',
					],
					'value' => [
						'type' => 'string',
					],
				],
			]
		);
	}

	/**
	 * POST account/notifications {id, on}, or {id, value} for an item with choices.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_set( \WP_REST_Request $request ) {
		$user = wp_get_current_user();
		$id   = sanitize_key( (string) $request->get_param( 'id' ) );
		$item = $this->items( $user )[ $id ] ?? null;
		if ( null === $item ) {
			return new \WP_Error( 'rtpk_notify_unknown', __( 'That setting is not available.', 'riviantrackr-passkeys' ), [ 'status' => 404 ] );
		}
		$key = [] !== $item['choices'] ? 'value' : 'on';
		$raw = $request->get_param( $key );
		$new = 'value' === $key ? sanitize_key( (string) $raw ) : rest_sanitize_boolean( $raw );
		if ( null === $raw || ( 'value' === $key && ! isset( $item['choices'][ $new ] ) ) ) {
			return new \WP_Error( 'rtpk_notify_value', __( 'That choice is not available.', 'riviantrackr-passkeys' ), [ 'status' => 400 ] );
		}
		$done = call_user_func( $item['set'], (int) $user->ID, $new );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return rest_ensure_response(
			[
				'id' => $id,
				$key => $new,
			]
		);
	}

	/**
	 * Every notification for a member, in display order, keyed by id.
	 *
	 * @return array<string,array{id:string,label:string,desc:string,on:bool,choices:array<string,array{label:string,desc:string}>,value:string,error:string,set:callable}>
	 */
	public function items( \WP_User $user ): array {
		$items = [];
		if ( $this->settings->uses_comment_layout() ) {
			$items[] = [
				'id'    => 'comment_replies',
				'label' => __( 'Comment replies', 'riviantrackr-passkeys' ),
				'desc'  => __( 'When someone replies to a comment you left.', 'riviantrackr-passkeys' ),
				'on'    => self::replies_on( (int) $user->ID ),
				'set'   => [ self::class, 'set_replies' ],
				'order' => 30,
			];
		}
		// Moderators get WordPress's own notice, which has no switch here.
		if ( get_option( 'comments_notify' ) && ! user_can( $user, 'moderate_comments' ) ) {
			$items[] = [
				'id'    => 'author_comments',
				'label' => __( 'Comments on your posts', 'riviantrackr-passkeys' ),
				'desc'  => __( 'When someone comments on a request or article you posted.', 'riviantrackr-passkeys' ),
				'on'    => self::author_comments_on( (int) $user->ID ),
				'set'   => [ self::class, 'set_author_comments' ],
				'order' => 30,
			];
		}
		/**
		 * Filter the emails listed on the account page's Notifications tab.
		 *
		 * @param array<int,array<string,mixed>> $items See the class comment.
		 * @param \WP_User                       $user  The member.
		 */
		return self::normalize( apply_filters( 'riviantrackr_passkeys_notifications', $items, $user ) );
	}

	/**
	 * Drop malformed items and duplicate ids, then sort by `order` (stable).
	 * Pure.
	 *
	 * @param mixed $items Filter output.
	 * @return array<string,array{id:string,label:string,desc:string,on:bool,choices:array<string,array{label:string,desc:string}>,value:string,error:string,set:callable}>
	 */
	public static function normalize( $items ): array {
		$out = [];
		$pos = 0;
		foreach ( is_array( $items ) ? $items : [] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$id    = sanitize_key( (string) ( $item['id'] ?? '' ) );
			$label = trim( (string) ( $item['label'] ?? '' ) );
			if ( '' === $id || '' === $label || isset( $out[ $id ] ) || ! is_callable( $item['set'] ?? null ) ) {
				continue;
			}
			$choices = self::choices( $item['choices'] ?? [] );
			$value   = sanitize_key( (string) ( $item['value'] ?? '' ) );
			if ( [] !== $choices && ! isset( $choices[ $value ] ) ) {
				$value = (string) array_key_first( $choices );
			}
			$out[ $id ] = [
				'id'      => $id,
				'label'   => $label,
				'desc'    => [] !== $choices ? $choices[ $value ]['desc'] : trim( (string) ( $item['desc'] ?? '' ) ),
				'on'      => ! empty( $item['on'] ),
				'choices' => $choices,
				'value'   => [] !== $choices ? $value : '',
				'error'   => trim( (string) ( $item['error'] ?? '' ) ),
				'set'     => $item['set'],
				'order'   => (int) ( $item['order'] ?? 50 ),
				'pos'     => $pos++,
			];
		}
		uasort( $out, static fn( array $a, array $b ): int => [ $a['order'], $a['pos'] ] <=> [ $b['order'], $b['pos'] ] );
		foreach ( $out as &$item ) {
			unset( $item['order'], $item['pos'] );
		}
		return $out;
	}

	/**
	 * Clean choices: known shape, slug keys, at least two. Pure.
	 *
	 * @param mixed $choices Filter output.
	 * @return array<string,array{label:string,desc:string}>
	 */
	private static function choices( $choices ): array {
		$out = [];
		foreach ( is_array( $choices ) ? $choices : [] as $key => $choice ) {
			$key   = sanitize_key( (string) $key );
			$label = is_array( $choice ) ? trim( (string) ( $choice['label'] ?? '' ) ) : '';
			if ( '' !== $key && '' !== $label ) {
				$out[ $key ] = [
					'label' => $label,
					'desc'  => trim( (string) ( $choice['desc'] ?? '' ) ),
				];
			}
		}
		return count( $out ) > 1 ? $out : [];
	}

	/**
	 * Comment reply emails are on unless the member turned them off. On
	 * means "Email me when someone replies" starts ticked on their comments.
	 */
	public static function replies_on( int $user_id ): bool {
		return '0' !== (string) get_user_meta( $user_id, self::REPLY_META, true );
	}

	/** Emails about comments on a member's own posts are on unless they turned them off. */
	public static function author_comments_on( int $user_id ): bool {
		return '0' !== (string) get_user_meta( $user_id, self::AUTHOR_META, true );
	}

	/** @return true */
	public static function set_author_comments( int $user_id, bool $on ) {
		update_user_meta( $user_id, self::AUTHOR_META, $on ? '1' : '0' );
		return true;
	}

	/**
	 * Turning replies off also stops them for comments already left.
	 *
	 * @return true
	 */
	public static function set_replies( int $user_id, bool $on ) {
		update_user_meta( $user_id, self::REPLY_META, $on ? '1' : '0' );
		if ( ! $on ) {
			$user = get_user_by( 'id', $user_id );
			if ( $user instanceof \WP_User && '' !== $user->user_email ) {
				Comments::unsubscribe( $user->user_email );
			}
		}
		return true;
	}

	/**
	 * The tab body.
	 */
	public function render( \WP_User $user ): string {
		$items = $this->items( $user );
		ob_start();
		?>
		<h3 class="rtpk-account__title"><?php esc_html_e( 'Notifications', 'riviantrackr-passkeys' ); ?></h3>
		<p class="rtpk-account__desc"><?php esc_html_e( 'What RivianTrackr sends you, all in one place. Changes save as you go.', 'riviantrackr-passkeys' ); ?></p>

		<?php if ( [] !== $items ) : ?>
		<div class="rtpk-account__block rtpk-account__card rtpk-notify">
			<h4 class="rtpk-account__subtitle"><?php esc_html_e( 'Email', 'riviantrackr-passkeys' ); ?></h4>
			<p class="rtpk-account__desc">
				<?php
				/* translators: %s: email address */
				printf( esc_html__( 'Sent to %s', 'riviantrackr-passkeys' ), esc_html( $user->user_email ) );
				?>
			</p>
			<ul class="rtpk-notify__list">
				<?php foreach ( $items as $item ) : ?>
					<?php $desc_id = 'rtpk-notify-' . $item['id'] . '-desc'; ?>
					<li class="rtpk-notify__row<?php echo [] !== $item['choices'] ? ' rtpk-notify__row--choice' : ''; ?>">
						<div class="rtpk-notify__text">
							<p class="rtpk-notify__label" id="rtpk-notify-<?php echo esc_attr( $item['id'] ); ?>-label"><?php echo esc_html( $item['label'] ); ?></p>
							<?php if ( '' !== $item['desc'] ) : ?>
								<p class="rtpk-notify__desc" id="<?php echo esc_attr( $desc_id ); ?>"><?php echo esc_html( $item['desc'] ); ?></p>
							<?php endif; ?>
							<?php if ( '' !== $item['error'] ) : ?>
								<p class="rtpk-notify__desc rtpk-notify__error"><?php echo esc_html( $item['error'] ); ?></p>
							<?php endif; ?>
						</div>
						<?php if ( '' === $item['error'] && [] !== $item['choices'] ) : ?>
							<div class="rtpk-choice" role="group" data-rtpk-notify-choice="<?php echo esc_attr( $item['id'] ); ?>" aria-labelledby="rtpk-notify-<?php echo esc_attr( $item['id'] ); ?>-label"<?php echo '' !== $item['desc'] ? ' aria-describedby="' . esc_attr( $desc_id ) . '"' : ''; ?>>
								<?php foreach ( $item['choices'] as $value => $choice ) : ?>
									<button type="button" value="<?php echo esc_attr( (string) $value ); ?>" data-desc="<?php echo esc_attr( $choice['desc'] ); ?>" aria-pressed="<?php echo $item['value'] === (string) $value ? 'true' : 'false'; ?>"><?php echo esc_html( $choice['label'] ); ?></button>
								<?php endforeach; ?>
							</div>
						<?php elseif ( '' === $item['error'] ) : ?>
							<label class="rtpk-switch">
								<input type="checkbox" role="switch" data-rtpk-notify="<?php echo esc_attr( $item['id'] ); ?>" aria-labelledby="rtpk-notify-<?php echo esc_attr( $item['id'] ); ?>-label"<?php echo '' !== $item['desc'] ? ' aria-describedby="' . esc_attr( $desc_id ) . '"' : ''; ?><?php checked( $item['on'] ); ?>>
								<span class="rtpk-switch__track" aria-hidden="true"></span>
							</label>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php endif; ?>

		<?php // The site's news alerts script (rt-color-modes mu-plugin) shows this card, fills the button and hides it where web push can't work. ?>
		<div class="rtpk-account__block rtpk-account__card rtpk-notify" data-rt-alerts hidden>
			<h4 class="rtpk-account__subtitle"><?php esc_html_e( 'On this device', 'riviantrackr-passkeys' ); ?></h4>
			<p class="rtpk-account__desc"><?php esc_html_e( 'Set on each phone or computer you use.', 'riviantrackr-passkeys' ); ?></p>
			<ul class="rtpk-notify__list">
				<li class="rtpk-notify__row">
					<div class="rtpk-notify__text">
						<p class="rtpk-notify__label"><?php esc_html_e( 'News alerts', 'riviantrackr-passkeys' ); ?></p>
						<p class="rtpk-notify__desc"><?php esc_html_e( 'A push alert when we post Rivian news.', 'riviantrackr-passkeys' ); ?></p>
						<p class="rt-alerts-tip rtpk-notify__desc" hidden></p>
					</div>
					<button type="button" class="rtpk-btn rtpk-btn--secondary rtpk-notify__alerts"><?php esc_html_e( 'Turn on', 'riviantrackr-passkeys' ); ?></button>
				</li>
			</ul>
		</div>

		<p class="rtpk-account__help rtpk-notify__note"><?php esc_html_e( 'Sign-in links, password resets and email change confirmations always come through.', 'riviantrackr-passkeys' ); ?></p>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * "Email updates are on. Manage emails" for a feature tab, linking to
	 * this tab. Pure apart from translation.
	 *
	 * @param string $what Plural noun phrase, sentence case ("Email updates").
	 * @param bool   $on   Current state.
	 */
	public static function manage_line( string $what, bool $on ): string {
		$state = $on
			/* translators: %s: what is on, like "Reply emails" */
			? sprintf( __( '%s are on.', 'riviantrackr-passkeys' ), $what )
			/* translators: %s: what is off, like "Reply emails" */
			: sprintf( __( '%s are off.', 'riviantrackr-passkeys' ), $what );
		return '<p class="rtpk-notify__link">' . esc_html( $state ) . ' <a href="#notifications">' . esc_html__( 'Manage emails', 'riviantrackr-passkeys' ) . '</a></p>';
	}
}
