<?php
/**
 * Occurrence queries.
 *
 * @package Feriae
 */

namespace Feriae\Occurrences;

use DateTimeInterface;
use DateTimeZone;
use Feriae\Content\Meta;
use Feriae\Content\PostTypes;
use Feriae\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that reads feriae_occurrences. Views, REST, feeds, abilities, and
 * add-ons all query through here so filters, caching, and priming apply everywhere.
 *
 * Performance contract (see docs/ARCHITECTURE.md, "Performance"):
 * - Listings are single-table reads on feriae_occurrences using its indexes; wp_posts
 *   is joined only for keyword search.
 * - Date-range scans are bounded by the longest event duration, so a month query
 *   reads about a month of index entries however much history exists.
 * - Results prime post, meta, term, venue, and organizer caches in a fixed number
 *   of queries, so rendering N events costs O(1) queries, not O(N).
 * - Results are cached in the object cache, invalidated by a last-changed key.
 */
final class Repository {

	public const CACHE_GROUP = 'feriae';

	/** Cache version, when there is no persistent object cache. See last_changed(). */
	public const VERSION_OPTION = 'feriae_cache_version';

	private static ?string $version          = null;
	private static float $version_saved_at   = 0.0;
	private static bool $version_unsaved     = false;

	/** @var array<int, Occurrence|null> Per-request memo for for_event(). */
	private array $event_memo = array();

	/**
	 * Default query arguments.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'ends_after'     => null,    // Still running at/after this UTC instant ("upcoming").
			'ends_before'    => null,    // Finished before this UTC instant ("past").
			'starts_before'  => null,    // Starting before this UTC instant.
			'local_from'     => null,    // Overlaps the wall-clock range [local_from, local_to] ("Y-m-d H:i:s").
			'local_to'       => null,
			'categories'     => array(), // Term ids; children included.
			'venue'          => 0,
			'venues'         => array(), // Venue post ids; any of them.
			'free'           => false,   // Only free events: cost 0 or "Free", or free tickets/RSVP only.
			'meta'           => array(), // Event meta conditions: array{key: string, values: string[], multiple?: bool}; any value, every condition.
			'series'         => 0,       // Series post id (series module).
			'weekdays'       => array(), // Local start weekdays, 0 (Sunday) to 6; any of them.
			'terms'          => array(), // Taxonomy => term ids: any term within a taxonomy, every taxonomy.
			'event_ids'      => array(),
			'post_types'     => array(), // Defaults to every event-enabled post type.
			'search'            => '',
			'include_protected' => false, // Let search, venue, and free match password-protected events (trusted callers only).
			'include_hidden'    => false, // Include events flagged "hide from listings".
			'order'          => 'ASC',
			'per_page'       => 10,      // -1 for no limit.
			'page'           => 1,
			'count'          => true,    // Compute total/pages. Turn off when not paginating.
			'prime'          => true,    // Prime post/meta/term/venue/organizer caches for rendering.
			'prime_images'   => false,   // Also prime featured image attachments.
		);
	}

	/**
	 * @param array<string, mixed> $args See defaults().
	 * @return array{items: Occurrence[], total: int, pages: int}
	 */
	public function query( array $args = array() ): array {
		global $wpdb;

		// Writes from earlier in this request must be visible to this read.
		Sync::instance()->flush();

		$args = wp_parse_args( $args, self::defaults() );

		/**
		 * Filters occurrence query arguments. A filter bar or search add-on can
		 * narrow every view at once from here.
		 *
		 * @param array<string, mixed> $args Query arguments.
		 */
		$args = apply_filters( 'feriae/occurrences/query_args', $args );

		$post_types = array_values( array_filter( (array) $args['post_types'] ) ) ?: feriae()->settings()->event_post_types();
		if ( ! $post_types ) {
			return array(
				'items' => array(),
				'total' => 0,
				'pages' => 0,
			);
		}

		$cache_args = $args;
		unset( $cache_args['prime'], $cache_args['prime_images'] );
		$cache_key = 'occ:' . md5( wp_json_encode( array( $cache_args, $post_types ) ) ) . ':' . self::last_changed();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			$rows  = $cached['rows'];
			$total = $cached['total'];
		} else {
			list( $sql, $values, $order, $per_page ) = $this->build_sql( $args, $post_types );
			$limit = '';
			$paged = array();
			if ( $per_page > 0 ) {
				$limit = ' LIMIT %d OFFSET %d';
				$paged = array( $per_page, max( 0, ( (int) $args['page'] - 1 ) * $per_page ) );
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql and $limit hold placeholders only, matched by $values and $paged; $order is ASC or DESC.
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.* {$sql} ORDER BY o.start_utc {$order}, o.id {$order}{$limit}", array_merge( $values, $paged ) ) );
			$total = ( $per_page > 0 && $args['count'] ) ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$sql}", $values ) ) : count( $rows );
			// phpcs:enable

			wp_cache_set(
				$cache_key,
				array(
					'rows'  => $rows,
					'total' => $total,
				),
				self::CACHE_GROUP,
				DAY_IN_SECONDS
			);
		}

		$items = array_map( array( Occurrence::class, 'from_row' ), $rows );
		if ( $args['prime'] && $items ) {
			self::prime( $items, (bool) $args['prime_images'] );
		}

		$per_page = (int) $args['per_page'];
		return array(
			'items' => $items,
			'total' => $total,
			'pages' => $per_page > 0 ? (int) ceil( $total / $per_page ) : 1,
		);
	}

	/**
	 * The FROM/WHERE clause holds placeholders and fixed SQL only: every value,
	 * table name included, is in the values list, in placeholder order, for
	 * one $wpdb->prepare() by the caller.
	 *
	 * @param array<string, mixed> $args       Parsed arguments.
	 * @param string[]             $post_types Post types.
	 * @return array{0: string, 1: array<int, int|string>, 2: string, 3: int} FROM/WHERE clause, its values, order (ASC or DESC), per page.
	 */
	private function build_sql( array $args, array $post_types ): array {
		global $wpdb;

		$from   = 'FROM %i o';
		$joins  = array( Installer::occurrences_table() );
		$where  = array(
			"o.status = 'publish'",
			'o.post_type IN (' . self::placeholders( $post_types, '%s' ) . ')',
		);
		$values = array_values( array_map( 'strval', $post_types ) );

		foreach ( array(
			'ends_after'    => 'o.end_utc >= %s',
			'ends_before'   => 'o.end_utc < %s',
			'starts_before' => 'o.start_utc < %s',
		) as $key => $clause ) {
			if ( null !== $args[ $key ] ) {
				$where[]  = $clause;
				$values[] = self::to_utc_string( $args[ $key ] );
			}
		}

		if ( $args['local_from'] && $args['local_to'] ) {
			// "Overlaps" alone (start <= to AND end >= from) makes the index scan all history
			// before `to`. No occurrence is longer than the max duration, so anything
			// overlapping must also start after (from - max duration): a bounded range.
			$floor   = gmdate( Meta::DATETIME_FORMAT, strtotime( $args['local_from'] . ' UTC' ) - self::max_duration() - DAY_IN_SECONDS );
			$where[] = 'o.start_local BETWEEN %s AND %s AND o.end_local >= %s';
			array_push( $values, $floor, $args['local_to'], $args['local_from'] );
		}

		if ( ! $args['include_hidden'] ) {
			$where[] = 'o.hide_from_listings = 0';
		}

		// Set by conditions on details a password-protected event keeps behind
		// its password (venue, price): matching one would reveal them.
		$on_details = false;

		if ( $args['venue'] ) {
			$where[]    = "o.event_id IN (SELECT vm.post_id FROM %i vm WHERE vm.meta_key = '_feriae_venue_id' AND vm.meta_value = %s)";
			$on_details = true;
			array_push( $values, $wpdb->postmeta, (string) absint( $args['venue'] ) );
		}

		$venues = array_values( array_filter( array_map( 'absint', (array) $args['venues'] ) ) );
		if ( $venues ) {
			$where[]    = "o.event_id IN (SELECT vm.post_id FROM %i vm WHERE vm.meta_key = '_feriae_venue_id' AND vm.meta_value IN (" . self::placeholders( $venues, '%s' ) . '))';
			$values     = array_merge( $values, array( $wpdb->postmeta ), array_map( 'strval', $venues ) );
			$on_details = true;
		}

		if ( $args['free'] ) {
			list( $clause, $free_values ) = self::free_clause();
			$where[]                      = $clause;
			$values                       = array_merge( $values, $free_values );
			$on_details                   = true;
		}

		foreach ( (array) $args['meta'] as $condition ) {
			$key    = (string) ( $condition['key'] ?? '' );
			$wanted = array_values( array_filter( array_map( 'strval', (array) ( $condition['values'] ?? array() ) ), static fn( string $value ): bool => '' !== $value ) );
			if ( '' === $key || ! $wanted ) {
				continue;
			}
			// A value stored on its own, or (for multiple-choice fields) inside a
			// serialized array, where it appears as "value".
			$tests = array();
			foreach ( $wanted as $value ) {
				$tests[]  = 'mm.meta_value = %s';
				$values[] = $value;
				if ( ! empty( $condition['multiple'] ) ) {
					$tests[]  = 'mm.meta_value LIKE %s';
					$values[] = '%' . $wpdb->esc_like( '"' . $value . '"' ) . '%';
				}
			}
			// The table and key go first in the SQL, so splice their values in before the tests'.
			$tail    = array_splice( $values, count( $values ) - count( $tests ) );
			$where[] = 'o.event_id IN (SELECT mm.post_id FROM %i mm WHERE mm.meta_key = %s AND (' . implode( ' OR ', $tests ) . '))';
			$values  = array_merge( $values, array( $wpdb->postmeta, $key ), $tail );
		}

		if ( $args['series'] ) {
			$where[] = "o.event_id IN (SELECT sm.post_id FROM %i sm WHERE sm.meta_key = '_feriae_series_id' AND sm.meta_value = %s)";
			array_push( $values, $wpdb->postmeta, (string) absint( $args['series'] ) );
		}

		$weekdays = array_values( array_unique( array_filter( array_map( 'intval', (array) $args['weekdays'] ), static fn( $d ) => $d >= 0 && $d <= 6 ) ) );
		if ( $weekdays && count( $weekdays ) < 7 ) {
			// DAYOFWEEK is 1 (Sunday) to 7.
			$where[] = '( DAYOFWEEK( o.start_local ) - 1 ) IN (' . self::placeholders( $weekdays, '%d' ) . ')';
			$values  = array_merge( $values, $weekdays );
		}

		// Each clause is added with its values, so placeholders and values stay in step.
		$in_terms = static function ( ?array $tt_ids ) use ( &$where, &$values, $wpdb ): void {
			if ( null === $tt_ids ) {
				return;
			}
			if ( ! $tt_ids ) {
				$where[] = '1 = 0';
				return;
			}
			$tt_ids  = array_values( $tt_ids );
			$where[] = 'o.event_id IN (SELECT tr.object_id FROM %i tr WHERE tr.term_taxonomy_id IN (' . self::placeholders( $tt_ids, '%d' ) . '))';
			$values  = array_merge( $values, array( $wpdb->term_relationships ), $tt_ids );
		};

		foreach ( (array) $args['terms'] as $taxonomy => $term_ids ) {
			$in_terms( self::term_tt_ids( (string) $taxonomy, (array) $term_ids ) );
		}

		$event_ids = array_values( array_filter( array_map( 'absint', (array) $args['event_ids'] ) ) );
		if ( $event_ids ) {
			$where[] = 'o.event_id IN (' . self::placeholders( $event_ids, '%d' ) . ')';
			$values  = array_merge( $values, $event_ids );
		}

		$in_terms( self::category_tt_ids( (array) $args['categories'] ) );

		$search    = (string) $args['search'];
		$protected = ! empty( $args['include_protected'] );
		if ( '' !== $search || ( $on_details && ! $protected ) ) {
			$from   .= ' INNER JOIN %i p ON p.ID = o.event_id';
			$joins[] = $wpdb->posts;
		}

		if ( $on_details && ! $protected ) {
			// Lists and filters are public: a protected event must not turn up
			// under its venue or as free, so it only matches when unfiltered.
			$where[] = "p.post_password = ''";
		}

		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$body    = '(p.post_excerpt LIKE %s OR p.post_content LIKE %s)';
			if ( ! $protected ) {
				// The text of a password-protected event is only for visitors who
				// entered the password; a public search must not match it.
				$body = "(p.post_password = '' AND {$body})";
			}
			$where[] = "(p.post_title LIKE %s OR {$body})";
			array_push( $values, $like, $like, $like );
		}

		$order    = 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC';
		$per_page = (int) $args['per_page'];

		return array( $from . ' WHERE ' . implode( ' AND ', $where ), array_merge( $joins, $values ), $order, $per_page );
	}

	/**
	 * Free events: a cost of 0 or "Free", or sold only through free ticket
	 * types (an RSVP is one), and never with a paid ticket type.
	 *
	 * @return array{0: string, 1: array<int, string>}
	 */
	private static function free_clause(): array {
		global $wpdb;
		$words  = array_values( array_unique( array( 'free', mb_strtolower( __( 'Free', 'feriae' ) ) ) ) );
		$cost   = "SELECT fm.post_id FROM %i fm WHERE fm.meta_key = '_feriae_cost' AND ( fm.meta_value REGEXP '^[[:space:]]*0+([.,]0+)?[[:space:]]*$' OR LOWER( TRIM( fm.meta_value ) ) IN (" . self::placeholders( $words, '%s' ) . ') )';
		$values = array_merge( array( $wpdb->postmeta ), $words );
		if ( ! get_option( \Feriae\Attendance\Schema::VERSION_OPTION ) ) {
			return array( "o.event_id IN ({$cost})", $values );
		}
		$types = \Feriae\Attendance\Schema::ticket_types();
		return array(
			"( o.event_id IN ({$cost}) OR o.event_id IN (SELECT ft.event_id FROM %i ft WHERE ft.status = 'active') ) AND o.event_id NOT IN (SELECT pt.event_id FROM %i pt WHERE pt.price_minor > 0 AND pt.status = 'active')",
			array_merge( $values, array( $types, $types ) ),
		);
	}

	/**
	 * "%d,%d,…": one placeholder per item, for an IN () list.
	 *
	 * @param array<mixed> $items       List items.
	 * @param string       $placeholder %d or %s.
	 */
	private static function placeholders( array $items, string $placeholder ): string {
		return implode( ',', array_fill( 0, count( $items ), $placeholder ) );
	}

	/**
	 * Loads everything a listing renders in a fixed number of queries: the event
	 * posts with their meta and terms, category term meta (colours), venues and
	 * organizers with their meta, and optionally featured images.
	 *
	 * @param Occurrence[] $items Occurrences.
	 */
	public static function prime( array $items, bool $images = false ): void {
		$event_ids = array_values( array_unique( array_map( static fn( Occurrence $o ) => $o->event_id, $items ) ) );
		_prime_post_caches( $event_ids, true, true );

		$linked   = array();
		$term_ids = array();
		foreach ( $event_ids as $id ) {
			$linked[] = (int) get_post_meta( $id, '_feriae_venue_id', true );
			foreach ( (array) get_post_meta( $id, '_feriae_organizer_ids', true ) as $organizer ) {
				$linked[] = (int) $organizer;
			}
			if ( $images ) {
				$linked[] = (int) get_post_meta( $id, '_thumbnail_id', true );
			}
			$terms = get_object_term_cache( $id, PostTypes::CATEGORY );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$term_ids[] = $term->term_id;
				}
			}
		}

		$linked = array_values( array_unique( array_filter( $linked ) ) );
		if ( $linked ) {
			_prime_post_caches( $linked, false, true );
		}
		if ( $term_ids ) {
			update_termmeta_cache( array_values( array_unique( $term_ids ) ) );
		}
	}

	public function get( int $occurrence_id ): ?Occurrence {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Installer::occurrences_table(), $occurrence_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Occurrence::from_row( $row ) : null;
	}

	/**
	 * The latest-starting occurrence of a series' published events (including
	 * ones hidden from listings), or null when the series has none.
	 */
	public function last_in_series( int $series_id ): ?Occurrence {
		$items = $this->query(
			array(
				'series'         => $series_id,
				'include_hidden' => true,
				'order'          => 'DESC',
				'per_page'       => 1,
				'count'          => false,
				'prime'          => false,
			)
		)['items'];
		return $items[0] ?? null;
	}

	/**
	 * The event's first occurrence starting on a local date ("Y-m-d"), if any.
	 */
	public function on_date( int $event_id, string $date ): ?Occurrence {
		global $wpdb;
		Sync::instance()->flush();
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d AND start_local BETWEEN %s AND %s ORDER BY start_local LIMIT 1', Installer::occurrences_table(), $event_id, $date . ' 00:00:00', $date . ' 23:59:59' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Occurrence::from_row( $row ) : null;
	}

	/**
	 * One date of an event by its sequence (0 is the event's own date).
	 */
	public function by_sequence( int $event_id, int $sequence ): ?Occurrence {
		global $wpdb;
		Sync::instance()->flush();
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d AND sequence = %d', Installer::occurrences_table(), $event_id, $sequence ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Occurrence::from_row( $row ) : null;
	}

	/**
	 * The occurrence a visitor asked for: the date in ?feriae_occurrence= (links to one
	 * date of a repeating event carry it), else the next one (see for_event()).
	 */
	public function requested( int $event_id ): ?Occurrence {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display state.
		$date = sanitize_text_field( wp_unslash( $_GET['feriae_occurrence'] ?? '' ) ) ?: (string) get_query_var( 'feriae_occurrence' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$occurrence = $this->on_date( $event_id, $date );
			if ( $occurrence ) {
				return $occurrence;
			}
		}
		return $this->for_event( $event_id );
	}

	/**
	 * Next occurrence that has not ended, else the most recent one.
	 */
	public function for_event( int $event_id ): ?Occurrence {
		if ( ! array_key_exists( $event_id, $this->event_memo ) ) {
			$this->for_events( array( $event_id ) );
		}
		return $this->event_memo[ $event_id ] ?? null;
	}

	/**
	 * Batch form of for_event() for list tables and archives: one query for all ids.
	 *
	 * @param int[] $event_ids Event ids.
	 * @return array<int, Occurrence|null> Keyed by event id.
	 */
	public function for_events( array $event_ids ): array {
		global $wpdb;
		Sync::instance()->flush();

		$event_ids = array_values( array_unique( array_filter( array_map( 'absint', $event_ids ) ) ) );
		$missing   = array_values( array_diff( $event_ids, array_keys( $this->event_memo ) ) );
		if ( $missing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id IN (' . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ') ORDER BY start_utc ASC', array_merge( array( Installer::occurrences_table() ), $missing ) ) );
			$now  = gmdate( Meta::DATETIME_FORMAT );
			$pick = array_fill_keys( $missing, null );
			foreach ( $rows as $row ) {
				$id      = (int) $row->event_id;
				$current = $pick[ $id ];
				// Rows arrive oldest first: keep advancing while the kept row has ended,
				// so the result is the first unfinished row, or the latest past one.
				if ( null === $current || $current->end_utc < $now ) {
					$pick[ $id ] = $row;
				}
			}
			foreach ( $pick as $id => $row ) {
				$this->event_memo[ $id ] = $row ? Occurrence::from_row( $row ) : null;
			}
		}
		return array_intersect_key( $this->event_memo, array_flip( $event_ids ) );
	}

	/**
	 * Forgets memoised for_event() results, e.g. after a sync in the same request.
	 */
	public function forget( int $event_id ): void {
		unset( $this->event_memo[ $event_id ] );
	}

	/**
	 * Forgets all memoised results (long-running processes, tests).
	 */
	public function forget_all(): void {
		$this->event_memo = array();
	}

	/**
	 * Current UTC time floored to the minute, so "upcoming" queries share a cache key.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:00' );
	}

	/**
	 * Version of everything calendars show; part of every cache key, so a
	 * change makes old entries unreachable instead of deleting them.
	 *
	 * With a persistent object cache that is WordPress's last-changed value.
	 * Without one, that value is regenerated on every request, so cached
	 * calendars could never be found again; the version lives in an
	 * autoloaded option instead.
	 */
	public static function last_changed(): string {
		if ( wp_using_ext_object_cache() ) {
			return wp_cache_get_last_changed( self::CACHE_GROUP );
		}
		if ( null === self::$version ) {
			$stored = get_option( self::VERSION_OPTION, null );
			if ( null === $stored ) {
				$stored = microtime();
				add_option( self::VERSION_OPTION, $stored, '', true );
			}
			self::$version = (string) $stored;
		}
		return self::$version;
	}

	public static function bump_cache(): void {
		wp_cache_set_last_changed( self::CACHE_GROUP );
		if ( wp_using_ext_object_cache() ) {
			return;
		}
		// Two bumps within the same microsecond must still differ.
		do {
			$next = microtime();
		} while ( $next === self::$version );
		self::$version = $next;
		// Imports bump once per event. Write at most once a second while they
		// run, and the last value when the request ends.
		$now = microtime( true );
		if ( $now - self::$version_saved_at >= 1 ) {
			self::save_version();
			self::$version_saved_at = $now;
		} elseif ( ! self::$version_unsaved ) {
			self::$version_unsaved = true;
			add_action( 'shutdown', array( self::class, 'save_version' ) );
		}
	}

	/**
	 * Stores the in-memory version. Hooked to shutdown when a bump was held back.
	 */
	public static function save_version(): void {
		if ( null !== self::$version ) {
			update_option( self::VERSION_OPTION, self::$version, true );
		}
		self::$version_unsaved = false;
	}

	/**
	 * When the next published occurrence ends, as a timestamp: the moment an
	 * "upcoming" list next changes without anyone editing anything.
	 */
	public static function next_end(): ?int {
		global $wpdb;
		$end = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(end_utc) FROM %i WHERE status = 'publish' AND end_utc >= %s", Installer::occurrences_table(), self::now() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $end ) {
			return null;
		}
		// "Upcoming" compares with the time floored to the minute (now()), so an
		// occurrence stays listed until the minute after the one it ends in.
		$ts = strtotime( $end . ' UTC' );
		return false === $ts ? null : $ts - ( $ts % MINUTE_IN_SECONDS ) + MINUTE_IN_SECONDS;
	}

	public static function max_duration(): int {
		return max( DAY_IN_SECONDS, (int) get_option( Sync::MAX_DURATION_OPTION, 0 ) );
	}

	private static function to_utc_string( DateTimeInterface|string $value ): string {
		if ( $value instanceof DateTimeInterface ) {
			return \DateTimeImmutable::createFromInterface( $value )->setTimezone( new DateTimeZone( 'UTC' ) )->format( Meta::DATETIME_FORMAT );
		}
		return Meta::sanitize_datetime( $value );
	}

	/**
	 * Term taxonomy ids for terms of any taxonomy (children included), or null
	 * when there's nothing to filter by.
	 *
	 * @param int[] $term_ids Term ids.
	 * @return int[]|null
	 */
	private static function term_tt_ids( string $taxonomy, array $term_ids ): ?array {
		$term_ids = array_filter( array_map( 'absint', $term_ids ) );
		if ( ! $term_ids || ! taxonomy_exists( $taxonomy ) ) {
			return null;
		}
		$all = $term_ids;
		foreach ( $term_ids as $term_id ) {
			$children = get_term_children( $term_id, $taxonomy );
			if ( is_array( $children ) ) {
				$all = array_merge( $all, $children );
			}
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'include'    => array_unique( $all ),
				'hide_empty' => false,
				'fields'     => 'tt_ids',
			)
		);
		return is_array( $terms ) ? array_map( 'intval', $terms ) : array();
	}

	/**
	 * Resolves category term ids (plus descendants) to term_taxonomy ids.
	 *
	 * @param int[] $term_ids Term ids.
	 * @return int[]|null Null when no category filter applies; empty when none matched.
	 */
	private static function category_tt_ids( array $term_ids ): ?array {
		$term_ids = array_filter( array_map( 'absint', $term_ids ) );
		if ( ! $term_ids ) {
			return null;
		}
		$all = $term_ids;
		foreach ( $term_ids as $term_id ) {
			$children = get_term_children( $term_id, PostTypes::CATEGORY );
			if ( is_array( $children ) ) {
				$all = array_merge( $all, $children );
			}
		}
		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::CATEGORY,
				'include'    => array_unique( $all ),
				'hide_empty' => false,
				'fields'     => 'tt_ids',
			)
		);
		return is_array( $terms ) ? array_map( 'intval', $terms ) : array();
	}
}
