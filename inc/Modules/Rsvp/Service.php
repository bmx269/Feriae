<?php
/**
 * RSVP business rules.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Rsvp;

use Feriae\Attendance\Attendee;
use Feriae\Attendance\Attendees;
use Feriae\Attendance\Fields;
use Feriae\Attendance\TicketType;
use Feriae\Attendance\TicketTypes;
use Feriae\Content\Event;
use Feriae\Content\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Turns event RSVP settings into a ticket type, and handles responses.
 *
 * Every entry point (REST, the no-JS form, abilities, tests) goes through
 * respond() and cancel(), so validation, spam checks, and seat accounting
 * live in one place.
 */
final class Service {

	public const META_KEY  = '_feriae_rsvp';
	public const TYPE_KEY  = 'rsvp';
	public const RATE      = 10;  // Responses per IP per window.
	public const RATE_SPAN = 600; // Window, seconds.

	public function __construct(
		private TicketTypes $types = new TicketTypes(),
		private Attendees $attendees = new Attendees(),
		private ?Mailer $mailer = null,
	) {
		$this->mailer ??= new Mailer();
	}

	/**
	 * Defaults for the _feriae_rsvp meta object.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'          => false,
			'capacity'         => 0,     // 0 = unlimited.
			'max_per_response' => 2,     // Respondent plus guests.
			'deadline'         => '',    // Local "Y-m-d H:i:s"; empty = when the event starts.
			'allow_not_going'  => true,
			'show_count'       => true,
			'waitlist'         => false, // When full, let people queue for a spot.
			'attendee_details' => 'none',  // Each guest's own name and email: none, optional, required.
			'fields'           => array(), // Questions for each person; see Attendance\Fields.
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function config( int $event_id ): array {
		$stored = get_post_meta( $event_id, self::META_KEY, true );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Mirrors the event's RSVP settings into its ticket type row.
	 */
	public function sync( int $event_id ): void {
		$event = Event::get( $event_id );
		if ( ! $event ) {
			return;
		}
		$config = self::config( $event_id );
		if ( ! $config['enabled'] ) {
			if ( $this->types->find( $event_id, self::TYPE_KEY ) ) {
				// Keep the row (and its attendees); just stop accepting responses.
				$this->types->set_status( $event_id, self::TYPE_KEY, 'archived' );
			}
			return;
		}

		$deadline = null;
		if ( '' !== (string) $config['deadline'] ) {
			$local = \DateTimeImmutable::createFromFormat( Meta::DATETIME_FORMAT, Meta::sanitize_datetime( $config['deadline'] ), $event->timezone() );
			if ( $local ) {
				$deadline = $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( Meta::DATETIME_FORMAT );
			}
		}

		$this->types->upsert(
			$event_id,
			self::TYPE_KEY,
			array(
				'kind'         => 'rsvp',
				'name'         => __( 'RSVP', 'feriae' ),
				'capacity'     => (int) $config['capacity'] > 0 ? (int) $config['capacity'] : null,
				'sale_end_utc' => $deadline,
				'status'       => 'active',
				'settings'     => array(
					'max_per_response' => max( 1, min( 20, (int) $config['max_per_response'] ) ),
					'allow_not_going'  => (bool) $config['allow_not_going'],
					'show_count'       => (bool) $config['show_count'],
					'waitlist'         => (bool) $config['waitlist'],
					'attendee_details' => \Feriae\Attendance\Fields::sanitize_details( $config['attendee_details'] ),
					'fields'           => \Feriae\Attendance\Fields::sanitize( $config['fields'] ),
				),
			)
		);
	}

	/**
	 * The RSVP type for one date of the event (0 is the event's own date), or
	 * null when RSVPs are off or the event has no such date. Each date of a
	 * repeating event has its own row, created on first use, so only dates
	 * that are really on the schedule may create one.
	 */
	public function ticket_type( int $event_id, int $sequence = 0 ): ?TicketType {
		$type = $this->types->find( $event_id, self::TYPE_KEY );
		if ( ! $type || 'active' !== $type->status ) {
			return null;
		}
		if ( 0 === $sequence ) {
			return $type;
		}
		return feriae()->occurrences()->by_sequence( $event_id, $sequence ) ? $this->types->for_date( $type, $sequence ) : null;
	}

	/**
	 * Why RSVPs are closed for the type's date, or null when open.
	 */
	public function closed_reason( int $event_id, ?TicketType $type = null ): ?string {
		$type     ??= $this->ticket_type( $event_id );
		$occurrence = $type ? TicketTypes::occurrence( $type ) : null;
		if ( ! $type || ! $occurrence ) {
			return 'disabled';
		}
		if ( $occurrence->has_ended() ) {
			return 'ended';
		}
		if ( $occurrence->is_called_off() ) {
			return $occurrence->event_status; // "cancelled" or "postponed".
		}
		$now = gmdate( Meta::DATETIME_FORMAT );
		if ( $type->sale_end_utc ) {
			return $now > $type->sale_end_utc ? 'deadline' : null;
		}
		// Without an explicit deadline, responses close when the event starts.
		return $now >= $occurrence->start_utc()->format( Meta::DATETIME_FORMAT ) ? 'started' : null;
	}

	/**
	 * Handles a response. $input keys: name, email, status ("going"|"not_going"),
	 * quantity, sequence (which date of a repeating event; 0 by default),
	 * token (to change an earlier response, whose date it keeps), website
	 * (honeypot), ts (signed form timestamp), ip.
	 *
	 * @param array<string, mixed> $input Raw input.
	 */
	public function respond( int $event_id, array $input ): Result {
		// Checked here, not in each controller, so every door (REST, the no-JS
		// form, anything added later) gets it.
		if ( ! Event::open_to_visitor( $event_id ) ) {
			return Result::error( 'disabled', __( 'This event is not taking RSVPs.', 'feriae' ) );
		}
		$token  = (string) ( $input['token'] ?? '' );
		$group  = '' !== $token ? $this->attendees->find_group_by_token( $token ) : null;
		$people = $group ? $this->attendees->group( $group ) : array();
		$type   = $group ? $this->response_type( $event_id, $people ) : $this->ticket_type( $event_id, absint( $input['sequence'] ?? 0 ) );
		if ( ! $type ) {
			return $group
				? Result::error( 'invalid', __( 'That link is no longer valid.', 'feriae' ) )
				: Result::error( 'disabled', __( 'This event is not taking RSVPs.', 'feriae' ) );
		}

		// Bots fill hidden fields; humans can't. Pretend it worked.
		if ( '' !== trim( (string) ( $input['website'] ?? '' ) ) ) {
			return Result::ok( Attendee::GOING, self::received_text( Attendee::GOING ) );
		}
		if ( ! self::verify_timestamp( (string) ( $input['ts'] ?? '' ) ) ) {
			if ( \Feriae\Attendance\Guard::timestamp_expired( (string) ( $input['ts'] ?? '' ) ) ) {
				// From a page cached or left open too long: the form gets a fresh timestamp.
				return Result::error( 'stale', \Feriae\Attendance\Guard::stale_text() );
			}
			return Result::error( 'invalid', __( 'Please wait a moment and submit the form again.', 'feriae' ) );
		}

		// Full event with a waitlist: queue instead of booking.
		if ( 'waitlist' === ( $input['status'] ?? '' ) && ! $group ) {
			$closed = $this->closed_reason( $event_id, $type );
			if ( $closed ) {
				return Result::error( 'closed', Form::closed_text( $closed ) );
			}
			$joined = ( new \Feriae\Attendance\WaitlistService() )->join( $type, $input );
			return $joined->ok ? Result::ok( $joined->code, $joined->message ) : Result::error( 'available' === $joined->code ? 'invalid' : $joined->code, $joined->message );
		}

		// A change link edits its holder's own response. It keeps the name and
		// address the link was mailed to (the form shows them read-only), so it
		// can't be used to send the site's mail to other addresses.
		$name   = $group ? (string) $people[0]->name : sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		$email  = $group ? (string) $people[0]->email : sanitize_email( (string) ( $input['email'] ?? '' ) );
		$status = Attendee::NOT_GOING === ( $input['status'] ?? '' ) ? Attendee::NOT_GOING : Attendee::GOING;
		$max    = (int) $type->setting( 'max_per_response', 1 );
		$qty    = Attendee::GOING === $status ? max( 1, (int) ( $input['quantity'] ?? 1 ) ) : 1;

		if ( '' === $name || mb_strlen( $name ) > 200 ) {
			return Result::error( 'invalid', __( 'Please enter your name.', 'feriae' ) );
		}
		if ( ! is_email( $email ) ) {
			return Result::error( 'invalid', __( 'Please enter a valid email address.', 'feriae' ) );
		}
		if ( Attendee::NOT_GOING === $status && ! $type->setting( 'allow_not_going', true ) ) {
			return Result::error( 'invalid', __( 'This event only accepts “going” responses.', 'feriae' ) );
		}
		if ( $qty > $max ) {
			/* translators: %d: maximum number of people per response */
			return Result::error( 'invalid', sprintf( _n( 'You can RSVP for up to %d person.', 'You can RSVP for up to %d people.', $max, 'feriae' ), $max ) );
		}
		$closed = $this->closed_reason( $event_id, $type );
		if ( $closed ) {
			return Result::error( 'closed', Form::closed_text( $closed ) );
		}

		// Attendee questions, for each person going. Checked before any seat is held.
		$answers = array( 'people' => array() );
		if ( Attendee::GOING === $status && Fields::asks( $type ) ) {
			$answers = Fields::people(
				$type,
				$input['attendees'] ?? array(),
				$qty,
				array(
					'name'  => $name,
					'email' => $email,
				),
				true
			);
			if ( $answers['error'] ) {
				return Result::error( 'fields', $answers['error'] );
			}
		}

		$changing    = null !== $group;
		$seats_after = Attendee::GOING === $status ? $qty : 0;
		$ip_hash     = self::hash_ip( (string) ( $input['ip'] ?? '' ) );
		if ( ! $changing ) {
			// Rows this IP created, plus its attempts that created none.
			$recent = $this->attendees->count_recent_by_ip( $ip_hash, self::RATE_SPAN ) + \Feriae\Attendance\Guard::attempts( 'rsvp', $ip_hash );
			if ( $recent >= self::RATE ) {
				return Result::error( 'rate_limited', __( 'Too many responses from your connection. Please try again later.', 'feriae' ) );
			}

			// A new response for an email that already responded: don't let whoever
			// typed it change someone else's RSVP. Email the owner a fresh link instead.
			$existing = $this->attendees->find_group_by_email( $type->id, $email );
			if ( $existing ) {
				\Feriae\Attendance\Guard::note_attempt( 'rsvp', $ip_hash, self::RATE_SPAN );
				// Resend at most once per window, keeping the owner's current link
				// otherwise. Not for a response whose link staff ended by cancelling
				// someone in it: a fresh link would re-open what they cancelled.
				if ( '' !== $this->attendees->token_hash( $existing ) && \Feriae\Attendance\Guard::resend_allowed( 'rsvp:' . $existing ) && \Feriae\Attendance\Guard::take_mail_budget() ) {
					$token = self::new_token();
					$this->attendees->rotate_link( $existing, $token );
					$this->mailer->manage_link( $event_id, $this->attendees->group( $existing ), $token );
				}
				// Reply as a new response would, so the form can't be used to
				// find out who has responded.
				$remaining = $type->remaining();
				if ( $seats_after > 0 && null !== $remaining && $remaining < $seats_after ) {
					return self::full( $type, $remaining );
				}
				return Result::ok( $status, self::received_text( $status ) );
			}
		}

		// A new response emails an address nobody has confirmed yet.
		if ( ! $changing && ! \Feriae\Attendance\Guard::take_mail_budget() ) {
			return Result::error( 'mail_busy', \Feriae\Attendance\Guard::mail_budget_text() );
		}

		// Claim the response before any seat arithmetic: of two concurrent
		// changes or cancels with the same link, only one gets its rows, and
		// the other changes nothing.
		$held = $changing ? $this->attendees->claim_group( $group ) : 0;
		if ( null === $held ) {
			return self::busy();
		}
		// Staff may have cancelled someone (which ends the link) since the
		// link was looked up: checked now that this call holds the rows.
		if ( $changing && ! $this->link_still_valid( $group, $token ) ) {
			$this->attendees->unclaim_group( $group );
			return self::link_gone();
		}
		$old_rows = $changing ? $this->attendees->group( $group ) : array();
		// Rebuilding a response that's been through the door would issue
		// fresh check-in codes for seats already used.
		if ( self::any_checked_in( $old_rows ) ) {
			$this->attendees->unclaim_group( $group );
			return self::checked_in();
		}

		$delta = $seats_after - $held;
		if ( $delta > 0 && ! $this->types->reserve( $type->id, $delta ) ) {
			if ( $changing ) {
				$this->attendees->unclaim_group( $group );
			} else {
				\Feriae\Attendance\Guard::note_attempt( 'rsvp', $ip_hash, self::RATE_SPAN );
			}
			return self::full( $type, $this->types->get( $type->id )?->remaining() ?? 0 );
		}
		if ( $delta < 0 ) {
			$this->types->release( $type->id, -$delta );
		}

		if ( $changing ) {
			// Changing a response: keep the same private link. The new rows go
			// in before the old ones go, so the link always finds the response.
			$token_hash = $this->attendees->token_hash( $group );
			$prev_hash  = $this->attendees->prev_token_hash( $group );
		} else {
			$token      = self::new_token();
			$token_hash = Attendees::hash_token( $token );
			$prev_hash  = '';
		}
		$group = $this->attendees->create_group(
			array(
				'name'           => $name,
				'email'          => $email,
				'status'         => $status,
				'ticket_type_id' => $type->id,
				'event_id'       => $event_id,
				'token_hash'     => $token_hash,
				'prev_token_hash' => $prev_hash,
				'ip_hash'        => $ip_hash,
			),
			$seats_after > 0 ? $seats_after : 1,
			$group,
			false,
			$answers['people']
		);
		$this->attendees->delete_rows( array_map( static fn( Attendee $a ) => $a->id, $old_rows ) );

		$people = $this->attendees->group( $group );
		$this->mailer->confirmation( $event_id, $people, $token, $changing );

		/**
		 * Fires after an RSVP is created or changed.
		 *
		 * @param Attendee[] $people   The response's attendee rows.
		 * @param int        $event_id Event id.
		 */
		do_action( 'feriae/rsvp/responded', $people, $event_id );

		if ( ! $changing ) {
			// Same wording as for an address that already responded (see above).
			return Result::ok( $status, self::received_text( $status ), $group );
		}
		$message = Attendee::GOING === $status
			? ( 1 === $qty
				? __( 'You’re going! We’ve emailed you a confirmation.', 'feriae' )
				/* translators: %d: number of people */
				: sprintf( __( 'You’re going, party of %d! We’ve emailed you a confirmation.', 'feriae' ), $qty ) )
			: __( 'Thanks for letting us know you can’t make it.', 'feriae' );

		return Result::ok( $status, $message, $group );
	}

	/**
	 * Cancels the response behind a private link and frees its seats.
	 */
	public function cancel( string $token ): Result {
		$group = $this->attendees->find_group_by_token( $token );
		if ( ! $group ) {
			return self::link_gone();
		}
		$people = $this->attendees->group( $group );
		// Release only the seats this call claimed (see respond()).
		$seats = $this->attendees->claim_group( $group );
		if ( null === $seats ) {
			return self::busy();
		}
		if ( ! $this->link_still_valid( $group, $token ) ) {
			$this->attendees->unclaim_group( $group );
			return self::link_gone();
		}
		if ( self::any_checked_in( $this->attendees->group( $group ) ) ) {
			$this->attendees->unclaim_group( $group );
			return self::checked_in();
		}
		if ( $seats > 0 ) {
			$this->types->release( $people[0]->ticket_type_id, $seats );
		}
		$this->attendees->set_group_status( $group, Attendee::CANCELLED );

		do_action( 'feriae/rsvp/cancelled', $people, $people[0]->event_id );
		return Result::ok( 'cancelled', __( 'Your RSVP has been cancelled.', 'feriae' ), $group );
	}

	/**
	 * What a new response is told, whether or not the address had already
	 * responded (that's only said in the email to the address).
	 */
	private static function received_text( string $status ): string {
		return Attendee::GOING === $status
			? __( 'Thanks for your RSVP! Check your email for the details.', 'feriae' )
			: __( 'Thanks for letting us know. Check your email for the details.', 'feriae' );
	}

	/**
	 * The reply for a response that doesn't fit. It names the seats left
	 * only when the event shows its count: otherwise the number, with the
	 * capacity, would give the hidden count away.
	 */
	private static function full( TicketType $type, int $remaining ): Result {
		if ( $remaining <= 0 ) {
			return Result::error( 'full', __( 'Sorry, this event is full.', 'feriae' ) );
		}
		return Result::error(
			'full',
			$type->setting( 'show_count', true )
				/* translators: %d: seats left */
				? sprintf( _n( 'Only %d spot is left.', 'Only %d spots are left.', $remaining, 'feriae' ), $remaining )
				: __( 'There aren’t enough spots left for that many people.', 'feriae' )
		);
	}

	private static function link_gone(): Result {
		return Result::error( 'invalid', __( 'That link is no longer valid.', 'feriae' ) );
	}

	private static function busy(): Result {
		return Result::error( 'busy', __( 'Your RSVP is being updated. Please try again in a moment.', 'feriae' ) );
	}

	private static function checked_in(): Result {
		return Result::error( 'checked_in', __( 'You’ve already been checked in, so this RSVP can’t be changed online. Please contact the organizer.', 'feriae' ) );
	}

	/**
	 * @param Attendee[] $people Response rows.
	 */
	private static function any_checked_in( array $people ): bool {
		foreach ( $people as $person ) {
			if ( null !== $person->checked_in_utc ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The RSVP type (and so the date) a response belongs to, if it's this
	 * event's and RSVPs are still on.
	 *
	 * @param Attendee[] $people Response rows.
	 */
	public function response_type( int $event_id, array $people ): ?TicketType {
		$type = $people ? $this->types->get( $people[0]->ticket_type_id ) : null;
		return $type && $type->event_id === $event_id && self::TYPE_KEY === $type->type_key && 'active' === $type->status ? $type : null;
	}

	/**
	 * The response behind a private link, for prefilling the form.
	 *
	 * @return Attendee[]
	 */
	public function response_for_token( string $token ): array {
		$group = $this->attendees->find_group_by_token( $token );
		$rows  = $group ? $this->attendees->group( $group ) : array();
		return ( $rows && Attendee::CANCELLED !== $rows[0]->status ) ? $rows : array();
	}

	/**
	 * Whether a private link still opens its response: staff cancelling
	 * someone ends it (Attendees::revoke_link()).
	 */
	private function link_still_valid( string $group, string $token ): bool {
		return $this->attendees->link_matches( $group, $token );
	}

	public static function new_token(): string {
		return \Feriae\Attendance\Guard::new_token();
	}

	/**
	 * Signed form timestamp (see Attendance\Guard).
	 */
	public static function sign_timestamp( ?int $time = null ): string {
		return \Feriae\Attendance\Guard::sign_timestamp( $time );
	}

	public static function verify_timestamp( string $value ): bool {
		return \Feriae\Attendance\Guard::verify_timestamp( $value );
	}

	private static function hash_ip( string $ip ): string {
		return \Feriae\Attendance\Guard::hash_ip( $ip );
	}
}
