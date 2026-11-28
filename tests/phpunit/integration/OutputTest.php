<?php
/**
 * Rendered output: formatter, calendar views, event details, iCal, colours.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Content\PostTypes;
use Feriae\Frontend\CalendarView;
use Feriae\Frontend\CategoryColors;
use Feriae\Frontend\EventDetails;
use Feriae\Frontend\Formatter;
use Feriae\Modules\ICal\Writer;
use Feriae\Tests\TestCase;

final class OutputTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
		add_filter( 'feriae/calendar/cache', '__return_false' );
	}

	public function tear_down(): void {
		remove_filter( 'feriae/calendar/cache', '__return_false' );
		unset( $_GET['feriae_month'], $_GET['feriae_view'] );
		parent::tear_down();
	}

	private function occurrence( array $meta ) {
		$id = $this->event( $meta );
		return feriae()->occurrences()->for_event( $id );
	}

	/**
	 * @dataProvider ranges
	 */
	public function test_format_range( array $meta, string $expected ): void {
		$this->assertSame( $expected, Formatter::range( $this->occurrence( $meta ) ) );
	}

	public static function ranges(): array {
		return array(
			'same day'         => array(
				array(
					'_feriae_start' => '2030-11-03 19:00:00',
					'_feriae_end'   => '2030-11-03 21:30:00',
				),
				'November 3, 2030, 7:00 pm – 9:30 pm',
			),
			'multi-day'        => array(
				array(
					'_feriae_start' => '2030-11-03 19:00:00',
					'_feriae_end'   => '2030-11-04 01:00:00',
				),
				'November 3, 2030, 7:00 pm – November 4, 2030, 1:00 am',
			),
			'all day'          => array(
				array(
					'_feriae_start'   => '2030-11-03 00:00:00',
					'_feriae_all_day' => true,
				),
				'November 3, 2030',
			),
			'all day, 3 days'  => array(
				array(
					'_feriae_start'   => '2030-11-03 00:00:00',
					'_feriae_end'     => '2030-11-05 00:00:00',
					'_feriae_all_day' => true,
				),
				'November 3, 2030 – November 5, 2030',
			),
			'other timezone'   => array(
				array(
					'_feriae_start'    => '2030-11-03 19:00:00',
					'_feriae_end'      => '2030-11-03 20:00:00',
					'_feriae_timezone' => 'America/Toronto',
				),
				'November 3, 2030, 7:00 pm – 8:00 pm EST',
			),
		);
	}

	public function test_month_grid_places_multi_day_events_on_each_day(): void {
		$this->event(
			array(
				'_feriae_start'   => '2030-05-12 00:00:00',
				'_feriae_end'     => '2030-05-14 00:00:00',
				'_feriae_all_day' => true,
			),
			array( 'post_title' => 'Festival' )
		);
		$_GET['feriae_month'] = '2030-05';

		$html = ( new CalendarView( array( 'views' => array( 'month' ) ) ) )->render();

		$this->assertSame( 3, substr_count( $html, '>Festival<' ) );
		$this->assertStringContainsString( 'data-wp-router-region=', $html );
		$this->assertStringContainsString( 'May 2030', $html );
	}

	public function test_month_grid_draws_multi_day_events_as_bars_per_week(): void {
		update_option( 'start_of_week', 1 );
		// Sunday 12 to Tuesday 14 May 2030: the end of one Monday-first week and the start of the next.
		$this->event(
			array(
				'_feriae_start'   => '2030-05-12 00:00:00',
				'_feriae_end'     => '2030-05-14 23:59:59',
				'_feriae_all_day' => true,
			),
			array( 'post_title' => 'Festival' )
		);
		$this->event(
			array(
				'_feriae_start' => '2030-05-13 10:00:00',
				'_feriae_end'   => '2030-05-13 11:00:00',
			),
			array( 'post_title' => 'Talk' )
		);
		$_GET['feriae_month'] = '2030-05';

		$html = ( new CalendarView( array( 'views' => array( 'month' ) ) ) )->render();

		$this->assertMatchesRegularExpression( '/class="feriae-month__event is-all-day is-span continues"[^>]*style="[^"]*--feriae-span:1"/', $html, 'Sunday: a one-day segment that continues.' );
		$this->assertMatchesRegularExpression( '/class="feriae-month__event is-all-day is-span is-continued"[^>]*style="[^"]*--feriae-span:2"/', $html, 'Monday–Tuesday: the rest of the bar.' );
		$this->assertSame( 1, substr_count( $html, 'class="feriae-month__rest"' ), 'Tuesday keeps the bar\'s slot.' );

		// Monday: the bar first, then the one-day event below it.
		preg_match( '/<time datetime="2030-05-13">.*?<\/td>/s', $html, $monday );
		$this->assertLessThan( strpos( $monday[0], '>Talk<' ), strpos( $monday[0], '>Festival<' ) );
	}

	public function test_month_bars_keep_their_lane_and_count_what_is_hidden(): void {
		$day = static fn( string $start, string $end ) => new \Feriae\Occurrences\Occurrence( 0, 0, 0, new \DateTimeImmutable( $start ), new \DateTimeImmutable( $end ), true );
		$keys = array( '2030-05-13', '2030-05-14', '2030-05-15', '2030-05-16', '2030-05-17', '2030-05-18', '2030-05-19' );
		$long  = $day( '2030-05-13 00:00', '2030-05-16 23:59' );
		$short = $day( '2030-05-15 00:00', '2030-05-16 23:59' );
		$late  = $day( '2030-05-14 00:00', '2030-05-15 23:59' );
		$one   = array( $day( '2030-05-16 09:00', '2030-05-16 10:00' ), $day( '2030-05-16 11:00', '2030-05-16 12:00' ) );
		$days  = array(
			'2030-05-13' => array( $long ),
			'2030-05-14' => array( $long, $late ),
			'2030-05-15' => array( $long, $late, $short ),
			'2030-05-16' => array( $long, $short, ...$one ),
		);

		$cells = CalendarView::week_slots( $keys, $days, 3 );
		$kinds = static fn( int $d ) => array_column( $cells[ $d ]['slots'], 'kind' );

		$this->assertSame( array( 'span' ), $kinds( 0 ) );
		$this->assertSame( array( 'rest', 'span' ), $kinds( 1 ), 'Tuesday\'s bar goes below Monday\'s.' );
		$this->assertSame( array( 'rest', 'rest', 'span' ), $kinds( 2 ) );
		$this->assertSame( array( 'rest', 'spacer', 'rest' ), $kinds( 3 ), 'An empty lane keeps the third bar level.' );
		$this->assertSame( 2, $cells[3]['hidden'], 'Both one-day events are behind "+2 more".' );
	}

	public function test_month_navigation_is_clamped_and_nofollow(): void {
		$_GET['feriae_month'] = '2999-01';
		$html             = ( new CalendarView( array( 'views' => array( 'month' ) ) ) )->render();

		$limit = current_datetime()->modify( 'first day of this month' )->modify( '+5 years' );
		$this->assertStringContainsString( wp_date( 'F Y', $limit->getTimestamp() ), $html, 'Out-of-range months clamp.' );
		$this->assertStringNotContainsString( 'aria-label="Next month"', $html, 'No link past the range.' );
		$this->assertStringContainsString( 'aria-label="Previous month"', $html );
		preg_match_all( '/<a class="feriae-calendar__nav-link[^"]*" href="[^"]*" rel="([^"]*)"/', $html, $rels );
		$this->assertNotEmpty( $rels[1] );
		$this->assertSame( array( 'nofollow' ), array_values( array_unique( $rels[1] ) ) );
	}

	public function test_navigation_urls_are_noindexed(): void {
		$_GET['feriae_month'] = '2030-05';
		$robots           = apply_filters( 'wp_robots', array() );

		$this->assertTrue( $robots['noindex'] ?? false );
		$this->assertTrue( $robots['follow'] ?? false );
	}

	public function test_list_view_paginates(): void {
		for ( $i = 1; $i <= 5; $i++ ) {
			$day = current_datetime()->modify( "+{$i} days" )->format( 'Y-m-d' );
			$this->event(
				array(
					'_feriae_start' => "{$day} 10:00:00",
					'_feriae_end'   => "{$day} 11:00:00",
				)
			);
		}
		$html = ( new CalendarView(
			array(
				'views'   => array( 'list' ),
				'perPage' => 2,
			)
		) )->render();

		$this->assertSame( 2, substr_count( $html, '<article class="feriae-event-card' ) );
		$this->assertStringContainsString( 'Next events', $html );
		$this->assertStringContainsString( 'feriae_page=2', $html );
		$this->assertStringNotContainsString( 'Previous events', $html, 'No past events: nothing before.' );
	}

	public function test_list_pages_back_into_past_events_in_date_order(): void {
		foreach ( array( -30, -20, -10, 5, 6 ) as $offset ) {
			$day = current_datetime()->modify( "{$offset} days" )->format( 'Y-m-d' );
			$this->event(
				array(
					'_feriae_start' => "{$day} 10:00:00",
					'_feriae_end'   => "{$day} 11:00:00",
				),
				array( 'post_title' => "Day {$offset}" )
			);
		}
		$render = static fn() => ( new CalendarView(
			array(
				'views'   => array( 'list' ),
				'perPage' => 2,
			)
		) )->render();

		// Upcoming page 1 leads back into the past.
		$html = $render();
		$this->assertMatchesRegularExpression( '/href="[^"]*feriae_past=1[^"]*"[^>]*>‹ Previous events/', $html );

		// Past page 1: the two most recent past events, oldest first; on to older, or back to upcoming.
		$_GET['feriae_past'] = '1';
		$html                = $render();
		$this->assertLessThan( strpos( $html, '>Day -10<' ), strpos( $html, '>Day -20<' ) );
		$this->assertStringNotContainsString( '>Day -30<', $html );
		$this->assertMatchesRegularExpression( '/href="[^"]*feriae_page=2[^"]*"[^>]*>‹ Previous events/', $html );
		$this->assertMatchesRegularExpression( '/href="(?![^"]*feriae_past)[^"]*"[^>]*>Next events ›/', $html );

		// Past page 2: the oldest; nothing before it.
		$_GET['feriae_page'] = '2';
		$html                = $render();
		$this->assertStringContainsString( '>Day -30<', $html );
		$this->assertStringNotContainsString( 'Previous events', $html );
		unset( $_GET['feriae_past'], $_GET['feriae_page'] );
	}

	public function test_event_details_rows_and_extension_filters(): void {
		$venue = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::VENUE,
				'post_title' => 'Main Branch',
				'meta_input' => array(
					'_feriae_address' => '100 Example St',
					'_feriae_city'    => 'Vancouver',
				),
			)
		);
		$id    = $this->event(
			array(
				'_feriae_start'    => '2030-05-05 10:00:00',
				'_feriae_end'      => '2030-05-05 11:00:00',
				'_feriae_venue_id' => $venue,
				'_feriae_cost'     => '0',
			)
		);
		$add   = static function ( array $sections ): array {
			$sections['rsvp'] = '<form class="rsvp-test"></form>';
			return $sections;
		};
		add_filter( 'feriae/event_details/sections', $add );

		$html = EventDetails::render( $id );
		remove_filter( 'feriae/event_details/sections', $add );

		$this->assertStringContainsString( 'Main Branch', $html );
		$this->assertStringContainsString( '100 Example St, Vancouver', $html );
		$this->assertStringContainsString( '<dd>Free</dd>', $html );
		$this->assertStringContainsString( 'class="rsvp-test"', $html, 'Modules can add sections.' );
		$this->assertStringContainsString( 'Download .ics', $html, 'iCal module adds links.' );
	}

	public function test_existing_post_without_date_is_untouched(): void {
		$this->settings( array( 'event_post_types' => array( 'post' ) ) );
		$id = $this->event(
			array(),
			array(
				'post_type'    => 'post',
				'post_content' => 'Hello',
			)
		);
		$this->go_to( get_permalink( $id ) );
		the_post();

		$this->assertSame( '', EventDetails::render( $id ) );
		$this->assertStringNotContainsString( 'feriae-details', apply_filters( 'the_content', 'Hello' ) );
	}

	public function test_ical_document_is_valid(): void {
		$id   = $this->event(
			array(
				'_feriae_start' => '2030-05-05 10:00:00',
				'_feriae_end'   => '2030-05-05 11:00:00',
			),
			array( 'post_title' => 'Read, Write; Repeat' )
		);
		$all  = $this->event(
			array(
				'_feriae_start'   => '2030-05-06 00:00:00',
				'_feriae_all_day' => true,
			)
		);
		$body = Writer::calendar( feriae()->occurrences()->query( array( 'per_page' => -1 ) )['items'] );

		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $body );
		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $body );
		$this->assertSame( 2, substr_count( $body, 'BEGIN:VEVENT' ) );
		$this->assertStringContainsString( 'DTSTART:20300505T170000Z', $body, 'Timed events in UTC.' );
		$this->assertStringContainsString( 'DTSTART;VALUE=DATE:20300506', $body, 'All-day events as dates.' );
		$this->assertStringContainsString( 'DTEND;VALUE=DATE:20300507', $body, 'All-day DTEND is exclusive.' );
		$this->assertStringContainsString( 'SUMMARY:Read\, Write\; Repeat', $body, 'TEXT escaping.' );
		$this->assertStringContainsString( "UID:{$id}-0@", $body );
		$this->assertStringContainsString( "UID:{$all}-0@", $body );
	}

	public function test_ical_lines_fold_at_75_octets_without_splitting_utf8(): void {
		$line   = 'DESCRIPTION:' . str_repeat( 'é', 60 );
		$folded = Writer::fold( $line );

		foreach ( explode( "\r\n", $folded ) as $part ) {
			$this->assertLessThanOrEqual( 75, strlen( $part ) );
			$this->assertTrue( mb_check_encoding( $part, 'UTF-8' ) );
		}
		$this->assertSame( $line, str_replace( "\r\n ", '', $folded ) );
	}

	/**
	 * @dataProvider colors
	 */
	public function test_category_colour_fill_and_text( string $color, string $fill, string $text ): void {
		$this->assertSame( $fill, CategoryColors::fill( $color ) );
		$this->assertSame( $text, CategoryColors::contrast( $fill ) );
	}

	public static function colors(): array {
		return array(
			'amber keeps black text'         => array( '#f59e0b', '#f59e0b', '#000000' ),
			'purple keeps white text'        => array( '#7c3aed', '#7c3aed', '#ffffff' ),
			'white'                          => array( '#fff', '#ffffff', '#000000' ),
			'navy'                           => array( '#1e3a8a', '#1e3a8a', '#ffffff' ),
			'mid green darkens for white'    => array( '#059669', '#05875f', '#ffffff' ),
			'mid grey darkens for white'     => array( '#808080', '#737373', '#ffffff' ),
		);
	}

	public function test_every_category_fill_meets_aa_for_its_text(): void {
		$luminance = static function ( string $hex ): float {
			$channel = static function ( string $pair ): float {
				$c = hexdec( $pair ) / 255;
				return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
			};
			$hex = ltrim( $hex, '#' );
			return 0.2126 * $channel( substr( $hex, 0, 2 ) ) + 0.7152 * $channel( substr( $hex, 2, 2 ) ) + 0.0722 * $channel( substr( $hex, 4, 2 ) );
		};
		for ( $i = 0; $i < 4096; $i += 7 ) {
			$color = sprintf( '#%x%x%x', $i >> 8, ( $i >> 4 ) & 15, $i & 15 );
			$fill  = CategoryColors::fill( $color );
			$a     = $luminance( $fill );
			$b     = $luminance( CategoryColors::contrast( $fill ) );
			$this->assertGreaterThanOrEqual( 4.5, ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 ), $color );
		}
	}

	public function test_event_details_show_coloured_category_badges(): void {
		$music = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY, 'name' => 'Music' ) );
		$plain = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY, 'name' => 'Talks' ) );
		update_term_meta( $music, CategoryColors::META_KEY, '#7c3aed' );
		$id = $this->event( array( '_feriae_start' => '2030-05-05 10:00:00' ) );
		wp_set_object_terms( $id, array( $music, $plain ), PostTypes::CATEGORY );

		$html = EventDetails::render( $id );

		$this->assertStringContainsString( '<dt>Categories</dt>', $html );
		$this->assertMatchesRegularExpression( '/<a class="feriae-badge has-color" href="[^"]+" style="--feriae-event-bg:#7c3aed;--feriae-event-fg:#ffffff;?">Music<\/a>/', $html );
		$this->assertMatchesRegularExpression( '/<a class="feriae-badge" href="[^"]+">Talks<\/a>/', $html );
	}

	public function test_category_colour_style_on_events(): void {
		$term = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY ) );
		update_term_meta( $term, CategoryColors::META_KEY, '#7c3aed' );
		$id = $this->event( array( '_feriae_start' => '2030-05-05 10:00:00' ) );
		wp_set_object_terms( $id, array( $term ), PostTypes::CATEGORY );

		$this->assertSame( '--feriae-event-bg:#7c3aed;--feriae-event-fg:#ffffff;', CategoryColors::style_for( $id ) );
	}
}
