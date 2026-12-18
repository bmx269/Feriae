<?php
/**
 * Regression tests for the 2026-11 security audit: each test holds one
 * boundary that the audit showed could be crossed.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Attendees;
use Feriae\Attendance\FieldSets;
use Feriae\Attendance\Guard;
use Feriae\Attendance\Order;
use Feriae\Attendance\Orders;
use Feriae\Attendance\Schema;
use Feriae\Attendance\TicketTypes;
use Feriae\Attendance\WaitlistService;
use Feriae\Content\CalendarEntry;
use Feriae\Frontend\Appearance;
use Feriae\Frontend\CalendarView;
use Feriae\Frontend\EventDetails;
use Feriae\Modules\ICal\Writer;
use Feriae\Modules\Rsvp\Service;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\Module as Tickets;
use Feriae\Occurrences\Sync;
use Feriae\Tests\TestCase;

final class SecurityRegressionTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
	}

	private function day( int $days ): string {
		return current_datetime()->modify( "+{$days} days" )->format( 'Y-m-d' );
	}

	private function rsvp_event( int $capacity = 10, array $post = array() ): int {
		$day = $this->day( 6 );
		$id  = $this->event( array( '_feriae_start' => "{$day} 18:00:00", '_feriae_end' => "{$day} 20:00:00" ), $post );
		update_post_meta(
			$id,
			Service::META_KEY,
			array(
				'enabled'          => true,
				'capacity'         => $capacity,
				'max_per_response' => 2,
			)
		);
		$this->rows( $id );
		return $id;
	}

	private function rsvp( int $event, string $email, int $qty = 1, array $extra = array() ) {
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

	private function mails(): array {
		return tests_retrieve_phpmailer_instance()->mock_sent;
	}

	private function last_token( string $param ): string {
		$mails = $this->mails();
		preg_match( '/' . $param . '=([a-f0-9]+)/', (string) end( $mails )['body'], $m );
		return $m[1] ?? '';
	}

	private function seats( int $event ): array {
		$type = ( new TicketTypes() )->find( $event, Service::TYPE_KEY );
		return array(
			'sold'  => $type->sold,
			'going' => ( new Attendees() )->counts( $event, $type->id )['going'],
		);
	}

	// Publish and password gates on every booking door.

	public function test_unpublished_and_protected_events_take_no_rsvps(): void {
		foreach ( array( array( 'post_status' => 'draft' ), array( 'post_status' => 'private' ), array( 'post_password' => 'secret' ) ) as $post ) {
			$event = $this->rsvp_event( 10, $post );
			$this->assertSame( 'disabled', $this->rsvp( $event, 'anon@example.com' )->code, wp_json_encode( $post ) );
		}
		$this->assertSame( array(), $this->mails(), 'Nothing is mailed for a non-public event.' );
	}

	public function test_unpublished_and_protected_events_sell_no_tickets(): void {
		foreach ( array( array( 'post_status' => 'draft' ), array( 'post_password' => 'secret' ) ) as $post ) {
			$day   = $this->day( 9 );
			$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00", '_feriae_end' => "{$day} 21:00:00" ), $post );
			$this->rows( $event );
			update_post_meta( $event, Tickets::META_KEY, array( array( 'key' => 'free', 'name' => 'Free', 'price' => '0', 'capacity' => 5 ) ) );
			$type   = ( new TicketTypes() )->find( $event, Tickets::KEY_PREFIX . 'free' );
			$result = ( new Checkout() )->place(
				$event,
				array(
					'name'    => 'Anon',
					'email'   => 'anon@example.com',
					'tickets' => array( $type->id => 1 ),
					'ts'      => Guard::sign_timestamp( time() - 30 ),
				)
			);
			$this->assertSame( 'closed', $result->code, wp_json_encode( $post ) );
		}
	}

	public function test_protected_event_details_are_hidden_from_visitors(): void {
		$event = $this->rsvp_event( 10, array( 'post_password' => 'secret' ) );
		update_post_meta( $event, '_feriae_details', array( array( 'label' => 'Entry', 'value' => 'Side door code 4471' ) ) );
		wp_set_current_user( 0 );
		$this->assertTrue( post_password_required( $event ) );
		$this->assertSame( '', EventDetails::render( $event ) );
	}

	// Seat accounting.

	public function test_concurrent_rsvp_cancels_release_seats_once(): void {
		$event = $this->rsvp_event( 4 );
		$this->rsvp( $event, 'victim@example.com', 2 );
		$this->rsvp( $event, 'mallory@example.com', 2 );
		$token = $this->last_token( 'feriae_rsvp_token' );

		$service = new Service();
		$fired   = false;
		// A second request with the same link, landing inside the first one.
		$hook = function () use ( &$fired, $service, $token ) {
			if ( ! $fired ) {
				$fired = true;
				$service->cancel( $token );
			}
		};
		add_action( 'feriae/seats_released', $hook, 1 );
		$service->cancel( $token );
		remove_action( 'feriae/seats_released', $hook, 1 );

		$this->assertTrue( $fired );
		$this->assertSame( array( 'sold' => 2, 'going' => 2 ), $this->seats( $event ) );
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->rsvp( $event, "late{$i}@example.com" );
		}
		$this->assertSame( 4, $this->seats( $event )['going'], 'Capacity holds.' );
	}

	public function test_concurrent_rsvp_changes_release_seats_once(): void {
		$event = $this->rsvp_event( 4 );
		$this->rsvp( $event, 'victim@example.com', 2 );
		$this->rsvp( $event, 'mallory@example.com', 2 );
		$token  = $this->last_token( 'feriae_rsvp_token' );
		$change = array(
			'token'  => $token,
			'status' => 'not_going',
		);

		$fired = false;
		$hook  = function () use ( &$fired, $event, $change ) {
			if ( ! $fired ) {
				$fired = true;
				$this->rsvp( $event, '', 1, $change );
			}
		};
		add_action( 'feriae/seats_released', $hook, 1 );
		$this->rsvp( $event, '', 1, $change );
		remove_action( 'feriae/seats_released', $hook, 1 );

		$this->assertTrue( $fired );
		$this->assertSame( 2, $this->seats( $event )['sold'] );
	}

	public function test_concurrent_changes_with_one_link_hold_seats_once(): void {
		$event = $this->rsvp_event( 4 );
		$this->rsvp( $event, 'holder@example.com', 2 );
		$token  = $this->last_token( 'feriae_rsvp_token' );
		$change = array( 'token' => $token );

		// A second change with the same link runs in full while the first sits
		// between taking the response's seats back and rebuilding its rows
		// (both versions read the link's hash at that point).
		$inner = null;
		$fired = false;
		$hook  = function ( $sql ) use ( &$inner, &$fired, $event, $change ) {
			if ( ! $fired && false !== stripos( $sql, 'SELECT token_hash FROM' ) ) {
				$fired = true;
				$inner = $this->rsvp( $event, '', 2, $change );
			}
			return $sql;
		};
		add_filter( 'query', $hook );
		$outer = $this->rsvp( $event, '', 2, $change );
		remove_filter( 'query', $hook );

		$this->assertTrue( $outer->ok, $outer->message );
		$this->assertFalse( $inner->ok, 'The change that loses the race is refused…' );
		$this->assertSame( 'busy', $inner->code );
		$this->assertSame( array( 'sold' => 2, 'going' => 2 ), $this->seats( $event ), '…and holds no seats.' );
		$this->assertTrue( $this->rsvp( $event, 'other@example.com', 2 )->ok, 'The other two seats are still free.' );
	}

	public function test_a_change_link_cannot_rebuild_a_checked_in_response(): void {
		$event = $this->rsvp_event( 2 );
		$first = $this->rsvp( $event, 'holder@example.com', 2 );
		$token = $this->last_token( 'feriae_rsvp_token' );
		$repo  = new Attendees();
		$door  = $repo->group( $first->group );
		$this->assertTrue( $repo->check_in( $door[0]->id ) );

		$change = $this->rsvp( $event, '', 2, array( 'token' => $token ) );
		$this->assertFalse( $change->ok );
		$this->assertSame( 'checked_in', $change->code );
		$this->assertSame( 'checked_in', ( new Service() )->cancel( $token )->code );

		$request = new \WP_REST_Request( 'POST', "/feriae/v1/events/{$event}/rsvp" );
		$request->set_body_params( array( 'token' => $token, 'status' => 'going', 'quantity' => 1, 'ts' => Guard::sign_timestamp( time() - 30 ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'checked_in', $response->get_data()['code'] );

		$after = $repo->group( $first->group );
		$this->assertSame( wp_list_pluck( $door, 'security_code' ), wp_list_pluck( $after, 'security_code' ), 'No fresh door codes.' );
		$this->assertNotNull( $after[0]->checked_in_utc, 'The check-in is kept.' );
		$this->assertSame( array( 'sold' => 2, 'going' => 2 ), $this->seats( $event ) );
	}

	public function test_a_guest_address_is_not_its_owners_response(): void {
		$event = $this->rsvp_event();
		update_post_meta( $event, Service::META_KEY, array( 'enabled' => true, 'capacity' => 10, 'max_per_response' => 2, 'attendee_details' => 'optional' ) );
		$squat = $this->rsvp( $event, 'squatter@example.com', 2, array( 'attendees' => array( array(), array( 'name' => 'Victim', 'email' => 'victim@example.com' ) ) ) );
		$this->assertTrue( $squat->ok, $squat->message );
		reset_phpmailer_instance();

		$own = $this->rsvp( $event, 'victim@example.com' );
		$this->assertTrue( $own->ok, $own->message );
		$this->assertNotNull( $own->group, 'The owner gets a response of their own.' );
		$this->assertNotSame( $squat->group, $own->group );
		$this->assertSame( array( 'victim@example.com' ), array_map( static fn( $mail ) => $mail['to'][0][0], $this->mails() ), 'Nothing is mailed to whoever listed them.' );
		$this->assertSame( 3, $this->seats( $event )['going'] );
	}

	public function test_rsvp_replies_do_not_tell_who_has_responded(): void {
		$event = $this->rsvp_event( 4 );
		$this->rsvp( $event, 'member@example.com', 2 );
		$keys = static fn( $r ) => array( $r->ok, $r->code, $r->message );

		// Open event: an address that responded gets what a new one gets.
		$this->assertSame( $keys( $this->rsvp( $event, 'new@example.com' ) ), $keys( $this->rsvp( $event, 'member@example.com' ) ) );

		// Not enough room: both are told so.
		$full = $this->rsvp( $event, 'newer@example.com', 2 );
		$this->assertSame( 'full', $full->code );
		$this->assertSame( $keys( $full ), $keys( $this->rsvp( $event, 'member@example.com', 2 ) ) );
		$this->rsvp( $event, 'last@example.com' );

		// Attempts that save nothing still count toward the per-IP limit.
		$ip = array( 'ip' => '198.51.100.23' );
		for ( $i = 0; $i < Service::RATE; $i++ ) {
			$this->rsvp( $event, 0 === $i % 2 ? 'member@example.com' : "probe{$i}@example.com", 1, $ip );
		}
		$this->assertSame( 'rate_limited', $this->rsvp( $event, 'member@example.com', 1, $ip )->code );
		$this->assertSame( 'rate_limited', $this->rsvp( $event, 'probe@example.com', 1, $ip )->code );
	}

	public function test_equal_ticket_keys_share_the_per_order_maximum(): void {
		$day   = $this->day( 9 );
		$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00", '_feriae_end' => "{$day} 21:00:00" ) );
		$this->rows( $event );
		update_post_meta( $event, Tickets::META_KEY, array( array( 'key' => 'free', 'name' => 'Free', 'price' => '0', 'capacity' => 20, 'max_per_order' => 2 ) ) );
		$id = ( new TicketTypes() )->find( $event, Tickets::KEY_PREFIX . 'free' )->id;

		$result = $this->buy( $event, $id, 0, array( 'tickets' => array( $id => 2, "0{$id}" => 2, "00{$id}" => 2 ) ) );
		$this->assertFalse( $result->ok );
		$this->assertSame( 'invalid', $result->code );
		$this->assertSame( 0, ( new TicketTypes() )->get( $id )->sold );

		$split = $this->buy( $event, $id, 0, array( 'tickets' => array( $id => 1, "0{$id}" => 1 ) ) );
		$this->assertTrue( $split->ok, $split->message );
		$this->assertCount( 1, ( new Orders() )->items( $split->order->id ), 'One line for the type.' );
		$this->assertSame( 2, ( new TicketTypes() )->get( $id )->sold );
	}

	/** Free type, capacity 2, sold out, then a waitlister holding an offer for both seats. */
	private function waitlist_offer(): array {
		$day   = $this->day( 9 );
		$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00", '_feriae_end' => "{$day} 21:00:00" ) );
		$this->rows( $event );
		update_post_meta( $event, Tickets::META_KEY, array( array( 'key' => 'free', 'name' => 'Free', 'price' => '0', 'capacity' => 2, 'max_per_order' => 2, 'waitlist' => true ) ) );
		$types = new TicketTypes();
		$type  = $types->find( $event, Tickets::KEY_PREFIX . 'free' );
		$first = $this->buy( $event, $type->id, 2 );
		( new WaitlistService() )->join( $types->get( $type->id ), array( 'name' => 'Wally', 'email' => 'wally@example.com', 'quantity' => 2 ) );
		( new Checkout() )->refund( ( new Orders() )->get( $first->order->id ) );
		return array( $event, $type->id, $this->last_token( 'feriae_waitlist' ) );
	}

	private function buy( int $event, int $type_id, int $qty, array $extra = array() ) {
		return ( new Checkout() )->place(
			$event,
			$extra + array(
				'name'    => 'Buyer',
				'email'   => 'b' . wp_rand() . '@example.com',
				'tickets' => array( $type_id => $qty ),
				'ts'      => Guard::sign_timestamp( time() - 30 ),
				'ip'      => '198.18.0.' . wp_rand( 1, 254 ),
			)
		);
	}

	private function valid_tickets( int $event ): int {
		global $wpdb;
		$count = 0;
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Schema::orders() . ' WHERE event_id = %d', $event ) ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$order = ( new Orders() )->get( (int) $id );
			if ( in_array( $order->status, Order::VALID, true ) ) {
				$count += count( ( new Attendees() )->group( $order->uuid ) );
			}
		}
		return $count;
	}

	/** Runs $inside when the outer checkout writes its first attendee row. */
	private function during_checkout( callable $inside ): \Closure {
		$table = Schema::attendees();
		$fired = false;
		return static function ( $sql ) use ( &$fired, $table, $inside ) {
			if ( ! $fired && false !== stripos( $sql, 'INSERT INTO `' . $table . '`' ) ) {
				$fired = true;
				$inside();
			}
			return $sql;
		};
	}

	public function test_a_waitlist_offer_is_claimed_once(): void {
		[ $event, $type_id, $token ] = $this->waitlist_offer();
		$claim                       = fn() => $this->buy( $event, $type_id, 2, array( 'waitlist_token' => $token, 'email' => 'wally@example.com' ) );
		$inner                       = null;
		$hook                        = $this->during_checkout( static function () use ( &$inner, $claim ) {
			$inner = $claim();
		} );
		add_filter( 'query', $hook );
		$outer = $claim();
		remove_filter( 'query', $hook );

		$this->assertTrue( $outer->ok xor ( $inner && $inner->ok ), 'Exactly one claim succeeds.' );
		$this->assertSame( 2, $this->valid_tickets( $event ) );
	}

	public function test_a_claim_racing_leave_gets_no_tickets(): void {
		[ $event, $type_id, $token ] = $this->waitlist_offer();
		$hook                        = $this->during_checkout( static fn() => ( new WaitlistService() )->leave( $token ) );
		add_filter( 'query', $hook );
		$this->buy( $event, $type_id, 2, array( 'waitlist_token' => $token, 'email' => 'wally@example.com' ) );
		remove_filter( 'query', $hook );
		$this->buy( $event, $type_id, 2, array( 'email' => 'late@example.com' ) );
		$this->assertLessThanOrEqual( 2, $this->valid_tickets( $event ) );
	}

	// Mail abuse.

	public function test_a_change_link_cannot_send_mail_to_other_addresses(): void {
		$event = $this->rsvp_event();
		$this->rsvp( $event, 'self@example.net' );
		$token = $this->last_token( 'feriae_rsvp_token' );
		reset_phpmailer_instance();

		$result = $this->rsvp( $event, 'target@example.org', 2, array( 'token' => $token, 'name' => 'Go to https://spam.example' ) );
		$this->assertTrue( $result->ok );
		$to = array_map( static fn( $mail ) => $mail['to'][0][0], $this->mails() );
		$this->assertSame( array( 'self@example.net' ), $to );
		$this->assertStringNotContainsString( 'spam.example', $this->mails()[0]['body'] );
	}

	public function test_already_registered_resends_are_throttled(): void {
		$event = $this->rsvp_event();
		$this->rsvp( $event, 'victim@example.org' );
		reset_phpmailer_instance();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( 'going', $this->rsvp( $event, 'victim@example.org' )->code );
		}
		$this->assertCount( 1, $this->mails() );
	}

	// Password-protected text.

	public function test_search_does_not_match_protected_text(): void {
		$day       = $this->day( 5 );
		$protected = $this->event( array( '_feriae_start' => "{$day} 10:00:00", '_feriae_end' => "{$day} 11:00:00" ), array( 'post_title' => 'Board meeting', 'post_content' => 'Gate code VKEY90210', 'post_password' => 'secret' ) );
		$this->rows( $protected );
		$repo = feriae()->occurrences();
		$this->assertSame( 0, $repo->query( array( 'search' => 'VKEY90210' ) )['total'] );
		$this->assertSame( 1, $repo->query( array( 'search' => 'Board meeting' ) )['total'], 'Titles stay searchable.' );
		$this->assertSame( 1, $repo->query( array( 'search' => 'VKEY90210', 'include_protected' => true ) )['total'] );
	}

	public function test_full_description_is_not_used_for_protected_events(): void {
		$id = $this->event( array( CalendarEntry::META_KEY => CalendarEntry::FULL ), array( 'post_content' => 'Dial-in VFULL3141', 'post_password' => 'secret' ) );
		$this->assertStringNotContainsString( 'VFULL3141', CalendarEntry::description( get_post( $id ) ) );
	}

	/**
	 * A protected event with a written excerpt, a body, and a registration
	 * link, on a date three days out. Its dates are synced.
	 */
	private function protected_event(): int {
		$day = $this->day( 3 );
		$id  = $this->event(
			array(
				'_feriae_start'              => "{$day} 10:00:00",
				'_feriae_end'                => "{$day} 11:00:00",
				'_feriae_description'        => 'Field text VFIELD4471',
				'_feriae_registration_url'   => 'https://meet.example/VLINK8812',
				'_feriae_registration_label' => 'Join online',
			),
			array(
				'post_title'    => 'Board meeting',
				'post_excerpt'  => 'Gate code VEXC77231',
				'post_content'  => 'Dial-in VBODY5512',
				'post_password' => 'secret',
			)
		);
		$this->rows( $id );
		return $id;
	}

	/** The cookie core sets once a visitor enters the post password. */
	private function enter_password( string $password ): void {
		require_once ABSPATH . WPINC . '/class-phpass.php';
		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = ( new \PasswordHash( 8, true ) )->HashPassword( $password );
	}

	private function forget_password(): void {
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );
	}

	public function test_protected_excerpt_stays_out_of_shared_calendar_html(): void {
		$id = $this->protected_event();
		CalendarCacheTest::next_request();

		// A visitor who entered the password renders the list first, filling the cache.
		$this->enter_password( 'secret' );
		$this->assertFalse( post_password_required( $id ) );
		$holder = ( new CalendarView( array( 'views' => array( 'list' ) ) ) )->render();
		$this->forget_password();
		$this->assertStringContainsString( 'Board meeting', $holder );
		$this->assertStringNotContainsString( 'VEXC77231', $holder, 'Password holders get no excerpt either: the HTML is shared.' );

		CalendarCacheTest::next_request();
		$this->assertStringNotContainsString( 'VEXC77231', ( new CalendarView( array( 'views' => array( 'list' ) ) ) )->render() );

		$this->enter_password( 'secret' );
		$upcoming = CalendarView::list_item( feriae()->occurrences()->by_sequence( $id, 0 ) );
		$this->forget_password();
		$this->assertStringNotContainsString( 'VEXC77231', $upcoming, 'The upcoming-events block shares list_item().' );
	}

	public function test_protected_event_text_stays_out_of_popup_feeds_and_rest(): void {
		$id         = $this->protected_event();
		$occurrence = feriae()->occurrences()->by_sequence( $id, 0 );
		$this->assertContains( 'excerpt', Appearance::popup_shown(), 'The popup shows descriptions by default.' );

		$this->enter_password( 'secret' );
		$popup = rest_do_request( new \WP_REST_Request( 'GET', sprintf( '/feriae/v1/popup/%d/0', $id ) ) );
		$list  = rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/occurrences' ) );
		$entry = CalendarEntry::for( $occurrence );
		$ics   = Writer::calendar( array( $occurrence ) );
		$this->forget_password();

		$this->assertSame( 200, $popup->get_status() );
		$this->assertSame( '', $popup->get_data()['excerpt'], 'The popup response is publicly cacheable.' );
		$this->assertSame( '', $entry['description'] );
		$this->assertSame( '', $list->get_data()[0]['excerpt'] );
		foreach ( array( 'VEXC77231', 'VFIELD4471', 'VBODY5512' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $ics );
			$this->assertStringNotContainsString( $secret, $entry['feed_description'] );
		}
	}

	public function test_protected_event_sends_no_sign_up_links(): void {
		$id         = $this->protected_event();
		$occurrence = feriae()->occurrences()->by_sequence( $id, 0 );
		add_filter(
			'feriae/calendar_entry/links',
			static fn( array $links ) => array_merge( $links, array( array( 'key' => 'online', 'label' => 'Join', 'url' => 'https://meet.example/VADDON3390' ) ) )
		);

		$popup  = rest_do_request( new \WP_REST_Request( 'GET', sprintf( '/feriae/v1/popup/%d/0', $id ) ) )->get_data();
		$entry  = CalendarEntry::for( $occurrence );
		$ics    = Writer::calendar( array( $occurrence ) );
		$google = \Feriae\Modules\ICal\Module::google_url( $occurrence, feriae_get_event( $id ) );

		$this->assertSame( array(), $popup['links'] );
		$this->assertFalse( $popup['hasLinks'] );
		$this->assertSame( array(), $entry['links'] );
		foreach ( array( 'VLINK8812', 'VADDON3390' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $ics );
			$this->assertStringNotContainsString( $secret, rawurldecode( $google ) );
		}
	}

	// Shared question sets.

	public function test_question_sets_are_changed_only_by_their_author_or_an_editor(): void {
		$set = static fn( string $label ) => array(
			'name'   => 'Gala',
			'fields' => array(
				array(
					'key'   => 'q1',
					'type'  => 'text',
					'label' => $label,
				),
			),
		);
		$post = static function ( array $body ): int {
			$request = new \WP_REST_Request( 'POST', '/feriae/v1/field-sets' );
			$request->set_body_params( $body );
			return rest_do_request( $request )->get_status();
		};

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 200, $post( $set( 'Editor question' ) ) );

		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor );
		$this->assertSame( 403, $post( $set( 'Changed' ) ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'DELETE', '/feriae/v1/field-sets/0' ) )->get_status() );
		$this->assertSame( 'Editor question', FieldSets::all()[0]['fields'][0]['label'] );

		$this->assertSame( 200, $post( array( 'name' => 'Mine' ) + $set( 'Mine' ) ) );
		$this->assertSame( 200, $post( array( 'name' => 'Mine' ) + $set( 'Mine again' ) ), 'Authors can replace their own sets.' );
	}

	// Lifecycle.

	public function test_drafts_do_not_widen_the_calendar_range_bound(): void {
		$before = (int) get_option( Sync::MAX_DURATION_OPTION, 0 );
		$id     = $this->event( array( '_feriae_start' => '0001-01-01 00:00:00', '_feriae_end' => '9999-12-30 00:00:00' ), array( 'post_status' => 'draft' ) );
		$this->rows( $id );
		$this->assertSame( $before, (int) get_option( Sync::MAX_DURATION_OPTION, 0 ) );

		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$this->rows( $id );
		$this->assertLessThanOrEqual( Sync::MAX_DURATION_CAP, (int) get_option( Sync::MAX_DURATION_OPTION ) );
	}

	public function test_uninstall_removes_attendance_data_and_gateway_secrets_without_booting(): void {
		global $wpdb;
		$event = $this->rsvp_event();
		$this->rsvp( $event, 'someone@example.com' );
		update_option( AbstractGateway::OPTION, array( 'stripe' => array( 'secret_key' => 'sk_test_DUMMY' ) ), false );
		$this->settings( array( 'remove_data_on_uninstall' => true ) );

		// The delete-plugin request: plugins_loaded has fired and nothing booted.
		remove_all_actions( 'feriae/uninstall' );
		// Let DROP TABLE reach the real table (the framework rewrites it to a temporary one); tear_down() reinstalls.
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		\Feriae\Installer::uninstall();

		$this->assertFalse( get_option( AbstractGateway::OPTION ) );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Schema::attendees() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function tear_down(): void {
		$this->forget_password();
		if ( 'test_uninstall_removes_attendance_data_and_gateway_secrets_without_booting' === $this->getName() ) {
			\Feriae\Installer::activate();
			Schema::install();
		}
		parent::tear_down();
	}
}
