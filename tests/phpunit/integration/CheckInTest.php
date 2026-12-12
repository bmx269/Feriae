<?php
/**
 * Passes, QR codes, and door check-in.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Attendee;
use Feriae\Attendance\Attendees;
use Feriae\Attendance\Guard;
use Feriae\Attendance\Pass;
use Feriae\Attendance\QrCode;
use Feriae\Modules\Rsvp\Service as Rsvp;
use Feriae\Tests\TestCase;

final class CheckInTest extends TestCase {

	private int $event;

	/** When bookings for $event close: after it ends. */
	private string $open;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		// Today's event, still open whatever the time of day: it runs to the
		// end of tomorrow, and bookings close after that (by default they
		// close when the event starts, which a fixed start time passes late
		// in the evening).
		$day         = current_datetime()->format( 'Y-m-d' );
		$tomorrow    = current_datetime()->modify( '+1 day' )->format( 'Y-m-d' );
		$this->open  = current_datetime()->modify( '+2 days' )->format( 'Y-m-d' ) . ' 23:59:00';
		$this->event = $this->event(
			array(
				'_feriae_start' => "{$day} 00:00:00",
				'_feriae_end'   => "{$tomorrow} 23:59:00",
			),
			array( 'post_title' => 'Tonight' )
		);
		update_post_meta(
			$this->event,
			Rsvp::META_KEY,
			array(
				'enabled'          => true,
				'max_per_response' => 2,
				'deadline'         => $this->open,
			)
		);
	}

	/** @return Attendee[] */
	private function rsvp( int $people = 1 ): array {
		$result = ( new Rsvp() )->respond(
			$this->event,
			array(
				'name'     => 'Ada Lovelace',
				'email'    => 'ada@example.com',
				'quantity' => $people,
				'ts'       => Guard::sign_timestamp( time() - 10 ),
				'ip'       => '203.0.113.' . wp_rand( 1, 250 ),
			)
		);
		$this->assertTrue( $result->ok, $result->message );
		return ( new Attendees() )->group( $result->group );
	}

	private function staff(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	private function request( string $method, array $params ) {
		$request = new \WP_REST_Request( $method, '/feriae/v1/check-in' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	public function test_qr_matrix(): void {
		$matrix = QrCode::matrix( 'HELLO' );
		$this->assertCount( 21, $matrix, 'Version 1 is 21 modules square.' );
		// Finder pattern corners: dark ring, light ring, dark centre.
		foreach ( array( array( 0, 0 ), array( 0, 14 ), array( 14, 0 ) ) as list( $y, $x ) ) {
			$this->assertTrue( $matrix[ $y ][ $x ] );
			$this->assertFalse( $matrix[ $y + 1 ][ $x + 1 ] );
			$this->assertTrue( $matrix[ $y + 3 ][ $x + 3 ] );
		}
		$this->assertCount( 57, QrCode::matrix( str_repeat( 'x', 213 ) ), 'Version 10 holds 213 bytes.' );
		$this->assertNull( QrCode::matrix( str_repeat( 'x', 214 ) ) );

		$svg = QrCode::svg( 'HELLO', 'Code "X"' );
		$this->assertStringStartsWith( '<svg class="feriae-qr"', $svg );
		$this->assertStringContainsString( 'role="img" aria-label="Code &quot;X&quot;"', $svg );
		$this->assertStringContainsString( 'viewBox="0 0 29 29"', $svg, 'Four-module quiet zone.' );
	}

	public function test_pass_links_are_signed(): void {
		$attendee = $this->rsvp()[0];
		$url      = Pass::url( $attendee );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$this->assertSame( $attendee->id, Pass::attendee( $query['feriae_pass'] )->id );
		$this->assertNull( Pass::attendee( $attendee->uuid . '.' . str_repeat( '0', 32 ) ), 'A made-up signature.' );
		$this->assertNull( Pass::attendee( 'nonsense' ) );

		$page = Pass::page( $attendee );
		$this->assertStringContainsString( '<h1>Tonight</h1>', $page );
		$this->assertStringContainsString( '<svg class="feriae-qr"', $page );
		$this->assertStringContainsString( 'aria-label="QR code for check-in code ' . $attendee->security_code . '"', $page );
		$this->assertStringContainsString( '<code class="feriae-pass__code">' . $attendee->security_code . '</code>', $page );
		$this->assertStringContainsString( '<meta name="robots" content="noindex, nofollow">', $page );

		( new Attendees() )->set_status( $attendee->id, Attendee::CANCELLED );
		$cancelled = Pass::page( ( new Attendees() )->get( $attendee->id ) );
		$this->assertStringContainsString( 'This pass is no longer valid', $cancelled );
		$this->assertStringNotContainsString( '<svg', $cancelled );

		$this->assertStringContainsString( 'isn’t valid', Pass::page( null ) );
	}

	public function test_confirmation_email_links_each_persons_pass(): void {
		$people = $this->rsvp( 2 );
		$body   = tests_retrieve_phpmailer_instance()->get_sent()->body;
		$this->assertStringContainsString( 'Passes (show one per person at the door', $body );
		foreach ( $people as $attendee ) {
			$this->assertStringContainsString( Pass::url( $attendee ), $body );
		}
	}

	public function test_check_in_at_the_door(): void {
		$attendee = $this->rsvp()[0];
		$this->staff();

		$found = $this->request( 'GET', array( 'code' => strtolower( $attendee->security_code ) ) );
		$this->assertSame( 200, $found->get_status() );
		$this->assertSame( 'found', $found->get_data()['result'] );
		$this->assertSame( 'Ada Lovelace', $found->get_data()['attendee']['name'] );
		$this->assertFalse( $found->get_data()['attendee']['checked_in'], 'Looking up doesn’t check in.' );

		$done = $this->request( 'POST', array( 'code' => Pass::check_in_url( $attendee ) ) )->get_data();
		$this->assertSame( 'checked_in', $done['result'], 'A scanned link works too.' );
		$this->assertSame(
			array(
				'checked_in' => 1,
				'going'      => 1,
			),
			$done['counts']
		);
		$this->assertSame( array(), $done['warnings'] );

		$again = $this->request( 'POST', array( 'code' => $attendee->security_code ) )->get_data();
		$this->assertSame( 'already', $again['result'] );
		$this->assertStringStartsWith( 'Already checked in at ', $again['message'] );

		$undo = $this->request(
			'POST',
			array(
				'code' => $attendee->security_code,
				'undo' => true,
			)
		)->get_data();
		$this->assertSame( 'undone', $undo['result'] );
		$this->assertNull( ( new Attendees() )->get( $attendee->id )->checked_in_utc );
	}

	public function test_only_staff_for_that_event(): void {
		$attendee = $this->rsvp()[0];

		$this->assertSame( 401, $this->request( 'POST', array( 'code' => $attendee->security_code ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->request( 'POST', array( 'code' => $attendee->security_code ) )->get_status() );

		// An author can open the screen, but this isn't their event: same answer as a wrong code.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 404, $this->request( 'POST', array( 'code' => $attendee->security_code ) )->get_status() );
		$this->assertSame( 404, $this->request( 'POST', array( 'code' => 'NOSUCHCODE' ) )->get_status() );
		$this->assertNull( ( new Attendees() )->get( $attendee->id )->checked_in_utc );
	}

	public function test_warns_when_payment_is_due_at_the_door(): void {
		update_option( \Feriae\Modules\Tickets\AbstractGateway::OPTION, array( 'manual' => array( 'enabled' => true ) ) );
		\Feriae\Modules\Tickets\Gateways::reset();
		update_post_meta(
			$this->event,
			\Feriae\Modules\Tickets\Module::META_KEY,
			array(
				array(
					'key'      => 'adult',
					'name'     => 'Adult',
					'price'    => '15',
					'sale_end' => $this->open,
				),
			)
		);
		$type   = current( ( new \Feriae\Modules\Tickets\Checkout() )->ticket_types( $this->event ) );
		$result = ( new \Feriae\Modules\Tickets\Checkout() )->place(
			$this->event,
			array(
				'name'    => 'Grace Hopper',
				'email'   => 'grace@example.com',
				'tickets' => array( $type->id => 2 ),
				'gateway' => 'manual',
				'ts'      => Guard::sign_timestamp( time() - 10 ),
				'ip'      => '198.51.100.20',
			)
		);
		$this->assertTrue( $result->ok, $result->message );
		$this->staff();

		$code = ( new Attendees() )->group( $result->order->uuid )[0]->security_code;
		$data = $this->request( 'POST', array( 'code' => $code ) )->get_data();
		$this->assertSame( 'checked_in', $data['result'] );
		$this->assertSame( array( 'unpaid' ), array_column( $data['warnings'], 'code' ) );
		$this->assertStringContainsString( '30.00', $data['warnings'][0]['message'] );
	}

	public function test_refuses_cancelled_bookings_and_warns_about_other_dates(): void {
		$attendee = $this->rsvp()[0];
		$this->staff();

		( new Attendees() )->set_status( $attendee->id, Attendee::CANCELLED );
		$refused = $this->request( 'POST', array( 'code' => $attendee->security_code ) );
		$this->assertSame( 409, $refused->get_status() );
		$this->assertStringContainsString( 'cancelled', $refused->get_data()['message'] );

		$later = $this->event( array( '_feriae_start' => current_datetime()->modify( '+3 days' )->format( 'Y-m-d' ) . ' 19:00:00' ) );
		update_post_meta( $later, Rsvp::META_KEY, array( 'enabled' => true ) );
		$result = ( new Rsvp() )->respond(
			$later,
			array(
				'name'  => 'Grace',
				'email' => 'grace@example.com',
				'ts'    => Guard::sign_timestamp( time() - 10 ),
				'ip'    => '203.0.113.77',
			)
		);
		$code   = ( new Attendees() )->group( $result->group )[0]->security_code;
		$data   = $this->request( 'POST', array( 'code' => $code ) )->get_data();
		$this->assertSame( 'checked_in', $data['result'], 'Staff decide; it isn’t blocked.' );
		$this->assertSame( array( 'other_date' ), array_column( $data['warnings'], 'code' ) );
	}

	private function list_request( string $method, int $event, array $params = array() ) {
		$request = new \WP_REST_Request( $method, "/feriae/v1/check-in/dates/{$event}/0" );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	/** An RSVP for an event on another day, from someone else. */
	private function later_rsvp(): Attendee {
		$later = $this->event( array( '_feriae_start' => current_datetime()->modify( '+3 days' )->format( 'Y-m-d' ) . ' 19:00:00' ), array( 'post_title' => 'Later' ) );
		update_post_meta( $later, Rsvp::META_KEY, array( 'enabled' => true ) );
		$result = ( new Rsvp() )->respond(
			$later,
			array(
				'name'  => 'Grace',
				'email' => 'grace@example.com',
				'ts'    => Guard::sign_timestamp( time() - 10 ),
				'ip'    => '203.0.113.77',
			)
		);
		return ( new Attendees() )->group( $result->group )[0];
	}

	public function test_earlier_dates_list_the_latest_first(): void {
		global $wpdb;
		// Booked while upcoming, then moved into the past. Recent is made
		// first, so an order by ID alone would put Older first.
		$moved = array();
		foreach ( array( 'Recent' => '-2 days', 'Older' => '-5 days' ) as $title => $when ) {
			$id = $this->event( array( '_feriae_start' => current_datetime()->modify( '+3 days' )->format( 'Y-m-d' ) . ' 19:00:00' ), array( 'post_title' => $title ) );
			update_post_meta( $id, Rsvp::META_KEY, array( 'enabled' => true ) );
			$result = ( new Rsvp() )->respond(
				$id,
				array(
					'name'  => 'Grace',
					'email' => strtolower( $title ) . '@example.com',
					'ts'    => Guard::sign_timestamp( time() - 10 ),
					'ip'    => '203.0.113.' . wp_rand( 1, 250 ),
				)
			);
			$this->assertTrue( $result->ok, $result->message );
			$moved[ $id ] = current_datetime()->modify( $when )->format( 'Y-m-d' );
		}
		foreach ( $moved as $id => $day ) {
			$wpdb->update( \Feriae\Installer::occurrences_table(), array( 'start_local' => "{$day} 19:00:00", 'end_local' => "{$day} 21:00:00" ), array( 'event_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$this->staff();

		$request = new \WP_REST_Request( 'GET', '/feriae/v1/check-in/dates' );
		$request->set_param( 'when', 'past' );
		$this->assertSame( array( 'Recent', 'Older' ), array_column( rest_do_request( $request )->get_data(), 'title' ) );
		$this->assertSame( array(), array_column( rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/check-in/dates' ) )->get_data(), 'title' ), 'Not in today and upcoming.' );
	}

	public function test_the_door_lists_dates_with_bookings_today_first(): void {
		$this->later_rsvp();
		$this->rsvp( 2 );
		$this->staff();

		$dates = rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/check-in/dates' ) )->get_data();
		$this->assertSame( array( 'Tonight', 'Later' ), array_column( $dates, 'title' ) );
		$this->assertSame( 'Today', $dates[0]['day_label'] );
		$this->assertTrue( $dates[0]['is_today'] );
		$this->assertSame( 2, $dates[0]['going'] );
		$this->assertSame( 0, $dates[0]['checked_in'] );

		$request = new \WP_REST_Request( 'GET', '/feriae/v1/check-in/dates' );
		$request->set_param( 'when', 'past' );
		$this->assertSame( array(), rest_do_request( $request )->get_data(), 'Nothing earlier.' );

		// Only events the user can edit.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( array(), rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/check-in/dates' ) )->get_data() );
		$this->assertSame( 403, $this->list_request( 'GET', $this->event )->get_status() );
	}

	public function test_the_guest_list_keeps_parties_together(): void {
		$party = $this->rsvp( 2 );
		$this->staff();

		$data = $this->list_request( 'GET', $this->event )->get_data();
		$this->assertSame( 'Tonight', $data['date']['title'] );
		$this->assertSame( 2, $data['counts']['going'] );
		$this->assertCount( 2, $data['people'] );
		$this->assertSame( $data['people'][0]['party'], $data['people'][1]['party'], 'One party.' );
		$this->assertSame( array( $party[0]->security_code, $party[1]->security_code ), array_column( $data['people'], 'code' ) );
		$this->assertSame( 'RSVP', $data['people'][0]['ticket'] );
	}

	public function test_checks_in_from_the_list(): void {
		$party = $this->rsvp( 2 );
		$other = $this->later_rsvp();
		$this->staff();

		$data = $this->list_request( 'POST', $this->event, array( 'ids' => array( $party[0]->id, $party[1]->id, $other->id ) ) )->get_data();
		$this->assertSame( array( 'checked_in', 'checked_in', 'not_found' ), array_column( $data['results'], 'result' ) );
		$this->assertSame( 2, $data['counts']['checked_in'] );
		$this->assertNull( ( new Attendees() )->get( $other->id )->checked_in_utc, 'Not on this list: untouched.' );

		$again = $this->list_request( 'POST', $this->event, array( 'ids' => array( $party[0]->id ) ) )->get_data();
		$this->assertSame( 'already', $again['results'][0]['result'] );

		$undo = $this->list_request(
			'POST',
			$this->event,
			array(
				'ids'  => array( $party[1]->id ),
				'undo' => true,
			)
		)->get_data();
		$this->assertSame( 'undone', $undo['results'][0]['result'] );
		$this->assertSame( 1, $undo['counts']['checked_in'] );

		( new Attendees() )->set_status( $party[1]->id, Attendee::CANCELLED );
		$refused = $this->list_request( 'POST', $this->event, array( 'ids' => array( $party[1]->id ) ) )->get_data();
		$this->assertSame( 'not_going', $refused['results'][0]['result'] );
		$this->assertSame( 'Booking cancelled.', $refused['results'][0]['message'] );
	}

	public function test_a_scan_on_a_list_refuses_passes_for_other_dates(): void {
		$mine  = $this->rsvp()[0];
		$other = $this->later_rsvp();
		$this->staff();

		$refused = $this->request(
			'POST',
			array(
				'code'     => $other->security_code,
				'event'    => $this->event,
				'sequence' => 0,
			)
		);
		$this->assertSame( 409, $refused->get_status() );
		$this->assertStringStartsWith( 'Not checked in: this pass is for Later, ', $refused->get_data()['message'] );
		$this->assertNull( ( new Attendees() )->get( $other->id )->checked_in_utc );

		$ok = $this->request(
			'POST',
			array(
				'code'     => $mine->security_code,
				'event'    => $this->event,
				'sequence' => 0,
			)
		)->get_data();
		$this->assertSame( 'checked_in', $ok['result'] );
		$this->assertSame( $this->event, $ok['attendee']['event_id'] );
		$this->assertSame( 0, $ok['attendee']['sequence'] );
	}

	public function test_a_called_off_date_checks_no_one_in(): void {
		$attendee = $this->rsvp()[0];
		$this->staff();
		\Feriae\Content\EventStatus::set( $this->event, \Feriae\Content\EventStatus::CANCELLED );

		$list = $this->list_request( 'POST', $this->event, array( 'ids' => array( $attendee->id ) ) );
		$this->assertSame( 409, $list->get_status() );
		$this->assertStringContainsString( 'cancelled', $list->get_data()['message'] );

		$scan = $this->request( 'POST', array( 'code' => $attendee->security_code ) );
		$this->assertSame( 409, $scan->get_status() );
		$this->assertNull( ( new Attendees() )->get( $attendee->id )->checked_in_utc );
	}
}
