<?php
/**
 * Tickets module.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Tickets;

use Feriae\Attendance\Money;
use Feriae\Attendance\Schema;
use Feriae\Attendance\TicketTypes;
use Feriae\Content\Event;
use Feriae\Content\Meta;
use Feriae\Modules\AbstractModule;
use Feriae\Occurrences\Occurrence;

use const Feriae\PLUGIN_DIR;
use const Feriae\PLUGIN_FILE;

defined( 'ABSPATH' ) || exit;

/**
 * Free and paid tickets: ticket types in the editor, checkout in event
 * details, Stripe / PayPal / pay-at-the-door gateways, order emails, and an
 * orders screen. No platform fees.
 */
final class Module extends AbstractModule {

	public const META_KEY   = '_feriae_tickets';
	public const CRON_HOOK  = 'feriae_expire_orders';
	public const KEY_PREFIX = 'tkt-';

	public function id(): string {
		return 'tickets';
	}

	public function label(): string {
		return __( 'Tickets', 'feriae' );
	}

	public function description(): string {
		return __( 'Sell or give away tickets: several ticket types per event, capacity limits, Stripe, PayPal, or pay at the door, with no platform fees.', 'feriae' );
	}

	public function install(): void {
		Schema::install();
	}

	public function boot(): void {
		\Feriae\Attendance\FieldSets::register();
		Schema::maybe_install();
		\Feriae\Attendance\WaitlistService::register();

		add_filter( 'feriae/meta_fields', array( $this, 'meta_fields' ), 10, 2 );
		add_action( 'added_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta_change' ), 10, 3 );

		add_filter( 'feriae/event_details/sections', array( $this, 'section' ), 20, 3 );
		add_filter( 'feriae/calendar_entry/links', array( self::class, 'calendar_link' ), 20, 3 );
		add_filter( 'feriae/series/sections', array( $this, 'series_section' ), 20, 2 );
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_on_event_pages' ) );
		add_action( 'admin_post_feriae_checkout', array( $this, 'handle_form' ) );
		add_action( 'admin_post_nopriv_feriae_checkout', array( $this, 'handle_form' ) );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_action( 'template_redirect', array( $this, 'no_cache_order_pages' ) );

		// Release abandoned seat holds every five minutes.
		add_action( 'init', array( self::class, 'schedule_cron' ) );
		add_action( self::CRON_HOOK, array( $this, 'expire_orders' ) );

		( new Rest() )->register();
		if ( is_admin() ) {
			( new Admin() )->register();
		}
	}

	public function cron_hooks(): array {
		return array( self::CRON_HOOK, \Feriae\Attendance\WaitlistService::CRON_HOOK );
	}

	/**
	 * Runs on init: the schedule's name is translated, and WordPress asks for
	 * every schedule when an event is added, so an earlier call would load
	 * translations too soon.
	 */
	public static function schedule_cron(): void {
		add_filter( 'cron_schedules', array( self::class, 'cron_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'feriae_five_minutes', self::CRON_HOOK );
		}
	}

	/**
	 * @param array<string, array<string, int|string>> $schedules Cron schedules.
	 * @return array<string, array<string, int|string>>
	 */
	public static function cron_schedule( array $schedules ): array {
		$schedules['feriae_five_minutes'] = array(
			'interval' => 300,
			'display'  => __( 'Every five minutes', 'feriae' ),
		);
		return $schedules;
	}

	public function expire_orders(): void {
		( new Checkout() )->expire_due( 200 );
	}

	/**
	 * Gateway credentials and ticket settings on events. Orders and attendees
	 * are shared with RSVP and dropped with the attendance tables.
	 */
	public function remove_data(): void {
		delete_option( AbstractGateway::OPTION );
		delete_post_meta_by_key( self::META_KEY );
	}

	/**
	 * Registers the _feriae_tickets list on event post types.
	 *
	 * @param array<string, array<string, mixed>> $fields    Meta fields.
	 * @param string                              $post_type Post type.
	 * @return array<string, array<string, mixed>>
	 */
	public function meta_fields( array $fields, string $post_type ): array {
		if ( ! in_array( $post_type, feriae_ticketed_post_types(), true ) ) {
			return $fields;
		}
		$fields[ self::META_KEY ] = array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => array( self::class, 'sanitize_types' ),
			// Editors only: visitors see prices and availability on the event
			// page, not capacities, sale settings, and questions.
			'feriae_private'    => true,
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'key'           => array( 'type' => 'string' ),
							'name'          => array( 'type' => 'string' ),
							'description'   => array( 'type' => 'string' ),
							'price'         => array( 'type' => 'string' ),
							'capacity'      => array( 'type' => 'integer' ),
							'max_per_order' => array( 'type' => 'integer' ),
							'sale_start'    => array( 'type' => 'string' ),
							'sale_end'      => array( 'type' => 'string' ),
							'waitlist'      => array( 'type' => 'boolean' ),
							'attendee_details' => array(
								'type' => 'string',
								'enum' => \Feriae\Attendance\Fields::DETAILS,
							),
							'fields'        => \Feriae\Attendance\Fields::schema(),
						),
						'additionalProperties' => false,
					),
				),
			),
		);
		return $fields;
	}

	/**
	 * @param mixed $value Raw list.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_types( mixed $value ): array {
		$out  = array();
		$keys = array();
		foreach ( is_array( $value ) ? $value : array() as $type ) {
			if ( ! is_array( $type ) ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $type['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			// Stable key: rows (and their sold counts) follow it across edits.
			$key = sanitize_key( (string) ( $type['key'] ?? '' ) ) ?: substr( md5( $name . wp_rand() ), 0, 8 );
			while ( in_array( $key, $keys, true ) ) {
				$key .= 'x';
			}
			$keys[] = $key;
			$price  = str_replace( ',', '.', trim( (string) ( $type['price'] ?? '0' ) ) );
			$out[]  = array(
				'key'           => $key,
				'name'          => $name,
				'description'   => sanitize_textarea_field( (string) ( $type['description'] ?? '' ) ),
				'price'         => preg_match( '/^\d+(\.\d{1,2})?$/', $price ) ? $price : '0',
				'capacity'      => max( 0, (int) ( $type['capacity'] ?? 0 ) ),
				'max_per_order' => max( 1, min( 50, (int) ( $type['max_per_order'] ?? 10 ) ) ),
				'sale_start'    => Meta::sanitize_datetime( $type['sale_start'] ?? '' ),
				'sale_end'      => Meta::sanitize_datetime( $type['sale_end'] ?? '' ),
				'waitlist'      => ! empty( $type['waitlist'] ),
				'attendee_details' => \Feriae\Attendance\Fields::sanitize_details( $type['attendee_details'] ?? 'none' ),
				'fields'        => \Feriae\Attendance\Fields::sanitize( $type['fields'] ?? array() ),
			);
		}
		return $out;
	}

	/**
	 * @param int|int[] $meta_ids Meta id(s); unused.
	 */
	public function on_meta_change( int|array $meta_ids, int $post_id, string $meta_key ): void {
		if ( in_array( $meta_key, array( self::META_KEY, '_feriae_timezone' ), true ) && in_array( (string) get_post_type( $post_id ), feriae_ticketed_post_types(), true ) ) {
			self::sync( $post_id );
		}
	}

	/**
	 * Mirrors the ticket list of an event (or a series, for passes) into ticket
	 * type rows; removed types are archived (their orders and attendees stay).
	 */
	public static function sync( int $event_id ): void {
		global $wpdb;
		$post_type = (string) get_post_type( $event_id );
		// Series are accepted even before the series module boots (setup, imports).
		if ( ! in_array( $post_type, feriae_ticketed_post_types(), true ) && \Feriae\Modules\Series\Module::POST_TYPE !== $post_type ) {
			return;
		}
		// Series have no timezone of their own: sale dates use the site's.
		$timezone = Event::get( $event_id )?->timezone() ?? wp_timezone();
		$repo     = new TicketTypes();
		$currency = Checkout::currency();
		$keep     = array();
		$utc      = new \DateTimeZone( 'UTC' );
		$to_utc   = static function ( string $local ) use ( $timezone, $utc ): ?string {
			if ( '' === $local ) {
				return null;
			}
			$date = \DateTimeImmutable::createFromFormat( Meta::DATETIME_FORMAT, $local, $timezone );
			return $date ? $date->setTimezone( $utc )->format( Meta::DATETIME_FORMAT ) : null;
		};

		foreach ( (array) get_post_meta( $event_id, self::META_KEY, true ) as $type ) {
			if ( ! is_array( $type ) || empty( $type['key'] ) ) {
				continue;
			}
			$key    = self::KEY_PREFIX . $type['key'];
			$keep[] = $key;
			$repo->upsert(
				$event_id,
				$key,
				array(
					'kind'         => 'paid',
					'name'         => (string) $type['name'],
					'description'  => (string) ( $type['description'] ?? '' ),
					'price_minor'  => Money::to_minor( (string) $type['price'], $currency ),
					'currency'     => $currency,
					'capacity'     => (int) $type['capacity'] > 0 ? (int) $type['capacity'] : null,
					'sale_end_utc' => $to_utc( (string) ( $type['sale_end'] ?? '' ) ),
					'status'       => 'active',
					'settings'     => array(
						'price_minor'    => Money::to_minor( (string) $type['price'], $currency ),
						'max_per_order'  => (int) $type['max_per_order'],
						'sale_start_utc' => (string) $to_utc( (string) ( $type['sale_start'] ?? '' ) ),
						'waitlist'       => ! empty( $type['waitlist'] ),
						'attendee_details' => \Feriae\Attendance\Fields::sanitize_details( $type['attendee_details'] ?? 'none' ),
						'fields'         => \Feriae\Attendance\Fields::sanitize( $type['fields'] ?? array() ),
					),
				)
			);
		}

		$keep  = array_values( array_map( 'strval', $keep ) );
		$table = Schema::ticket_types();
		$ours  = $wpdb->esc_like( self::KEY_PREFIX ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $keep ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'archived' WHERE event_id = %d AND kind = 'paid' AND type_key LIKE %s AND type_key NOT IN (" . implode( ',', array_fill( 0, count( $keep ), '%s' ) ) . ')', array_merge( array( $table, $event_id, $ours ), $keep ) ) );
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'archived' WHERE event_id = %d AND kind = 'paid' AND type_key LIKE %s", $table, $event_id, $ours ) );
		}
		// phpcs:enable
	}

	public function register_assets(): void {
		$asset_file = PLUGIN_DIR . '/build/modules/tickets/view.asset.php';
		if ( is_readable( $asset_file ) ) {
			$asset = require $asset_file;
			wp_register_script_module( 'feriae-tickets', plugins_url( 'build/modules/tickets/view.js', PLUGIN_FILE ), $asset['dependencies'], $asset['version'] );
		}
	}

	public function enqueue_on_event_pages(): void {
		if ( is_singular( feriae_ticketed_post_types() ) && ( new Checkout() )->ticket_types( get_queried_object_id() ) ) {
			wp_enqueue_script_module( 'feriae-tickets' );
		}
	}

	/**
	 * @param string[] $sections Sections.
	 * @return string[]
	 */
	/**
	 * "Get tickets" in the popup and calendar feeds, when this date has
	 * tickets (the same check as the event page's tickets section).
	 *
	 * @param array<int, array{key: string, label: string, url: string}> $links Links.
	 * @return array<int, array{key: string, label: string, url: string}>
	 */
	public static function calendar_link( array $links, Occurrence $occurrence, Event $event ): array {
		if ( ( new Checkout() )->ticket_types( $event->id(), false, $occurrence->sequence ) ) {
			$links[] = array(
				'key'   => 'tickets',
				'label' => __( 'Get tickets', 'feriae' ),
				'url'   => feriae_occurrence_url( $occurrence ) . '#tickets',
			);
		}
		return $links;
	}

	/**
	 * @param array<string, string> $sections Page sections, as HTML by key.
	 * @return array<string, string>
	 */
	public function section( array $sections, Event $event, Occurrence $occurrence ): array {
		$checkout = new Checkout();
		$types    = $checkout->ticket_types( $event->id(), false, $this->sequence_for_page( $event->id(), $occurrence ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['feriae_order_token'] ?? '' ) );
		if ( $types || '' !== $token ) {
			wp_enqueue_script_module( 'feriae-tickets' );
			$sections['tickets'] = TicketForm::render( $event->id(), $types, $checkout, $token );
		}
		return $sections;
	}

	/**
	 * The date the tickets are for: a private waitlist link keeps its own
	 * date wherever it opens (to claim held tickets); otherwise the date shown.
	 */
	private function sequence_for_page( int $event_id, Occurrence $occurrence ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state.
		$wl_token = sanitize_text_field( wp_unslash( $_GET['feriae_waitlist'] ?? '' ) );
		$entry    = '' !== $wl_token ? ( new \Feriae\Attendance\Waitlist() )->by_token( $wl_token ) : null;
		$type     = $entry && $entry->event_id === $event_id ? ( new \Feriae\Attendance\TicketTypes() )->get( $entry->ticket_type_id ) : null;
		if ( $type && 'paid' === $type->kind ) {
			return $type->sequence;
		}
		return $occurrence->event_id === $event_id ? $occurrence->sequence : 0;
	}

	/**
	 * Series passes on a series page.
	 *
	 * @param string[] $sections Sections.
	 * @return string[]
	 */
	public function series_section( array $sections, int $series_id ): array {
		$checkout = new Checkout();
		$types    = $checkout->ticket_types( $series_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['feriae_order_token'] ?? '' ) );
		if ( $types || '' !== $token ) {
			wp_enqueue_script_module( 'feriae-tickets' );
			$sections['tickets'] = TicketForm::render( $series_id, $types, $checkout, $token );
		}
		return $sections;
	}

	/**
	 * No-JS checkout: place the order, then redirect to the provider or back.
	 */
	public function handle_form(): void {
		// Public form, so no capability check: anyone may buy. The nonce
		// checks the post came from the form; the honeypot, signed timestamp,
		// and rate limit in Checkout::place() stop bots.
		$nonce = isset( $_POST[ \Feriae\Attendance\Guard::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ \Feriae\Attendance\Guard::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'feriae_checkout' ) ) {
			// Usually a page cached longer than the nonce lives: back to the
			// form (never cached with an outcome) to submit again.
			self::redirect_error( absint( $_POST['event_id'] ?? 0 ), absint( $_POST['sequence'] ?? 0 ), 'stale' );
		}
		$event_id = absint( $_POST['event_id'] ?? 0 );
		// Quantities by ticket type id. A nested array isn't a quantity, so it's dropped.
		$tickets  = array_filter( map_deep( wp_unslash( (array) ( $_POST['tickets'] ?? array() ) ), 'absint' ), 'is_int' );
		$result   = ( new Checkout() )->place(
			$event_id,
			array(
				'name'    => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
				'email'   => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
				'sequence' => absint( $_POST['sequence'] ?? 0 ),
				'tickets' => $tickets,
				'attendees' => map_deep( wp_unslash( (array) ( $_POST['attendees'] ?? array() ) ), 'sanitize_textarea_field' ),
				'gateway' => sanitize_key( wp_unslash( $_POST['gateway'] ?? '' ) ),
				'waitlist_token' => sanitize_text_field( wp_unslash( $_POST['waitlist_token'] ?? '' ) ),
				'website' => empty( $_POST['website'] ) ? '' : 'filled', // Honeypot: only whether it was filled matters.
				'ts'      => sanitize_text_field( wp_unslash( $_POST['ts'] ?? '' ) ),
				'ip'      => \Feriae\Attendance\Guard::client_ip(),
			)
		);
		nocache_headers(); // A confirmation redirect carries the private order token.
		if ( $result->ok ) {
			self::remember_order( $result );
			self::redirect_to_payment( $result );
			exit;
		}
		self::redirect_error( $event_id, absint( $_POST['sequence'] ?? 0 ), $result->code );
	}

	/**
	 * Back to the date the form was for, with the error code.
	 */
	private static function redirect_error( int $event_id, int $sequence, string $code ): never {
		$occurrence = feriae()->occurrences()->by_sequence( $event_id, $sequence );
		$page       = ( $occurrence ? feriae_occurrence_url( $occurrence ) : (string) get_permalink( $event_id ) ) ?: home_url( '/' );
		wp_safe_redirect( add_query_arg( array( 'feriae_checkout' => 'error', 'feriae_checkout_code' => $code ), $page ) . '#tickets', 303 );
		exit;
	}

	/**
	 * Sends the buyer on from a placed order: to the order's own payment
	 * provider page, or to the confirmation on this site. Only that
	 * gateway's hosts are allowed, and only for this redirect. Any other
	 * address goes to the event page instead.
	 */
	public static function redirect_to_payment( CheckoutResult $result ): void {
		self::with_payment_hosts( $result, static fn( string $url ) => wp_safe_redirect( $url, 303 ) );
	}

	/**
	 * Where the script sends the buyer from a placed order. The same check as
	 * redirect_to_payment(), so both checkouts go to the same places.
	 */
	public static function payment_url( CheckoutResult $result ): string {
		return self::with_payment_hosts( $result, static fn( string $url ): string => $url );
	}

	/**
	 * Calls $use with the order's checked address, while the hosts of its
	 * gateway's payment pages are allowed for redirects.
	 *
	 * @param callable(string): mixed $use Receives the address.
	 */
	private static function with_payment_hosts( CheckoutResult $result, callable $use ): mixed {
		$gateway = $result->order ? Gateways::get( $result->order->gateway ) : null;
		$hosts   = $gateway instanceof AbstractGateway ? $gateway->redirect_hosts() : array();
		$allow   = static fn( array $allowed ): array => array_merge( $allowed, $hosts );
		$page    = ( $result->order ? Checkout::order_page( $result->order ) : home_url( '/' ) ) . '#tickets';

		add_filter( 'allowed_redirect_hosts', $allow );
		try {
			return $use( wp_validate_redirect( $result->redirect, $page ) ?: $page );
		} finally {
			remove_filter( 'allowed_redirect_hosts', $allow );
		}
	}

	/**
	 * Lets the buyer's browser show their tickets on return from the provider
	 * (the private token is otherwise only in the email).
	 */
	public static function remember_order( CheckoutResult $result ): void {
		if ( $result->order && '' !== $result->token && ! headers_sent() ) {
			setcookie(
				'feriae_order_' . $result->order->uuid,
				$result->token,
				array(
					'expires'  => time() + DAY_IN_SECONDS,
					'path'     => COOKIEPATH ?: '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public function robots( array $robots ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['feriae_checkout'] ) || isset( $_GET['feriae_order_token'] ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	public function no_cache_order_pages(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['feriae_checkout'] ) || isset( $_GET['feriae_order_token'] ) ) {
			nocache_headers();
		}
	}
}
