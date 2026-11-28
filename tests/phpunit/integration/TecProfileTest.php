<?php
/**
 * The TEC importer adapts to the TEC it finds: TEC alone, TEC Pro, and TEC
 * before 6 (no custom tables).
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Import\Tec;
use Feriae\Tests\TestCase;

final class TecProfileTest extends TestCase {

	private const TABLES = array( 'tec_events', 'tec_occurrences', 'tec_series_relationships' );

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		register_post_type( 'tribe_events', array( 'public' => true ) );
		register_post_type( 'tribe_venue', array( 'public' => true ) );
		register_post_type( 'tribe_organizer', array( 'public' => true ) );
		delete_option( 'tribe_events_calendar_options' );
	}

	public function tear_down(): void {
		$this->drop();
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		foreach ( self::TABLES as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB
		}
	}

	/** TEC 6's tables; with $pro, the Pro column and table. */
	private function tec6( bool $pro ): void {
		global $wpdb;
		$p = $wpdb->prefix;
		// phpcs:disable WordPress.DB
		$wpdb->query( "CREATE TABLE {$p}tec_events (event_id bigint, post_id bigint" . ( $pro ? ', rset longtext' : '' ) . ')' );
		$wpdb->query( "CREATE TABLE {$p}tec_occurrences (occurrence_id bigint, post_id bigint, start_date datetime, start_date_utc datetime)" );
		if ( $pro ) {
			$wpdb->query( "CREATE TABLE {$p}tec_series_relationships (event_post_id bigint, series_post_id bigint)" );
		}
		// phpcs:enable
	}

	private function tec_event( string $start, string $end, array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'   => 'tribe_events',
				'post_status' => 'publish',
				'meta_input'  => array(
					'_EventStartDate' => $start,
					'_EventEndDate'   => $end,
				),
			)
		);
	}

	public function test_tec_alone_has_no_pro_tables_and_imports(): void {
		global $wpdb;
		$this->tec6( false );
		$day   = current_datetime()->modify( '+5 days' )->format( 'Y-m-d' );
		$event = $this->tec_event( "{$day} 10:00:00", "{$day} 11:00:00" );
		$wpdb->insert( $wpdb->prefix . 'tec_events', array( 'event_id' => 1, 'post_id' => $event ) );
		$wpdb->insert( $wpdb->prefix . 'tec_occurrences', array( 'occurrence_id' => 1, 'post_id' => $event, 'start_date' => "{$day} 10:00:00", 'start_date_utc' => "{$day} 17:00:00" ) );

		$profile = Tec::profile();
		$this->assertSame( 'The Events Calendar', $profile['edition'] );
		$this->assertFalse( $profile['rset'] );
		$this->assertFalse( $profile['series_table'] );
		$this->assertArrayNotHasKey( 'repeating events', ( new Tec() )->preview(), 'Nothing about repeats on a site without them.' );

		$wpdb->suppress_errors( false );
		$report = ( new Tec() )->run();
		$this->assertSame( '', $wpdb->last_error, 'No query on a table or column TEC alone lacks.' );
		$this->assertSame( 'feriae_event', get_post_type( $event ) );
		$this->assertSame( "{$day} 10:00:00", get_post_meta( $event, '_feriae_start', true ) );
		$this->assertStringStartsWith( 'The Events Calendar', $report['source']['plugin'] );
		$this->assertStringNotContainsString( 'Pro', $report['source']['plugin'] );
		$this->assertNotContains( 'tickets', $report['source']['has data for'] );
		$this->assertArrayNotHasKey( 'attendees imported', $report, 'No ticket steps without tickets.' );
		$this->assertSame( 0, $report['verify']['dates']['missing in Feriae'] );
	}

	public function test_undo_puts_settings_back(): void {
		$this->tec6( false );
		$this->tec_event( '2030-05-12 10:00:00', '2030-05-12 11:00:00' );
		update_option( 'tribe_events_calendar_options', array( 'singleEventSlug' => 'event', 'viewOption' => 'list' ) );
		$this->settings( array( 'single_slug' => '', 'default_view' => 'month' ) );
		$before = get_option( \Feriae\Settings::OPTION );

		\Feriae\Import\ImportAdmin::import( 'tec', false );
		$this->assertSame( 'event', feriae()->settings()->get( 'single_slug' ), 'The import takes TEC\'s settings…' );

		$undo = \Feriae\Import\ImportAdmin::undo( 'tec' );
		$this->assertSame( 1, $undo['rolled_back']['settings restored'] );
		$this->assertSame( $before, get_option( \Feriae\Settings::OPTION ), '…and the undo gives back the site\'s.' );
	}

	public function test_pro_is_recognised_by_its_data(): void {
		$this->tec6( true );
		$this->assertSame( 'The Events Calendar Pro', Tec::profile()['edition'] );
		$this->assertSame( 'The Events Calendar Pro', Tec::label() );
	}

	public function test_before_tec_6_dates_come_from_post_meta_and_child_dates_join_the_parent(): void {
		$day    = static fn( int $n ) => current_datetime()->modify( "+{$n} days" )->format( 'Y-m-d' );
		$parent = $this->tec_event( $day( 3 ) . ' 18:00:00', $day( 3 ) . ' 20:00:00', array( 'post_title' => 'Weekly class' ) );
		$child1 = $this->tec_event( $day( 10 ) . ' 18:00:00', $day( 10 ) . ' 20:00:00', array( 'post_parent' => $parent ) );
		$this->tec_event( $day( 17 ) . ' 18:00:00', $day( 17 ) . ' 20:00:00', array( 'post_parent' => $parent ) );

		$profile = Tec::profile();
		$this->assertFalse( $profile['custom_tables'] );
		$this->assertTrue( $profile['features']['repeating events'] );
		$this->assertSame( 'The Events Calendar Pro', $profile['edition'], 'Per-date posts were a Pro feature.' );
		$this->assertTrue( Tec::detected() );

		$report = ( new Tec() )->run();
		$this->assertArrayNotHasKey( 'error', $report );
		$this->assertSame( 'feriae_event', get_post_type( $parent ) );
		$this->assertSame( 'tribe_events', get_post_type( $child1 ), 'Per-date posts are not separate events.' );
		$this->assertSame(
			array( $day( 10 ) . ' 18:00:00', $day( 17 ) . ' 18:00:00' ),
			get_post_meta( $parent, '_feriae_recurrence', true )['rdates'],
			'Their dates are the event\'s extra dates.'
		);
		$this->assertSame( 0, $report['verify']['dates']['missing in Feriae'] );
		$this->assertSame( 'post meta (TEC before 6)', $report['source']['dates kept in'] );
	}
}
