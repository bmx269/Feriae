<?php
/**
 * Findings of the rule-by-rule audit after the second plugin review: text is
 * stored exactly as given, script checkout goes only to the payment provider,
 * and nothing shows the title or address of a post the visitor can't see.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Admin\AdminApp;
use Feriae\Attendance\DoorList;
use Feriae\Attendance\Guard;
use Feriae\Attendance\TicketTypes;
use Feriae\Content\Event;
use Feriae\Content\EventStatus;
use Feriae\Content\PostTypes;
use Feriae\Modules\Feeds\Feed;
use Feriae\Modules\Recurrence\Recurrence;
use Feriae\Modules\Recurrence\Series;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\Gateways;
use Feriae\Modules\Tickets\Module;
use Feriae\Tests\TestCase;

final class RuleAuditTest extends TestCase {

	/** Text with every backslash WordPress would strip from unslashed input. */
	private const TEXT = 'C:\\temp \\ "x"';

	public function tear_down(): void {
		$_POST = array();
		delete_option( AbstractGateway::OPTION );
		Gateways::reset();
		parent::tear_down();
	}

	private static function soon( int $days = 5 ): string {
		return current_datetime()->modify( "+{$days} days" )->format( 'Y-m-d' );
	}

	// Stored text keeps its backslashes.

	public function test_a_detached_date_is_an_exact_copy(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$day     = self::soon( 1 );
		$content = '<!-- wp:paragraph {"placeholder":"\\u003cb\\u003e \\u0022hi\\u0022"} --><p>C:\\temp</p><!-- /wp:paragraph -->';
		$id      = $this->event(
			array(
				'_feriae_start'      => "{$day} 19:00:00",
				'_feriae_end'        => "{$day} 21:00:00",
				Recurrence::META_KEY => array_merge( Recurrence::empty_meta(), array( 'rrule' => 'FREQ=DAILY;COUNT=4' ) ),
			),
			wp_slash(
				array(
					'post_title'   => self::TEXT,
					'post_content' => $content,
					'post_excerpt' => self::TEXT,
				)
			)
		);
		update_post_meta( $id, 'plain_field', wp_slash( self::TEXT ) );
		update_post_meta( $id, 'list_field', wp_slash( array( 'note' => self::TEXT ) ) );
		$this->assertSame( $content, get_post( $id )->post_content, 'Stored as written.' );

		$items = feriae_get_upcoming( 10, array( 'event_ids' => array( $id ) ) );
		$copy  = Series::detach( Event::get( $id ), $items[2] );
		$this->assertIsInt( $copy );

		$this->assertSame( self::TEXT, get_post( $copy )->post_title );
		$this->assertSame( $content, get_post( $copy )->post_content );
		$this->assertSame( self::TEXT, get_post( $copy )->post_excerpt );
		$this->assertSame( self::TEXT, get_post_meta( $copy, 'plain_field', true ) );
		$this->assertSame( array( 'note' => self::TEXT ), get_post_meta( $copy, 'list_field', true ) );
	}

	public function test_the_create_event_ability_stores_text_as_given(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$created = wp_get_ability( 'feriae/create-event' )->execute(
			array(
				'title'   => self::TEXT,
				'content' => '<p>C:\\temp</p>',
				'start'   => '2030-05-05 10:00',
			)
		);
		$this->assertIsArray( $created );
		$this->assertSame( self::TEXT, get_post( $created['id'] )->post_title );
		$this->assertSame( '<p>C:\\temp</p>', get_post( $created['id'] )->post_content );
	}

	public function test_status_reasons_and_calendar_names_are_stored_as_given(): void {
		$id = $this->event( array( '_feriae_start' => self::soon() . ' 19:00:00' ) );
		$this->rows( $id );
		$this->assertTrue( EventStatus::set( $id, EventStatus::CANCELLED, self::TEXT ) );
		$this->assertSame( self::TEXT, get_post_meta( $id, '_feriae_status_reason', true ) );
		EventStatus::set( $id, EventStatus::SCHEDULED );
		$this->assertTrue( EventStatus::set( $id, EventStatus::POSTPONED, self::TEXT, self::soon() ) );
		$this->assertSame( self::TEXT, get_post_meta( $id, '_feriae_date_status', true )[0]['reason'] );

		add_filter( 'feriae/feeds/host_address', static fn() => '203.0.113.10' );
		$feed = Feed::create( array( 'url' => 'https://calendar.example.com/a.ics', 'name' => self::TEXT ) );
		$this->assertInstanceOf( Feed::class, $feed );
		$this->assertSame( self::TEXT, get_post( $feed->id() )->post_title );
		$feed->update( array( 'name' => 'New ' . self::TEXT ) );
		$this->assertSame( 'New ' . self::TEXT, get_post( $feed->id() )->post_title );
	}

	// Script checkout sends the buyer only to the order's payment provider.

	private function buy_over_rest( string $provider_url ): string {
		$event = $this->event( array( '_feriae_start' => self::soon( 10 ) . ' 19:00:00' ) );
		update_post_meta( $event, Module::META_KEY, array( array( 'key' => 'adult', 'name' => 'Adult', 'price' => '25', 'capacity' => 5 ) ) );
		$this->rows( $event );
		update_option( AbstractGateway::OPTION, array( 'stripe' => array( 'enabled' => true, 'secret_key' => 'sk_test_x' ) ) );
		Gateways::reset();
		$mock = static fn( $pre, $args, $url ) => str_contains( $url, 'stripe.com' ) ? array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'cs_r', 'url' => $provider_url ) ) ) : $pre;
		add_filter( 'pre_http_request', $mock, 10, 3 );
		$request = new \WP_REST_Request( 'POST', "/feriae/v1/events/{$event}/orders" );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'name'    => 'Ada',
					'email'   => 'ada@example.com',
					'tickets' => array( ( new TicketTypes() )->find( $event, Module::KEY_PREFIX . 'adult' )->id => 1 ),
					'gateway' => 'stripe',
					'ts'      => Guard::sign_timestamp( time() - 10 ),
				)
			)
		);
		$response = rest_do_request( $request );
		remove_filter( 'pre_http_request', $mock, 10 );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data()['redirect'];
	}

	public function test_script_checkout_goes_only_to_the_orders_provider(): void {
		$this->assertSame( 'https://checkout.stripe.com/c/pay/cs_r?a=1&b=2#x', $this->buy_over_rest( 'https://checkout.stripe.com/c/pay/cs_r?a=1&b=2#x' ) );
		foreach ( array( 'https://evil.example/pay', 'javascript:alert(1)' ) as $elsewhere ) {
			$redirect = $this->buy_over_rest( $elsewhere );
			$this->assertStringStartsWith( home_url( '/' ), $redirect, $elsewhere );
			$this->assertStringEndsWith( '#tickets', $redirect );
		}
	}

	// Nothing names a post the reader can't see.

	public function test_guest_lists_name_only_published_venues(): void {
		$private = self::factory()->post->create( array( 'post_type' => 'post', 'post_status' => 'private', 'post_title' => 'Secret plans' ) );
		$venue   = self::factory()->post->create( array( 'post_type' => PostTypes::VENUE, 'post_title' => 'Town Hall' ) );
		$id      = $this->event( array( '_feriae_start' => self::soon() . ' 19:00:00', '_feriae_venue_id' => $private ) );
		$this->rows( $id );
		$this->assertSame( '', DoorList::date( feriae()->occurrences()->for_event( $id ) )['venue'] );
		update_post_meta( $id, '_feriae_venue_id', $venue );
		$this->assertSame( 'Town Hall', DoorList::date( feriae()->occurrences()->for_event( $id ) )['venue'] );
	}

	private function posted_to( string $action, int $event_id ): string {
		$_POST = array( 'event_id' => (string) $event_id, 'token' => 'abc' );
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

	public function test_public_forms_do_not_give_away_a_private_events_address(): void {
		$this->set_permalink_structure( '/%postname%/' );
		( new PostTypes( feriae()->settings() ) )->register_types();
		$meta    = array( '_feriae_start' => self::soon() . ' 19:00:00' );
		$public  = $this->event( $meta, array( 'post_name' => 'open-day' ) );
		$private = $this->event( $meta, array( 'post_name' => 'secret-merger', 'post_status' => 'private' ) );
		$this->rows( $public );
		$this->rows( $private );
		wp_set_current_user( 0 );

		foreach ( array( 'feriae_rsvp', 'feriae_checkout', 'feriae_waitlist', 'feriae_waitlist_leave' ) as $action ) {
			$this->assertStringContainsString( 'open-day', $this->posted_to( $action, $public ), $action );
			$hidden = $this->posted_to( $action, $private );
			$this->assertStringNotContainsString( 'secret-merger', $hidden, $action );
			$this->assertStringStartsWith( home_url( '/' ), $hidden, $action );
		}
	}

	// Data printed in a script tag can't change how the tag is read.

	public function test_inline_script_data_has_no_raw_tags(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => '<!--<script>' ) );
		$_GET['page'] = AdminApp::SETTINGS_SLUG;
		( new AdminApp( feriae()->settings(), feriae()->modules() ) )->enqueue( '' );
		unset( $_GET['page'] );
		$data = (string) wp_scripts()->get_inline_script_data( 'feriae-admin', 'before' );
		$this->assertStringContainsString( 'window.feriaeAdmin', $data );
		$this->assertStringNotContainsString( '<', $data );
	}
}
