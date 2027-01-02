<?php
/**
 * Door lists: the dates that have bookings, and each date's guest list.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

use Feriae\Content\PlainText;
use Feriae\Frontend\Formatter;
use Feriae\Installer;
use Feriae\Occurrences\Occurrence;
use Feriae\Rest\Schemas;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * The check-in screen works like a reservation book: pick a date, then
 * check people in from its list.
 *
 * GET  /feriae/v1/check-in/dates?when=upcoming|past  Dates with bookings.
 * GET  /feriae/v1/check-in/dates/{event}/{sequence}  One date's guest list.
 * POST /feriae/v1/check-in/dates/{event}/{sequence}  Check people in (ids), or undo.
 *
 * Staff see only events they can edit.
 */
final class DoorList {

	/** Most dates listed at once. */
	private const LIMIT = 100;

	public function __construct(
		private Attendees $attendees = new Attendees(),
		private TicketTypes $types = new TicketTypes(),
	) {}

	public function routes(): void {
		register_rest_route(
			'feriae/v1',
			'/check-in/dates',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'dates' ),
					'permission_callback' => array( CheckIn::class, 'can_check_in' ),
					'args'                => array(
						'when' => array(
							'type'    => 'string',
							'enum'    => array( 'upcoming', 'past' ),
							'default' => 'upcoming',
						),
					),
				),
				'schema' => array( Schemas::class, 'check_in_date' ),
			)
		);
		$date = array(
			'event'    => array(
				'type'     => 'integer',
				'required' => true,
			),
			'sequence' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 0,
			),
		);
		register_rest_route(
			'feriae/v1',
			'/check-in/dates/(?P<event>\d+)/(?P<sequence>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $date,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'check_in' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $date + array(
						'ids'  => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'required' => true,
							'minItems' => 1,
							'maxItems' => 500,
						),
						'undo' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'schema' => array( Schemas::class, 'check_in_list' ),
			)
		);
	}

	public function can_edit( WP_REST_Request $request ): bool {
		return CheckIn::can_check_in() && current_user_can( 'edit_post', (int) $request['event'] );
	}

	/**
	 * Dates with bookings: from today on (today first, ended or not), or
	 * earlier ones, latest first.
	 */
	public function dates( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$today    = current_datetime()->format( 'Y-m-d' ) . ' 00:00:00';
		$upcoming = 'past' !== $request['when'];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		// One fixed query for both lists: $upcoming picks the dates and the
		// order. Upcoming sorts by the CASE keys (oldest first); for earlier
		// dates those keys are all NULL, so the DESC keys decide.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.*, SUM(a.status = 'going') AS going, SUM(a.status = 'going' AND a.checked_in_utc IS NOT NULL) AS checked_in
				FROM %i a
				INNER JOIN %i t ON t.id = a.ticket_type_id
				INNER JOIN %i o ON o.event_id = t.event_id AND o.sequence = t.sequence
				WHERE ( %d = 1 AND o.end_local >= %s ) OR ( %d = 0 AND o.end_local < %s )
				GROUP BY o.id
				ORDER BY CASE WHEN %d = 1 THEN o.start_local END ASC, CASE WHEN %d = 1 THEN o.id END ASC, o.start_local DESC, o.id DESC
				LIMIT %d",
				Schema::attendees(),
				Schema::ticket_types(),
				Installer::occurrences_table(),
				(int) $upcoming,
				$today,
				(int) $upcoming,
				$today,
				(int) $upcoming,
				(int) $upcoming,
				self::LIMIT * 2 // Some may be events this user can't edit.
			)
		);
		// phpcs:enable

		$out = array();
		foreach ( $rows as $row ) {
			if ( count( $out ) >= self::LIMIT || ! current_user_can( 'edit_post', (int) $row->event_id ) ) {
				continue;
			}
			$occurrence = Occurrence::from_row( $row );
			$out[]      = self::date( $occurrence ) + array(
				'going'      => (int) $row->going,
				'checked_in' => (int) $row->checked_in,
			);
		}
		return new WP_REST_Response( $out );
	}

	public function list( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$occurrence = feriae()->occurrences()->by_sequence( (int) $request['event'], (int) $request['sequence'] );
		if ( null === $occurrence ) {
			return self::no_date();
		}
		return new WP_REST_Response( $this->payload( $occurrence ) );
	}

	/**
	 * Checks in (or undoes) the people chosen from the list. Each must be on
	 * this date's list; people who aren't going are refused, one by one.
	 */
	public function check_in( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$occurrence = feriae()->occurrences()->by_sequence( (int) $request['event'], (int) $request['sequence'] );
		if ( null === $occurrence ) {
			return self::no_date();
		}
		$undo = (bool) $request['undo'];
		if ( ! $undo && $occurrence->is_called_off() ) {
			return new WP_Error( 'feriae_called_off', self::called_off( $occurrence ), array( 'status' => 409 ) );
		}

		$results = array();
		foreach ( array_unique( array_map( 'absint', (array) $request['ids'] ) ) as $id ) {
			$attendee = $this->attendees->get( $id );
			if ( null === $attendee || ! $this->on_date( $attendee, $occurrence ) ) {
				$results[] = array(
					'id'      => $id,
					'result'  => 'not_found',
					'message' => __( 'This person isn’t on this date’s list.', 'feriae' ),
				);
				continue;
			}
			if ( $undo ) {
				$this->attendees->set_checked_in( $id, false );
				$results[] = array(
					'id'     => $id,
					'result' => 'undone',
				);
				continue;
			}
			if ( Attendee::GOING !== $attendee->status ) {
				$results[] = array(
					'id'      => $id,
					'result'  => 'not_going',
					'message' => self::not_going( $attendee ),
				);
				continue;
			}
			if ( ! $this->attendees->check_in( $id ) ) {
				$results[] = array(
					'id'     => $id,
					'result' => 'already',
				);
				continue;
			}
			/** This action is documented in inc/Attendance/CheckIn.php */
			do_action( 'feriae/checked_in', $this->attendees->get( $id ) );
			$results[] = array(
				'id'     => $id,
				'result' => 'checked_in',
			);
		}

		return new WP_REST_Response( array( 'results' => $results ) + $this->payload( $occurrence ) );
	}

	/**
	 * Whether an attendee is booked for this date.
	 */
	public function on_date( Attendee $attendee, Occurrence $occurrence ): bool {
		$type = $this->types->get( $attendee->ticket_type_id );
		return $type && $type->event_id === $occurrence->event_id && $type->sequence === $occurrence->sequence;
	}

	/**
	 * The date, its counts, and everyone booked for it, parties together.
	 *
	 * @return array<string, mixed>
	 */
	private function payload( Occurrence $occurrence ): array {
		$people = $this->attendees->query(
			array(
				'event_id' => $occurrence->event_id,
				'sequence' => $occurrence->sequence,
				'per_page' => 0,
				'orderby'  => 'created_utc',
				'order'    => 'ASC',
			)
		)['items'];

		$types   = array();
		$orders  = array();
		$tickets = array();
		$out     = array();
		foreach ( $people as $attendee ) {
			if ( ! array_key_exists( $attendee->ticket_type_id, $types ) ) {
				$types[ $attendee->ticket_type_id ] = $this->types->get( $attendee->ticket_type_id );
			}
			$type = $types[ $attendee->ticket_type_id ];
			$name = $type ? ( 'rsvp' === $type->kind ? __( 'RSVP', 'feriae' ) : $type->name ) : '';

			// An order's attendees share its uuid; RSVPs have none.
			if ( '' !== $attendee->group_uuid && ! array_key_exists( $attendee->group_uuid, $orders ) ) {
				$orders[ $attendee->group_uuid ] = ( new Orders() )->by_uuid( $attendee->group_uuid );
			}
			$order = $orders[ $attendee->group_uuid ] ?? null;

			if ( Attendee::GOING === $attendee->status ) {
				$tickets[ $name ]                = $tickets[ $name ] ?? array(
					'name'       => $name,
					'going'      => 0,
					'checked_in' => 0,
				);
				$tickets[ $name ]['going']      += 1;
				$tickets[ $name ]['checked_in'] += null !== $attendee->checked_in_utc ? 1 : 0;
			}

			$out[] = array(
				'id'            => $attendee->id,
				'name'          => $attendee->name,
				'email'         => $attendee->email,
				'code'          => $attendee->security_code,
				'status'        => $attendee->status,
				'reason'        => Attendee::GOING === $attendee->status ? '' : self::not_going( $attendee ),
				'ticket'        => $name,
				'party'         => '' !== $attendee->group_uuid ? $attendee->group_uuid : 'p' . $attendee->id,
				'checked_in'    => null !== $attendee->checked_in_utc,
				'checked_in_at' => $attendee->checked_in_utc ? self::time( $attendee->checked_in_utc ) : '',
				'due'           => $order && Order::UNPAID === $order->status ? Money::format( $order->total_minor, $order->currency ) : '',
			);
		}

		$going   = array_sum( array_column( $tickets, 'going' ) );
		$arrived = array_sum( array_column( $tickets, 'checked_in' ) );
		return array(
			'date'   => self::date( $occurrence ),
			'counts' => array(
				'going'      => $going,
				'checked_in' => $arrived,
				'tickets'    => array_values( $tickets ),
			),
			'people' => $out,
		);
	}

	/**
	 * What the screen shows about a date.
	 *
	 * @return array<string, mixed>
	 */
	public static function date( Occurrence $occurrence ): array {
		$today    = current_datetime()->format( 'Y-m-d' );
		$venue    = $occurrence->event()?->venue(); // Published venues only.
		$is_today = $occurrence->start->format( 'Y-m-d' ) <= $today && $today <= $occurrence->end->format( 'Y-m-d' );
		return array(
			'event'      => $occurrence->event_id,
			'sequence'   => $occurrence->sequence,
			'title'      => PlainText::title( $occurrence->event_id ),
			'when'       => Formatter::range( $occurrence ),
			'day'        => $occurrence->start->format( 'Y-m-d' ),
			'day_label'  => $is_today ? __( 'Today', 'feriae' ) : wp_date( __( 'l, F j, Y', 'feriae' ), $occurrence->start->getTimestamp(), $occurrence->start->getTimezone() ),
			'is_today'   => $is_today,
			'venue'      => $venue ? PlainText::title( $venue ) : '',
			'called_off' => $occurrence->is_called_off() ? self::called_off( $occurrence ) : '',
		);
	}

	public static function called_off( Occurrence $occurrence ): string {
		return \Feriae\Content\EventStatus::CANCELLED === $occurrence->event_status
			? __( 'This date is cancelled. Don’t check anyone in.', 'feriae' )
			: __( 'This date is postponed. Don’t check anyone in.', 'feriae' );
	}

	/**
	 * Why someone on the list can't be checked in.
	 */
	public static function not_going( Attendee $attendee ): string {
		return match ( $attendee->status ) {
			Attendee::NOT_GOING => __( 'Said they can’t make it.', 'feriae' ),
			Attendee::CANCELLED, 'refunded' => __( 'Booking cancelled.', 'feriae' ),
			default => __( 'Not confirmed: payment may not have gone through.', 'feriae' ),
		};
	}

	public static function time( string $utc ): string {
		return wp_date( (string) get_option( 'time_format' ), (int) strtotime( $utc . ' UTC' ) );
	}

	private static function no_date(): WP_Error {
		return new WP_Error( 'feriae_no_date', __( 'That date is no longer on the schedule.', 'feriae' ), array( 'status' => 404 ) );
	}
}
