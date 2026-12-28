<?php
declare(strict_types=1);

namespace RivianTrackr\Passkeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The email that asks a member to review the tires on a Rivian they added to
 * their garage a day ago.
 *
 * Adding a vehicle queues it and sets one event 24 hours out; adding another
 * before then moves the event, so a member who fills a garage in one sitting
 * gets one email. When the event runs, vehicles that were removed and tires
 * the member already reviewed drop out, and with nothing left there is no
 * email. Each vehicle, and each model and tire size, is asked about once.
 *
 * The garage knows the wheel and the tire size, not the tire. A Rivian wheel
 * gets the Tire Guide's factory tire in that size as the likely one; any
 * other wheel gets a link to look the tire up.
 *
 * `queue_existing()` asks the members whose garage was there before the email
 * was, once, spread over several minutes. Run it by hand (wp eval).
 *
 * Off until `tire_review_email` is turned on under Settings → Passkeys.
 */
final class TireReviewEmail {

	public const EVENT = 'riviantrackr_passkeys_tire_review_email';
	public const DELAY = DAY_IN_SECONDS;

	/** User meta: [ 'waiting' => vehicle ids, 'asked' => vehicle ids and "model|size" keys ]. */
	public const STATE_META = 'riviantrackr_passkeys_tire_review_ask';

	/** User meta: '0' when the member turned these emails off. */
	public const OPT_META = 'riviantrackr_passkeys_tire_review_emails';

	public const UNSUB_ACTION = 'rtpk-tire-review-unsub';

	public function __construct( private Settings $settings, private InviteService $invites, private BrandedEmails $emails ) {}

	public function register_hooks(): void {
		if ( ! $this->settings->sends_tire_review_email() ) {
			return;
		}
		add_action( Garage::ADDED, [ $this, 'on_added' ], 10, 2 );
		add_action( self::EVENT, [ $this, 'send' ] );
		add_action( 'login_form_' . self::UNSUB_ACTION, [ $this, 'handle_unsubscribe' ] );
		add_filter( Notifications::FILTER, [ $this, 'notification' ], 10, 2 );
	}

	// ---- queue -----------------------------------------------------------

	/**
	 * A vehicle was added: queue it, and (re)start the member's 24 hours.
	 */
	public function on_added( int $user_id, string $vehicle_id ): void {
		if ( ! self::is_on( $user_id ) ) {
			return;
		}
		$state              = self::state( $user_id );
		$state['waiting'][] = $vehicle_id;
		update_user_meta( $user_id, self::STATE_META, $state );
		wp_clear_scheduled_hook( self::EVENT, [ $user_id ] );
		wp_schedule_single_event( time() + self::DELAY, self::EVENT, [ $user_id ] );
	}

	/**
	 * The event: email the member about the vehicles still waiting.
	 */
	public function send( int $user_id ): bool {
		$user  = get_user_by( 'id', $user_id );
		$state = self::state( $user_id );
		if ( ! $user instanceof \WP_User || [] === $state['waiting'] ) {
			return false;
		}
		$waiting          = $state['waiting'];
		$state['waiting'] = [];

		$mail = null;
		if ( self::is_on( $user_id ) && is_email( $user->user_email ) && TireGuide::supports_reviews() ) {
			$vehicles = array_filter(
				Garage::for_user( $user_id )['vehicles'],
				static fn( array $v ): bool => in_array( $v['id'], $waiting, true )
			);
			$ask      = self::to_ask( array_values( $vehicles ), $state['asked'], TireGuide::reviewed_sizes( $user_id ) );
			if ( [] !== $ask ) {
				$mail           = $this->mail( $user, $ask );
				$state['asked'] = array_values( array_unique( array_merge( $state['asked'], ...array_map( [ self::class, 'keys' ], $ask ) ) ) );
			}
		}
		// Saved before sending, so a run that dies half way can't email twice.
		update_user_meta( $user_id, self::STATE_META, $state );
		return null !== $mail && $this->invites->deliver( $mail );
	}

	/**
	 * Queue every member with a garage who was never asked, ten a minute, by
	 * the same rules as send(). A vehicle added less than a day ago keeps its
	 * 24 hours. Members already waiting or asked are left alone, so running it
	 * again adds nobody twice.
	 *
	 * @param bool $dry   Only work out who would be queued.
	 * @param int  $start When to start sending (Unix time), 0 for now.
	 * @return array{queued:int[],skipped:array<string,int>} Member ids, and how many were skipped by reason.
	 */
	public static function queue_existing( bool $dry = true, int $start = 0 ): array {
		$start   = max( $start, time() );
		$queued  = [];
		$skipped = [
			'off'      => 0,
			'waiting'  => 0,
			'asked'    => 0,
			'reviewed' => 0,
		];
		$ids     = get_users(
			[
				'meta_key'     => Garage::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Run once, by hand.
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
				'orderby'      => 'ID',
			]
		);
		foreach ( array_map( 'intval', $ids ) as $user_id ) {
			$state    = self::state( $user_id );
			$vehicles = Garage::for_user( $user_id )['vehicles'];
			if ( ! self::is_on( $user_id ) ) {
				++$skipped['off'];
			} elseif ( [] !== $state['waiting'] ) {
				++$skipped['waiting'];
			} elseif ( [] !== $state['asked'] ) {
				++$skipped['asked'];
			} elseif ( [] === self::to_ask( $vehicles, [], TireGuide::reviewed_sizes( $user_id ) ) ) {
				++$skipped['reviewed'];
			} else {
				if ( ! $dry ) {
					$slot             = $start + MINUTE_IN_SECONDS * (int) floor( count( $queued ) / 10 );
					$state['waiting'] = array_column( $vehicles, 'id' );
					update_user_meta( $user_id, self::STATE_META, $state );
					wp_schedule_single_event( max( $slot, self::last_added( $user_id, $state['waiting'] ) + self::DELAY ), self::EVENT, [ $user_id ] );
				}
				$queued[] = $user_id;
			}
		}
		return [
			'queued'  => $queued,
			'skipped' => $skipped,
		];
	}

	/**
	 * When the newest of these vehicles was added, 0 when unknown.
	 *
	 * @param int      $user_id The member.
	 * @param string[] $ids     Vehicle ids.
	 */
	private static function last_added( int $user_id, array $ids ): int {
		$last = 0;
		foreach ( Garage::stored( $user_id )['vehicles'] as $vehicle ) {
			if ( in_array( $vehicle['id'], $ids, true ) && '' !== $vehicle['added'] ) {
				$last = max( $last, (int) strtotime( $vehicle['added'] . ' UTC' ) );
			}
		}
		return $last;
	}

	/**
	 * The vehicles to ask about, each with only the wheel sets that still need
	 * a review: not asked before, and no review yet by this member of a tire
	 * in that size. A vehicle saved without wheels is asked about only when
	 * the member has not reviewed any tire. Pure.
	 *
	 * @param array<int,array<string,mixed>> $vehicles Garage::describe() rows.
	 * @param string[]                       $asked    Vehicle ids and "model|size" keys.
	 * @param string[]                       $reviewed Tire sizes the member has reviewed.
	 * @return array<int,array<string,mixed>>
	 */
	public static function to_ask( array $vehicles, array $asked, array $reviewed ): array {
		$out = [];
		foreach ( $vehicles as $vehicle ) {
			if ( in_array( $vehicle['id'], $asked, true ) ) {
				continue;
			}
			if ( [] === $vehicle['wheels'] ) {
				if ( [] === $reviewed && ! in_array( $vehicle['model'] . '|', $asked, true ) ) {
					$out[] = $vehicle;
				}
				continue;
			}
			$vehicle['wheels'] = array_values(
				array_filter(
					$vehicle['wheels'],
					static fn( array $w ): bool => ! in_array( $w['size'], $reviewed, true ) && ! in_array( $vehicle['model'] . '|' . $w['size'], $asked, true )
				)
			);
			if ( [] !== $vehicle['wheels'] ) {
				$out[] = $vehicle;
			}
		}
		return $out;
	}

	/**
	 * What to remember once a vehicle was asked about. Pure.
	 *
	 * @param array<string,mixed> $vehicle A to_ask() row.
	 * @return string[]
	 */
	private static function keys( array $vehicle ): array {
		$sizes = [] !== $vehicle['wheels'] ? array_column( $vehicle['wheels'], 'size' ) : [ '' ];
		return array_merge( [ $vehicle['id'] ], array_map( static fn( string $size ): string => $vehicle['model'] . '|' . $size, $sizes ) );
	}

	/**
	 * @return array{waiting:string[],asked:string[]}
	 */
	private static function state( int $user_id ): array {
		$raw = get_user_meta( $user_id, self::STATE_META, true );
		$raw = is_array( $raw ) ? $raw : [];
		return [
			'waiting' => array_values( array_map( 'strval', (array) ( $raw['waiting'] ?? [] ) ) ),
			'asked'   => array_values( array_map( 'strval', (array) ( $raw['asked'] ?? [] ) ) ),
		];
	}

	// ---- the email -------------------------------------------------------

	/**
	 * The likely tires on these vehicles, one row per tire, and whether any
	 * wheel set is on a tire we can't guess.
	 *
	 * @param array<int,array<string,mixed>> $vehicles to_ask() rows.
	 * @return array{tires:array<string,array{tire:string,size:string,cars:string[],image:string,url:string,reviews:int}>,unknown:bool}
	 */
	private static function likely_tires( array $vehicles ): array {
		$tires   = [];
		$unknown = false;
		foreach ( $vehicles as $vehicle ) {
			$unknown = $unknown || [] === $vehicle['wheels'];
			foreach ( $vehicle['wheels'] as $wheel ) {
				$tire = $wheel['wheel_id'] > 0 && ! $wheel['third_party'] ? TireGuide::factory_tire( $wheel['size'] ) : null;
				if ( null === $tire ) {
					$unknown = true;
					continue;
				}
				$id             = $tire['tire_id'];
				$tires[ $id ] ??= [
					'tire'    => $tire['tire'],
					'size'    => $wheel['size'],
					'cars'    => [],
					'image'   => $tire['image'],
					'url'     => self::review_url( $id ),
					'reviews' => $tire['reviews'],
				];
				if ( ! in_array( $vehicle['model_label'], $tires[ $id ]['cars'], true ) ) {
					$tires[ $id ]['cars'][] = $vehicle['model_label'];
				}
			}
		}
		return [
			'tires'   => $tires,
			'unknown' => $unknown,
		];
	}

	/**
	 * The email for wp_mail().
	 *
	 * @param \WP_User                       $user     The member.
	 * @param array<int,array<string,mixed>> $vehicles to_ask() rows, at least one.
	 * @return array{to:string,subject:string,message:string,headers:string[]}
	 */
	public function mail( \WP_User $user, array $vehicles ): array {
		$found = self::likely_tires( $vehicles );
		$tires = array_values( $found['tires'] );
		$one   = 1 === count( $tires ) && ! $found['unknown'];
		$name  = '' !== $user->display_name ? $user->display_name : $user->user_login;
		$stop  = self::unsubscribe_url( $user );
		$new   = self::last_added( (int) $user->ID, array_column( $vehicles, 'id' ) ) > time() - 2 * DAY_IN_SECONDS;

		if ( 1 === count( $vehicles ) ) {
			$car = $vehicles[0]['model_label'];
			/* translators: %s: vehicle, like R1S */
			$subject = sprintf( __( 'How are the tires on your %s?', 'riviantrackr-passkeys' ), $car );
			$added   = $new
				/* translators: %s: vehicle, like R1S */
				? sprintf( __( 'You added your %s to your garage yesterday.', 'riviantrackr-passkeys' ), $car )
				/* translators: %s: vehicle, like R1S */
				: sprintf( __( 'Your %s is in your RivianTrackr garage.', 'riviantrackr-passkeys' ), $car );
		} else {
			$subject = __( 'How are the tires on your Rivians?', 'riviantrackr-passkeys' );
			$added   = $new
				? __( 'You just added your Rivians to your garage.', 'riviantrackr-passkeys' )
				: __( 'Your Rivians are in your RivianTrackr garage.', 'riviantrackr-passkeys' );
		}

		/* translators: 1: member's name, 2: "You added your R1S to your garage yesterday." */
		$intro = sprintf( __( "Hi %1\$s,\n\n%2\$s Got some miles on the tires? Tell other owners how they're holding up. It takes about 2 minutes.", 'riviantrackr-passkeys' ), $name, $added );
		if ( 1 === count( $tires ) ) {
			$intro .= "\n\n" . __( "If you're still on the factory tires, it's probably this one.", 'riviantrackr-passkeys' );
		} elseif ( [] !== $tires ) {
			$intro .= "\n\n" . __( "If you're still on the factory tires, it's probably one of these.", 'riviantrackr-passkeys' );
		}

		$text = $intro;
		foreach ( $tires as $tire ) {
			$text .= "\n\n" . $tire['tire'] . "\n" . self::detail( $tire ) . "\n" . self::review_line( $tire['reviews'] ) . ( $one ? '' : "\n" . $tire['url'] );
		}

		$account  = $this->settings->account_page_url();
		$rendered = $this->invites->render_branded(
			[
				'subject'       => $subject,
				'body'          => $text,
				'body_html'     => fn( array $c ): string => $this->invites->body_to_html( $intro, $c ) . self::tires_html( $tires, $c ),
				'link'          => $one ? $tires[0]['url'] : self::review_url(),
				'button'        => $one ? __( 'Review this tire', 'riviantrackr-passkeys' ) : __( 'Find your tire', 'riviantrackr-passkeys' ),
				'footnote'      => $one ? __( 'On something else?', 'riviantrackr-passkeys' ) : '',
				'footnote_link' => $one ? __( 'Find your tire', 'riviantrackr-passkeys' ) : '',
				'footnote_url'  => $one ? self::review_url() : '',
				'fallback'      => false,
				'footer'        => __( 'You get this once for each Rivian in your garage.', 'riviantrackr-passkeys' ),
				'manage'        => '' !== $account ? __( 'Email settings', 'riviantrackr-passkeys' ) : '',
				'manage_url'    => '' !== $account ? $account . '#notifications' : '',
				'unsubscribe'   => $stop,
			]
		);

		return [
			'to'      => $user->user_email,
			'subject' => $rendered['subject'],
			'message' => $rendered['html'],
			'headers' => array_merge(
				$this->emails->headers(),
				[
					'List-Unsubscribe: <' . $stop . '>',
					'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
				]
			),
		];
	}

	/**
	 * The tires as bordered rows: photo on a light plate, name, size, reviews.
	 *
	 * @param array<int,array<string,mixed>> $tires likely_tires() rows.
	 * @param array<string,string>           $c     The palette.
	 */
	private static function tires_html( array $tires, array $c ): string {
		$html = '';
		foreach ( $tires as $tire ) {
			$photo = '' !== $tire['image']
				? '<td width="88" valign="middle" style="width:88px;padding:12px 0 12px 12px;"><a href="' . esc_url( $tire['url'] ) . '" style="display:block;background:#ffffff;border-radius:8px;padding:6px;text-align:center;"><img src="' . esc_url( $tire['image'] ) . '" alt="" width="64" height="64" style="display:block;margin:0 auto;width:64px;height:64px;object-fit:contain;border:0;"></a></td>'
				: '';
			$html .= '<table role="presentation" class="rtpk-line" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;border:1px solid ' . $c['border'] . ';border-collapse:separate;border-radius:12px;"><tr>' . $photo
				. '<td valign="middle" style="padding:16px;">'
				. '<a href="' . esc_url( $tire['url'] ) . '" class="rtpk-h" style="font-size:15px;font-weight:600;line-height:1.4;color:' . $c['heading'] . ';text-decoration:none;">' . esc_html( $tire['tire'] ) . '</a>'
				. '<p class="rtpk-s" style="margin:2px 0 0;font-size:14px;line-height:1.5;color:' . $c['secondary'] . ';">' . esc_html( self::detail( $tire ) ) . '</p>'
				. '<p class="rtpk-s" style="margin:0;font-size:14px;line-height:1.5;color:' . $c['secondary'] . ';">' . esc_html( self::review_line( $tire['reviews'] ) ) . '</p>'
				. '</td></tr></table>';
		}
		return $html;
	}

	/**
	 * "275/50R22 on your R1S". Pure apart from translation.
	 *
	 * @param array<string,mixed> $tire A likely_tires() row.
	 */
	private static function detail( array $tire ): string {
		/* translators: 1: tire size, 2: vehicle or vehicles, like "R1T and R1S" */
		return sprintf( __( '%1$s on your %2$s', 'riviantrackr-passkeys' ), $tire['size'], implode( ' ' . __( 'and', 'riviantrackr-passkeys' ) . ' ', $tire['cars'] ) );
	}

	private static function review_line( int $count ): string {
		return 0 === $count
			? __( 'No reviews yet. Yours would be the first.', 'riviantrackr-passkeys' )
			/* translators: %s: number of reviews */
			: sprintf( _n( '%s review so far', '%s reviews so far', $count, 'riviantrackr-passkeys' ), number_format_i18n( $count ) );
	}

	/**
	 * The review page, with a tire picked when given, tagged so visits from
	 * this email can be told apart in Analytics.
	 */
	private static function review_url( string $tire_id = '' ): string {
		return add_query_arg(
			[
				'utm_source'   => 'garage',
				'utm_medium'   => 'email',
				'utm_campaign' => 'tire-review',
			],
			TireGuide::review_url( $tire_id )
		);
	}

	// ---- on and off ------------------------------------------------------

	/**
	 * On unless the member turned it off.
	 */
	public static function is_on( int $user_id ): bool {
		return '0' !== (string) get_user_meta( $user_id, self::OPT_META, true );
	}

	/**
	 * @return true
	 */
	public static function set( int $user_id, bool $on ) {
		update_user_meta( $user_id, self::OPT_META, $on ? '1' : '0' );
		return true;
	}

	/**
	 * The switch on the account page's Notifications tab.
	 *
	 * @param mixed    $items Filter value.
	 * @param \WP_User $user  The member.
	 * @return array<int,array<string,mixed>>
	 */
	public function notification( $items, $user ): array {
		$items = is_array( $items ) ? $items : [];
		if ( TireGuide::supports_reviews() ) {
			$items[] = [
				'id'    => 'tire_reviews',
				'label' => __( 'Tire review reminder', 'riviantrackr-passkeys' ),
				'desc'  => __( 'A day after you add a Rivian to your garage, asking how its tires are.', 'riviantrackr-passkeys' ),
				'on'    => self::is_on( (int) $user->ID ),
				'set'   => [ self::class, 'set' ],
				'order' => 40,
			];
		}
		return $items;
	}

	public static function unsubscribe_url( \WP_User $user ): string {
		return add_query_arg(
			[
				'action' => self::UNSUB_ACTION,
				'u'      => (int) $user->ID,
				'k'      => self::unsubscribe_key( $user ),
			],
			site_url( 'wp-login.php', 'login' )
		);
	}

	public static function unsubscribe_key( \WP_User $user ): string {
		return substr( hash_hmac( 'sha256', self::UNSUB_ACTION . '|' . $user->ID . '|' . strtolower( trim( $user->user_email ) ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Handle wp-login.php?action=rtpk-tire-review-unsub. A GET shows a button
	 * (mail scanners open links); a POST, from that button or the mail app's
	 * one-click unsubscribe, turns the emails off.
	 */
	public function handle_unsubscribe(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- The HMAC key in the link is the authorisation.
		$uid = isset( $_REQUEST['u'] ) ? absint( wp_unslash( $_REQUEST['u'] ) ) : 0;
		$key = isset( $_REQUEST['k'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['k'] ) ) : '';
		// phpcs:enable
		$user   = $uid > 0 ? get_user_by( 'id', $uid ) : false;
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$title  = __( 'Tire review reminder', 'riviantrackr-passkeys' );

		nocache_headers();
		if ( ! $user instanceof \WP_User || '' === $key || ! hash_equals( self::unsubscribe_key( $user ), $key ) ) {
			login_header( $title, '', new \WP_Error( 'rtpk_unsub', esc_html__( 'This link doesn’t work. It may have been copied only in part.', 'riviantrackr-passkeys' ) ) );
		} elseif ( 'POST' === $method ) {
			self::set( $uid, false );
			login_header( $title, '<p class="message">' . esc_html__( 'Done. We won’t email you about tire reviews any more. You can turn it back on under Notifications in My account.', 'riviantrackr-passkeys' ) . '</p>' );
			echo '<p id="nav"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the site', 'riviantrackr-passkeys' ) . '</a></p>';
		} else {
			login_header( $title, '<p class="message">' . esc_html__( 'Stop emails that ask about your tires?', 'riviantrackr-passkeys' ) . '</p>' );
			echo '<form method="post" action="' . esc_url( self::unsubscribe_url( $user ) ) . '"><p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Stop these emails', 'riviantrackr-passkeys' ) . '</button></p></form>';
		}
		login_footer();
		exit;
	}
}
