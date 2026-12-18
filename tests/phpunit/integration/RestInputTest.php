<?php
/**
 * The public form routes check input against their schema and clean it
 * before the services see it, and a list where text is expected is
 * refused or dropped, never cast to "Array".
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Guard;
use Feriae\Attendance\TicketTypes;
use Feriae\Attendance\Waitlist;
use Feriae\Modules\Rsvp\Service as Rsvp;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\Gateways;
use Feriae\Modules\Tickets\Module;
use Feriae\Modules\Tickets\Rest;
use Feriae\Tests\TestCase;

final class RestInputTest extends TestCase {

	private int $event;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		$day         = current_datetime()->modify( '+10 days' )->format( 'Y-m-d' );
		$this->event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ) );
	}

	private function rsvp( array $config = array() ): void {
		update_post_meta( $this->event, Rsvp::META_KEY, array_merge( array( 'enabled' => true ), $config ) );
		$this->rows( $this->event );
	}

	private function tickets(): int {
		update_option( AbstractGateway::OPTION, array( 'manual' => array( 'enabled' => true ) ) );
		Gateways::reset();
		update_post_meta( $this->event, Module::META_KEY, array( array( 'key' => 'adult', 'name' => 'Adult', 'price' => '10', 'capacity' => 5 ) ) );
		$this->rows( $this->event );
		return ( new TicketTypes() )->find( $this->event, Module::KEY_PREFIX . 'adult' )->id;
	}

	private function post( string $route, array $body ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', $route );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	private function rsvp_body( array $extra = array() ): array {
		return array_merge(
			array(
				'name'     => 'Ada',
				'email'    => 'ada@example.com',
				'status'   => 'going',
				'quantity' => 1,
				'ts'       => Guard::sign_timestamp( time() - 10 ),
			),
			$extra
		);
	}

	public function test_rsvp_refuses_attendees_and_fields_of_the_wrong_shape(): void {
		$this->rsvp();
		$route = "/feriae/v1/events/{$this->event}/rsvp";

		$this->assertSame( 400, $this->post( $route, $this->rsvp_body( array( 'attendees' => 'nope' ) ) )->get_status(), 'Not a list of people.' );
		$this->assertSame( 400, $this->post( $route, $this->rsvp_body( array( 'attendees' => array( array( 'name' => array( 'x' ) ) ) ) ) )->get_status(), 'A name is text.' );
		$this->assertSame( 400, $this->post( $route, $this->rsvp_body( array( 'attendees' => array( array( 'fields' => array( 'q' => array( array( 'deep' ) ) ) ) ) ) ) )->get_status(), 'An answer is text or a list of text.' );
		$this->assertSame( 400, $this->post( $route, $this->rsvp_body( array( 'name' => array( 'Ada' ) ) ) )->get_status() );

		$ok = $this->post( $route, $this->rsvp_body( array( 'attendees' => array( array( 'fields' => array( 'q' => array( 'a', 'b' ) ) ) ) ) ) );
		$this->assertSame( 200, $ok->get_status(), 'The shape the form sends is accepted.' );
	}

	public function test_a_bad_email_gets_the_forms_own_message(): void {
		$this->rsvp();
		$response = $this->post( "/feriae/v1/events/{$this->event}/rsvp", $this->rsvp_body( array( 'email' => 'not-an-email' ) ) );

		$this->assertSame( 422, $response->get_status(), 'An address that cleans to nothing is the service’s friendly error, not a 400.' );
		$this->assertSame( 'invalid', $response->get_data()['code'] );
		$this->assertSame( 'Please enter a valid email address.', $response->get_data()['message'] );
	}

	public function test_checkout_refuses_bad_ticket_quantities_and_attendees(): void {
		$type  = $this->tickets();
		$route = "/feriae/v1/events/{$this->event}/orders";
		$body  = static fn( array $extra ) => array_merge(
			array(
				'name'    => 'Ada',
				'email'   => 'ada@example.com',
				'gateway' => 'manual',
				'ts'      => Guard::sign_timestamp( time() - 10 ),
			),
			$extra
		);

		$this->assertSame( 400, $this->post( $route, $body( array( 'tickets' => array( $type => -2 ) ) ) )->get_status(), 'No negative quantities (absint() used to make them positive).' );
		$this->assertSame( 400, $this->post( $route, $body( array( 'tickets' => array( $type => 'two' ) ) ) )->get_status() );
		$this->assertSame( 400, $this->post( $route, $body( array( 'tickets' => array( $type => array( 1 ) ) ) ) )->get_status() );
		$this->assertSame( 400, $this->post( $route, $body( array( 'tickets' => array( $type => 1 ), 'attendees' => array( $type => 'x' ) ) ) )->get_status() );

		$ok = $this->post( $route, $body( array( 'tickets' => array( $type => '1' ), 'attendees' => array( $type => array( array( 'name' => 'Ada' ) ) ) ) ) );
		$this->assertSame( 200, $ok->get_status(), 'A numeric string, as a form sends it, is a quantity.' );
	}

	public function test_gateway_settings_refuse_lists_and_ignore_them_if_they_get_through(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( AbstractGateway::OPTION, array( 'manual' => array( 'enabled' => true, 'title' => 'At the door' ) ) );
		Gateways::reset();

		$this->assertSame( 400, $this->post( '/feriae/v1/gateways', array( 'gateways' => array( 'manual' => array( 'title' => array( 'x' ) ) ) ) )->get_status() );
		$this->assertSame( 400, $this->post( '/feriae/v1/gateways', array( 'gateways' => 'manual' ) )->get_status() );

		// Called without the route's schema (as another caller could): no "Array", no warning.
		$request = new \WP_REST_Request( 'POST', '/feriae/v1/gateways' );
		$request->set_param( 'gateways', array( 'manual' => array( 'title' => array( 'x' ) ) ) );
		( new Rest() )->save_gateways( $request );
		$this->assertSame( 'At the door', get_option( AbstractGateway::OPTION )['manual']['title'] );
	}

	public function test_gateway_return_drops_list_query_params(): void {
		$type   = $this->tickets();
		$result = ( new Checkout() )->place(
			$this->event,
			array(
				'name'    => 'Ada',
				'email'   => 'ada@example.com',
				'tickets' => array( $type => 1 ),
				'gateway' => 'manual',
				'ts'      => Guard::sign_timestamp( time() - 10 ),
			)
		);
		$return = new \WP_REST_Request( 'GET', '/feriae/v1/orders/return' );
		$return->set_query_params( array( 'feriae_order' => $result->order->uuid, 'session_id' => array( 'x' ) ) );
		$this->assertSame( 302, rest_do_request( $return )->get_status(), 'Handled, without "Array" reaching the gateway.' );

		$return->set_query_params( array( 'feriae_order' => array( $result->order->uuid ) ) );
		$this->assertSame( 400, rest_do_request( $return )->get_status() );
	}

	public function test_waitlist_join_checks_answers_against_its_schema(): void {
		// A full RSVP whose waitlist asks a required question.
		$this->rsvp(
			array(
				'capacity' => 1,
				'waitlist' => true,
				'fields'   => array(
					array(
						'type'     => 'text',
						'label'    => 'Diet',
						'required' => true,
					),
				),
			)
		);
		$answers = array( array( 'fields' => array( 'diet' => 'Vegan' ) ) );
		( new Rsvp() )->respond(
			$this->event,
			array(
				'name'      => 'First',
				'email'     => 'first@example.com',
				'status'    => 'going',
				'quantity'  => 1,
				'attendees' => $answers,
				'ts'        => Guard::sign_timestamp( time() - 10 ),
				'ip'        => '203.0.113.9',
			)
		);
		$type = ( new Rsvp() )->ticket_type( $this->event, 0 );

		$join = fn( $attendees ) => $this->post(
			"/feriae/v1/events/{$this->event}/waitlist",
			array(
				'ticket_type_id' => $type->id,
				'name'           => 'Second',
				'email'          => 'second@example.com',
				'ts'             => Guard::sign_timestamp( time() - 10 ),
				'attendees'      => $attendees,
			)
		);

		// Answers in the wrong shape are refused by the route's schema.
		$this->assertSame( 400, $join( 'Vegan' )->get_status() );
		$this->assertSame( 400, $join( array( array( 'fields' => array( 'diet' => array( 'a' => array( 'b' ) ) ) ) ) )->get_status() );
		$this->assertSame( 0, ( new Waitlist() )->query( array( 'event_id' => $this->event ) )['total'] );
	}
}
