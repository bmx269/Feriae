<?php
/**
 * Saved attendee question sets.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Named lists of attendee questions that editors reuse across events (Event
 * Tickets Plus calls them fieldsets). Applying a set copies its questions to
 * the RSVP or ticket, so later edits to the set don't change past events.
 *
 * GET  /feriae/v1/field-sets         [ { name, fields } ]
 * POST /feriae/v1/field-sets         { name, fields } adds or replaces by name
 * DELETE /feriae/v1/field-sets/{n}   removes the set at index n
 */
final class FieldSets {

	public const OPTION = 'feriae_field_sets';

	private static bool $registered = false;

	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * @return array<int, array{name: string, fields: array<int, array<string, mixed>>}>
	 */
	public static function all(): array {
		$sets = get_option( self::OPTION, array() );
		return is_array( $sets ) ? array_values( $sets ) : array();
	}

	/**
	 * Adds a set, or replaces the one with the same name.
	 *
	 * @param mixed $fields Definitions.
	 * @return array<int, array{name: string, fields: array<int, array<string, mixed>>}>
	 */
	public static function save( string $name, mixed $fields ): array {
		$name = trim( sanitize_text_field( $name ) );
		$sets = array_values( array_filter( self::all(), static fn( $set ) => ( $set['name'] ?? '' ) !== $name ) );
		if ( '' !== $name ) {
			$sets[] = array(
				'name'   => $name,
				'fields' => Fields::sanitize( $fields ),
				'author' => get_current_user_id(),
			);
			usort( $sets, static fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
		}
		update_option( self::OPTION, $sets, false );
		return $sets;
	}

	/**
	 * Sets are shared by every event editor, so replacing or deleting one
	 * needs edit_others_posts unless the current user made it. Sets from
	 * imports or older versions have no author and need edit_others_posts.
	 *
	 * @param array<string, mixed> $set A saved set.
	 */
	public static function can_change( array $set ): bool {
		$author = (int) ( $set['author'] ?? 0 );
		return current_user_can( 'edit_others_posts' ) || ( $author > 0 && get_current_user_id() === $author );
	}

	private static function forbidden(): \WP_Error {
		return new \WP_Error( 'rest_forbidden', __( 'Only its author or an editor can change this question set.', 'feriae' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public static function routes(): void {
		$can = static fn() => current_user_can( 'edit_posts' );
		register_rest_route(
			'feriae/v1',
			'/field-sets',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static fn() => new WP_REST_Response( self::all() ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => static function ( WP_REST_Request $request ) {
						$name = trim( sanitize_text_field( (string) $request['name'] ) );
						foreach ( self::all() as $set ) {
							if ( ( $set['name'] ?? '' ) === $name && ! self::can_change( $set ) ) {
								return self::forbidden();
							}
						}
						return new WP_REST_Response( self::save( $name, $request['fields'] ) );
					},
					'permission_callback' => $can,
					'args'                => array(
						'name'   => array(
							'type'      => 'string',
							'required'  => true,
							'minLength' => 1,
						),
						'fields' => Fields::schema() + array( 'required' => true ),
					),
				),
			)
		);
		register_rest_route(
			'feriae/v1',
			'/field-sets/(?P<index>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => static function ( WP_REST_Request $request ) {
					$sets  = self::all();
					$index = (int) $request['index'];
					if ( isset( $sets[ $index ] ) && ! self::can_change( $sets[ $index ] ) ) {
						return self::forbidden();
					}
					unset( $sets[ $index ] );
					update_option( self::OPTION, array_values( $sets ), false );
					return new WP_REST_Response( array_values( $sets ) );
				},
				'permission_callback' => $can,
			)
		);
	}
}
