<?php
/**
 * Response schemas for the feriae/v1 routes.
 *
 * @package Feriae
 */

namespace Feriae\Rest;

use Feriae\Attendance\Attendee;
use Feriae\Attendance\Fields;
use Feriae\Content\EventStatus;

defined( 'ABSPATH' ) || exit;

/**
 * What each route returns, as JSON Schema. WordPress sends a route's schema
 * in reply to an OPTIONS request, so add-ons and API clients can read it.
 *
 * As in core, a route that returns a list describes one item. A route whose
 * methods answer differently lists each answer under "anyOf". Errors use
 * WordPress's own format (code, message, data) and aren't described here,
 * except for the public forms, which answer errors in the same shape as
 * success.
 *
 * The PHPUnit suite checks every successful reply against these schemas
 * (tests/phpunit/RestSchemaCheck.php), so a new field needs adding here.
 */
final class Schemas {

	/**
	 * @param array<string, array<string, mixed>> $properties Properties.
	 * @return array<string, mixed>
	 */
	private static function object( string $title, array $properties ): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => $title,
			'type'       => 'object',
			'properties' => $properties,
		);
	}

	/**
	 * For a route whose methods return different things.
	 *
	 * @param array<string, mixed> ...$schemas One schema per kind of answer.
	 * @return array<string, mixed>
	 */
	private static function any_of( string $title, array ...$schemas ): array {
		return array(
			'$schema' => 'http://json-schema.org/draft-04/schema#',
			'title'   => $title,
			'type'    => 'object',
			'anyOf'   => array_map( static fn( array $schema ) => array_diff_key( $schema, array( '$schema' => true ) ), $schemas ),
		);
	}

	/**
	 * One property. $type is a JSON type, or a list of them.
	 *
	 * @param string|string[]      $type  Type.
	 * @param array<string, mixed> $extra More schema.
	 * @return array<string, mixed>
	 */
	private static function prop( string|array $type, string $description = '', array $extra = array() ): array {
		return array( 'type' => $type ) + ( '' !== $description ? array( 'description' => $description ) : array() ) + $extra;
	}

	/**
	 * @param array<string, mixed> $items Schema of one item.
	 * @return array<string, mixed>
	 */
	private static function list_of( array $items, string $description = '' ): array {
		return self::prop( 'array', $description, array( 'items' => $items ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $properties Properties.
	 * @return array<string, mixed>
	 */
	private static function group( array $properties, string $description = '' ): array {
		return self::prop( 'object', $description, array( 'properties' => $properties ) );
	}

	/**
	 * A UTC date and time as stored, "Y-m-d H:i:s".
	 *
	 * @return array<string, mixed>
	 */
	private static function utc( string $description, bool $nullable = false ): array {
		return self::prop( $nullable ? array( 'string', 'null' ) : 'string', $description );
	}

	/** @return array<string, mixed> */
	public static function occurrence(): array {
		return self::object(
			'feriae-occurrence',
			array(
				'id'            => self::prop( 'integer', __( 'Occurrence ID.', 'feriae' ) ),
				'event_id'      => self::prop( 'integer', __( 'Event post ID.', 'feriae' ) ),
				'post_type'     => self::prop( 'string' ),
				'title'         => self::prop( 'string' ),
				'link'          => self::prop( 'string', __( 'Address of this date of the event.', 'feriae' ) ),
				'excerpt'       => self::prop( 'string' ),
				'start'         => self::prop( 'string', __( 'Start in the event’s timezone.', 'feriae' ), array( 'format' => 'date-time' ) ),
				'end'           => self::prop( 'string', __( 'End in the event’s timezone.', 'feriae' ), array( 'format' => 'date-time' ) ),
				'start_utc'     => self::prop( 'string', '', array( 'format' => 'date-time' ) ),
				'end_utc'       => self::prop( 'string', '', array( 'format' => 'date-time' ) ),
				'timezone'      => self::prop( 'string' ),
				'all_day'       => self::prop( 'boolean' ),
				'status'        => self::prop( 'string', __( 'This date’s status, or the whole event’s.', 'feriae' ), array( 'enum' => EventStatus::ALL ) ),
				'status_reason' => self::prop( 'string' ),
				'cost'          => self::prop( 'string', __( 'Empty for a password-protected event.', 'feriae' ) ),
				'image'         => self::prop( array( 'string', 'boolean' ), __( 'Featured image address, or false.', 'feriae' ) ),
				'venue'         => array( 'type' => array( 'object', 'null' ) ) + self::group(
					array(
						'id'      => self::prop( 'integer' ),
						'title'   => self::prop( 'string' ),
						'address' => self::prop( 'string' ),
						'link'    => self::prop( 'string' ),
					),
					__( 'Null without a venue, and for a password-protected event.', 'feriae' )
				),
				'categories'    => self::list_of( self::prop( 'integer' ), __( 'Event category IDs.', 'feriae' ) ),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function popup(): array {
		$link = self::group(
			array(
				'label' => self::prop( 'string' ),
				'url'   => self::prop( 'string' ),
			)
		);
		return self::object(
			'feriae-popup',
			array(
				'title'            => self::prop( 'string', __( 'Always present, as is url. The rest depends on the popup contents chosen in the settings.', 'feriae' ) ),
				'url'              => self::prop( 'string' ),
				'image'            => self::prop( 'string' ),
				'categories'       => self::list_of(
					self::group(
						array(
							'name'  => self::prop( 'string' ),
							'style' => self::prop( 'string', __( 'Inline CSS for the category’s colour.', 'feriae' ) ),
						)
					)
				),
				'hasCategories'    => self::prop( 'boolean' ),
				'status'           => self::prop( 'string' ),
				'when'             => self::prop( 'string', __( 'Date and time as shown on the site.', 'feriae' ) ),
				'venue'            => self::prop( 'string' ),
				'address'          => self::prop( 'string' ),
				'organizers'       => self::prop( 'string' ),
				'cost'             => self::prop( 'string' ),
				'excerpt'          => self::prop( 'string' ),
				'links'            => self::list_of( $link, __( 'Sign-up links.', 'feriae' ) ),
				'hasLinks'         => self::prop( 'boolean' ),
				'website'          => self::prop( 'string' ),
				'ics'              => self::prop( 'string' ),
				'google'           => self::prop( 'string' ),
				'hasCalendarLinks' => self::prop( 'boolean' ),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function recurrence_preview(): array {
		return self::object(
			'feriae-recurrence-preview',
			array(
				'rrule'       => self::prop( 'string', __( 'The rule in its normal form.', 'feriae' ) ),
				'description' => self::prop( 'string', __( 'The rule in words.', 'feriae' ) ),
				'finite'      => self::prop( 'boolean' ),
				'dates'       => self::list_of(
					self::group(
						array(
							'start' => self::prop( 'string', __( '"Y-m-d H:i:s" in the event timezone.', 'feriae' ) ),
							'end'   => self::prop( 'string' ),
						)
					)
				),
				'more'        => self::prop( 'boolean', __( 'Whether there are more dates than the limit.', 'feriae' ) ),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function skipped_date(): array {
		return self::object( 'feriae-skipped-date', array( 'skipped' => self::prop( 'string', __( 'The skipped date, "Y-m-d".', 'feriae' ) ) ) );
	}

	/** @return array<string, mixed> */
	public static function created_event(): array {
		return self::object(
			'feriae-created-event',
			array(
				'id'        => self::prop( 'integer', __( 'The new event.', 'feriae' ) ),
				'link'      => self::prop( 'string' ),
				'edit_link' => self::prop( 'string' ),
			)
		);
	}

	/**
	 * What the public forms answer, on success and error alike.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function form_result(): array {
		return array(
			'ok'      => self::prop( 'boolean' ),
			'code'    => self::prop( 'string', __( 'Machine-readable outcome.', 'feriae' ) ),
			'message' => self::prop( 'string', __( 'The outcome, to show the visitor.', 'feriae' ) ),
			'ts'      => self::prop( 'string', __( 'Only with the code "stale": a fresh form timestamp to submit again with.', 'feriae' ) ),
		);
	}

	/** @return array<string, mixed> */
	public static function rsvp(): array {
		$counts = array(
			'going'     => self::prop( array( 'integer', 'null' ), __( 'People going; null when the event hides its count.', 'feriae' ) ),
			'remaining' => self::prop( array( 'integer', 'null' ), __( 'Places left; null when there’s no limit or the count is hidden.', 'feriae' ) ),
		);
		return self::any_of(
			'feriae-rsvp',
			self::object(
				'feriae-rsvp-summary',
				array( 'open' => self::prop( 'boolean', __( 'Whether the event takes RSVPs now.', 'feriae' ) ) ) + $counts + array(
					'capacity' => self::prop( array( 'integer', 'null' ), __( 'Null when there’s no limit or the count is hidden.', 'feriae' ) ),
				)
			),
			self::object(
				'feriae-rsvp-result',
				self::form_result() + $counts + array( 'count_text' => self::prop( 'string', __( 'The count in words, unless it’s hidden.', 'feriae' ) ) )
			)
		);
	}

	/**
	 * Labelled answers to an event's questions.
	 *
	 * @return array<string, mixed>
	 */
	private static function answers(): array {
		return self::list_of(
			self::group(
				array(
					'key'   => self::prop( 'string' ),
					'label' => self::prop( 'string' ),
					'value' => self::prop( 'string' ),
				)
			),
			__( 'Answers to the event’s questions.', 'feriae' )
		);
	}

	/** @return array<string, mixed> */
	public static function attendee(): array {
		$list_only = __( 'Only in lists.', 'feriae' );
		return self::object(
			'feriae-attendee',
			array(
				'id'             => self::prop( 'integer' ),
				'uuid'           => self::prop( 'string' ),
				'group'          => self::prop( 'string', __( 'Shared by everyone in one RSVP or order.', 'feriae' ) ),
				'ticket_type_id' => self::prop( 'integer' ),
				'event_id'       => self::prop( 'integer' ),
				'name'           => self::prop( 'string' ),
				'email'          => self::prop( 'string' ),
				'status'         => self::prop(
					'string',
					sprintf(
						/* translators: %s: comma-separated status names */
						__( 'Such as %s.', 'feriae' ),
						implode( ', ', array( Attendee::GOING, Attendee::NOT_GOING, Attendee::CANCELLED ) )
					)
				),
				'checked_in'     => self::prop( 'boolean' ),
				'checked_in_utc' => self::utc( __( 'When they were checked in, in UTC.', 'feriae' ), true ),
				'fields'         => self::prop( 'object', __( 'Answers by question key.', 'feriae' ), array( 'additionalProperties' => true ) ),
				'created_utc'    => self::utc( __( 'When they booked, in UTC.', 'feriae' ) ),
				'event_title'    => self::prop( 'string', $list_only ),
				'date'           => self::prop( 'string', $list_only ),
				'code'           => self::prop( 'string', __( 'Check-in code. Only in lists.', 'feriae' ) ),
				'pass_url'       => self::prop( 'string', __( 'The attendee’s private pass. Only in lists.', 'feriae' ) ),
				'answers'        => self::answers(),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function attendee_date(): array {
		return self::object(
			'feriae-attendee-date',
			array(
				'value' => self::prop( 'integer', __( 'The date’s sequence.', 'feriae' ) ),
				'label' => self::prop( 'string' ),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function checkout(): array {
		return self::object(
			'feriae-checkout',
			self::form_result() + array(
				'redirect' => self::prop( 'string', __( 'Where to send the buyer: the payment provider or their confirmation. Empty on errors.', 'feriae' ) ),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function checkout_return(): array {
		return array(
			'$schema'     => 'http://json-schema.org/draft-04/schema#',
			'title'       => 'feriae-checkout-return',
			'description' => __( 'No content: always a redirect (302) to the event page or home page.', 'feriae' ),
			'type'        => 'null',
		);
	}

	/** @return array<string, mixed> */
	public static function webhook(): array {
		return self::object( 'feriae-webhook', array( 'ok' => self::prop( 'boolean', __( 'Whether the notification was accepted.', 'feriae' ) ) ) );
	}

	/** @return array<string, mixed> */
	public static function order(): array {
		$list_only = __( 'Only in lists.', 'feriae' );
		return self::object(
			'feriae-order',
			array(
				'id'            => self::prop( 'integer' ),
				'uuid'          => self::prop( 'string' ),
				'event_id'      => self::prop( 'integer' ),
				'status'        => self::prop( 'string' ),
				'gateway'       => self::prop( 'string' ),
				'gateway_ref'   => self::prop( 'string', __( 'The payment provider’s reference.', 'feriae' ) ),
				'name'          => self::prop( 'string' ),
				'email'         => self::prop( 'string' ),
				'total'         => self::prop( 'integer', __( 'In the currency’s smallest unit, such as cents.', 'feriae' ) ),
				'total_text'    => self::prop( 'string' ),
				'currency'      => self::prop( 'string', __( 'ISO 4217 code.', 'feriae' ) ),
				'created_utc'   => self::utc( __( 'When the order was placed, in UTC.', 'feriae' ) ),
				'event_title'   => self::prop( 'string', $list_only ),
				'gateway_label' => self::prop( 'string', $list_only ),
				'oversold'      => self::prop( 'boolean', __( 'Paid after its seats were resold. Only in lists.', 'feriae' ) ),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function gateways(): array {
		return self::object(
			'feriae-gateways',
			array(
				'currency' => self::prop( 'string' ),
				'gateways' => self::list_of(
					self::group(
						array(
							'id'        => self::prop( 'string' ),
							'label'     => self::prop( 'string' ),
							'available' => self::prop( 'boolean' ),
							'webhook'   => self::prop( 'string' ),
							'fields'    => array(
								'type'                 => array( 'object', 'array' ), // No settings is an empty list.
								'description'          => __( 'Settings by key. Secrets are masked.', 'feriae' ),
								'additionalProperties' => array(
									'type'                 => 'object',
									'properties'           => array(
										'label'    => self::prop( 'string' ),
										'type'     => self::prop( 'string' ),
										'value'    => self::prop( array( 'string', 'boolean' ) ),
										'constant' => self::prop( 'boolean', __( 'Set in wp-config.php, so it can’t be changed here.', 'feriae' ) ),
									),
									'additionalProperties' => true, // A gateway's own: help, options…
								),
							),
						)
					)
				),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function waitlist_result(): array {
		return self::object( 'feriae-waitlist-result', self::form_result() );
	}

	/** @return array<string, mixed> */
	public static function waitlist_entry(): array {
		$list_only = __( 'Only in lists.', 'feriae' );
		return self::object(
			'feriae-waitlist-entry',
			array(
				'id'                => self::prop( 'integer' ),
				'ticket_type_id'    => self::prop( 'integer' ),
				'event_id'          => self::prop( 'integer' ),
				'name'              => self::prop( 'string' ),
				'email'             => self::prop( 'string' ),
				'quantity'          => self::prop( 'integer' ),
				'status'            => self::prop( 'string' ),
				'offer_expires_utc' => self::utc( __( 'Until when places are held for them, in UTC.', 'feriae' ), true ),
				'created_utc'       => self::utc( __( 'When they joined, in UTC.', 'feriae' ) ),
				'event_title'       => self::prop( 'string', $list_only ),
				'date'              => self::prop( 'string', $list_only ),
				'type_name'         => self::prop( 'string', $list_only ),
				'answers'           => self::answers(),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function field_set(): array {
		return self::object(
			'feriae-field-set',
			array(
				'name'   => self::prop( 'string' ),
				'fields' => Fields::schema(),
				'author' => self::prop( 'integer', __( 'User who saved it. Missing on imported sets.', 'feriae' ) ),
			)
		);
	}

	/**
	 * A date on the check-in screen (DoorList::date()).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function door_date(): array {
		return array(
			'event'      => self::prop( 'integer', __( 'Event post ID.', 'feriae' ) ),
			'sequence'   => self::prop( 'integer' ),
			'title'      => self::prop( 'string' ),
			'when'       => self::prop( 'string' ),
			'day'        => self::prop( 'string', __( 'Local date, "Y-m-d".', 'feriae' ) ),
			'day_label'  => self::prop( 'string' ),
			'is_today'   => self::prop( 'boolean' ),
			'venue'      => self::prop( 'string' ),
			'called_off' => self::prop( 'string', __( 'Why nobody should be checked in, or empty.', 'feriae' ) ),
		);
	}

	/**
	 * How many are going and how many have arrived.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function door_counts(): array {
		return array(
			'going'      => self::prop( 'integer' ),
			'checked_in' => self::prop( 'integer' ),
		);
	}

	/** @return array<string, mixed> */
	public static function check_in_date(): array {
		return self::object( 'feriae-check-in-date', self::door_date() + self::door_counts() );
	}

	/** @return array<string, mixed> */
	public static function check_in_list(): array {
		return self::object(
			'feriae-check-in-list',
			array(
				'results' => self::list_of(
					self::group(
						array(
							'id'      => self::prop( 'integer' ),
							'result'  => self::prop( 'string', '', array( 'enum' => array( 'checked_in', 'already', 'undone', 'not_going', 'not_found' ) ) ),
							'message' => self::prop( 'string' ),
						)
					),
					__( 'What happened to each person. Only after checking people in.', 'feriae' )
				),
				'date'    => self::group( self::door_date() ),
				'counts'  => self::group(
					self::door_counts() + array(
						'tickets' => self::list_of( self::group( array( 'name' => self::prop( 'string' ) ) + self::door_counts() ) ),
					)
				),
				'people'  => self::list_of(
					self::group(
						array(
							'id'            => self::prop( 'integer', __( 'Attendee ID.', 'feriae' ) ),
							'name'          => self::prop( 'string' ),
							'email'         => self::prop( 'string' ),
							'code'          => self::prop( 'string' ),
							'status'        => self::prop( 'string' ),
							'reason'        => self::prop( 'string', __( 'Why they can’t be checked in, or empty.', 'feriae' ) ),
							'ticket'        => self::prop( 'string' ),
							'party'         => self::prop( 'string', __( 'Shared by people who booked together.', 'feriae' ) ),
							'checked_in'    => self::prop( 'boolean' ),
							'checked_in_at' => self::prop( 'string' ),
							'due'           => self::prop( 'string', __( 'Payment due at the door for the whole order, or empty.', 'feriae' ) ),
						)
					)
				),
			)
		);
	}

	/** @return array<string, mixed> */
	public static function check_in(): array {
		return self::object(
			'feriae-check-in',
			array(
				'result'   => self::prop( 'string', '', array( 'enum' => array( 'found', 'checked_in', 'already', 'undone' ) ) ),
				'message'  => self::prop( 'string' ),
				'attendee' => self::group(
					array(
						'id'            => self::prop( 'integer' ),
						'name'          => self::prop( 'string' ),
						'code'          => self::prop( 'string' ),
						'status'        => self::prop( 'string' ),
						'checked_in'    => self::prop( 'boolean' ),
						'checked_in_at' => self::prop( 'string' ),
						'ticket'        => self::prop( 'string' ),
						'event_id'      => self::prop( 'integer' ),
						'sequence'      => self::prop( 'integer' ),
						'event'         => self::prop( 'string', __( 'Event title.', 'feriae' ) ),
						'date'          => self::prop( 'string' ),
					)
				),
				'warnings' => self::list_of(
					self::group(
						array(
							'code'    => self::prop( 'string', '', array( 'enum' => array( 'called_off', 'other_date', 'unpaid' ) ) ),
							'message' => self::prop( 'string' ),
						)
					)
				),
				'counts'   => self::group( self::door_counts() ),
			)
		);
	}

	/**
	 * What a sync or file import did (Importer::report()).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function import_counts(): array {
		$out = array();
		foreach ( \Feriae\Modules\Feeds\Importer::COUNTS as $key ) {
			$out[ $key ] = self::prop( 'integer' );
		}
		return $out + array(
			'ok'           => self::prop( 'boolean' ),
			'error'        => self::prop( 'string' ),
			'partial'      => self::prop( 'boolean', __( 'Ran out of time; the rest follows shortly.', 'feriae' ) ),
			'not_modified' => self::prop( 'boolean' ),
			'time'         => self::utc( __( 'When it ran, in UTC.', 'feriae' ) ),
			'message'      => self::prop( 'string', __( 'What happened, in words.', 'feriae' ) ),
			'source'       => self::prop( 'string', __( 'Set to "file" for a file import.', 'feriae' ) ),
		);
	}

	/** @return array<string, mixed> */
	public static function import_report(): array {
		return self::object( 'feriae-import-report', self::import_counts() );
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function feed_properties(): array {
		return array(
			'id'            => self::prop( 'integer' ),
			'name'          => self::prop( 'string' ),
			'address'       => self::prop( 'string', __( 'Masked calendar address.', 'feriae' ) ),
			'category'      => self::prop( 'integer' ),
			'category_name' => self::prop( 'string' ),
			'post_status'   => self::prop( 'string' ),
			'frequency'     => self::prop( 'string' ),
			'post_type'     => self::prop( 'string' ),
			'events'        => self::prop( 'integer', __( 'Events imported from it.', 'feriae' ) ),
			'last'          => array( 'type' => array( 'object', 'null' ) ) + self::group( self::import_counts(), __( 'The last sync, or null.', 'feriae' ) ),
			'next'          => self::utc( __( 'When the next sync is due, in UTC, or empty.', 'feriae' ) ),
		);
	}

	/** @return array<string, mixed> */
	public static function feed(): array {
		return self::any_of(
			'feriae-feed',
			self::object( 'feriae-feed-item', self::feed_properties() ),
			self::object(
				'feriae-feed-deleted',
				array(
					'deleted' => self::prop( 'boolean' ),
					'trashed' => self::prop( 'integer', __( 'Events moved to the trash with it.', 'feriae' ) ),
				)
			)
		);
	}

	/** @return array<string, mixed> */
	public static function feeds(): array {
		return self::object( 'feriae-feed', self::feed_properties() );
	}

	/** @return array<string, mixed> */
	public static function feed_sync(): array {
		return self::object( 'feriae-feed-sync', array( 'result' => self::group( self::import_counts() ) ) + self::feed_properties() );
	}

	/** @return array<string, mixed> */
	public static function appearance_preview(): array {
		return self::object(
			'feriae-appearance-preview',
			array(
				'css'   => self::prop( 'string' ),
				'token' => self::prop( 'string', __( 'Lets this user open the preview page.', 'feriae' ) ),
			)
		);
	}
}
