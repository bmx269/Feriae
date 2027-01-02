<?php
/**
 * Waitlist endpoints, forms, and admin screen.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

use Feriae\Content\PlainText;
use Feriae\Content\PostTypes;
use Feriae\Rest\Args;
use Feriae\Rest\Schemas;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /feriae/v1/events/{id}/waitlist  Join a ticket type's waitlist (public).
 * POST /feriae/v1/waitlist/leave        Leave, with the private token (public).
 * GET  /feriae/v1/waitlist              Organiser list.
 * POST /feriae/v1/waitlist/{id}         Organiser: remove.
 *
 * RSVP waitlists join through the RSVP form (status "waitlist"), so one form
 * covers both. No-JS fallbacks post to admin-post.php.
 */
final class WaitlistController {

	public const SLUG = 'feriae-waitlist';

	private static bool $registered = false;

	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		$self             = new self();
		add_action( 'rest_api_init', array( $self, 'routes' ) );
		add_action( 'admin_post_feriae_waitlist', array( $self, 'handle_join' ) );
		add_action( 'admin_post_nopriv_feriae_waitlist', array( $self, 'handle_join' ) );
		add_action( 'admin_post_feriae_waitlist_leave', array( $self, 'handle_leave' ) );
		add_action( 'admin_post_nopriv_feriae_waitlist_leave', array( $self, 'handle_leave' ) );
		add_filter( 'wp_robots', array( $self, 'robots' ) );
		add_action( 'template_redirect', array( $self, 'no_cache' ) );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $self, 'menu' ), 22 );
			add_action( 'admin_enqueue_scripts', array( $self, 'enqueue' ) );
		}
	}

	public function routes(): void {
		register_rest_route(
			'feriae/v1',
			'/events/(?P<id>\d+)/waitlist',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'join' ),
					'permission_callback' => '__return_true', // Public form: honeypot, signed timestamp, per-IP rate limit, published events only.
					'args'                => array(
						'ticket_type_id' => array( 'type' => 'integer', 'required' => true ),
						'name'           => Args::text(),
						'email'          => Args::email(),
						'quantity'       => array( 'type' => 'integer', 'minimum' => 1 ),
						'website'        => Args::text(),
						'ts'             => Args::text(),
						// RSVP waitlists keep each person's answers now (WaitlistService::join()).
						'attendees'      => Args::structured( Fields::people_schema() ),
					),
				),
				'schema' => array( Schemas::class, 'waitlist_result' ),
			)
		);
		register_rest_route(
			'feriae/v1',
			'/waitlist/leave',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'leave' ),
					'permission_callback' => '__return_true', // Public: the private token from the joiner's email is the authorisation.
					'args'                => array( 'token' => Args::text( array( 'required' => true ) ) ),
				),
				'schema' => array( Schemas::class, 'waitlist_result' ),
			)
		);
		register_rest_route(
			'feriae/v1',
			'/waitlist',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_entries' ),
					'permission_callback' => static fn( WP_REST_Request $r ) => (int) $r['event'] ? current_user_can( 'edit_post', (int) $r['event'] ) : \Feriae\Modules\Rsvp\Rest::can_view_all(),
					'args'                => array(
						'event'    => array( 'type' => 'integer', 'default' => 0 ),
						'status'   => array( 'type' => 'string', 'default' => '' ),
						'search'   => array( 'type' => 'string', 'default' => '' ),
						'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
						'per_page' => array( 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200 ),
					),
				),
				'schema' => array( Schemas::class, 'waitlist_entry' ),
			)
		);
		register_rest_route(
			'feriae/v1',
			'/waitlist/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'entry_action' ),
					'permission_callback' => static function ( WP_REST_Request $r ): bool {
						$entry = ( new Waitlist() )->get( (int) $r['id'] );
						return $entry && current_user_can( 'edit_post', $entry->event_id );
					},
					'args'                => array( 'action' => array( 'type' => 'string', 'enum' => array( 'remove' ), 'required' => true ) ),
				),
				'schema' => array( Schemas::class, 'waitlist_entry' ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $input Raw input.
	 */
	private function do_join( int $event_id, array $input ): WaitlistResult {
		if ( Guard::is_bot( $input ) ) {
			return WaitlistResult::ok( 'waitlisted', WaitlistService::joined_text() );
		}
		if ( ! Guard::verify_timestamp( (string) ( $input['ts'] ?? '' ) ) ) {
			if ( Guard::timestamp_expired( (string) ( $input['ts'] ?? '' ) ) ) {
				// From a page cached or left open too long: the form gets a fresh timestamp.
				return WaitlistResult::error( 'stale', Guard::stale_text() );
			}
			return WaitlistResult::error( 'invalid', __( 'Please wait a moment and submit the form again.', 'feriae' ) );
		}
		$type = ( new TicketTypes() )->get( (int) ( $input['ticket_type_id'] ?? 0 ) );
		if ( ! $type || $type->event_id !== $event_id || ! \Feriae\Content\Event::open_to_visitor( $event_id ) ) {
			return WaitlistResult::error( 'disabled', __( 'There’s no waitlist for this.', 'feriae' ) );
		}
		// Not for a date that has already started (each date has its own waitlist).
		$occurrence = TicketTypes::occurrence( $type );
		if ( ! $occurrence || $occurrence->is_called_off() || gmdate( 'Y-m-d H:i:s' ) >= $occurrence->start_utc()->format( 'Y-m-d H:i:s' ) ) {
			return WaitlistResult::error( 'disabled', __( 'There’s no waitlist for this.', 'feriae' ) );
		}
		return ( new WaitlistService() )->join( $type, array_merge( $input, array( 'ip' => Guard::client_ip() ) ) );
	}

	public function join( WP_REST_Request $request ): WP_REST_Response {
		// Only the declared fields: nothing else posted reaches the service.
		$result = $this->do_join(
			(int) $request['id'],
			array(
				'ticket_type_id' => (int) $request['ticket_type_id'],
				'name'           => (string) $request['name'],
				'email'          => (string) $request['email'],
				'quantity'       => (int) ( $request['quantity'] ?? 1 ),
				'website'        => (string) $request['website'],
				'ts'             => (string) $request['ts'],
				'attendees'      => (array) ( $request['attendees'] ?? array() ),
			)
		);
		$codes  = array( 'invalid' => 422, 'stale' => 422, 'disabled' => 404, 'closed' => 403, 'available' => 409, 'rate_limited' => 429, 'mail_busy' => 429 );
		$data   = $result->to_array();
		if ( 'stale' === $result->code ) {
			// The form's timestamp came from a page cached too long: hand the
			// script a fresh one to resubmit with.
			$data['ts'] = Guard::fresh_timestamp();
		}
		return new WP_REST_Response( $data,$result->ok ? 200 : ( $codes[ $result->code ] ?? 400 ) );
	}

	public function leave( WP_REST_Request $request ): WP_REST_Response {
		$result = ( new WaitlistService() )->leave( (string) $request['token'] );
		return new WP_REST_Response( $result->to_array(), $result->ok ? 200 : 404 );
	}

	public function handle_join(): void {
		// Public form, so no capability check: anyone may join. The nonce
		// checks the post came from the form; do_join() stops bots.
		$nonce = isset( $_POST[ Guard::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ Guard::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'feriae_waitlist' ) ) {
			// Usually a page cached longer than the nonce lives: back to the
			// form (never cached with an outcome) to submit again.
			wp_safe_redirect( add_query_arg( 'feriae_waitlist_result', 'stale', self::page( absint( $_POST['event_id'] ?? 0 ), absint( $_POST['ticket_type_id'] ?? 0 ) ) ) . '#tickets', 303 );
			exit;
		}
		$event_id = absint( $_POST['event_id'] ?? 0 );
		$type_id  = absint( $_POST['ticket_type_id'] ?? 0 );
		$result   = $this->do_join(
			$event_id,
			array(
				'ticket_type_id' => $type_id,
				'name'           => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
				'email'          => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
				'quantity'       => absint( $_POST['quantity'] ?? 1 ),
				'website' => empty( $_POST['website'] ) ? '' : 'filled', // Honeypot: only whether it was filled matters.
				'ts'             => sanitize_text_field( wp_unslash( $_POST['ts'] ?? '' ) ),
			)
		);
		wp_safe_redirect( add_query_arg( 'feriae_waitlist_result', $result->code, self::page( $event_id, $type_id ) ) . '#tickets', 303 );
		exit;
	}

	/**
	 * Back to the page of the type's date (each date has its own waitlist).
	 */
	private static function page( int $event_id, int $ticket_type_id ): string {
		$type = ( new TicketTypes() )->get( $ticket_type_id );
		return $type && $type->event_id === $event_id ? TicketTypes::url( $type ) : (string) get_permalink( $event_id );
	}

	public function handle_leave(): void {
		// The private token authorises this; the nonce checks the post came
		// from the form.
		$nonce    = isset( $_POST[ Guard::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ Guard::NONCE_FIELD ] ) ) : '';
		$verified = (bool) wp_verify_nonce( $nonce, 'feriae_waitlist_leave' );
		$token    = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		$anchor   = sanitize_key( wp_unslash( $_POST['anchor'] ?? 'tickets' ) );
		$entry    = ( new Waitlist() )->by_token( $token );
		$page     = self::page( $event_id, $entry ? $entry->ticket_type_id : 0 );
		if ( ! $verified ) {
			// A tab left open longer than the nonce lives: back to the private
			// link (never cached) to try again.
			wp_safe_redirect( add_query_arg( array( 'feriae_waitlist' => rawurlencode( $token ), 'feriae_waitlist_result' => 'stale' ), $page ) . '#' . $anchor, 303 );
			exit;
		}
		$result = ( new WaitlistService() )->leave( $token );
		wp_safe_redirect( add_query_arg( 'feriae_waitlist_result', $result->ok ? 'left' : 'invalid', $page ) . '#' . $anchor, 303 );
		exit;
	}

	/**
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public function robots( array $robots ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['feriae_waitlist'] ) || isset( $_GET['feriae_waitlist_result'] ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	/**
	 * Private links and outcomes are per person: never page-cache them.
	 */
	public function no_cache(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['feriae_waitlist'] ) || isset( $_GET['feriae_waitlist_result'] ) ) {
			nocache_headers();
		}
	}

	public function list_entries( WP_REST_Request $request ): WP_REST_Response {
		$result = ( new Waitlist() )->query(
			array(
				'event_id' => (int) $request['event'],
				'status'   => sanitize_key( (string) $request['status'] ),
				'search'   => (string) $request['search'],
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
			)
		);
		$types = new TicketTypes();
		$dates = array();
		$items = array_map(
			static function ( WaitlistEntry $e ) use ( $types, &$dates ): array {
				$type = $types->get( $e->ticket_type_id );
				return array_merge(
					$e->to_array(),
					array(
						'event_title' => PlainText::title( $e->event_id ),
						'date'        => $types->date_label( $e->ticket_type_id, $dates ),
						'type_name'   => $type ? ( 'rsvp' === $type->kind ? __( 'RSVP', 'feriae' ) : $type->name ) : '',
						'answers'     => self::answers( $e, $type ),
					)
				);
			},
			$result['items']
		);
		$response = new WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		return $response;
	}

	/**
	 * Guests' details and everyone's answers, labelled for the organiser
	 * ("Guest 2: Name", "Guest 2: Dietary needs").
	 *
	 * @return array<int, array{key: string, label: string, value: string}>
	 */
	private static function answers( WaitlistEntry $entry, ?TicketType $type ): array {
		$out = array();
		foreach ( $entry->people as $i => $person ) {
			$rows = Fields::labelled( (array) ( $person['fields'] ?? array() ), $type );
			if ( $i > 0 ) {
				$contact = array_filter(
					array(
						'name'  => (string) ( $person['name'] ?? '' ),
						'email' => (string) ( $person['email'] ?? '' ),
					)
				);
				foreach ( $contact as $key => $value ) {
					array_unshift(
						$rows,
						array(
							'key'   => $key,
							'label' => 'name' === $key ? __( 'Name', 'feriae' ) : __( 'Email', 'feriae' ),
							'value' => $value,
						)
					);
				}
			}
			foreach ( $rows as $row ) {
				$out[] = array(
					'key'   => $i . '-' . $row['key'],
					/* translators: 1: who, e.g. "Guest 2", 2: question */
					'label' => $i > 0 ? sprintf( __( '%1$s: %2$s', 'feriae' ), Fields::person_label( (int) $i, true ), $row['label'] ) : $row['label'],
					'value' => $row['value'],
				);
			}
		}
		return $out;
	}

	public function entry_action( WP_REST_Request $request ): WP_REST_Response {
		$entry = ( new Waitlist() )->get( (int) $request['id'] );
		if ( ! ( new WaitlistService() )->remove( $entry ) ) {
			return new WP_REST_Response( array( 'message' => __( 'This person is no longer waiting.', 'feriae' ) ), 409 );
		}
		return new WP_REST_Response( ( new Waitlist() )->get( $entry->id )->to_array() );
	}

	public function menu(): void {
		add_submenu_page( PostTypes::menu_parent( feriae()->settings() ), __( 'Waitlist', 'feriae' ), __( 'Waitlist', 'feriae' ), 'edit_posts', self::SLUG, array( $this, 'render' ) );
	}

	public function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ) {
			\Feriae\Modules\Rsvp\Admin::enqueue_bundle();
		}
	}

	public function render(): void {
		printf(
			'<div id="feriae-attendance" class="feriae-admin" data-screen="waitlist" data-events="%s" data-event="%d"></div>',
			esc_attr( (string) wp_json_encode( \Feriae\Modules\Rsvp\Admin::events() ) ),
			absint( $_GET['event'] ?? 0 ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
	}

	/**
	 * The "leave the waitlist" form shown behind a private link.
	 */
	public static function leave_form( WaitlistEntry $entry, string $token, string $anchor ): string {
		$waitlist = new Waitlist();
		$type     = ( new TicketTypes() )->get( $entry->ticket_type_id );
		$what     = $type && 'paid' === $type->kind ? $entry->quantity . ' × ' . $type->name : sprintf(
			/* translators: %d: number of people */
			_n( '%d person', '%d people', $entry->quantity, 'feriae' ),
			$entry->quantity
		);
		$statuses = array(
			/* translators: 1: what they're waiting for, 2: place in line */
			WaitlistEntry::WAITING => sprintf( __( 'You’re on the waitlist for %1$s (#%2$d in line).', 'feriae' ), $what, $waitlist->position( $entry ) ),
			WaitlistEntry::OFFERED => __( 'Don’t need them any more? Release them for the next person in line.', 'feriae' ),
			WaitlistEntry::CLAIMED => __( 'You got a spot from the waitlist.', 'feriae' ),
			WaitlistEntry::EXPIRED => __( 'Your hold expired and passed to the next person in line.', 'feriae' ),
		);
		$status   = $statuses[ $entry->status ] ?? __( 'You’re no longer on the waitlist.', 'feriae' );

		$html = '<div class="feriae-waitlist__entry" role="status" tabindex="-1"><p>' . esc_html( $status ) . '</p>';
		if ( in_array( $entry->status, array( WaitlistEntry::WAITING, WaitlistEntry::OFFERED ), true ) ) {
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wp-on--submit="actions.leaveWaitlist">';
			$html .= '<input type="hidden" name="action" value="feriae_waitlist_leave">' . Guard::nonce_field( 'feriae_waitlist_leave' ) . '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
			$html .= '<input type="hidden" name="event_id" value="' . esc_attr( (string) $entry->event_id ) . '"><input type="hidden" name="anchor" value="' . esc_attr( $anchor ) . '">';
			$html .= '<button type="submit" class="feriae-waitlist__leave">' . esc_html( WaitlistEntry::OFFERED === $entry->status ? __( 'No thanks, release these tickets', 'feriae' ) : __( 'Leave the waitlist', 'feriae' ) ) . '</button></form>';
		}
		return $html . '</div>';
	}

	public static function result_text( string $code ): string {
		$messages = array(
			'waitlisted'   => WaitlistService::joined_text(),
			'closed'       => __( 'The waitlist for this is closed.', 'feriae' ),
			'left'         => __( 'You’ve left the waitlist.', 'feriae' ),
			'available'    => __( 'Good news: there’s room now, so you can book directly.', 'feriae' ),
			'rate_limited' => __( 'Too many requests from your connection. Please try again later.', 'feriae' ),
			'mail_busy'    => Guard::mail_budget_text(),
			'stale'        => Guard::stale_text(),
		);
		return $messages[ $code ] ?? __( 'Please check the form and try again.', 'feriae' );
	}
}
