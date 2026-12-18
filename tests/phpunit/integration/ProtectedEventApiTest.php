<?php
/**
 * The public occurrences endpoint and the list-events ability keep a
 * password-protected event's venue and cost behind the password, as the
 * popup and calendar feeds do.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Tests\TestCase;

final class ProtectedEventApiTest extends TestCase {

	private function event_with( string $password ): string {
		$day   = current_datetime()->modify( '+2 days' )->format( 'Y-m-d' );
		$venue = self::factory()->post->create(
			array(
				'post_type'   => 'feriae_venue',
				'post_title'  => 'Secret Hall',
				'post_status' => 'publish',
			)
		);
		$id    = $this->event(
			array(
				'_feriae_start'    => "{$day} 10:00:00",
				'_feriae_end'      => "{$day} 11:00:00",
				'_feriae_venue_id' => $venue,
				'_feriae_cost'     => '$10',
			),
			array(
				'post_title'    => 'Members meeting',
				'post_password' => $password,
			)
		);
		$this->rows( $id );
		return $day;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function rest_item( string $day ): array {
		$request = new \WP_REST_Request( 'GET', '/feriae/v1/occurrences' );
		$request->set_param( 'start', $day );
		$request->set_param( 'end', $day );
		$items = rest_do_request( $request )->get_data();
		$this->assertCount( 1, $items );
		return $items[0];
	}

	public function test_rest_leaves_out_a_protected_events_venue_and_cost(): void {
		$item = $this->rest_item( $this->event_with( 'secret' ) );

		$this->assertStringContainsString( 'Members meeting', $item['title'], 'The title stays, as on the calendar.' );
		$this->assertNull( $item['venue'] );
		$this->assertSame( '', $item['cost'] );
		$this->assertSame( '', $item['excerpt'] );
	}

	public function test_rest_keeps_an_open_events_venue_and_cost(): void {
		$item = $this->rest_item( $this->event_with( '' ) );

		$this->assertSame( 'Secret Hall', $item['venue']['title'] );
		$this->assertSame( '$10', $item['cost'] );
	}

	public function test_list_events_ability_leaves_out_a_protected_events_venue_and_cost(): void {
		$this->event_with( 'secret' );

		$items = wp_get_ability( 'feriae/list-events' )->execute( array( 'limit' => 5 ) );

		$this->assertCount( 1, $items );
		$this->assertNull( $items[0]['venue'] );
		$this->assertSame( '', $items[0]['cost'] );
	}
}
