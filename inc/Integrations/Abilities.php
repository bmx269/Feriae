<?php
/**
 * Abilities API.
 *
 * @package Feriae
 */

namespace Feriae\Integrations;

use Feriae\Content\EventStatus;
use Feriae\Content\Meta;
use Feriae\Content\PostTypes;
use Feriae\Occurrences\Repository;
use Feriae\Rest\OccurrencesController;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Registers event abilities so AI assistants, automation tools, and other
 * plugins get a typed, permission-checked interface (also exposed at
 * /wp-json/wp-abilities/v1).
 */
final class Abilities {

	private const CATEGORY = 'feriae';

	public function __construct( private OccurrencesController $presenter ) {}

	public function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	public function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Events', 'feriae' ),
				'description' => __( 'Find, read, and create calendar events.', 'feriae' ),
			)
		);
	}

	public function register_abilities(): void {
		$occurrence_schema = array(
			'type'       => 'object',
			'properties' => array(
				'id'        => array( 'type' => 'integer' ),
				'event_id'  => array( 'type' => 'integer' ),
				'title'     => array( 'type' => 'string' ),
				'link'      => array( 'type' => 'string' ),
				'start'     => array( 'type' => 'string', 'format' => 'date-time' ),
				'end'       => array( 'type' => 'string', 'format' => 'date-time' ),
				'timezone'  => array( 'type' => 'string' ),
				'all_day'   => array( 'type' => 'boolean' ),
				'status'    => array(
					'type' => 'string',
					'enum' => EventStatus::ALL,
				),
				'status_reason' => array( 'type' => 'string' ),
				'cost'      => array( 'type' => 'string' ),
			),
		);

		wp_register_ability(
			'feriae/list-events',
			array(
				'label'               => __( 'List events', 'feriae' ),
				'description'         => __( 'Lists published events. Without dates, returns upcoming events soonest first.', 'feriae' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'start'      => array(
							'type'        => 'string',
							'format'      => 'date',
							'description' => __( 'First day (Y-m-d) of a date range. Defaults to today when only end is given.', 'feriae' ),
						),
						'end'        => array(
							'type'        => 'string',
							'format'      => 'date',
							'description' => __( 'Last day (Y-m-d) of a date range, inclusive.', 'feriae' ),
						),
						'past'       => array(
							'type'        => 'boolean',
							'description' => __( 'Return past events, newest first.', 'feriae' ),
						),
						'search'     => array( 'type' => 'string' ),
						'categories' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
						'limit'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
					'additionalProperties' => false,
					// Every input is optional, so the ability runs with none.
					'default'              => (object) array(),
				),
				'output_schema'       => array(
					'type'  => 'array',
					'items' => $occurrence_schema,
				),
				'execute_callback'    => array( $this, 'list_events' ),
				'permission_callback' => '__return_true', // Published data only.
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'feriae/create-event',
			array(
				'label'               => __( 'Create event', 'feriae' ),
				'description'         => __( 'Creates an event. Saved as a draft unless status is "publish" and the user can publish.', 'feriae' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'title', 'start' ),
					'properties'           => array(
						'title'     => array( 'type' => 'string' ),
						'content'   => array( 'type' => 'string' ),
						'start'     => array(
							'type'        => 'string',
							'description' => __( 'Local start, "Y-m-d H:i" in the event timezone.', 'feriae' ),
						),
						'end'       => array( 'type' => 'string' ),
						'all_day'   => array( 'type' => 'boolean' ),
						'timezone'  => array(
							'type'        => 'string',
							'description' => __( 'IANA timezone. Defaults to the site timezone.', 'feriae' ),
						),
						'venue_id'  => array( 'type' => 'integer' ),
						'post_type' => array(
							'type' => 'string',
							'enum' => feriae_event_post_types(),
						),
						'status'    => array(
							'type'    => 'string',
							'enum'    => array( 'draft', 'publish' ),
							'default' => 'draft',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'       => array( 'type' => 'integer' ),
						'edit_url' => array( 'type' => 'string' ),
						'link'     => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( $this, 'create_event' ),
				'permission_callback' => static function ( $input ): bool {
					$type   = get_post_type_object( (string) ( $input['post_type'] ?? feriae_event_post_types()[0] ?? '' ) );
					// create_posts, as core's posts endpoint checks; it is edit_posts unless the type maps it.
					return $type && current_user_can( $type->cap->create_posts );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'feriae/set-event-status',
			array(
				'label'               => __( 'Cancel or postpone an event', 'feriae' ),
				'description'         => __( 'Marks an event, or one date of a repeating event, as cancelled, postponed, or scheduled again, with an optional note shown to visitors. Bookings close while it is cancelled or postponed.', 'feriae' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'event_id', 'status' ),
					'properties'           => array(
						'event_id' => array( 'type' => 'integer' ),
						'status'   => array(
							'type' => 'string',
							'enum' => EventStatus::ALL,
						),
						'reason'   => array(
							'type'        => 'string',
							'maxLength'   => 500,
							'description' => __( 'Optional note for visitors, such as the reason.', 'feriae' ),
						),
						'date'     => array(
							'type'        => 'string',
							'format'      => 'date',
							'description' => __( 'One date (Y-m-d) of a repeating event; omit for the whole event.', 'feriae' ),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'event_id' => array( 'type' => 'integer' ),
						'status'   => array( 'type' => 'string' ),
						'date'     => array( 'type' => 'string' ),
						'link'     => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( $this, 'set_event_status' ),
				'permission_callback' => static fn( $input ): bool => current_user_can( 'edit_post', (int) ( ( (array) $input )['event_id'] ?? 0 ) ),
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $input Validated input.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function list_events( $input = array() ): array|WP_Error {
		$input = (array) $input;
		$start = (string) ( $input['start'] ?? '' );
		$end   = (string) ( $input['end'] ?? '' );
		// The REST API doesn't check the "date" format.
		foreach ( array_filter( array( $start, $end ) ) as $day ) {
			if ( ! self::is_day( $day ) ) {
				return new WP_Error( 'feriae_invalid_date', __( 'Dates must look like "2026-11-03".', 'feriae' ), array( 'status' => 400 ) );
			}
		}
		if ( '' !== $end ) {
			$start = '' !== $start ? $start : current_datetime()->format( 'Y-m-d' );
			if ( $end < $start ) {
				return new WP_Error( 'feriae_invalid_end', __( 'The end date is before the start date. Without a start date, the range starts today.', 'feriae' ), array( 'status' => 400 ) );
			}
		}
		$args  = array(
			'search'     => (string) ( $input['search'] ?? '' ),
			'categories' => (array) ( $input['categories'] ?? array() ),
			'per_page'   => (int) ( $input['limit'] ?? 20 ),
		);
		if ( '' !== $start ) {
			$args['local_from'] = $start . ' 00:00:00';
			$args['local_to']   = ( '' !== $end ? $end : $start ) . ' 23:59:59';
		} elseif ( ! empty( $input['past'] ) ) {
			$args['ends_before'] = Repository::now();
			$args['order']       = 'DESC';
		} else {
			$args['ends_after'] = Repository::now();
		}
		return array_map( array( $this->presenter, 'prepare_item' ), feriae_get_occurrences( $args )['items'] );
	}

	/**
	 * Whether a value is a real calendar day, "Y-m-d".
	 */
	private static function is_day( string $value ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Input that can't be used is refused, not dropped: a caller told "created"
	 * would believe the event has the end or timezone it asked for.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_event( $input ) {
		$input     = (array) $input;
		$post_type = (string) ( $input['post_type'] ?? feriae_event_post_types()[0] ?? '' );
		$type      = get_post_type_object( $post_type );
		if ( ! $type ) {
			return new WP_Error( 'feriae_no_event_type', __( 'No event post type is enabled.', 'feriae' ), array( 'status' => 400 ) );
		}

		$start = Meta::sanitize_datetime( $input['start'] ?? '' );
		if ( '' === $start ) {
			return new WP_Error( 'feriae_invalid_start', __( 'Start must be a date like "2026-11-03 19:00".', 'feriae' ), array( 'status' => 400 ) );
		}
		$end = $start;
		if ( '' !== trim( (string) ( $input['end'] ?? '' ) ) ) {
			$end = Meta::sanitize_datetime( $input['end'] );
			if ( '' === $end ) {
				return new WP_Error( 'feriae_invalid_end', __( 'End must be a date like "2026-11-03 21:00".', 'feriae' ), array( 'status' => 400 ) );
			}
			// All-day events run to the end of their last day, whatever the time.
			$length = ! empty( $input['all_day'] ) ? 10 : null;
			if ( substr( $end, 0, $length ) < substr( $start, 0, $length ) ) {
				return new WP_Error( 'feriae_invalid_end', __( 'The end is before the start.', 'feriae' ), array( 'status' => 400 ) );
			}
		}

		$timezone = Meta::sanitize_timezone( $input['timezone'] ?? '' );
		if ( '' === $timezone && '' !== (string) ( $input['timezone'] ?? '' ) ) {
			return new WP_Error( 'feriae_invalid_timezone', __( 'Timezone must be an IANA name like "America/Vancouver".', 'feriae' ), array( 'status' => 400 ) );
		}

		$venue_id = absint( $input['venue_id'] ?? 0 );
		if ( $venue_id && ! self::usable_venue( $venue_id ) ) {
			return new WP_Error( 'feriae_invalid_venue', __( 'No venue with that id, or you can’t use it.', 'feriae' ), array( 'status' => 400 ) );
		}

		$status = ( 'publish' === ( $input['status'] ?? '' ) && current_user_can( $type->cap->publish_posts ) ) ? 'publish' : 'draft';

		$id = wp_insert_post(
			// Ability input isn't slashed, and wp_insert_post() unslashes.
			wp_slash( array(
				'post_type'    => $post_type,
				'post_title'   => sanitize_text_field( (string) $input['title'] ),
				'post_content' => wp_kses_post( (string) ( $input['content'] ?? '' ) ),
				'post_status'  => $status,
				'meta_input'   => array(
					'_feriae_start'    => $start,
					'_feriae_end'      => $end,
					'_feriae_all_day'  => ! empty( $input['all_day'] ),
					'_feriae_timezone' => $timezone,
					'_feriae_venue_id' => $venue_id,
				),
			) ),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return array(
			'id'       => $id,
			'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
			'link'     => (string) get_permalink( $id ),
		);
	}

	/**
	 * A venue the current user may attach to an event: an existing venue post
	 * (not trashed) they can read.
	 */
	private static function usable_venue( int $venue_id ): bool {
		$venue = get_post( $venue_id );
		return $venue
			&& PostTypes::VENUE === $venue->post_type
			&& ! in_array( $venue->post_status, array( 'trash', 'auto-draft', 'inherit' ), true )
			&& current_user_can( 'read_post', $venue_id );
	}

	/**
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function set_event_status( $input ) {
		$input    = (array) $input;
		$event_id = (int) $input['event_id'];
		$date     = (string) ( $input['date'] ?? '' );
		$result   = EventStatus::set( $event_id, (string) $input['status'], (string) ( $input['reason'] ?? '' ), $date );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$occurrence = '' !== $date ? feriae()->occurrences()->on_date( $event_id, $date ) : null;
		return array(
			'event_id' => $event_id,
			'status'   => (string) $input['status'],
			'date'     => $date,
			'link'     => $occurrence ? feriae_occurrence_url( $occurrence ) : (string) get_permalink( $event_id ),
		);
	}
}
