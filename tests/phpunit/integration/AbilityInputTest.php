<?php
/**
 * What the abilities do with missing and unusable input, from PHP and over REST.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Settings;
use Feriae\Tests\TestCase;

final class AbilityInputTest extends TestCase {

	/**
	 * Runs an ability over REST.
	 *
	 * @param array<string, mixed>|null $input Input.
	 */
	private function run_ability( string $name, string $method, ?array $input = null ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, "/wp-abilities/v1/abilities/{$name}/run" );
		if ( null !== $input && 'GET' === $method ) {
			$request->set_query_params( array( 'input' => $input ) );
		} elseif ( null !== $input ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( array( 'input' => $input ) ) );
		}
		return rest_do_request( $request );
	}

	private function on_day( int $offset, string $title ): string {
		$day = current_datetime()->modify( "{$offset} days" )->format( 'Y-m-d' );
		$this->event(
			array(
				'_feriae_start' => "{$day} 10:00:00",
				'_feriae_end'   => "{$day} 11:00:00",
			),
			array( 'post_title' => $title )
		);
		return $day;
	}

	public function test_list_events_runs_without_input(): void {
		$this->on_day( 2, 'Soon' );

		$list = wp_get_ability( 'feriae/list-events' )->execute();
		$this->assertIsArray( $list );
		$this->assertSame( array( 'Soon' ), wp_list_pluck( $list, 'title' ) );

		$response = $this->run_ability( 'feriae/list-events', 'GET' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'Soon' ), wp_list_pluck( $response->get_data(), 'title' ) );
	}

	public function test_list_events_with_only_an_end_starts_today(): void {
		$this->on_day( -3, 'Gone' );
		$this->on_day( 2, 'Soon' );
		$this->on_day( 20, 'Later' );
		$end = current_datetime()->modify( '+5 days' )->format( 'Y-m-d' );

		$list = wp_get_ability( 'feriae/list-events' )->execute( array( 'end' => $end ) );
		$this->assertIsArray( $list );
		$this->assertSame( array( 'Soon' ), wp_list_pluck( $list, 'title' ) );
	}

	/** @return array<string, array{0: array<string, string>, 1: string}> */
	public static function unusable_ranges(): array {
		return array(
			'not a date'       => array( array( 'start' => 'next week' ), 'feriae_invalid_date' ),
			'no such day'      => array( array( 'start' => '2030-02-30' ), 'feriae_invalid_date' ),
			'unreadable end'   => array( array( 'start' => '2030-02-01', 'end' => '2030-2-5' ), 'feriae_invalid_date' ),
			'end before start' => array( array( 'start' => '2030-02-05', 'end' => '2030-02-01' ), 'feriae_invalid_end' ),
			'end in the past'  => array( array( 'end' => '2001-01-01' ), 'feriae_invalid_end' ),
		);
	}

	/**
	 * @dataProvider unusable_ranges
	 * @param array<string, string> $input Input.
	 */
	public function test_list_events_refuses_an_unusable_range( array $input, string $code ): void {
		$response = $this->run_ability( 'feriae/list-events', 'GET', $input );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
	}

	/** @return array<string, array{0: array<string, mixed>, 1: string}> */
	public static function unusable_events(): array {
		return array(
			'unreadable start'         => array( array( 'start' => 'tomorrow-ish' ), 'feriae_invalid_start' ),
			'unreadable end'           => array( array( 'end' => 'whenever' ), 'feriae_invalid_end' ),
			'end before start'         => array( array( 'end' => '2030-05-05 09:00' ), 'feriae_invalid_end' ),
			'all-day end before start' => array( array( 'end' => '2030-05-04', 'all_day' => true ), 'feriae_invalid_end' ),
			'unknown timezone'         => array( array( 'timezone' => 'Mars/Olympus' ), 'feriae_invalid_timezone' ),
		);
	}

	/**
	 * @dataProvider unusable_events
	 * @param array<string, mixed> $input Input to merge over a good event.
	 */
	public function test_create_event_refuses_what_it_cannot_use( array $input, string $code ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = $this->run_ability( 'feriae/create-event', 'POST', $input + array( 'title' => 'Refused', 'start' => '2030-05-05 10:00' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertSame( array(), get_posts( array( 'post_type' => Settings::EVENT_TYPE, 'post_status' => 'any', 'title' => 'Refused' ) ) );
	}

	public function test_create_event_keeps_a_good_end_and_timezone(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$create = wp_get_ability( 'feriae/create-event' );

		$timed = $create->execute( array( 'title' => 'Timed', 'start' => '2030-05-05 10:00', 'end' => '2030-05-05 12:00', 'timezone' => 'Europe/Paris' ) );
		$this->assertSame( '2030-05-05 12:00:00', get_post_meta( $timed['id'], '_feriae_end', true ) );
		$this->assertSame( 'Europe/Paris', get_post_meta( $timed['id'], '_feriae_timezone', true ) );

		// An all-day event can end on the day it starts, whatever the times say.
		$all_day = $create->execute( array( 'title' => 'All day', 'start' => '2030-05-05 10:00', 'end' => '2030-05-05', 'all_day' => true ) );
		$this->assertIsArray( $all_day );
		$this->assertStringStartsWith( '2030-05-05', get_post_meta( $all_day['id'], '_feriae_end', true ) );
	}

	public function test_set_event_status_answers_mistakes_as_client_errors(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$event = $this->event( array( '_feriae_start' => '2030-05-05 10:00:00' ) );
		$post  = self::factory()->post->create();

		$not_event = $this->run_ability( 'feriae/set-event-status', 'POST', array( 'event_id' => $post, 'status' => 'cancelled' ) );
		$this->assertSame( 404, $not_event->get_status() );
		$this->assertSame( 'feriae_not_event', $not_event->get_data()['code'] );

		$no_date = $this->run_ability( 'feriae/set-event-status', 'POST', array( 'event_id' => $event, 'status' => 'cancelled', 'date' => '2001-01-01' ) );
		$this->assertSame( 400, $no_date->get_status() );
	}

	public function test_syncing_a_feed_is_marked_as_a_change_and_still_runs_by_post(): void {
		$sync = wp_get_ability( 'feriae/sync-calendar-feed' )->get_meta()['annotations'];
		$this->assertFalse( $sync['readonly'] );
		$this->assertTrue( $sync['destructive'] );
		$this->assertFalse( $sync['idempotent'] );
		$list = wp_get_ability( 'feriae/list-calendar-feeds' )->get_meta()['annotations'];
		$this->assertTrue( $list['readonly'] );
		$this->assertFalse( $list['destructive'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->run_ability( 'feriae/sync-calendar-feed', 'POST', array( 'id' => 999999 ) );
		$this->assertNotSame( 405, $response->get_status() );
		$this->assertNotSame( 'rest_ability_invalid_method', $response->get_data()['code'] ?? '' );
	}
}
