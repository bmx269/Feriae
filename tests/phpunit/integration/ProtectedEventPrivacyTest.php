<?php
/**
 * A password-protected event shows only its title, date, status, categories,
 * and image in anything shared between visitors: event lists, filters, and
 * the core REST response of the post. Also covers the 'feriae_private' meta
 * field flag for add-ons.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Content\Meta;
use Feriae\Frontend\CalendarView;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class ProtectedEventPrivacyTest extends TestCase {

	/**
	 * @return array{0: int, 1: int} Event id, venue id.
	 */
	private function protected_event( string $password = 'secret', string $cost = '$10' ): array {
		$venue     = self::factory()->post->create(
			array(
				'post_type'   => 'feriae_venue',
				'post_title'  => 'Secret Hall',
				'post_status' => 'publish',
			)
		);
		$organizer = self::factory()->post->create(
			array(
				'post_type'   => 'feriae_organizer',
				'post_title'  => 'Org',
				'post_status' => 'publish',
			)
		);
		$id        = $this->event(
			array(
				'_feriae_start'            => '2030-05-12 10:00:00',
				'_feriae_end'              => '2030-05-12 11:00:00',
				'_feriae_venue_id'         => $venue,
				'_feriae_organizer_ids'    => array( $organizer ),
				'_feriae_cost'             => $cost,
				'_feriae_registration_url' => 'https://example.com/sign-up',
				'_feriae_description'      => 'Door code 1234',
			),
			array(
				'post_title'    => 'Members meeting',
				'post_password' => $password,
			)
		);
		$this->rows( $id );
		return array( $id, $venue );
	}

	/**
	 * @return array<string, mixed> The core REST response's meta for a post.
	 */
	private function rest_meta( int $id, string $context = 'view' ): array {
		$request = new \WP_REST_Request( 'GET', rest_get_route_for_post( $id ) );
		$request->set_param( 'context', $context );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data()['meta'];
	}

	public function test_list_item_leaves_out_a_protected_events_venue(): void {
		list( $id ) = $this->protected_event();
		$occurrence = feriae()->occurrences()->for_event( $id );

		$html = CalendarView::list_item( $occurrence );

		$this->assertStringContainsString( 'Members meeting', $html, 'The title stays, as on the calendar.' );
		$this->assertStringNotContainsString( 'Secret Hall', $html );
	}

	public function test_list_item_keeps_an_open_events_venue(): void {
		list( $id ) = $this->protected_event( '' );
		$occurrence = feriae()->occurrences()->for_event( $id );

		$this->assertStringContainsString( 'Secret Hall', CalendarView::list_item( $occurrence ) );
	}

	public function test_venue_filters_do_not_match_a_protected_event(): void {
		list( , $venue ) = $this->protected_event();
		$repository      = feriae()->occurrences();

		$this->assertSame( array(), $repository->query( array( 'venues' => array( $venue ) ) )['items'] );
		$this->assertSame( array(), $repository->query( array( 'venue' => $venue ) )['items'] );
		$this->assertCount( 1, $repository->query( array( 'venue' => $venue, 'include_protected' => true ) )['items'], 'Trusted callers still find it.' );
		$this->assertCount( 1, $repository->query( array() )['items'], 'Unfiltered, it is still listed.' );
	}

	public function test_venue_filter_matches_an_open_event(): void {
		list( , $venue ) = $this->protected_event( '' );

		$this->assertCount( 1, feriae()->occurrences()->query( array( 'venues' => array( $venue ) ) )['items'] );
	}

	public function test_free_filter_does_not_match_a_protected_event(): void {
		$this->protected_event( 'secret', 'Free' );
		$this->protected_event( '', 'Free' );

		$items = feriae()->occurrences()->query( array( 'free' => true ) )['items'];

		$this->assertCount( 1, $items );
		$this->assertSame( '', get_post( $items[0]->event_id )->post_password );
	}

	public function test_free_filter_combines_with_search(): void {
		$this->protected_event( 'secret', 'Free' );
		$this->protected_event( '', 'Free' );

		$items = feriae()->occurrences()->query(
			array(
				'free'   => true,
				'search' => 'Members',
			)
		)['items'];

		$this->assertCount( 1, $items, 'Both conditions share one join of the posts table.' );
	}

	public function test_core_rest_leaves_out_a_protected_events_details(): void {
		list( $id ) = $this->protected_event();

		$meta = $this->rest_meta( $id );

		foreach ( array( '_feriae_venue_id', '_feriae_organizer_ids', '_feriae_cost', '_feriae_registration_url', '_feriae_description', '_feriae_details' ) as $key ) {
			$this->assertArrayNotHasKey( $key, $meta, $key );
		}
		$this->assertSame( '2030-05-12 10:00:00', $meta['_feriae_start'], 'The date stays, as on the calendar.' );
		$this->assertArrayHasKey( '_feriae_status', $meta );
	}

	public function test_core_rest_keeps_an_open_events_details(): void {
		list( $id, $venue ) = $this->protected_event( '' );

		$meta = $this->rest_meta( $id );

		$this->assertSame( $venue, $meta['_feriae_venue_id'] );
		$this->assertSame( '$10', $meta['_feriae_cost'] );
	}

	public function test_editors_get_a_protected_events_details_in_edit_context(): void {
		list( $id, $venue ) = $this->protected_event();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$meta = $this->rest_meta( $id, 'edit' );

		$this->assertSame( $venue, $meta['_feriae_venue_id'] );
		$this->assertSame( 'https://example.com/sign-up', $meta['_feriae_registration_url'] );
	}

	public function test_private_fields_are_only_in_rest_for_editors(): void {
		add_filter(
			'feriae/meta_fields',
			static function ( array $fields, string $post_type ): array {
				if ( Settings::EVENT_TYPE === $post_type ) {
					$fields['_feriae_test_link']   = array(
						'type'           => 'string',
						'feriae_private' => true,
					);
					$fields['_feriae_test_public'] = array( 'type' => 'string' );
				}
				return $fields;
			},
			10,
			2
		);
		( new Meta( feriae()->settings() ) )->register_meta();
		list( $id ) = $this->protected_event( '' );
		update_post_meta( $id, '_feriae_test_link', 'https://meet.example.com/abc' );
		update_post_meta( $id, '_feriae_test_public', 'Shown' );

		$meta = $this->rest_meta( $id );
		$this->assertArrayNotHasKey( '_feriae_test_link', $meta );
		$this->assertSame( 'Shown', $meta['_feriae_test_public'] );
		$this->assertArrayNotHasKey( 'feriae_private', get_registered_meta_keys( 'post', Settings::EVENT_TYPE )['_feriae_test_link'], 'The flag is not passed on to core.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'https://meet.example.com/abc', $this->rest_meta( $id, 'edit' )['_feriae_test_link'] );
	}
}
