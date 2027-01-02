<?php
/**
 * REST: occurrences.
 *
 * @package Feriae
 */

namespace Feriae\Rest;

use Feriae\Content\CalendarEntry;
use Feriae\Content\Event;
use Feriae\Content\PostTypes;
use Feriae\Occurrences\Occurrence;
use Feriae\Occurrences\Repository;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /feriae/v1/occurrences
 *
 * Dated, published event instances for calendars, apps, and integrations. Event
 * content and meta are editable through the core routes (/wp/v2/events etc.).
 */
final class OccurrencesController {

	public const REST_NAMESPACE = 'feriae/v1';

	public function __construct( private Repository $repository ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		// The calendar popup's details for one date, fetched when it opens
		// (so calendar pages don't carry every event's description inline).
		register_rest_route(
			self::REST_NAMESPACE,
			'/popup/(?P<event>\d+)/(?P<sequence>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'popup' ),
					'permission_callback' => static function ( \WP_REST_Request $request ): bool {
						$post = get_post( (int) $request['event'] );
						return $post && ( is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID ) );
					},
					'args'                => array(
						'event'    => array( 'type' => 'integer', 'required' => true ),
						'sequence' => array( 'type' => 'integer', 'required' => true ),
					),
				),
				'schema' => array( Schemas::class, 'popup' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/occurrences',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => '__return_true', // Only published events are returned.
					'args'                => array(
						'start'      => array(
							'description' => __( 'Local date (Y-m-d). Returns occurrences overlapping [start, end]. Defaults to upcoming.', 'feriae' ),
							'type'        => 'string',
							'format'      => 'date',
						),
						'end'        => array(
							'description' => __( 'Local date (Y-m-d), inclusive.', 'feriae' ),
							'type'        => 'string',
							'format'      => 'date',
						),
						'past'       => array(
							'description' => __( 'Return past occurrences, newest first.', 'feriae' ),
							'type'        => 'boolean',
							'default'     => false,
						),
						'categories' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
						'venue'      => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'series'     => array(
							'description' => __( 'Limit to one series (series module).', 'feriae' ),
							'type'        => 'integer',
							'default'     => 0,
						),
						'event'      => array(
							'description' => __( 'Limit to one event id.', 'feriae' ),
							'type'        => 'integer',
							'default'     => 0,
						),
						'search'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'post_type'  => array(
							'description' => __( 'Limit to event-enabled post types.', 'feriae' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'default'     => array(),
						),
						'per_page'   => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						),
						'page'       => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
					),
				),
				'schema' => array( Schemas::class, 'occurrence' ),
			)
		);
	}

	/**
	 * One date's popup details (CalendarView::popup_data()): the same data the
	 * popup used to carry inline, now loaded when it opens.
	 */
	public function popup( WP_REST_Request $request ): WP_REST_Response {
		$occurrence = $this->repository->by_sequence( (int) $request['event'], (int) $request['sequence'] );
		if ( ! $occurrence || ! $occurrence->event() ) {
			return new WP_REST_Response( array( 'message' => __( 'Event date not found.', 'feriae' ) ), 404 );
		}
		$response = new WP_REST_Response( \Feriae\Frontend\CalendarView::popup_data( $occurrence ) );
		// Public details; a short cache keeps repeat opens and prefetches cheap.
		if ( is_post_publicly_viewable( $occurrence->event_id ) ) {
			$response->header( 'Cache-Control', 'public, max-age=300' );
		}
		return $response;
	}

	public function list_items( WP_REST_Request $request ): WP_REST_Response {
		$args = array(
			'categories' => $request['categories'],
			'venue'      => $request['venue'],
			'series'     => $request['series'],
			'event_ids'  => $request['event'] ? array( $request['event'] ) : array(),
			'search'     => $request['search'],
			'post_types' => array_values( array_intersect( (array) $request['post_type'], feriae()->settings()->event_post_types() ) ),
			'per_page'     => $request['per_page'],
			'page'         => $request['page'],
			'prime_images' => true,
		);

		if ( $request['start'] ) {
			$args['local_from'] = $request['start'] . ' 00:00:00';
			$args['local_to']   = ( $request['end'] ?: $request['start'] ) . ' 23:59:59';
		} elseif ( $request['past'] ) {
			$args['ends_before'] = Repository::now();
			$args['order']       = 'DESC';
		} else {
			$args['ends_after'] = Repository::now();
		}

		$result   = $this->repository->query( $args );
		$response = new WP_REST_Response( array_map( array( $this, 'prepare_item' ), $result['items'] ) );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['pages'] );
		return $response;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function prepare_item( Occurrence $occurrence ): array {
		$event = $occurrence->event();
		// Public and cached, like the popup: a password-protected event keeps
		// its venue and cost behind the password (CalendarEntry::is_protected()).
		$protected = $event && CalendarEntry::is_protected( $event->post );
		$venue     = $event && ! $protected ? $event->venue() : null;

		$data = array(
			'id'         => $occurrence->id,
			'event_id'   => $occurrence->event_id,
			'post_type'  => $event ? $event->post->post_type : '',
			'title'      => $event ? get_the_title( $event->post ) : '',
			'link'       => $event ? feriae_occurrence_url( $occurrence ) : '',
			'excerpt'    => $event ? CalendarEntry::excerpt( $event->post ) : '',
			'start'      => $occurrence->start->format( DATE_ATOM ),
			'end'        => $occurrence->end->format( DATE_ATOM ),
			'start_utc'  => $occurrence->start_utc()->format( 'Y-m-d\TH:i:s\Z' ),
			'end_utc'    => $occurrence->end_utc()->format( 'Y-m-d\TH:i:s\Z' ),
			'timezone'   => $occurrence->start->getTimezone()->getName(),
			'all_day'    => $occurrence->all_day,
			// Scheduled, cancelled, or postponed (this date's, or the whole event's).
			'status'        => $occurrence->event_status,
			'status_reason' => \Feriae\Content\EventStatus::reason( $occurrence ),
			'cost'       => $event && ! $protected ? $event->cost() : '',
			'image'      => $event ? get_the_post_thumbnail_url( $event->post, 'large' ) : false,
			'venue'      => $venue ? array(
				'id'      => $venue->ID,
				'title'   => get_the_title( $venue ),
				'address' => Event::venue_address( $venue ),
				'link'    => get_permalink( $venue ),
			) : null,
			// get_the_terms() reads the primed term cache; wp_get_post_terms() would query per item.
			'categories' => $event ? array_map( 'intval', wp_list_pluck( (array) ( get_the_terms( $event->post, PostTypes::CATEGORY ) ?: array() ), 'term_id' ) ) : array(),
		);

		/**
		 * Filters a REST occurrence payload.
		 *
		 * @param array      $data       Response data.
		 * @param Occurrence $occurrence Occurrence.
		 */
		return apply_filters( 'feriae/rest/occurrence', $data, $occurrence );
	}
}
