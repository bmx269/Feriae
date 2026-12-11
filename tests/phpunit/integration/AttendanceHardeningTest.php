<?php
/**
 * Hardening of RSVPs, waitlists, privacy erasure, staff attendee edits, and
 * what protected events disclose (audit hardening notes).
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Attendee;
use Feriae\Attendance\Attendees;
use Feriae\Attendance\Guard;
use Feriae\Attendance\Privacy;
use Feriae\Attendance\Schema;
use Feriae\Attendance\TicketTypes;
use Feriae\Attendance\Waitlist;
use Feriae\Attendance\WaitlistEntry;
use Feriae\Attendance\WaitlistService;
use Feriae\Content\EventStatus;
use Feriae\Frontend\CalendarView;
use Feriae\Integrations\BlockBindings;
use Feriae\Modules\Rsvp\Service;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\Gateways;
use Feriae\Modules\Tickets\Module as Tickets;
use Feriae\Attendance\Orders;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class AttendanceHardeningTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( AbstractGateway::OPTION, array( 'manual' => array( 'enabled' => true ) ) );
		Gateways::reset();
		reset_phpmailer_instance();
	}

	public function tear_down(): void {
		unset( $_GET['feriae_s'], $_GET['feriae_month'], $_GET['feriae_view'] );
		parent::tear_down();
	}

	private function rsvp_event( int $capacity, array $config = array(), array $post = array() ): int {
		$day = current_datetime()->modify( '+8 days' )->format( 'Y-m-d' );
		$id  = $this->event( array( '_feriae_start' => "{$day} 18:00:00", '_feriae_end' => "{$day} 20:00:00" ), $post );
		update_post_meta( $id, Service::META_KEY, array_merge( array( 'enabled' => true, 'capacity' => $capacity, 'max_per_response' => 3, 'waitlist' => true ), $config ) );
		$this->rows( $id );
		return $id;
	}

	private function respond( int $event, string $email, int $qty = 1, array $extra = array() ) {
		return ( new Service() )->respond(
			$event,
			$extra + array(
				'name'     => 'Person',
				'email'    => $email,
				'status'   => 'going',
				'quantity' => $qty,
				'ts'       => Guard::sign_timestamp( time() - 30 ),
				'ip'       => '192.0.2.' . wp_rand( 1, 254 ),
			)
		);
	}

	private function type( int $event ) {
		return ( new TicketTypes() )->find( $event, Service::TYPE_KEY );
	}

	private function last_token( string $param ): string {
		$mails = tests_retrieve_phpmailer_instance()->mock_sent;
		preg_match( '/' . $param . '=([a-f0-9]+)/', (string) end( $mails )['body'], $m );
		return $m[1] ?? '';
	}

	private function staff_update( int $attendee_id, array $body ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/feriae/v1/attendees/' . $attendee_id );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	private function editor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	// 1. A staff cancellation can't be undone through the attendee's link.

	public function test_staff_cancellation_ends_the_change_link(): void {
		$event = $this->rsvp_event( 5 );
		$this->respond( $event, 'ada@example.com', 2 );
		$token  = $this->last_token( 'feriae_rsvp_token' );
		$people = ( new Attendees() )->query( array( 'event_id' => $event ) )['items'];
		$this->assertSame( 2, $this->type( $event )->sold );

		$this->editor();
		usort( $people, static fn( Attendee $a, Attendee $b ) => $a->id <=> $b->id );
		$guest = $people[1]; // The guest, not the respondent.
		$this->assertSame( 200, $this->staff_update( $guest->id, array( 'status' => 'cancelled' ) )->get_status() );
		$this->assertSame( 1, $this->type( $event )->sold );

		$mails  = count( tests_retrieve_phpmailer_instance()->mock_sent );
		$revive = $this->respond( $event, 'ada@example.com', 2, array( 'token' => $token ) );
		$this->assertNull( $revive->group, 'The old link can’t bring the cancelled guest back.' );
		$this->assertCount( $mails, tests_retrieve_phpmailer_instance()->mock_sent, 'Nor does answering as a new response mail a fresh link.' );
		$this->assertFalse( ( new Service() )->cancel( $token )->ok, 'Nor change the response in any other way.' );
		$this->assertSame( array(), ( new Service() )->response_for_token( $token ) );
		$this->assertCount( 2, ( new Attendees() )->query( array( 'event_id' => $event ) )['items'], 'No new response either.' );

		$this->assertSame( 1, $this->type( $event )->sold, 'Seats unchanged by the refused attempts.' );
		$statuses = array_map( static fn( Attendee $a ) => $a->status, ( new Attendees() )->group( $guest->group_uuid ) );
		$this->assertSame( array( Attendee::GOING, Attendee::CANCELLED ), $statuses );
	}

	public function test_a_link_revoked_after_lookup_changes_nothing(): void {
		$event = $this->rsvp_event( 5 );
		$this->respond( $event, 'ada@example.com' );
		$token = $this->last_token( 'feriae_rsvp_token' );
		$group = ( new Attendees() )->find_group_by_token( $token );

		// Staff cancel between the link's lookup and its claim on the rows.
		add_filter(
			'query',
			$hook = static function ( string $sql ) use ( $group ) {
				static $done = false;
				if ( ! $done && str_contains( $sql, 'chg_going' ) && str_starts_with( ltrim( $sql ), 'UPDATE' ) ) {
					$done = true;
					( new Attendees() )->revoke_link( $group );
				}
				return $sql;
			}
		);
		$result = ( new Service() )->cancel( $token );
		remove_filter( 'query', $hook );

		$this->assertSame( 'invalid', $result->code );
		$this->assertSame( Attendee::GOING, ( new Attendees() )->group( $group )[0]->status, 'Rows given back unchanged.' );
		$this->assertSame( 1, $this->type( $event )->sold );
	}

	// 2. Waitlists close with booking.

	public function test_waitlist_join_is_refused_after_the_rsvp_deadline(): void {
		$past  = current_datetime()->modify( '-1 hour' )->format( 'Y-m-d H:i:s' );
		$event = $this->rsvp_event( 1, array( 'deadline' => $past ) );
		$type  = $this->type( $event );
		( new TicketTypes() )->reserve( $type->id, 1 ); // Full.
		$type = $this->type( $event );

		$joined = ( new WaitlistService() )->join( $type, array( 'name' => 'Late', 'email' => 'late@example.com' ) );
		$this->assertSame( 'closed', $joined->code );

		// The public waitlist route, which takes any ticket type id, says the same.
		$request = new \WP_REST_Request( 'POST', '/feriae/v1/events/' . $event . '/waitlist' );
		$request->set_body_params(
			array(
				'ticket_type_id' => $type->id,
				'name'           => 'Late',
				'email'          => 'late@example.com',
				'ts'             => Guard::sign_timestamp( time() - 30 ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'closed', $response->get_data()['code'] );
		$this->assertSame( 0, ( new WaitlistService() )->waiting_count( $type->id ) );
	}

	public function test_nobody_is_promoted_on_a_cancelled_date(): void {
		$event = $this->rsvp_event( 1 );
		$this->respond( $event, 'ada@example.com' );
		$token = $this->last_token( 'feriae_rsvp_token' );
		$this->assertSame( 'waitlisted', $this->respond( $event, 'wait@example.com', 1, array( 'status' => 'waitlist' ) )->code );

		$this->assertTrue( EventStatus::set( $event, EventStatus::CANCELLED, 'Closed for repairs.' ) );
		$this->rows( $event );
		( new Attendees() )->set_group_status( ( new Attendees() )->find_group_by_token( $token ), Attendee::CANCELLED );
		( new TicketTypes() )->release( $this->type( $event )->id, 1 );

		$this->assertSame( 0, $this->type( $event )->sold, 'No seats taken for the cancelled date.' );
		$this->assertSame( WaitlistEntry::WAITING, ( new Waitlist() )->queue( $this->type( $event )->id )[0]->status );
		$this->assertSame( 0, ( new Attendees() )->counts( $event )['going'] );
	}

	public function test_no_ticket_offer_after_sales_end(): void {
		$day   = current_datetime()->modify( '+8 days' )->format( 'Y-m-d' );
		$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ) );
		$this->rows( $event );
		update_post_meta( $event, Tickets::META_KEY, array( array( 'key' => 'ga', 'name' => 'General', 'price' => '20', 'capacity' => 1, 'max_per_order' => 2, 'waitlist' => true ) ) );
		$repo  = new TicketTypes();
		$type  = $repo->find( $event, Tickets::KEY_PREFIX . 'ga' );
		$order = ( new Checkout() )->place( $event, array( 'name' => 'Buyer', 'email' => 'buyer@example.com', 'tickets' => array( $type->id => 1 ), 'gateway' => 'manual', 'ts' => Guard::sign_timestamp( time() - 30 ), 'ip' => '198.51.100.9' ) );
		$this->assertTrue( $order->ok, $order->message );
		$this->assertTrue( ( new WaitlistService() )->join( $repo->get( $type->id ), array( 'name' => 'Wait', 'email' => 'wait@example.com' ) )->ok );

		global $wpdb;
		$wpdb->update( Schema::ticket_types(), array( 'sale_end_utc' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $type->id ) ); // phpcs:ignore WordPress.DB
		( new Checkout() )->release( ( new Orders() )->get( $order->order->id ), \Feriae\Attendance\Order::CANCELLED );

		$entry = ( new Waitlist() )->query( array( 'event_id' => $event ) )['items'][0];
		$this->assertSame( WaitlistEntry::WAITING, $entry->status, 'No seats held for tickets nobody can buy.' );
		$this->assertSame( 0, $repo->get( $type->id )->sold );
	}

	// 3. Erasing someone's data gives back seats held for them.

	public function test_erasing_an_offered_entry_releases_its_seats(): void {
		$day   = current_datetime()->modify( '+8 days' )->format( 'Y-m-d' );
		$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ) );
		$this->rows( $event );
		update_post_meta( $event, Tickets::META_KEY, array( array( 'key' => 'ga', 'name' => 'General', 'price' => '20', 'capacity' => 2, 'max_per_order' => 2, 'waitlist' => true ) ) );
		$repo  = new TicketTypes();
		$type  = $repo->find( $event, Tickets::KEY_PREFIX . 'ga' );
		$order = ( new Checkout() )->place( $event, array( 'name' => 'Buyer', 'email' => 'buyer@example.com', 'tickets' => array( $type->id => 2 ), 'gateway' => 'manual', 'ts' => Guard::sign_timestamp( time() - 30 ), 'ip' => '198.51.100.9' ) );
		$service = new WaitlistService();
		$service->join( $repo->get( $type->id ), array( 'name' => 'Erase', 'email' => 'erase@example.com', 'quantity' => 2 ) );
		$service->join( $repo->get( $type->id ), array( 'name' => 'Next', 'email' => 'next@example.com', 'quantity' => 2 ) );
		( new Checkout() )->release( ( new Orders() )->get( $order->order->id ), \Feriae\Attendance\Order::CANCELLED );
		$entries = ( new Waitlist() )->query( array( 'event_id' => $event ) )['items'];
		$this->assertSame( array( 'offered', 'waiting' ), array_map( static fn( $e ) => $e->status, $entries ) );
		$this->assertSame( 2, $repo->get( $type->id )->sold );

		Privacy::erase( 'erase@example.com' );

		$entries = ( new Waitlist() )->query( array( 'event_id' => $event ) )['items'];
		$this->assertCount( 1, $entries, 'The erased entry is gone.' );
		$this->assertSame( 'next@example.com', $entries[0]->email );
		$this->assertSame( WaitlistEntry::OFFERED, $entries[0]->status, 'Its held seats passed to the next person, as a declined offer does.' );
		$this->assertSame( 2, $repo->get( $type->id )->sold, 'Exactly the seats held for the new offer.' );
	}

	// 4. Staff edits follow the booking rules.

	public function test_staff_can_not_confirm_tickets_outside_their_order(): void {
		$day   = current_datetime()->modify( '+8 days' )->format( 'Y-m-d' );
		$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ) );
		$this->rows( $event );
		update_post_meta( $event, Tickets::META_KEY, array( array( 'key' => 'ga', 'name' => 'General', 'price' => '20', 'capacity' => 5 ) ) );
		$type  = ( new TicketTypes() )->find( $event, Tickets::KEY_PREFIX . 'ga' );
		$group = ( new Attendees() )->create_group( array( 'name' => 'Unpaid', 'email' => 'unpaid@example.com', 'status' => 'pending', 'ticket_type_id' => $type->id, 'event_id' => $event ), 1 );
		$row   = ( new Attendees() )->group( $group )[0];
		$this->editor();

		foreach ( array( 'going', 'cancelled' ) as $status ) {
			$response = $this->staff_update( $row->id, array( 'status' => $status ) );
			$this->assertSame( 409, $response->get_status(), $status );
			$this->assertSame( 'feriae_invalid_transition', $response->get_data()['code'] );
		}
		$response = $this->staff_update( $row->id, array( 'checked_in' => true ) );
		$this->assertSame( 'feriae_not_going', $response->get_data()['code'], 'Not checked in while unpaid.' );
		$row = ( new Attendees() )->get( $row->id );
		$this->assertSame( 'pending', $row->status );
		$this->assertNull( $row->checked_in_utc );

		( new Attendees() )->set_status( $row->id, Attendee::CANCELLED );
		$this->assertSame( 'feriae_invalid_transition', $this->staff_update( $row->id, array( 'status' => 'going' ) )->get_data()['code'], 'A cancelled ticket needs a new order.' );
		$this->assertSame( 0, ( new TicketTypes() )->get( $type->id )->sold );
	}

	public function test_staff_reinstating_an_rsvp_respects_capacity(): void {
		$event = $this->rsvp_event( 1, array( 'waitlist' => false ) );
		$this->respond( $event, 'ada@example.com' );
		$ada = ( new Attendees() )->query( array( 'event_id' => $event ) )['items'][0];
		$this->editor();

		$this->assertSame( 'cancelled', $this->staff_update( $ada->id, array( 'status' => 'cancelled' ) )->get_data()['status'] );
		$this->respond( $event, 'grace@example.com' ); // Takes the freed seat.
		$this->assertSame( 1, $this->type( $event )->sold );

		$response = $this->staff_update( $ada->id, array( 'status' => 'going' ) );
		$this->assertSame( 'feriae_full', $response->get_data()['code'] );
		$this->assertSame( Attendee::CANCELLED, ( new Attendees() )->get( $ada->id )->status );

		update_post_meta( $event, Service::META_KEY, array( 'enabled' => true, 'capacity' => 2, 'waitlist' => false ) );
		$this->assertSame( 'going', $this->staff_update( $ada->id, array( 'status' => 'going' ) )->get_data()['status'] );
		$this->assertSame( 2, $this->type( $event )->sold );
	}

	public function test_staff_check_in_keeps_the_first_time_and_needs_going(): void {
		$event = $this->rsvp_event( 3 );
		$this->respond( $event, 'ada@example.com' );
		$ada = ( new Attendees() )->query( array( 'event_id' => $event ) )['items'][0];
		$this->editor();

		$this->assertTrue( $this->staff_update( $ada->id, array( 'checked_in' => true ) )->get_data()['checked_in'] );
		global $wpdb;
		$wpdb->update( Schema::attendees(), array( 'checked_in_utc' => '2020-01-01 10:00:00' ), array( 'id' => $ada->id ) ); // phpcs:ignore WordPress.DB
		$this->staff_update( $ada->id, array( 'checked_in' => true ) );
		$this->assertSame( '2020-01-01 10:00:00', ( new Attendees() )->get( $ada->id )->checked_in_utc, 'A second check-in doesn’t rewrite the first.' );

		$this->assertSame( 'feriae_checked_in', $this->staff_update( $ada->id, array( 'status' => 'cancelled' ) )->get_data()['code'] );
		$this->assertSame( 'cancelled', $this->staff_update( $ada->id, array( 'status' => 'cancelled', 'checked_in' => false ) )->get_data()['status'] );
		$this->assertSame( 'feriae_not_going', $this->staff_update( $ada->id, array( 'checked_in' => true ) )->get_data()['code'] );
		$this->assertNull( ( new Attendees() )->get( $ada->id )->checked_in_utc );
		$this->assertSame( 0, $this->type( $event )->sold );
	}

	// 5. Joining a waitlist doesn't reveal who is on it.

	public function test_waitlist_join_reply_does_not_reveal_an_existing_entry(): void {
		$event = $this->rsvp_event( 1 );
		$this->respond( $event, 'ada@example.com' );
		$type    = $this->type( $event );
		$service = new WaitlistService();
		$ip      = '198.51.100.77';

		$new   = $service->join( $type, array( 'name' => 'Grace', 'email' => 'grace@example.com', 'ip' => $ip ) );
		$again = $service->join( $type, array( 'name' => 'Grace', 'email' => 'grace@example.com', 'ip' => $ip ) );
		$this->assertSame( $new->to_array(), $again->to_array(), 'Same reply for a new and an existing address.' );
		$this->assertArrayNotHasKey( 'position', $new->to_array(), 'No place in line in the public reply.' );

		// Probing known addresses counts toward the per-connection limit.
		for ( $n = 2; $n < WaitlistService::RATE; $n++ ) {
			$this->assertTrue( $service->join( $type, array( 'name' => 'Grace', 'email' => 'grace@example.com', 'ip' => $ip ) )->ok );
		}
		$this->assertSame( 'rate_limited', $service->join( $type, array( 'name' => 'Grace', 'email' => 'grace@example.com', 'ip' => $ip ) )->code );
		$this->assertSame( 1, $service->waiting_count( $type->id ) );
	}

	// 6 and 7. Protected events: bound values and the popup.

	private function protected_event(): array {
		$venue = self::factory()->post->create( array( 'post_type' => 'feriae_venue', 'post_title' => 'Secret Hall', 'post_status' => 'publish' ) );
		update_post_meta( $venue, '_feriae_city', 'Hidden City' );
		$organizer = self::factory()->post->create( array( 'post_type' => 'feriae_organizer', 'post_title' => 'Org', 'post_status' => 'publish' ) );
		$id        = $this->event(
			array(
				'_feriae_start'         => '2030-05-12 10:00:00',
				'_feriae_end'           => '2030-05-12 11:00:00',
				'_feriae_venue_id'      => $venue,
				'_feriae_organizer_ids' => array( $organizer ),
				'_feriae_cost'          => '$10',
				'_feriae_url'           => 'https://example.com/members',
			),
			array(
				'post_title'    => 'Members meeting',
				'post_password' => 'secret',
			)
		);
		$this->rows( $id );
		return array( $id, $venue );
	}

	public function test_bound_values_are_empty_until_the_password_is_entered(): void {
		list( $id ) = $this->protected_event();
		$block      = new \WP_Block(
			array(
				'blockName'    => 'core/paragraph',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'postId' => $id )
		);
		$GLOBALS['post'] = get_post( $id );
		setup_postdata( $GLOBALS['post'] );
		$bindings = new BlockBindings();

		foreach ( array_keys( BlockBindings::fields() ) as $key ) {
			$this->assertSame( '', $bindings->get_value( array( 'key' => $key ), $block ), $key );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '$10', $bindings->get_value( array( 'key' => 'cost' ), $block ), 'Editors still see them, as in the event-details block.' );
		wp_reset_postdata();
	}

	public function test_popup_shows_no_more_than_event_details_for_a_protected_event(): void {
		list( $id ) = $this->protected_event();
		$elements   = array();
		foreach ( array( 'date', 'venue', 'address', 'organizers', 'cost', 'excerpt', 'links', 'website' ) as $key ) {
			$elements[] = array( 'key' => $key, 'show' => true );
		}
		update_option( Settings::OPTION, array( 'register_event_type' => true, 'popup' => array( 'elements' => $elements ) ) );

		$this->assertSame( '', \Feriae\Frontend\EventDetails::render( $id ), 'The event page shows nothing before the password.' );
		$data = CalendarView::popup_data( feriae()->occurrences()->on_date( $id, '2030-05-12' ) );
		foreach ( array( 'venue', 'address', 'organizers', 'cost', 'website' ) as $key ) {
			$this->assertEmpty( $data[ $key ] ?? '', $key );
		}
		$this->assertNotEmpty( $data['when'], 'The date, which the calendar shows anyway, stays.' );
		$this->assertStringNotContainsString( 'Secret Hall', (string) wp_json_encode( $data ) );
	}

	// 8. Search terms in calendar links.

	public function test_search_terms_are_encoded_in_calendar_links(): void {
		$this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ), array( 'post_title' => 'Tom & Jerry #1' ) );
		$_GET['feriae_month'] = '2030-05';
		$_GET['feriae_s']     = 'Tom & Jerry #1+2';
		$html                 = ( new CalendarView( array( 'views' => array( 'month', 'list' ) ) ) )->render();

		$this->assertSame( 1, preg_match( '/class="feriae-calendar__view" href="([^"]+feriae_view=list[^"]*)"/', $html, $m ), 'A view link.' );
		parse_str( (string) wp_parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $query );
		$this->assertSame( 'Tom & Jerry #1+2', $query['feriae_s'], 'The whole search survives the link.' );
		$this->assertSame( 'list', $query['feriae_view'] );
		$this->assertSame( '2030-05', $query['feriae_month'] );
	}
}
