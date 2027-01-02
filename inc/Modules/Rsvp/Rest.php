<?php
/**
 * RSVP and attendee REST routes.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Rsvp;

use Feriae\Attendance\Attendee;
use Feriae\Attendance\Attendees;
use Feriae\Attendance\Fields;
use Feriae\Attendance\TicketTypes;
use Feriae\Content\PlainText;
use Feriae\Rest\Args;
use Feriae\Rest\Schemas;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /feriae/v1/events/{id}/rsvp       Respond, change, or cancel (public).
 * GET  /feriae/v1/events/{id}/rsvp       Counts and open/closed state (public).
 * GET  /feriae/v1/attendees              Attendee list (needs edit rights on the events).
 * POST /feriae/v1/attendees/{id}         Check in/out or change status.
 */
final class Rest {

	private const NS = 'feriae/v1';

	public function __construct( private Service $service, private Attendees $attendees = new Attendees() ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/events/(?P<id>\d+)/rsvp',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'summary' ),
					// Public: what the RSVP form shows anyone: whether it's open and,
					// only if the event shows its count, the going count, seats left,
					// and capacity. Read-only, no attendee details, and only for an
					// event a visitor can open (published, not password-protected).
					'permission_callback' => '__return_true',
					'args'                => array( 'sequence' => self::sequence_arg() ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'respond' ),
					// Public form; protected by honeypot, signed timestamp, and rate limit.
					'permission_callback' => '__return_true',
					'args'                => array(
						'name'      => Args::text(),
						'email'     => Args::email(),
						'status'    => array(
							'type' => 'string',
							'enum' => array( 'going', 'not_going', 'waitlist' ),
						),
						'quantity'  => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'sequence'  => self::sequence_arg(),
						'attendees' => Args::structured(
							array( 'description' => __( 'Each person going, in order: name, email, and fields (answers by field key). Person 1 is the respondent.', 'feriae' ) ) + Fields::people_schema()
						),
						'token'     => Args::text(),
						'website'   => Args::text(),
						'ts'        => Args::text(),
						'cancel'    => array( 'type' => 'boolean' ),
					),
				),
				'schema' => array( Schemas::class, 'rsvp' ),
			)
		);

		register_rest_route(
			self::NS,
			'/attendees',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_attendees' ),
					'permission_callback' => array( $this, 'can_list' ),
					'args'                => array(
						'event'      => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'status'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'search'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'checked_in' => array( 'type' => 'boolean' ),
						'sequence'   => array(
							'description' => __( 'One date of a repeating event (an occurrence sequence); needs event.', 'feriae' ),
							'type'        => 'integer',
							'minimum'     => 0,
						),
						'page'       => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page'   => array(
							'type'    => 'integer',
							'default' => 50,
							'minimum' => 1,
							'maximum' => 200,
						),
						'orderby'    => array(
							'type'    => 'string',
							'default' => 'created_utc',
						),
						'order'      => array(
							'type'    => 'string',
							'default' => 'desc',
						),
					),
				),
				'schema' => array( Schemas::class, 'attendee' ),
			)
		);

		register_rest_route(
			self::NS,
			'/attendees/dates',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'booked_dates' ),
					'permission_callback' => array( $this, 'can_list' ),
					'args'                => array(
						'event' => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
					),
				),
				'schema' => array( Schemas::class, 'attendee_date' ),
			)
		);

		register_rest_route(
			self::NS,
			'/attendees/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_attendee' ),
					'permission_callback' => array( $this, 'can_edit_attendee' ),
					'args'                => array(
						'checked_in' => array( 'type' => 'boolean' ),
						'status'     => array(
							'type' => 'string',
							'enum' => array( Attendee::GOING, Attendee::CANCELLED ),
						),
					),
				),
				'schema' => array( Schemas::class, 'attendee' ),
			)
		);
	}

	/**
	 * Which date of a repeating event (an occurrence's sequence; 0, the
	 * default, is the event's own date).
	 *
	 * @return array<string, mixed>
	 */
	private static function sequence_arg(): array {
		return array(
			'type'    => 'integer',
			'minimum' => 0,
			'default' => 0,
		);
	}

	public function summary( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$event_id = (int) $request['id'];
		if ( ! \Feriae\Content\Event::open_to_visitor( $event_id ) ) {
			return new WP_Error( 'feriae_rsvp_disabled', __( 'This event is not taking RSVPs.', 'feriae' ), array( 'status' => 404 ) );
		}
		$type = $this->service->ticket_type( $event_id, (int) $request['sequence'] );
		if ( ! $type ) {
			return new WP_Error( 'feriae_rsvp_disabled', __( 'This event is not taking RSVPs.', 'feriae' ), array( 'status' => 404 ) );
		}
		// With the count hidden, seats left and capacity stay hidden too: from
		// those two anyone could work out the count.
		$show = (bool) $type->setting( 'show_count', true );
		return new WP_REST_Response(
			array(
				'open'      => null === $this->service->closed_reason( $event_id, $type ),
				'going'     => $show ? $this->attendees->counts( $event_id, $type->id )['going'] : null,
				'remaining' => $show ? $type->remaining() : null,
				'capacity'  => $show ? $type->capacity : null,
			)
		);
	}

	public function respond( WP_REST_Request $request ): WP_REST_Response {
		$event_id = (int) $request['id'];
		if ( ! \Feriae\Content\Event::open_to_visitor( $event_id ) ) {
			return new WP_REST_Response( Result::error( 'disabled', __( 'This event is not taking RSVPs.', 'feriae' ) )->to_array(), 404 );
		}
		$input = array(
			'name'     => (string) $request['name'],
			'email'    => (string) $request['email'],
			'status'   => (string) ( $request['status'] ?: 'going' ),
			'quantity' => (int) ( $request['quantity'] ?: 1 ),
			'sequence' => (int) $request['sequence'],
			'attendees' => (array) $request['attendees'],
			'token'    => (string) $request['token'],
			'website'  => (string) $request['website'],
			'ts'       => (string) $request['ts'],
			'ip'       => Module::client_ip(),
		);
		$result = $request['cancel'] ? $this->service->cancel( $input['token'] ) : $this->service->respond( $event_id, $input );

		// Counts for the date the response is for.
		$type = $result->group
			? $this->service->response_type( $event_id, $this->attendees->group( $result->group ) )
			: $this->service->ticket_type( $event_id, $input['sequence'] );
		$show = $type && $type->setting( 'show_count', true );
		$data = array_merge(
			$result->to_array(),
			array(
				'going'     => $show ? $this->attendees->counts( $event_id, $type->id )['going'] : null,
				'remaining' => $show ? $type->remaining() : null,
			)
		);
		if ( null !== $data['going'] ) {
			$data['count_text'] = Form::count_text( (int) $data['going'], $data['remaining'] );
		}

		$codes = array(
			'full'         => 409,
			'busy'         => 409,
			'checked_in'   => 409,
			'closed'       => 403,
			'disabled'     => 404,
			'rate_limited' => 429,
			'mail_busy'    => 429,
			'invalid'      => 422,
			'stale'        => 422,
		);
		if ( 'stale' === $result->code ) {
			// The form's timestamp came from a page cached too long: hand the
			// script a fresh one to resubmit with.
			$data['ts'] = \Feriae\Attendance\Guard::fresh_timestamp();
		}
		return new WP_REST_Response( $data, $result->ok ? 200 : ( $codes[ $result->code ] ?? 400 ) );
	}

	/**
	 * Attendee lists need edit rights on the event (or, without an event filter,
	 * on others' events).
	 */
	public function can_list( WP_REST_Request $request ): bool {
		$event_id = (int) $request['event'];
		return $event_id ? current_user_can( 'edit_post', $event_id ) : self::can_view_all();
	}

	/**
	 * The event's dates that have attendees: value (sequence) and label.
	 */
	public function booked_dates( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( ( new TicketTypes() )->booked_dates( (int) $request['event'] ) );
	}

	public function can_edit_attendee( WP_REST_Request $request ): bool {
		$attendee = $this->attendees->get( (int) $request['id'] );
		return $attendee && current_user_can( 'edit_post', $attendee->event_id );
	}

	public function list_attendees( WP_REST_Request $request ): WP_REST_Response {
		$result = $this->attendees->query(
			array(
				'event_id'   => (int) $request['event'],
				'status'     => sanitize_key( (string) $request['status'] ),
				'search'     => (string) $request['search'],
				'checked_in' => $request->has_param( 'checked_in' ) ? (bool) $request['checked_in'] : null,
				'sequence'   => $request->has_param( 'sequence' ) ? (int) $request['sequence'] : null,
				'page'       => (int) $request['page'],
				'per_page'   => (int) $request['per_page'],
				'orderby'    => sanitize_key( (string) $request['orderby'] ),
				'order'      => (string) $request['order'],
			)
		);

		// One query for all event titles on the page.
		$event_ids = array_values( array_unique( array_map( static fn( Attendee $a ) => $a->event_id, $result['items'] ) ) );
		if ( $event_ids ) {
			_prime_post_caches( $event_ids, false, false );
		}

		$types    = array();
		$dates    = array();
		$repo     = new TicketTypes();
		$items    = array_map(
			static function ( Attendee $a ) use ( &$types, &$dates, $repo ) {
				return array_merge(
					$a->to_array(),
					array(
						'event_title' => PlainText::title( $a->event_id ),
						'date'        => $repo->date_label( $a->ticket_type_id, $dates ),
						'code'        => $a->security_code,
						// For organisers to send again when someone can't find their email.
						'pass_url'    => \Feriae\Attendance\Pass::url( $a ),
						'answers'     => \Feriae\Attendance\Fields::answers( $a, $types ),
					)
				);
			},
			$result['items']
		);
		$response = new WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / max( 1, (int) $request['per_page'] ) ) ) );
		return $response;
	}

	/**
	 * Staff edits go through the same rules as everyone else's: only the
	 * status changes below, seats reserved and released with them, and
	 * check-ins only for people going.
	 *
	 * - going → cancelled: frees the seat. Not while checked in, unless the
	 *   same request undoes the check-in (checked_in false).
	 * - not going → cancelled; not going or cancelled → going (RSVPs only,
	 *   if there's room). A cancelled ticket comes back only through a new
	 *   order, and a ticket waiting for payment or refunded belongs to its
	 *   order, so neither changes here.
	 * - Cancelling someone also ends their response's private change link,
	 *   so it can't re-open what staff cancelled.
	 */
	public function update_attendee( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id       = (int) $request['id'];
		$attendee = $this->attendees->get( $id );
		$types    = new TicketTypes();
		$type     = $types->get( $attendee->ticket_type_id );
		$to       = $request->has_param( 'status' ) ? (string) $request['status'] : $attendee->status;
		$check_in = $request->has_param( 'checked_in' ) ? (bool) $request['checked_in'] : null;
		$undo     = false === $check_in && null !== $attendee->checked_in_utc;

		if ( $to !== $attendee->status ) {
			$error = self::transition_error( $attendee, $to, $type, null !== $attendee->checked_in_utc && ! $undo );
			if ( $error ) {
				return $error;
			}
		}
		if ( true === $check_in && Attendee::GOING !== $to ) {
			return new WP_Error( 'feriae_not_going', __( 'Only people who are going can be checked in.', 'feriae' ), array( 'status' => 409 ) );
		}

		if ( Attendee::CANCELLED === $to ) {
			// First, so a change already under way through the link fails (see Service::respond()).
			$this->attendees->revoke_link( $attendee->group_uuid );
		}
		if ( $to !== $attendee->status ) {
			if ( Attendee::GOING === $to && ! $types->reserve( $attendee->ticket_type_id, 1 ) ) {
				return new WP_Error( 'feriae_full', __( 'There are no spots left.', 'feriae' ), array( 'status' => 409 ) );
			}
			if ( ! $this->attendees->transition( $id, $attendee->status, $to, $undo ) ) {
				if ( Attendee::GOING === $to ) {
					$types->release( $attendee->ticket_type_id, 1 );
				}
				return new WP_Error( 'feriae_changed', __( 'This attendee was changed meanwhile (checked in, or their response updated). Reload and try again.', 'feriae' ), array( 'status' => 409 ) );
			}
			if ( Attendee::GOING === $attendee->status ) {
				$types->release( $attendee->ticket_type_id, 1 );
			}
			$undo = false; // Done with the status change.
		}

		if ( true === $check_in ) {
			// Keeps the first check-in time; refused if they stopped going meanwhile.
			$this->attendees->check_in( $id );
		} elseif ( $undo ) {
			$this->attendees->set_checked_in( $id, false );
		}

		$fresh = $this->attendees->get( $id );
		if ( true === $check_in && null === $fresh->checked_in_utc ) {
			return new WP_Error( 'feriae_not_going', __( 'Only people who are going can be checked in.', 'feriae' ), array( 'status' => 409 ) );
		}
		return new WP_REST_Response( $fresh->to_array() );
	}

	/**
	 * Why staff can't move an attendee to $to, or null when they can.
	 */
	private static function transition_error( Attendee $attendee, string $to, ?\Feriae\Attendance\TicketType $type, bool $checked_in ): ?WP_Error {
		$invalid = static fn( string $message ) => new WP_Error( 'feriae_invalid_transition', $message, array( 'status' => 409 ) );
		$is_rsvp = $type && 'rsvp' === $type->kind;
		$from    = $attendee->status;

		if ( in_array( $from, Attendees::CLAIMED, true ) ) {
			return new WP_Error( 'feriae_changed', __( 'This response is being changed right now. Reload and try again.', 'feriae' ), array( 'status' => 409 ) );
		}
		if ( Attendee::CANCELLED === $to ) {
			if ( ! in_array( $from, array( Attendee::GOING, Attendee::NOT_GOING ), true ) ) {
				return $invalid( __( 'Only a confirmed booking can be cancelled here. Bookings waiting for payment, and refunds, are handled on their order.', 'feriae' ) );
			}
			if ( $checked_in ) {
				return new WP_Error( 'feriae_checked_in', __( 'This person has already been checked in. Undo the check-in first.', 'feriae' ), array( 'status' => 409 ) );
			}
			return null;
		}
		if ( Attendee::GOING === $to ) {
			if ( ! $is_rsvp ) {
				return $invalid( __( 'A ticket can only be confirmed by its order (a cancelled ticket needs a new order).', 'feriae' ) );
			}
			if ( ! in_array( $from, array( Attendee::NOT_GOING, Attendee::CANCELLED ), true ) ) {
				return $invalid( __( 'This RSVP can’t be changed to going.', 'feriae' ) );
			}
			return null;
		}
		return $invalid( __( 'That status change isn’t allowed.', 'feriae' ) );
	}

	public static function capability(): string {
		/**
		 * Capability needed to view attendees across all events.
		 *
		 * @param string $capability Capability.
		 */
		return (string) apply_filters( 'feriae/attendees/capability', 'edit_others_posts' );
	}

	/**
	 * Whether the current user may see attendees, orders, and waitlists across
	 * all events: the capability above, plus every right edit_post needs on
	 * any event of every event post type: others', published, and private
	 * ones. The capability alone is about posts, so on a type with its own
	 * capabilities, or a role missing one of these, it would show people the
	 * bookings of events they can't edit.
	 */
	public static function can_view_all(): bool {
		if ( ! current_user_can( self::capability() ) ) {
			return false;
		}
		foreach ( feriae_event_post_types() as $post_type ) {
			$object = get_post_type_object( $post_type );
			if ( ! $object ) {
				continue;
			}
			foreach ( array( 'edit_others_posts', 'edit_published_posts', 'edit_private_posts' ) as $cap ) {
				if ( ! current_user_can( $object->cap->$cap ) ) {
					return false;
				}
			}
		}
		return true;
	}
}
