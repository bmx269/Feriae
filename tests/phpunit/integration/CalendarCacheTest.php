<?php
/**
 * Rendered calendars are reused across requests on sites without a
 * persistent object cache, and never outlive what they show.
 *
 * The test suite has no persistent object cache, so it exercises the
 * transient path. new_request() drops everything a new PHP request would not
 * have: the runtime cache and the in-memory cache version.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Content\PostTypes;
use Feriae\Frontend\CalendarView;
use Feriae\Occurrences\Repository;
use Feriae\Tests\TestCase;

final class CalendarCacheTest extends TestCase {

	private int $event;

	public function set_up(): void {
		parent::set_up();
		$day         = current_datetime()->modify( '+3 days' )->format( 'Y-m-d' );
		$this->event = $this->event(
			array(
				'_feriae_start' => "{$day} 10:00:00",
				'_feriae_end'   => "{$day} 11:00:00",
			),
			array( 'post_title' => 'Pottery night' )
		);
		// The save's own request syncs its dates at shutdown, before anyone views a calendar.
		feriae()->occurrences()->query( array( 'per_page' => 1 ) );
		$this->new_request();
	}

	private ?string $request_uri = null;

	public function tear_down(): void {
		unset( $_GET['feriae_s'] );
		if ( null !== $this->request_uri ) {
			foreach ( array_keys( $_GET ) as $key ) {
				unset( $_GET[ $key ] );
			}
			$_SERVER['REQUEST_URI'] = $this->request_uri;
		}
		parent::tear_down();
	}

	/**
	 * Makes this request one for a path with these query args.
	 *
	 * @param array<string, string> $args Query args.
	 */
	private function request( string $path, array $args ): void {
		$this->request_uri ??= (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		foreach ( array_keys( $_GET ) as $key ) {
			unset( $_GET[ $key ] );
		}
		$_GET                   = $args;
		$_SERVER['REQUEST_URI'] = $path . ( $args ? '?' . http_build_query( $args ) : '' );
		$this->new_request();
	}

	/**
	 * What survives between requests is the database; the runtime cache and
	 * static state do not. Shutdown runs first, as it would.
	 */
	private function new_request(): void {
		self::next_request();
	}

	public static function next_request(): void {
		Repository::save_version();
		wp_cache_flush();
		( new \ReflectionProperty( Repository::class, 'version' ) )->setValue( null, null );
		( new \ReflectionProperty( CalendarView::class, 'instance' ) )->setValue( null, 0 );
		feriae()->occurrences()->forget_all();
	}

	private function render( string $view = 'month' ): string {
		return ( new CalendarView(
			array(
				'views'      => array( $view ),
				'showLegend' => true,
			)
		) )->render();
	}

	public function test_a_later_request_reuses_the_rendered_calendar(): void {
		$first = $this->render( 'list' );
		$this->new_request();

		// The statements sent, not $wpdb->num_queries: the SQLite test
		// database counts its own internal statements there too.
		$sent    = array();
		$capture = static function ( string $query ) use ( &$sent ): string {
			$sent[] = $query;
			return $query;
		};
		add_filter( 'query', $capture );
		$second = $this->render( 'list' );
		remove_filter( 'query', $capture );

		$this->assertStringContainsString( 'Pottery night', $first );
		$this->assertSame( $first, $second );
		$calendar = array_filter( $sent, static fn( string $q ) => (bool) preg_match( '/feriae_occurrences|_posts|_terms|_postmeta/', $q ) );
		$this->assertSame( array(), array_values( $calendar ), 'Served without the calendar\'s own queries.' );
		$cache = array_filter( $sent, static fn( string $q ) => str_contains( $q, '_transient_feriae_cal_' ) );
		$this->assertCount( 1, $cache, 'One query reads the stored calendar and its expiry.' );
	}

	/**
	 * @dataProvider edits
	 */
	public function test_an_edit_shows_on_the_next_request( callable $edit, string $expected ): void {
		$this->render( 'list' );
		$this->new_request();

		$edit( $this->event );
		$this->new_request();

		$this->assertStringContainsString( $expected, $this->render( 'list' ) );
	}

	/**
	 * @return array<string, array{callable, string}>
	 */
	public static function edits(): array {
		return array(
			'event title'   => array(
				static fn( int $id ) => wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => 'Glaze workshop',
					)
				),
				'Glaze workshop',
			),
			'new event'     => array(
				static function (): void {
					$day = current_datetime()->modify( '+4 days' )->format( 'Y-m-d' );
					$id  = self::factory()->post->create(
						array(
							'post_type'   => \Feriae\Settings::EVENT_TYPE,
							'post_status' => 'publish',
							'post_title'  => 'Kiln opening',
						)
					);
					update_post_meta( $id, '_feriae_start', "{$day} 18:00:00" );
					update_post_meta( $id, '_feriae_end', "{$day} 19:00:00" );
					feriae()->occurrences()->query( array( 'per_page' => 1 ) ); // Run the pending sync.
				},
				'Kiln opening',
			),
			'category name' => array(
				static function ( int $id ): void {
					$term = self::factory()->term->create(
						array(
							'taxonomy' => PostTypes::CATEGORY,
							'name'     => 'Ceramics',
						)
					);
					wp_set_object_terms( $id, array( $term ), PostTypes::CATEGORY );
					update_term_meta( $term, 'feriae_color', '#aa3300' );
					wp_update_term( $term, PostTypes::CATEGORY, array( 'name' => 'Clay' ) );
				},
				'Clay',
			),
			'category colour' => array(
				static function ( int $id ): void {
					$term = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY ) );
					update_term_meta( $term, 'feriae_color', '#aa3300' );
					wp_set_object_terms( $id, array( $term ), PostTypes::CATEGORY );
					// Cache the old colour under the current version, then change only the colour.
					self::next_request();
					( new CalendarView(
						array(
							'views'      => array( 'list' ),
							'showLegend' => true,
						)
					) )->render();
					self::next_request();
					update_term_meta( $term, 'feriae_color', '#0055aa' ); // On its own, as the colour picker saves it.
				},
				'#0055aa',
			),
		);
	}

	public function test_a_trashed_event_leaves_the_next_request(): void {
		$this->assertStringContainsString( 'Pottery night', $this->render( 'list' ) );
		$this->new_request();

		wp_trash_post( $this->event );
		$this->new_request();

		$this->assertStringNotContainsString( 'Pottery night', $this->render( 'list' ) );
	}

	/**
	 * An upcoming list changes when a listed occurrence ends, with no edit:
	 * the entry expires the minute after the next end.
	 */
	public function test_a_list_expires_when_the_next_occurrence_ends(): void {
		// Ends at 10 minutes past a minute, 90 minutes from now: before tonight's
		// midnight except for runs in the last hour and a half of the day.
		$soon = current_datetime()->modify( '+90 minutes' );
		$end  = $soon->setTime( (int) $soon->format( 'G' ), (int) $soon->format( 'i' ), 10 );
		$this->event(
			array(
				'_feriae_start' => current_datetime()->modify( '+30 minutes' )->format( 'Y-m-d H:i:s' ),
				'_feriae_end'   => $end->format( 'Y-m-d H:i:s' ),
			)
		);
		feriae()->occurrences()->query( array( 'per_page' => 1 ) ); // Run the pending sync.
		$this->new_request();

		$this->render( 'list' );

		// Listed until the minute after the one it ends in.
		$listed_until = $end->getTimestamp() - 10 + MINUTE_IN_SECONDS;
		$midnight     = current_datetime()->setTime( 0, 0 )->modify( '+1 day' )->getTimestamp();
		$this->assertSame( min( $listed_until, $midnight ), (int) get_option( '_transient_timeout_' . $this->only_entry() ) );
	}

	public function test_a_month_expires_at_midnight(): void {
		$this->render( 'month' );

		$midnight = current_datetime()->setTime( 0, 0 )->modify( '+1 day' )->getTimestamp();
		$this->assertSame( $midnight, (int) get_option( '_transient_timeout_' . $this->only_entry() ) );
	}

	public function test_searches_are_not_stored(): void {
		$_GET['feriae_s'] = 'pottery';
		$this->render( 'list' );

		$this->assertSame( array(), $this->entries() );
	}

	public function test_other_query_args_share_one_entry(): void {
		foreach ( array( '1', '2', '3' ) as $n ) {
			$this->request( '/calendar/', array( 'utm_x' => $n ) );
			$html = $this->render( 'month' );
			$this->assertStringContainsString( "/calendar/?utm_x={$n}&#038;feriae_month=", $html, 'Links keep the request\'s own args.' );
		}
		$this->only_entry();

		$this->request( '/elsewhere/', array( 'lang' => 'fr' ) );
		$html = $this->render( 'month' );
		$this->only_entry();
		$this->assertStringContainsString( 'href="/elsewhere/?lang=fr&#038;feriae_month=', $html, 'A stored calendar gets this request\'s address.' );
		$this->assertStringNotContainsString( 'utm_x', $html );
		$this->assertStringNotContainsString( '__feriae_calendar_base__', $html );
	}

	public function test_calendar_args_are_keyed_on_what_they_mean(): void {
		$variants = array(
			array( 'feriae_month' => 'junk' ),
			array( 'feriae_month' => 'nope', 'feriae_page' => '1' ),
			array( 'feriae_month' => 'x', 'feriae_page' => '01', 'feriae_cat' => 'no-such-category', 'feriae_dow' => '0,1,2,3,4,5,6' ),
		);
		foreach ( $variants as $args ) {
			$this->request( '/calendar/', $args );
			$html = $this->render( 'month' );
			$this->assertStringNotContainsString( 'junk', $html );
		}
		$this->only_entry();
	}

	public function test_list_pages_past_the_end_are_not_stored(): void {
		$this->request( '/calendar/', array( 'feriae_page' => '999' ) );
		$this->render( 'list' );
		$this->request( '/calendar/', array( 'feriae_page' => '7' ) );
		$this->render( 'month' );

		$this->assertSame( array(), $this->entries() );
	}

	public function test_bumps_during_an_import_are_saved_once_the_request_ends(): void {
		Repository::bump_cache(); // Saved now, or held back if one was saved within the second.
		$before = Repository::last_changed();
		Repository::bump_cache(); // Within a second of the last one: held back.
		$after = Repository::last_changed();
		$this->new_request();

		$this->assertNotSame( $before, $after );
		$this->assertSame( $after, Repository::last_changed(), 'The last version reaches later requests.' );
	}

	/**
	 * @return string[] Transient names of stored calendars.
	 */
	private function entries(): array {
		global $wpdb;
		return array_map(
			static fn( string $name ) => substr( $name, strlen( '_transient_' ) ),
			$wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_feriae\\_cal\\_%'" ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
	}

	private function only_entry(): string {
		$entries = $this->entries();
		$this->assertCount( 1, $entries );
		return $entries[0];
	}
}
