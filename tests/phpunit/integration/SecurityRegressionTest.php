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
use Feriae\Frontend\EventDetails;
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
			$this->assertSame( 'exists', $this->rsvp( $event, 'victim@example.org' )->code );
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

		// The delete-plugin request: plugins_loaded has fired and nothing booted.
		remove_all_actions( 'feriae/uninstall' );
		// Let DROP TABLE reach the real table (the framework rewrites it to a temporary one); tear_down() reinstalls.
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		\Feriae\Installer::uninstall();

		$this->assertFalse( get_option( AbstractGateway::OPTION ) );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Schema::attendees() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function tear_down(): void {
		if ( 'test_uninstall_removes_attendance_data_and_gateway_secrets_without_booting' === $this->getName() ) {
			\Feriae\Installer::activate();
			Schema::install();
		}
		parent::tear_down();
	}
}
