<?php
/**
 * Regression tests for the pre-submission review (2026-12): each test holds
 * one boundary that the review showed could be crossed or worn down.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Attendees;
use Feriae\Attendance\Guard;
use Feriae\Attendance\PrivateLinks;
use Feriae\Attendance\ProxyCheck;
use Feriae\Attendance\TicketTypes;
use Feriae\Attendance\Waitlist;
use Feriae\Attendance\WaitlistService;
use Feriae\Modules\Rsvp\Service as Rsvp;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\Gateways;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class PreReleaseHardeningTest extends TestCase {

	/** @var array<string, mixed> */
	private array $server = array();

	public function set_up(): void {
		parent::set_up();
		$this->server = $_SERVER;
		update_option( AbstractGateway::OPTION, array( 'manual' => array( 'enabled' => true ) ) );
		Gateways::reset();
		reset_phpmailer_instance();
		delete_transient( 'feriae_mail_' . gmdate( 'YmdH' ) );
	}

	public function tear_down(): void {
		$_SERVER = $this->server;
		unset( $_GET['feriae_rsvp_token'] );
		parent::tear_down();
	}

	private function upcoming(): int {
		$day = current_datetime()->modify( '+10 days' )->format( 'Y-m-d' );
		$id  = $this->event( array( '_feriae_start' => "{$day} 19:00:00", '_feriae_end' => "{$day} 21:00:00" ) );
		$this->rows( $id );
		return $id;
	}

	/**
	 * @param array<string, mixed> $config RSVP settings.
	 */
	private function rsvp_event( array $config ): int {
		$id = $this->upcoming();
		update_post_meta( $id, Rsvp::META_KEY, array_merge( array( 'enabled' => true, 'max_per_response' => 4 ), $config ) );
		return $id;
	}

	private function respond( int $event, string $email, int $quantity = 1, array $extra = array() ) {
		return ( new Rsvp() )->respond(
			$event,
			array_merge(
				array( 'name' => 'Guest', 'email' => $email, 'quantity' => $quantity, 'status' => 'going', 'ts' => Guard::sign_timestamp( time() - 10 ), 'ip' => '203.0.113.' . wp_rand( 1, 250 ) ),
				$extra
			)
		);
	}

	private function rsvp_type( int $event ) {
		return ( new TicketTypes() )->find( $event, Rsvp::TYPE_KEY );
	}

	private function mails(): array {
		return tests_retrieve_phpmailer_instance()->mock_sent;
	}

	private function last_token( string $param ): string {
		$mails = $this->mails();
		preg_match( '/' . $param . '=([a-f0-9]+)/', (string) end( $mails )['body'], $m );
		return $m[1] ?? '';
	}

	// ── A hidden count stays hidden ───────────────────────────────────────

	public function test_rsvp_and_ticket_settings_are_not_in_rest_for_visitors(): void {
		$event = $this->rsvp_event( array( 'capacity' => 7, 'show_count' => false ) );
		$base  = get_post_type_object( Settings::EVENT_TYPE )->rest_base ?: Settings::EVENT_TYPE;
		$get   = static fn() => rest_do_request( new \WP_REST_Request( 'GET', "/wp/v2/{$base}/{$event}" ) )->get_data()['meta'] ?? array();

		wp_set_current_user( 0 );
		$this->assertArrayNotHasKey( Rsvp::META_KEY, $get(), 'Capacity would give the hidden count away.' );
		$this->assertArrayNotHasKey( '_feriae_tickets', $get() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 7, (int) $get()[ Rsvp::META_KEY ]['capacity'], 'Editors still see and save it.' );
	}

	public function test_full_replies_do_not_give_a_hidden_count_away(): void {
		$event = $this->rsvp_event( array( 'capacity' => 3, 'show_count' => false ) );
		$this->respond( $event, 'a@example.com', 2 );

		$full = $this->respond( $event, 'b@example.com', 2 );
		$this->assertSame( 'full', $full->code );
		$this->assertDoesNotMatchRegularExpression( '/\d/', $full->message );

		$this->respond( $event, 'c@example.com', 1 );
		$this->assertSame( 'Sorry, this event is full.', $this->respond( $event, 'd@example.com' )->message );

		$shown = $this->rsvp_event( array( 'capacity' => 3 ) );
		$this->respond( $shown, 'a@example.com', 2 );
		$this->assertSame( 'Only 1 spot is left.', $this->respond( $shown, 'b@example.com', 2 )->message, 'A shown count is still given.' );
	}

	public function test_the_waitlist_does_not_count_seats_for_a_hidden_count(): void {
		$hidden = $this->rsvp_event( array( 'capacity' => 3, 'show_count' => false, 'waitlist' => true ) );
		$this->respond( $hidden, 'a@example.com', 2 );
		$join = fn( int $event, string $email ) => ( new WaitlistService() )->join( $this->rsvp_type( $event ), array( 'name' => 'W', 'email' => $email, 'quantity' => 2, 'ip' => '198.51.100.' . wp_rand( 1, 250 ) ) );

		$this->assertSame( 'available', $join( $hidden, 'w@example.com' )->code, 'Any seat left is room: the reply for 2 must match the reply for 1.' );

		$shown = $this->rsvp_event( array( 'capacity' => 3, 'waitlist' => true ) );
		$this->respond( $shown, 'a@example.com', 2 );
		$this->assertSame( 'waitlisted', $join( $shown, 'w@example.com' )->code );
	}

	public function test_waitlist_room_checks_count_towards_the_rate_limit(): void {
		$event = $this->rsvp_event( array( 'capacity' => 50, 'show_count' => false, 'waitlist' => true ) );
		$type  = $this->rsvp_type( $event );
		$join  = static fn( int $n ) => ( new WaitlistService() )->join( $type, array( 'name' => 'W', 'email' => "w{$n}@example.com", 'quantity' => 1, 'ip' => '198.51.100.7' ) );

		for ( $n = 1; $n <= WaitlistService::RATE; $n++ ) {
			$this->assertSame( 'available', $join( $n )->code );
		}
		$this->assertSame( 'rate_limited', $join( 99 )->code, 'Probing for seats is limited like joining.' );
	}

	// ── Unpaid seat holds ─────────────────────────────────────────────────

	public function test_unpaid_seats_are_capped_per_connection_and_address(): void {
		$event = $this->upcoming();
		$type  = ( new TicketTypes() )->upsert( $event, 'general', array( 'kind' => 'paid', 'name' => 'General', 'capacity' => 200, 'status' => 'active', 'settings' => array( 'price_minor' => 1000, 'max_per_order' => 10 ) ) );
		$place = static fn( string $email, string $ip, int $quantity ) => ( new Checkout() )->place( $event, array( 'name' => 'Ada', 'email' => $email, 'tickets' => array( $type => $quantity ), 'gateway' => 'manual', 'ts' => Guard::sign_timestamp( time() - 10 ), 'ip' => $ip ) );

		$this->assertTrue( $place( 'a@example.com', '203.0.113.1', 10 )->ok );
		$this->assertTrue( $place( 'b@example.com', '203.0.113.1', 10 )->ok );
		$this->assertSame( 'held_limit', $place( 'c@example.com', '203.0.113.1', 1 )->code, 'Same connection.' );
		$this->assertTrue( $place( 'a@example.com', '203.0.113.2', 10 )->ok );
		$this->assertSame( 'held_limit', $place( 'a@example.com', '203.0.113.3', 1 )->code, 'Same address from yet another connection: 20 already held.' );
		$this->assertTrue( $place( 'z@example.com', '203.0.113.4', 10 )->ok, 'Someone else is not affected.' );
		$this->assertSame( 40, ( new TicketTypes() )->get( $type )->sold );

		$raise = static fn() => 100;
		add_filter( 'feriae/checkout/max_held_seats', $raise );
		$this->assertTrue( $place( 'c@example.com', '203.0.113.1', 5 )->ok, 'Sites can raise the cap.' );
		remove_filter( 'feriae/checkout/max_held_seats', $raise );
	}

	// ── Mail to unconfirmed addresses ─────────────────────────────────────

	public function test_public_forms_share_an_hourly_mail_budget(): void {
		$two = static fn() => 2;
		add_filter( 'feriae/public_mail_per_hour', $two );
		$event = $this->rsvp_event( array( 'capacity' => 10, 'waitlist' => true ) );

		$this->assertTrue( $this->respond( $event, 'a@example.com' )->ok );
		$token = $this->last_token( 'feriae_rsvp_token' );
		$this->assertTrue( $this->respond( $event, 'b@example.com' )->ok );

		$over = $this->respond( $event, 'c@example.com' );
		$this->assertSame( 'mail_busy', $over->code );
		$this->assertSame( Guard::mail_budget_text(), $over->message );
		$this->assertSame( 2, $this->rsvp_type( $event )->sold, 'No seat is taken without the email.' );
		$this->assertCount( 2, $this->mails() );

		$this->assertTrue( $this->respond( $event, 'a@example.com', 2, array( 'token' => $token ) )->ok, 'Changing through a private link sends to a known address.' );

		$full = $this->rsvp_event( array( 'capacity' => 1, 'waitlist' => true ) );
		( new TicketTypes() )->reserve( $this->rsvp_type( $full )->id, 1 ); // Full without sending mail.
		$this->assertSame( 'mail_busy', ( new WaitlistService() )->join( $this->rsvp_type( $full ), array( 'name' => 'W', 'email' => 'w@example.com', 'quantity' => 1, 'ip' => '198.51.100.9' ) )->code );

		add_filter( 'feriae/public_mail_per_hour', '__return_zero' );
		$this->assertTrue( $this->respond( $event, 'd@example.com' )->ok, '0 turns the limit off.' );
		remove_filter( 'feriae/public_mail_per_hour', '__return_zero' );
		remove_filter( 'feriae/public_mail_per_hour', $two );
	}

	// ── Sending a link again keeps the one already sent ───────────────────

	public function test_a_new_rsvp_link_keeps_only_the_one_before_it(): void {
		$event      = $this->rsvp_event( array( 'capacity' => 10 ) );
		$rsvp       = new Rsvp();
		$attendees  = new Attendees();
		$group      = $this->respond( $event, 'a@example.com' )->group;
		$first      = $this->last_token( 'feriae_rsvp_token' );
		list( $second, $third ) = array( Guard::new_token(), Guard::new_token() );

		$attendees->rotate_link( $group, $second );
		$this->assertNotEmpty( $rsvp->response_for_token( $first ) );
		$this->assertNotEmpty( $rsvp->response_for_token( $second ) );

		$attendees->rotate_link( $group, $third );
		$this->assertSame( array(), $rsvp->response_for_token( $first ), 'Two links back no longer works.' );
		$this->assertNotEmpty( $rsvp->response_for_token( $second ) );
		$this->assertTrue( $attendees->link_matches( $group, $third ) );

		$attendees->revoke_link( $group );
		$this->assertSame( array(), $rsvp->response_for_token( $second ) );
		$this->assertSame( array(), $rsvp->response_for_token( $third ) );
		$this->assertFalse( $attendees->link_matches( $group, $second ) );
	}

	public function test_a_resent_waitlist_link_keeps_the_one_before_it(): void {
		$event = $this->rsvp_event( array( 'capacity' => 1, 'waitlist' => true ) );
		$this->respond( $event, 'a@example.com' );
		$join = fn() => ( new WaitlistService() )->join( $this->rsvp_type( $event ), array( 'name' => 'W', 'email' => 'w@example.com', 'quantity' => 1, 'ip' => '198.51.100.' . wp_rand( 1, 250 ) ) );

		$join();
		$first = $this->last_token( 'feriae_waitlist' );
		$entry = ( new Waitlist() )->by_token( $first );
		$this->assertNotNull( $entry );

		$join();
		$second = $this->last_token( 'feriae_waitlist' );
		$this->assertNotSame( $first, $second, 'Sent again with a new link…' );
		$this->assertSame( $entry->id, ( new Waitlist() )->by_token( $first )?->id, '…and the link in the owner’s inbox still works.' );
		$this->assertSame( $entry->id, ( new Waitlist() )->by_token( $second )?->id );

		delete_transient( 'feriae_resend_' . md5( 'waitlist:' . $entry->id ) );
		$join();
		$this->assertNull( ( new Waitlist() )->by_token( $first ), 'Two links back no longer works.' );
	}

	// ── Tokens in addresses ───────────────────────────────────────────────

	private function private_link_script(): string {
		wp_dequeue_script( PrivateLinks::HANDLE );
		wp_deregister_script( PrivateLinks::HANDLE );
		PrivateLinks::enqueue();
		return wp_script_is( PrivateLinks::HANDLE, 'enqueued' ) ? (string) wp_scripts()->get_inline_script_data( PrivateLinks::HANDLE, 'after' ) : '';
	}

	private function referrer_meta(): string {
		ob_start();
		PrivateLinks::referrer_meta();
		return (string) ob_get_clean();
	}

	public function test_private_link_pages_send_no_referrer_and_clear_the_address(): void {
		$this->assertSame( '', $this->private_link_script(), 'Nothing on ordinary pages.' );
		$this->assertSame( '', $this->referrer_meta() );

		$this->go_to( get_permalink( $this->upcoming() ) );
		$this->assertStringContainsString( 'feriaeLink', $this->private_link_script(), 'Event pages can restore a link on reload…' );
		$this->assertSame( '', $this->referrer_meta(), '…and only link pages change the referrer policy.' );

		$_GET['feriae_rsvp_token'] = 'abc';
		$script                    = $this->private_link_script();
		$this->assertStringContainsString( '<meta name="referrer" content="no-referrer">', $this->referrer_meta() );
		$this->assertStringContainsString( 'history.replaceState', $script );
		$this->assertStringContainsString( 'feriaeLink', $script, 'Kept in the tab’s history state for a reload.' );
		foreach ( PrivateLinks::PARAMS as $param ) {
			$this->assertStringContainsString( '"' . $param . '"', $script );
		}
		$this->assertFalse( wp_scripts()->get_data( PrivateLinks::HANDLE, 'group' ), 'Printed in the head, not the footer.' );
		$this->assertSame( 0, has_action( 'wp_enqueue_scripts', array( PrivateLinks::class, 'enqueue' ) ), 'First in the queue, before analytics tags.' );
	}

	// ── Rate limits behind a proxy ────────────────────────────────────────

	public function test_site_health_flags_a_proxy_that_hides_visitor_addresses(): void {
		$status = static fn() => ProxyCheck::result()['status'];

		$_SERVER['REMOTE_ADDR'] = '10.0.0.5';
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
		$this->assertSame( 'good', $status(), 'No proxy headers.' );

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20';
		$this->assertSame( 'recommended', $status(), 'Private REMOTE_ADDR with a forwarding header.' );

		$real = static fn() => '198.51.100.20';
		add_filter( 'feriae/client_ip', $real );
		$this->assertSame( 'good', $status(), 'The site returns the visitor address.' );
		remove_filter( 'feriae/client_ip', $real );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
		$this->assertSame( 'good', $status(), 'A public address may be the visitor’s own.' );

		$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.20';
		$this->assertSame( 'recommended', $status(), 'Cloudflare in front.' );

		$this->assertArrayHasKey( 'feriae_client_ip', ProxyCheck::tests( array() )['direct'] );
	}
}
