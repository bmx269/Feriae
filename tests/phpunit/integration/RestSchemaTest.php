<?php
/**
 * Every feriae/v1 route publishes a schema of what it returns. Whether the
 * replies match is checked across the whole suite: see RestSchemaCheck.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Tests\TestCase;

final class RestSchemaTest extends TestCase {

	public function test_every_route_publishes_a_schema(): void {
		$server = rest_get_server();
		$routes = array_diff( array_keys( $server->get_routes( 'feriae/v1' ) ), array( '/feriae/v1' ) ); // Core's own index.
		$this->assertGreaterThanOrEqual( 29, count( $routes ) );

		foreach ( $routes as $route ) {
			$options = $server->get_data_for_route( $route, $server->get_routes()[ $route ], 'help' );
			$this->assertIsArray( $options['schema'] ?? null, $route );
			$this->assertStringStartsWith( 'feriae-', $options['schema']['title'], $route );
			$this->assertNotFalse( wp_json_encode( $options['schema'] ), $route );
			$this->assertNotEmpty( $options['endpoints'], $route );
		}
	}

	public function test_options_request_returns_the_schema(): void {
		$request  = new \WP_REST_Request( 'OPTIONS', '/feriae/v1/occurrences' );
		$response = rest_handle_options_request( null, rest_get_server(), $request );

		$this->assertSame( 'feriae-occurrence', $response->get_data()['schema']['title'] );
		$this->assertArrayHasKey( 'start_utc', $response->get_data()['schema']['properties'] );
	}

	public function test_saved_question_sets_match_their_schema(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		foreach ( array( 'First', 'Second' ) as $name ) {
			$request = new \WP_REST_Request( 'POST', '/feriae/v1/field-sets' );
			$request->set_body_params( array( 'name' => $name, 'fields' => array( array( 'key' => 'diet', 'label' => 'Diet', 'type' => 'text' ) ) ) );
			$this->assertSame( 200, rest_do_request( $request )->get_status() );
		}

		$this->assertCount( 2, rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/field-sets' ) )->get_data() );
		$this->assertSame( array( 'Second' ), wp_list_pluck( rest_do_request( new \WP_REST_Request( 'DELETE', '/feriae/v1/field-sets/0' ) )->get_data(), 'name' ) );
	}

	public function test_the_suite_notices_a_field_the_schema_does_not_describe(): void {
		$this->event( array( '_feriae_start' => '2030-05-05 10:00:00' ) );
		add_filter( 'feriae/rest/occurrence', static fn( array $item ) => $item + array( 'surprise' => 1 ) );

		$this->expectException( \PHPUnit\Framework\AssertionFailedError::class );
		$this->expectExceptionMessage( 'surprise' );
		rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/occurrences' ) );
	}
}
