<?php
/**
 * Checks the plugin's REST replies against the schemas its routes publish.
 *
 * @package Feriae
 */

namespace Feriae\Tests;

use PHPUnit\Framework\Assert;
use WP_REST_Request;
use WP_REST_Response;

/**
 * TestCase hooks this into every test, so any feriae/v1 reply that the suite
 * sees and its schema doesn't describe fails the test that caused it. It's
 * stricter than the published schemas, which allow fields from add-ons: here
 * an unknown field fails.
 */
final class RestSchemaCheck {

	/**
	 * Hooked to rest_request_after_callbacks.
	 *
	 * @param mixed $response Reply, or an error.
	 * @param mixed $handler  Matched handler.
	 * @return mixed
	 */
	public static function check( $response, $handler, WP_REST_Request $request ) {
		if ( ! $response instanceof WP_REST_Response || ! str_starts_with( $request->get_route(), '/feriae/v1/' ) || 'OPTIONS' === $request->get_method() ) {
			return $response;
		}
		$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );
		// Of the errors, only the public forms' own have a shape to check.
		if ( $response->get_status() >= 300 && ! isset( $data['ok'] ) ) {
			return $response;
		}
		$name   = $request->get_method() . ' ' . $request->get_route();
		$schema = self::schema( $request->get_route() );
		Assert::assertNotNull( $schema, "{$name} has no response schema." );

		// A list's schema describes one item.
		$items = is_array( $data ) && array_is_list( $data ) ? $data : array( $data );
		foreach ( $items as $item ) {
			$valid = rest_validate_value_from_schema( $item, self::strict( $schema ), 'reply' );
			Assert::assertTrue( $valid, $name . ': ' . ( is_wp_error( $valid ) ? $valid->get_error_message() : '' ) . "\n" . wp_json_encode( $item ) );
		}
		return $response;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private static function schema( string $path ): ?array {
		$server = rest_get_server();
		foreach ( array_keys( $server->get_routes( 'feriae/v1' ) ) as $route ) {
			if ( preg_match( '@^' . $route . '$@i', $path ) ) {
				$options = $server->get_route_options( $route );
				return isset( $options['schema'] ) ? call_user_func( $options['schema'] ) : null;
			}
		}
		return null;
	}

	/**
	 * The same schema, refusing properties it doesn't list.
	 *
	 * @param array<string, mixed> $schema Schema.
	 * @return array<string, mixed>
	 */
	private static function strict( array $schema ): array {
		if ( isset( $schema['properties'] ) ) {
			$schema += array( 'additionalProperties' => false );
			$schema['properties'] = array_map( array( self::class, 'strict' ), $schema['properties'] );
		}
		if ( isset( $schema['items'] ) ) {
			$schema['items'] = self::strict( $schema['items'] );
		}
		if ( is_array( $schema['additionalProperties'] ?? null ) ) {
			$schema['additionalProperties'] = self::strict( $schema['additionalProperties'] );
		}
		if ( isset( $schema['anyOf'] ) ) {
			$schema['anyOf'] = array_map( array( self::class, 'strict' ), $schema['anyOf'] );
		}
		return $schema;
	}
}
