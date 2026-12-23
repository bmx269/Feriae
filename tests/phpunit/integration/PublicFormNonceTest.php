<?php
/**
 * The no-JS public forms carry a nonce, and a post without a valid one is
 * sent back to submit again ("stale") without saving anything. Also: the
 * public RSVP summary hides seats when the count is hidden, and lists across
 * all events need every edit right on every event.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Attendees;
use Feriae\Attendance\Guard;
use Feriae\Modules\Rsvp\Rest;
use Feriae\Modules\Rsvp\Service;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class PublicFormNonceTest extends TestCase {

	/** @var array<string, mixed> */
	private array $caps = array();

	public function set_up(): void {
		parent::set_up();
		$this->caps = (array) get_post_type_object( Settings::EVENT_TYPE )->cap;
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		$_POST = array();
		foreach ( $this->caps as $key => $value ) {
			get_post_type_object( Settings::EVENT_TYPE )->cap->$key = $value;
		}
		parent::tear_down();
	}

	private function rsvp_event( array $config = array() ): int {
		$day = current_datetime()->modify( '+5 days' )->format( 'Y-m-d' );
		$id  = $this->event(
			array(
				'_feriae_start' => "{$day} 19:00:00",
				'_feriae_end'   => "{$day} 21:00:00",
			)
		);
		update_post_meta( $id, Service::META_KEY, array_merge( array( 'enabled' => true, 'capacity' => 10 ), $config ) );
		$this->rows( $id );
		return $id;
	}

	/**
	 * Runs an admin-post handler as a logged-out visitor and returns where it
	 * redirected (handlers exit after redirecting, so the redirect throws).
	 *
	 * @param array<string, mixed> $post Posted fields.
	 */
	private function post( string $action, array $post ): string {
		$_POST = wp_slash( $post );
		$catch = static function ( string $location ): void {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- test only.
		};
		add_filter( 'wp_redirect', $catch );
		try {
			do_action( 'admin_post_nopriv_' . $action );
		} catch ( \RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $catch );
		}
		$this->fail( 'The handler did not redirect.' );
	}

	private function rsvp_fields( int $event_id, array $extra = array() ): array {
		return array_merge(
			array(
				'event_id' => $event_id,
				'name'     => 'Ada',
				'email'    => 'ada@example.com',
				'status'   => 'going',
				'quantity' => 1,
				'ts'       => Guard::sign_timestamp( time() - 10 ),
			),
			$extra
		);
	}

	public function test_rsvp_forms_carry_a_nonce(): void {
		$id   = $this->rsvp_event();
		$html = \Feriae\Modules\Rsvp\Form::render( \Feriae\Content\Event::get( $id ), ( new Service() )->ticket_type( $id ), new Service() );
		$this->assertStringContainsString( 'name="' . Guard::NONCE_FIELD . '"', $html );
	}

	public function test_rsvp_without_a_valid_nonce_saves_nothing_and_asks_to_submit_again(): void {
		$id = $this->rsvp_event();

		$missing = $this->post( 'feriae_rsvp', $this->rsvp_fields( $id ) );
		$this->assertStringContainsString( 'feriae_rsvp=stale', $missing );

		$forged = $this->post( 'feriae_rsvp', $this->rsvp_fields( $id, array( Guard::NONCE_FIELD => 'forged' ) ) );
		$this->assertStringContainsString( 'feriae_rsvp=stale', $forged );

		$other_action = $this->post( 'feriae_rsvp', $this->rsvp_fields( $id, array( Guard::NONCE_FIELD => wp_create_nonce( 'feriae_checkout' ) ) ) );
		$this->assertStringContainsString( 'feriae_rsvp=stale', $other_action );

		$this->assertSame( 0, ( new Attendees() )->counts( $id )['going'] );
	}

	public function test_rsvp_with_the_forms_nonce_is_saved(): void {
		$id       = $this->rsvp_event();
		$location = $this->post( 'feriae_rsvp', $this->rsvp_fields( $id, array( Guard::NONCE_FIELD => wp_create_nonce( 'feriae_rsvp' ) ) ) );

		$this->assertStringNotContainsString( 'feriae_rsvp=stale', $location );
		$this->assertSame( 1, ( new Attendees() )->counts( $id )['going'] );
	}

	public function test_checkout_and_waitlist_without_a_nonce_ask_to_submit_again(): void {
		$id = $this->rsvp_event();

		$checkout = $this->post( 'feriae_checkout', array( 'event_id' => $id, 'name' => 'Ada', 'email' => 'ada@example.com' ) );
		$this->assertStringContainsString( 'feriae_checkout_code=stale', $checkout );

		$join = $this->post( 'feriae_waitlist', array( 'event_id' => $id, 'name' => 'Ada', 'email' => 'ada@example.com' ) );
		$this->assertStringContainsString( 'feriae_waitlist_result=stale', $join );

		$leave = $this->post( 'feriae_waitlist_leave', array( 'event_id' => $id, 'token' => 'abc' ) );
		$this->assertStringContainsString( 'feriae_waitlist_result=stale', $leave );
	}

	public function test_summary_hides_seats_when_the_count_is_hidden(): void {
		$shown  = rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/events/' . $this->rsvp_event() . '/rsvp' ) )->get_data();
		$hidden = rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/events/' . $this->rsvp_event( array( 'show_count' => false ) ) . '/rsvp' ) )->get_data();

		$this->assertSame( 10, $shown['remaining'] );
		$this->assertSame( 10, $shown['capacity'] );
		$this->assertTrue( $hidden['open'] );
		$this->assertNull( $hidden['going'] );
		$this->assertNull( $hidden['remaining'] );
		$this->assertNull( $hidden['capacity'] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function edit_rights(): array {
		return array(
			'published events' => array( 'edit_published_posts' ),
			'private events'   => array( 'edit_private_posts' ),
		);
	}

	/**
	 * @dataProvider edit_rights
	 */
	public function test_lists_across_events_need_every_edit_right( string $right ): void {
		get_post_type_object( Settings::EVENT_TYPE )->cap->$right = 'feriae_test_only_cap';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertFalse( Rest::can_view_all() );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/attendees' ) )->get_status() );
	}
}
