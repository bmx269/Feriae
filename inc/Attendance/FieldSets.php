<?php
/**
 * Saved attendee question sets.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

use Feriae\Rest\Schemas;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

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

	/**
	 * Limits on the shared option, which any event editor can write: far above
	 * real use, low enough that the option stays a small row. Fields caps the
	 * questions per set and the length of labels, help, and choices.
	 */
	public const MAX_SETS  = 100;
	public const MAX_NAME  = 100;
	public const MAX_BYTES = 256 * KB_IN_BYTES;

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
	 * @return array<int, array{name: string, fields: array<int, array<string, mixed>>}>|\WP_Error The sets, or an error when a limit would be passed.
	 */
	public static function save( string $name, mixed $fields ): array|\WP_Error {
		$name = self::clean_name( $name );
		$sets = array_values( array_filter( self::all(), static fn( $set ) => ( $set['name'] ?? '' ) !== $name ) );
		if ( '' !== $name ) {
			if ( count( $sets ) >= self::MAX_SETS ) {
				/* translators: %d: maximum number of question sets */
				return new \WP_Error( 'feriae_field_sets_limit', sprintf( __( 'There can be at most %d question sets. Delete one first.', 'feriae' ), self::MAX_SETS ), array( 'status' => 400 ) );
			}
			$sets[] = array(
				'name'   => $name,
				'fields' => Fields::sanitize( $fields ),
				'author' => get_current_user_id(),
			);
			usort( $sets, static fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
			if ( strlen( (string) wp_json_encode( $sets ) ) > self::MAX_BYTES ) {
				return new \WP_Error( 'feriae_field_sets_limit', __( 'The saved question sets are too large. Delete or shorten some first.', 'feriae' ), array( 'status' => 400 ) );
			}
		}
		update_option( self::OPTION, $sets, false );
		return $sets;
	}

	private static function clean_name( string $name ): string {
		return trim( mb_substr( sanitize_text_field( $name ), 0, self::MAX_NAME ) );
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
						$name = self::clean_name( (string) $request['name'] );
						foreach ( self::all() as $set ) {
							if ( ( $set['name'] ?? '' ) === $name && ! self::can_change( $set ) ) {
								return self::forbidden();
							}
						}
						$sets = self::save( $name, $request['fields'] );
						return is_wp_error( $sets ) ? $sets : new WP_REST_Response( $sets );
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
				'schema' => array( Schemas::class, 'field_set' ),
			)
		);
		register_rest_route(
			'feriae/v1',
			'/field-sets/(?P<index>\d+)',
			array(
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
				),
				'schema' => array( Schemas::class, 'field_set' ),
			)
		);
	}
}
