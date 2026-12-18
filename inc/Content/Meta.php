<?php
/**
 * Registered post meta.
 *
 * @package Feriae
 */

namespace Feriae\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Registers event, venue, and organizer meta so it is typed, sanitised, and
 * editable over REST (which the editor sidebar uses).
 */
final class Meta {

	public function __construct( private \Feriae\Settings $settings ) {}

	public const DATETIME_FORMAT = 'Y-m-d H:i:s';

	/** Years an event date may fall in; anything outside is a typo or a probe. */
	public const MIN_YEAR = 1900;
	public const MAX_YEAR = 2200;

	/** Keys whose change requires regenerating occurrences. */
	public const SCHEDULE_KEYS = array( '_feriae_start', '_feriae_end', '_feriae_timezone', '_feriae_all_day', '_feriae_hide_from_listings', '_feriae_recurrence', '_feriae_status', '_feriae_date_status' );

	/**
	 * What a password-protected event shows anyone in REST: when it is and
	 * whether it goes ahead, which the calendar shows too. Every other field,
	 * add-ons' included, stays behind the password.
	 */
	public const PROTECTED_PUBLIC_KEYS = array( '_feriae_start', '_feriae_end', '_feriae_timezone', '_feriae_all_day', '_feriae_hide_from_listings', '_feriae_recurrence', '_feriae_status', '_feriae_status_reason', '_feriae_date_status', '_feriae_featured', '_feriae_calendar_description' );

	/** @var array<string, array<string, true>> Post type => meta keys registered through register_fields(). */
	private static array $registered = array();

	/** @var array<string, array<string, true>> Post type => meta keys marked 'feriae_private'. */
	private static array $private = array();

	public function register(): void {
		// After every post type (ours and other plugins') is registered, so revision support can be checked.
		add_action( 'init', array( $this, 'register_meta' ), 50 );
		add_action( 'init', array( $this, 'validate_on_save' ), 60 );
	}

	/**
	 * Rejects a start or end the sanitiser would drop (a malformed date, or a
	 * year outside MIN_YEAR..MAX_YEAR) on the core post routes with a 400, so
	 * the editor shows why the save failed instead of losing the date.
	 */
	public function validate_on_save(): void {
		foreach ( $this->settings->event_post_types() as $post_type ) {
			add_filter( "rest_pre_insert_{$post_type}", array( self::class, 'check_dates' ), 10, 2 );
		}
	}

	/**
	 * @param \stdClass|\WP_Error $prepared Prepared post.
	 * @param \WP_REST_Request    $request  Request.
	 * @return \stdClass|\WP_Error
	 */
	public static function check_dates( $prepared, \WP_REST_Request $request ) {
		$meta = $request['meta'];
		if ( is_wp_error( $prepared ) || ! is_array( $meta ) ) {
			return $prepared;
		}
		$errors = array(
			'_feriae_start' => 'feriae_invalid_start',
			'_feriae_end'   => 'feriae_invalid_end',
		);
		foreach ( $errors as $key => $code ) {
			$value = $meta[ $key ] ?? null;
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) && '' === self::sanitize_datetime( $value ) ) {
				return new \WP_Error(
					$code,
					/* translators: 1: earliest year, 2: latest year */
					sprintf( __( 'Dates must be real dates between the years %1$d and %2$d.', 'feriae' ), self::MIN_YEAR, self::MAX_YEAR ),
					array( 'status' => 400 )
				);
			}
		}
		return $prepared;
	}

	/**
	 * @return array<string, array<string, mixed>> Meta key => register_post_meta args.
	 */
	public static function event_fields(): array {
		return array(
			'_feriae_start'              => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_datetime' ),
			),
			'_feriae_end'                => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_datetime' ),
			),
			'_feriae_timezone'           => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_timezone' ),
			),
			'_feriae_all_day'            => array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'_feriae_venue_id'           => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'_feriae_organizer_ids'      => array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_ids' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			),
			'_feriae_cost'               => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'_feriae_currency_symbol'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'_feriae_url'                => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			// Sign-up elsewhere (Zoom, Eventbrite, a form): a link in the popup and calendar feeds.
			'_feriae_registration_url'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			'_feriae_registration_label' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			// The event's description for calendar apps and the popup (plain text); see CalendarEntry.
			'_feriae_description'        => array(
				'type'              => 'string',
				'sanitize_callback' => static fn( $value ) => mb_substr( sanitize_textarea_field( (string) $value ), 0, 6000 ),
			),
			// What calendar feeds and the popup give as the description; see CalendarEntry.
			'_feriae_calendar_description' => array(
				'type'              => 'string',
				'default'           => CalendarEntry::SHORT,
				'sanitize_callback' => static fn( $value ) => CalendarEntry::FULL === $value ? CalendarEntry::FULL : CalendarEntry::SHORT,
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => array( CalendarEntry::SHORT, CalendarEntry::FULL ),
					),
				),
			),
			'_feriae_featured'           => array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'_feriae_hide_from_listings' => array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			// Scheduled, cancelled, or postponed, with an optional note; see EventStatus.
			'_feriae_status'             => array(
				'type'              => 'string',
				'default'           => EventStatus::SCHEDULED,
				'sanitize_callback' => array( EventStatus::class, 'sanitize' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => EventStatus::ALL,
					),
				),
			),
			'_feriae_status_reason'      => array(
				'type'              => 'string',
				'sanitize_callback' => array( EventStatus::class, 'sanitize_reason' ),
			),
			// One date of a repeating event cancelled or postponed on its own.
			'_feriae_date_status'        => array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( EventStatus::class, 'sanitize_dates' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'date'   => array(
									'type'    => 'string',
									'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
								),
								'status' => array(
									'type' => 'string',
									'enum' => array( EventStatus::CANCELLED, EventStatus::POSTPONED ),
								),
								'reason' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			// Extra labelled details shown in the event details (imported TEC Pro additional fields).
			'_feriae_details'            => array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_details' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'label' => array( 'type' => 'string' ),
								'value' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function venue_fields(): array {
		$text = array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		);
		return array(
			'_feriae_address'     => $text,
			'_feriae_city'        => $text,
			'_feriae_region'      => $text,
			'_feriae_postal_code' => $text,
			'_feriae_country'     => $text,
			'_feriae_phone'       => $text,
			'_feriae_website'     => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			// Strings so "not set" can be stored as empty rather than 0,0.
			'_feriae_lat'         => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_coordinate' ),
			),
			'_feriae_lng'         => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_coordinate' ),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function organizer_fields(): array {
		return array(
			'_feriae_phone'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'_feriae_email'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
			),
			'_feriae_website' => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
		);
	}

	public function register_meta(): void {
		$groups = array(
			PostTypes::VENUE     => self::venue_fields(),
			PostTypes::ORGANIZER => self::organizer_fields(),
		);
		foreach ( $this->settings->event_post_types() as $post_type ) {
			$groups[ $post_type ] = self::event_fields();
		}

		foreach ( $groups as $post_type => $fields ) {
			/**
			 * Filters the meta fields registered for a plugin post type. Add-ons can
			 * add fields here to get REST exposure and sanitisation for free.
			 *
			 * Every field is in the core REST response of its post. Add
			 * 'feriae_private' => true to a field's args to leave it out for
			 * anyone who can't edit the post (a meeting link, a door code): the
			 * block editor still reads and saves it. Fields of a
			 * password-protected event are left out for those visitors too,
			 * except its dates and status (see PROTECTED_PUBLIC_KEYS).
			 *
			 * @param array  $fields    Meta key => register_post_meta args, plus 'feriae_private'.
			 * @param string $post_type Post type.
			 */
			$fields = apply_filters( 'feriae/meta_fields', $fields, $post_type );

			// Track event dates and details in revisions where the post type keeps them.
			if ( in_array( $post_type, $this->settings->event_post_types(), true ) && post_type_supports( $post_type, 'revisions' ) ) {
				$fields = array_map( static fn( array $args ) => $args + array( 'revisions_enabled' => true ), $fields );
			}

			self::register_fields( $post_type, $fields );
		}
	}

	/**
	 * Registers meta fields for a post type: single, in REST, writable by
	 * anyone who can edit the post. Fields with 'feriae_private' are kept out
	 * of REST responses for everyone else (see hide_meta()).
	 *
	 * @param string                              $post_type Post type.
	 * @param array<string, array<string, mixed>> $fields    Meta key => register_post_meta args.
	 */
	public static function register_fields( string $post_type, array $fields ): void {
		foreach ( $fields as $key => $args ) {
			if ( ! empty( $args['feriae_private'] ) ) {
				self::$private[ $post_type ][ $key ] = true;
			}
			unset( $args['feriae_private'] );
			self::$registered[ $post_type ][ $key ] = true;

			register_post_meta(
				$post_type,
				$key,
				array_merge(
					array(
						'single'        => true,
						'show_in_rest'  => true,
						// Underscore keys are protected; grant access to anyone who can edit the post.
						'auth_callback' => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
					),
					$args
				)
			);
		}
		add_filter( "rest_prepare_{$post_type}", array( self::class, 'hide_meta' ), 10, 3 );
	}

	/**
	 * Takes meta out of a core REST response for visitors who can't edit the
	 * post. Core hides a protected post's content and excerpt but sends its
	 * meta, so for a password-protected event this keeps only the dates and
	 * status, like the calendar, popup, and feeds (CalendarEntry::is_protected()).
	 * Fields marked 'feriae_private' are left out for every post.
	 *
	 * @param \WP_REST_Response|mixed $response Response.
	 * @param \WP_Post                $post     Post.
	 * @return \WP_REST_Response|mixed
	 */
	public static function hide_meta( $response, \WP_Post $post ) {
		if ( ! $response instanceof \WP_REST_Response ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) || ! isset( $data['meta'] ) || ! is_array( $data['meta'] ) || current_user_can( 'edit_post', $post->ID ) ) {
			return $response;
		}
		$hidden = self::$private[ $post->post_type ] ?? array();
		if ( CalendarEntry::is_protected( $post ) && in_array( $post->post_type, feriae_event_post_types(), true ) ) {
			$hidden += array_diff_key( self::$registered[ $post->post_type ] ?? array(), array_flip( self::PROTECTED_PUBLIC_KEYS ) );
		}
		if ( $hidden ) {
			$data['meta'] = array_diff_key( $data['meta'], $hidden );
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Post ids: positive integers, each once, in the order given.
	 *
	 * @return array<int, int>
	 */
	public static function sanitize_ids( mixed $value ): array {
		$ids = array_map( 'intval', is_array( $value ) ? $value : array() );
		return array_values( array_unique( array_filter( $ids, static fn( int $id ) => $id > 0 ) ) );
	}

	/**
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function sanitize_details( mixed $value ): array {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			$label = trim( sanitize_text_field( (string) ( $row['label'] ?? '' ) ) );
			$text  = trim( sanitize_textarea_field( (string) ( $row['value'] ?? '' ) ) );
			if ( '' !== $label && '' !== $text ) {
				$out[] = array(
					'label' => $label,
					'value' => $text,
				);
			}
		}
		return $out;
	}

	/**
	 * Accepts "Y-m-d H:i:s", "Y-m-d\TH:i:s", or "Y-m-d H:i" and stores "Y-m-d H:i:s".
	 * Years outside MIN_YEAR..MAX_YEAR are refused ('').
	 */
	public static function sanitize_datetime( mixed $value ): string {
		$value = trim( str_replace( 'T', ' ', (string) $value ) );
		if ( '' === $value ) {
			return '';
		}
		foreach ( array( self::DATETIME_FORMAT, 'Y-m-d H:i', 'Y-m-d' ) as $format ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value );
			if ( $date && $date->format( $format ) === $value ) {
				$year = (int) $date->format( 'Y' );
				return $year >= self::MIN_YEAR && $year <= self::MAX_YEAR ? $date->format( self::DATETIME_FORMAT ) : '';
			}
		}
		return '';
	}

	public static function sanitize_coordinate( mixed $value ): string {
		return is_numeric( $value ) ? (string) (float) $value : '';
	}

	public static function sanitize_timezone( mixed $value ): string {
		$value = (string) $value;
		return in_array( $value, timezone_identifiers_list(), true ) ? $value : '';
	}
}
