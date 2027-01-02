<?php
/**
 * Waitlist rules for RSVPs and tickets.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

/**
 * Joins, leaves, and fills from the queue whenever seats are released.
 *
 * - RSVP (free): the next person who fits is promoted straight to "going".
 * - Tickets: seats are held for the next person, who gets a claim link valid
 *   for a set number of hours; unclaimed holds pass down the queue.
 *
 * First come, first served: an entry that needs more seats than are free
 * keeps its place while smaller entries behind it are served. Every entry
 * changes state through a conditional UPDATE and seats are taken with the
 * same atomic reserve as checkout, so concurrent releases can't promote
 * anyone twice or overfill an event.
 */
final class WaitlistService {

	public const CRON_HOOK = 'feriae_waitlist_sweep';
	public const RATE      = 10;  // Joins per IP per window, as for RSVPs.
	public const RATE_SPAN = 600; // Window, seconds.

	private static bool $registered = false;

	/** @var array<int, true> Ticket types being processed (re-entrancy guard). */
	private static array $processing = array();

	public function __construct(
		private Waitlist $waitlist = new Waitlist(),
		private TicketTypes $types = new TicketTypes(),
		private Attendees $attendees = new Attendees(),
		private WaitlistMailer $mailer = new WaitlistMailer(),
	) {}

	/**
	 * Hooks the queue to seat releases and schedules the offer sweep. Safe to
	 * call from several modules.
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		WaitlistController::register();
		add_action( 'feriae/seats_released', array( self::class, 'on_seats_released' ) );
		add_action( 'init', array( self::class, 'schedule_cron' ) );
		add_action(
			self::CRON_HOOK,
			static function (): void {
				( new self() )->expire_offers();
			}
		);
	}

	/**
	 * Runs on init: the schedule's name is translated, and WordPress asks for
	 * every schedule when an event is added, so an earlier call would load
	 * translations too soon.
	 */
	public static function schedule_cron(): void {
		add_filter( 'cron_schedules', array( self::class, 'cron_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'feriae_five_minutes', self::CRON_HOOK );
		}
	}

	/**
	 * @param array<string, array<string, int|string>> $schedules Cron schedules.
	 * @return array<string, array<string, int|string>>
	 */
	public static function cron_schedule( array $schedules ): array {
		$schedules['feriae_five_minutes'] ??= array(
			'interval' => 300,
			'display'  => __( 'Every five minutes', 'feriae' ),
		);
		return $schedules;
	}

	public static function on_seats_released( int $ticket_type_id ): void {
		( new self() )->process( $ticket_type_id );
	}

	public static function enabled( TicketType $type ): bool {
		return 'active' === $type->status && (bool) $type->setting( 'waitlist', false );
	}

	/**
	 * Why a ticket type's waitlist is closed, or null while it's open: the
	 * same rules as booking it (an RSVP's deadline, or when its date starts;
	 * a ticket's sale end), and closed once its date is cancelled or
	 * postponed or the event is no longer published. A closed waitlist takes
	 * nobody new, and nobody is promoted or offered seats from it.
	 */
	public static function closed_reason( TicketType $type ): ?string {
		if ( 'publish' !== get_post_status( $type->event_id ) ) {
			return 'disabled';
		}
		if ( 'rsvp' === $type->kind ) {
			return ( new \Feriae\Modules\Rsvp\Service() )->closed_reason( $type->event_id, $type );
		}
		$state = ( new \Feriae\Modules\Tickets\Checkout() )->sale_state( $type );
		return 'sold_out' === $state ? null : $state;
	}

	/**
	 * What a join is told, whether it added someone or the address was
	 * already on the list (that's only said in the email to the address).
	 */
	public static function joined_text(): string {
		return __( 'You’re on the waitlist. Check your email for the details.', 'feriae' );
	}

	public static function offer_hours(): int {
		return max( 1, min( 168, (int) ( feriae()->settings()->get( 'waitlist_offer_hours' ) ?: 24 ) ) );
	}

	/**
	 * Adds someone to the queue. $input: name, email, quantity, ip, and for
	 * RSVPs attendees (each person's details and answers, as the RSVP form
	 * sends them). RSVP entries are promoted without anyone filling in a form,
	 * so their answers are checked and kept now; ticket offers are claimed
	 * through checkout, which asks the questions then.
	 *
	 * @param array<string, mixed> $input Raw input.
	 */
	public function join( TicketType $type, array $input ): WaitlistResult {
		if ( ! self::enabled( $type ) ) {
			return WaitlistResult::error( 'disabled', __( 'There’s no waitlist for this.', 'feriae' ) );
		}
		if ( self::closed_reason( $type ) ) {
			return WaitlistResult::error( 'closed', __( 'The waitlist for this is closed.', 'feriae' ) );
		}
		$name     = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		$email    = sanitize_email( (string) ( $input['email'] ?? '' ) );
		$quantity = max( 1, (int) ( $input['quantity'] ?? 1 ) );
		$max      = (int) ( 'rsvp' === $type->kind ? $type->setting( 'max_per_response', 1 ) : $type->setting( 'max_per_order', 10 ) );

		if ( '' === $name || mb_strlen( $name ) > 200 ) {
			return WaitlistResult::error( 'invalid', __( 'Please enter your name.', 'feriae' ) );
		}
		if ( ! is_email( $email ) ) {
			return WaitlistResult::error( 'invalid', __( 'Please enter a valid email address.', 'feriae' ) );
		}
		if ( $quantity > $max ) {
			/* translators: %d: maximum people */
			return WaitlistResult::error( 'invalid', sprintf( _n( 'You can join for up to %d person.', 'You can join for up to %d people.', $max, 'feriae' ), $max ) );
		}
		$ip_hash = Guard::hash_ip( (string) ( $input['ip'] ?? '' ) );
		// Entries this IP created, plus its attempts that created none. Checked
		// before the room check below, so it can't be used to count seats.
		if ( $this->waitlist->count_recent_by_ip( $ip_hash, self::RATE_SPAN ) + Guard::attempts( 'waitlist', $ip_hash ) >= self::RATE ) {
			return WaitlistResult::error( 'rate_limited', __( 'Too many requests from your connection. Please try again later.', 'feriae' ) );
		}
		if ( self::has_room( $type, $quantity ) ) {
			Guard::note_attempt( 'waitlist', $ip_hash, self::RATE_SPAN );
			return WaitlistResult::error( 'available', __( 'There’s room now, so you can book directly.', 'feriae' ) );
		}
		$people = array();
		if ( 'rsvp' === $type->kind && Fields::asks( $type ) ) {
			$answers = Fields::people(
				$type,
				$input['attendees'] ?? array(),
				$quantity,
				array(
					'name'  => $name,
					'email' => $email,
				),
				true
			);
			if ( $answers['error'] ) {
				return WaitlistResult::error( 'fields', $answers['error'] );
			}
			$people = $answers['people'];
		}

		// Same privacy rule as RSVP: never let someone else change an existing entry.
		$existing = $this->waitlist->active_for_email( $type->id, $email );
		if ( $existing ) {
			Guard::note_attempt( 'waitlist', $ip_hash, self::RATE_SPAN );
			// Resend at most once per window, keeping the owner's current link otherwise.
			if ( Guard::resend_allowed( 'waitlist:' . $existing->id ) && Guard::take_mail_budget() ) {
				$token = Guard::new_token();
				$this->set_token( $existing->id, $token );
				$this->mailer->manage( $existing, $token );
			}
			// Reply as a new join would, so the form can't be used to find
			// out who is on the list.
			return WaitlistResult::ok( 'waitlisted', self::joined_text() );
		}

		// Joining emails an address nobody has confirmed yet.
		if ( ! Guard::take_mail_budget() ) {
			return WaitlistResult::error( 'mail_busy', Guard::mail_budget_text() );
		}
		$token = Guard::new_token();
		$entry = $this->waitlist->add(
			array(
				'ticket_type_id' => $type->id,
				'event_id'       => $type->event_id,
				'name'           => $name,
				'email'          => $email,
				'quantity'       => $quantity,
				'token_hash'     => Guard::hash_token( $token ),
				'ip_hash'        => $ip_hash,
				'people'         => $people ? (string) wp_json_encode( $people ) : null,
			)
		);
		$position = $this->waitlist->position( $entry );
		$this->mailer->joined( $entry, $position, $token );

		/**
		 * Fires when someone joins a waitlist.
		 *
		 * @param WaitlistEntry $entry Entry.
		 */
		do_action( 'feriae/waitlist/joined', $entry );

		// The place in line is in the email only (see the reply above).
		return WaitlistResult::ok( 'waitlisted', self::joined_text(), $entry, $token, $position );
	}

	/**
	 * Leaves the queue (or gives up a held offer, which passes it on).
	 */
	public function leave( string $token ): WaitlistResult {
		$entry = $this->waitlist->by_token( $token );
		if ( ! $entry || ! $this->drop( $entry ) ) {
			return WaitlistResult::error( 'invalid', __( 'That link is no longer valid.', 'feriae' ) );
		}
		return WaitlistResult::ok( 'left', __( 'You’ve left the waitlist.', 'feriae' ) );
	}

	/**
	 * Organiser removed someone from the waitlist.
	 */
	public function remove( WaitlistEntry $entry ): bool {
		return $this->drop( $entry );
	}

	/**
	 * Takes an entry off the list. Releases held seats only when this call is
	 * the one that moved it from OFFERED, so an offer made between reading the
	 * entry and leaving can't strand its seats.
	 */
	private function drop( WaitlistEntry $entry ): bool {
		if ( $this->waitlist->transition( $entry->id, array( WaitlistEntry::OFFERED ), WaitlistEntry::LEFT ) ) {
			$this->types->release( $entry->ticket_type_id, $entry->quantity );
			return true;
		}
		return $this->waitlist->transition( $entry->id, array( WaitlistEntry::WAITING ), WaitlistEntry::LEFT );
	}

	/**
	 * Fills free seats from the front of the queue.
	 *
	 * @return int Entries promoted or offered.
	 */
	public function process( int $ticket_type_id ): int {
		if ( isset( self::$processing[ $ticket_type_id ] ) ) {
			return 0;
		}
		self::$processing[ $ticket_type_id ] = true;
		$filled                              = 0;
		try {
			$type = $this->types->get( $ticket_type_id );
			if ( ! $type || ! self::enabled( $type ) || self::closed_reason( $type ) ) {
				return 0; // Entries keep their place; nobody gets seats for a closed date.
			}
			foreach ( $this->waitlist->queue( $ticket_type_id ) as $entry ) {
				$type      = $this->types->get( $ticket_type_id );
				$remaining = $type->remaining();
				if ( null !== $remaining && $remaining <= 0 ) {
					break;
				}
				if ( null !== $remaining && $entry->quantity > $remaining ) {
					continue; // Keeps its place; smaller entries behind it can fit.
				}
				$filled += (int) ( 'rsvp' === $type->kind ? $this->promote( $type, $entry ) : $this->offer( $entry ) );
			}
		} finally {
			unset( self::$processing[ $ticket_type_id ] );
		}
		return $filled;
	}

	/**
	 * RSVP: move straight to "going", with the details and answers given when
	 * joining, and send the usual confirmation link.
	 */
	private function promote( TicketType $type, WaitlistEntry $entry ): bool {
		if ( ! $this->waitlist->transition( $entry->id, array( WaitlistEntry::WAITING ), WaitlistEntry::CLAIMED ) ) {
			return false;
		}
		if ( ! $this->types->reserve( $type->id, $entry->quantity ) ) {
			$this->waitlist->transition( $entry->id, array( WaitlistEntry::CLAIMED ), WaitlistEntry::WAITING, array( 'people' => $entry->people ? (string) wp_json_encode( $entry->people ) : null ) );
			return false;
		}
		$token = Guard::new_token();
		$this->attendees->create_group(
			array(
				'name'           => $entry->name,
				'email'          => $entry->email,
				'status'         => Attendee::GOING,
				'ticket_type_id' => $type->id,
				'event_id'       => $type->event_id,
				'token_hash'     => Attendees::hash_token( $token ),
			),
			$entry->quantity,
			$entry->uuid,
			false,
			$entry->people
		);
		$this->mailer->promoted( $entry, $token );

		/**
		 * Fires when a waitlisted RSVP is promoted to going.
		 *
		 * @param WaitlistEntry $entry Entry.
		 */
		do_action( 'feriae/waitlist/promoted', $entry );
		return true;
	}

	/**
	 * Tickets: hold the seats and send a time-limited claim link.
	 */
	private function offer( WaitlistEntry $entry ): bool {
		$expires = gmdate( 'Y-m-d H:i:s', time() + self::offer_hours() * HOUR_IN_SECONDS );
		if ( ! $this->waitlist->transition( $entry->id, array( WaitlistEntry::WAITING ), WaitlistEntry::OFFERED, array( 'offer_expires_utc' => $expires ) ) ) {
			return false;
		}
		if ( ! $this->types->reserve( $entry->ticket_type_id, $entry->quantity ) ) {
			$this->waitlist->transition( $entry->id, array( WaitlistEntry::OFFERED ), WaitlistEntry::WAITING, array( 'offer_expires_utc' => null ) );
			return false;
		}
		$token = Guard::new_token();
		$this->set_token( $entry->id, $token );
		$this->mailer->offered( $this->waitlist->get( $entry->id ), $token );

		/**
		 * Fires when waitlisted ticket buyers are offered held seats.
		 *
		 * @param WaitlistEntry $entry Entry.
		 */
		do_action( 'feriae/waitlist/offered', $this->waitlist->get( $entry->id ) );
		return true;
	}

	/**
	 * A live ticket offer behind a claim link, or null.
	 */
	public function offer_for_token( string $token ): ?WaitlistEntry {
		$entry = $this->waitlist->by_token( $token );
		return $entry && $entry->offer_is_live() ? $entry : null;
	}

	/**
	 * The offer was turned into an order: the held seats now belong to it.
	 */
	public function mark_claimed( WaitlistEntry $entry, int $order_id ): bool {
		return $this->waitlist->transition( $entry->id, array( WaitlistEntry::OFFERED ), WaitlistEntry::CLAIMED, array( 'order_id' => $order_id, 'offer_expires_utc' => null ) );
	}

	/**
	 * Records the order on an entry already claimed (checkout claims first,
	 * then creates the order).
	 */
	public function attach_order( WaitlistEntry $entry, int $order_id ): void {
		$this->waitlist->transition( $entry->id, array( WaitlistEntry::CLAIMED ), WaitlistEntry::CLAIMED, array( 'order_id' => $order_id ) );
	}

	/**
	 * Expires unclaimed offers and passes their seats down the queue.
	 */
	public function expire_offers( int $limit = 100 ): int {
		$count = 0;
		foreach ( $this->waitlist->expired_offer_ids( $limit ) as $id ) {
			$entry = $this->waitlist->get( $id );
			if ( $entry && $this->waitlist->transition( $id, array( WaitlistEntry::OFFERED ), WaitlistEntry::EXPIRED ) ) {
				$this->types->release( $entry->ticket_type_id, $entry->quantity );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Whether there's room to book instead of waiting. For an RSVP that hides
	 * its count, any seat left counts as room: answering per quantity would
	 * let anyone find the exact number of seats left, and so the count.
	 */
	private static function has_room( TicketType $type, int $quantity ): bool {
		$remaining = $type->remaining();
		if ( null === $remaining ) {
			return true;
		}
		$hidden = 'rsvp' === $type->kind && ! $type->setting( 'show_count', true );
		return $remaining >= ( $hidden ? 1 : $quantity );
	}

	public function waiting_count( int $ticket_type_id ): int {
		return $this->waitlist->waiting_count( $ticket_type_id );
	}

	/**
	 * Gives an entry a new private link and keeps the one before it working,
	 * so a link sent again (to whoever submitted that address) can't break
	 * the one in its owner's inbox.
	 */
	private function set_token( int $entry_id, string $token ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET prev_token_hash = token_hash, token_hash = %s WHERE id = %d', Schema::waitlist(), Guard::hash_token( $token ), $entry_id ) );
	}
}
