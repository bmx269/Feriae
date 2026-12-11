<?php
/**
 * Calendar filters: settings, the new filters, and what the bar shows.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Content\PostTypes;
use Feriae\Frontend\CalendarView;
use Feriae\Frontend\Filters;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class FiltersTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		add_filter( 'feriae/calendar/cache', '__return_false' );
	}

	public function tear_down(): void {
		remove_filter( 'feriae/calendar/cache', '__return_false' );
		foreach ( array_keys( $_GET ) as $key ) {
			if ( str_starts_with( $key, 'feriae_' ) ) {
				unset( $_GET[ $key ] );
			}
		}
		parent::tear_down();
	}

	private function dated( string $title, string $offset, array $meta = array() ): int {
		$day = current_datetime()->modify( $offset )->format( 'Y-m-d' );
		$id  = $this->event(
			$meta + array(
				'_feriae_start' => "{$day} 10:00:00",
				'_feriae_end'   => "{$day} 11:00:00",
			),
			array( 'post_title' => $title )
		);
		$this->rows( $id );
		return $id;
	}

	private function venue( string $name ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_title'  => $name,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	private function render( array $attributes = array() ): string {
		return ( new CalendarView( $attributes + array( 'views' => array( 'month', 'list' ), 'showFilters' => true ) ) )->render();
	}

	/**
	 * A full list, as the settings send it: these shown, in this order,
	 * then every other filter hidden.
	 *
	 * @param array<string, array<string, string>> $shown Key => overrides.
	 */
	private function items( array $shown ): array {
		$items = array();
		foreach ( $shown as $key => $overrides ) {
			$items[] = array( 'key' => $key, 'show' => true ) + $overrides;
		}
		foreach ( array_keys( Filters::catalog() ) as $key ) {
			if ( ! isset( $shown[ $key ] ) ) {
				$items[] = array( 'key' => $key, 'show' => false );
			}
		}
		return $items;
	}

	public function test_old_switches_become_items_and_stay_in_step(): void {
		update_option(
			Settings::OPTION,
			array( 'filters' => array( 'category' => false, 'search' => true, 'weekdays' => true ) )
		);
		$shown = array_column( Filters::site_items(), 'show', 'key' );
		$this->assertFalse( $shown['category'], 'A switched-off filter stays off.' );
		$this->assertTrue( $shown['search'] );
		$this->assertFalse( $shown['venue'], 'New filters start off.' );

		$saved = \Feriae\Frontend\Appearance::sanitize_filters( array( 'items' => $this->items( array( 'venue' => array(), 'search' => array() ) ) ) );
		$this->assertSame( array( 'venue', 'search' ), array_slice( array_column( $saved['items'], 'key' ), 0, 2 ), 'Kept in the owner’s order.' );
		$this->assertFalse( $saved['category'], 'The old switches follow the items.' );
		$this->assertTrue( $saved['search'] );
	}

	public function test_unknown_keys_and_displays_are_dropped(): void {
		$items = Filters::sanitize_items(
			array(
				array( 'key' => 'nope', 'show' => true ),
				array( 'key' => 'category', 'show' => true, 'display' => 'toggle', 'place' => 'sideways', 'label' => '<b>Type</b>' ),
			)
		);
		$this->assertNotContains( 'nope', array_column( $items, 'key' ) );
		$this->assertSame( array( 'key' => 'category', 'show' => true, 'label' => 'Type', 'display' => 'dropdown', 'place' => 'bar' ), $items[0] );
	}

	public function test_show_sent_as_a_string_keeps_its_meaning(): void {
		// The editor preview sends attributes in the URL, so booleans arrive as strings.
		$items = Filters::sanitize_items(
			array(
				array( 'key' => 'date', 'show' => 'false' ),
				array( 'key' => 'free', 'show' => '0' ),
				array( 'key' => 'search', 'show' => 'true' ),
			)
		);
		$shown = array_column( $items, 'show', 'key' );
		$this->assertFalse( $shown['date'] );
		$this->assertFalse( $shown['free'] );
		$this->assertTrue( $shown['search'] );
	}

	public function test_a_block_can_have_its_own_filters(): void {
		$this->venue( 'Central' );
		$this->venue( 'East' );
		$html = $this->render( array( 'filterItems' => $this->items( array( 'venue' => array( 'display' => 'buttons', 'label' => 'Branch' ) ) ) ) );
		$this->assertStringContainsString( '<legend>Branch</legend>', $html );
		$this->assertStringContainsString( 'feriae-calendar__choices is-buttons', $html );
		$this->assertStringNotContainsString( 'name="feriae_s"', $html, 'Only the block’s own filters.' );
	}

	public function test_venue_filter_matches_any_chosen_venue(): void {
		$central = $this->venue( 'Central' );
		$east    = $this->venue( 'East' );
		$west    = $this->venue( 'West' );
		$this->dated( 'At Central', '+2 days', array( '_feriae_venue_id' => $central ) );
		$this->dated( 'At East', '+3 days', array( '_feriae_venue_id' => $east ) );
		$this->dated( 'At West', '+4 days', array( '_feriae_venue_id' => $west ) );

		$_GET['feriae_view']  = 'list';
		$_GET['feriae_venue'] = array( (string) $central, (string) $east );
		$html                 = $this->render( array( 'filterItems' => $this->items( array( 'venue' => array( 'display' => 'checkbox' ) ) ) ) );
		$this->assertStringContainsString( 'At Central', $html );
		$this->assertStringContainsString( 'At East', $html );
		$this->assertStringNotContainsString( 'At West', $html );
		$this->assertStringContainsString( '2 events match', $html );
	}

	public function test_free_filter(): void {
		$this->dated( 'Zero cost', '+2 days', array( '_feriae_cost' => '0' ) );
		$this->dated( 'Says free', '+2 days', array( '_feriae_cost' => 'Free' ) );
		$this->dated( 'Paid', '+2 days', array( '_feriae_cost' => '10' ) );
		$this->dated( 'No cost given', '+2 days' );

		$titles = array_map( static fn( $o ) => get_the_title( $o->event_id ), feriae_get_occurrences( array( 'free' => true, 'per_page' => -1 ) )['items'] );
		$this->assertEqualsCanonicalizing( array( 'Zero cost', 'Says free' ), $titles );
	}

	public function test_date_shortcut_shows_its_dates_as_a_list(): void {
		$today = current_datetime()->format( 'Y-m-d' );
		$this->dated( 'Today thing', '+0 days', array( '_feriae_start' => "{$today} 00:00:00", '_feriae_end' => "{$today} 23:59:00" ) );
		$this->dated( 'Later thing', '+12 days' );

		$_GET['feriae_when'] = 'today';
		$html                = $this->render( array( 'filterItems' => $this->items( array( 'date' => array() ) ) ) );
		$this->assertStringContainsString( 'feriae-calendar--list', $html, 'Switches to the list.' );
		$this->assertStringContainsString( '>Today</', $html );
		$this->assertStringContainsString( 'Today thing', $html );
		$this->assertStringNotContainsString( 'Later thing', $html );
		$this->assertStringContainsString( 'name="feriae_when" value="today" checked', str_replace( "checked='checked'", 'checked', $html ) );
	}

	public function test_date_ranges(): void {
		foreach ( Filters::DATES as $when ) {
			list( $from, $to ) = Filters::date_range( $when );
			$this->assertLessThanOrEqual( $to, $from, $when );
			$this->assertGreaterThanOrEqual( current_datetime()->format( 'Y-m-d' ), $from, "{$when} never starts in the past." );
		}
		$this->assertNull( Filters::date_range( 'someday' ) );
	}

	public function test_meta_conditions_match_plain_and_serialized_values(): void {
		$room_a = $this->dated( 'Room A', '+2 days', array( 'room' => 'a' ) );
		$both   = $this->dated( 'Rooms A and B', '+2 days', array( 'room' => array( 'a', 'b' ) ) );
		$this->dated( 'Room C', '+2 days', array( 'room' => 'c' ) );

		$ids = static fn( array $meta ) => array_map( static fn( $o ) => $o->event_id, feriae_get_occurrences( array( 'meta' => array( $meta ), 'per_page' => -1 ) )['items'] );
		$this->assertSame( array( $room_a ), $ids( array( 'key' => 'room', 'values' => array( 'a' ) ) ) );
		$this->assertEqualsCanonicalizing( array( $room_a, $both ), $ids( array( 'key' => 'room', 'values' => array( 'a' ), 'multiple' => true ) ) );
	}

	public function test_a_filter_with_one_choice_is_not_shown(): void {
		$this->venue( 'Only one' );
		$html = $this->render( array( 'filterItems' => $this->items( array( 'venue' => array(), 'search' => array() ) ) ) );
		$this->assertStringNotContainsString( 'name="feriae_venue"', $html );
		$this->assertStringContainsString( 'name="feriae_s"', $html );
	}

	public function test_chips_remove_one_value_and_keep_the_rest(): void {
		$central = $this->venue( 'Central' );
		$east    = $this->venue( 'East' );
		$_GET['feriae_venue'] = array( (string) $central, (string) $east );
		$_GET['feriae_s']     = 'jazz';
		$html                 = $this->render( array( 'filterItems' => $this->items( array( 'venue' => array( 'display' => 'checkbox' ), 'search' => array() ) ) ) );

		$this->assertMatchesRegularExpression( '/href="[^"]*feriae_venue=' . $east . '[^"]*"[^>]*><span class="feriae-visually-hidden">Remove filter: <\/span>Central/', $html, 'Removing Central keeps East.' );
		$this->assertStringContainsString( 'Remove filter: </span>“jazz”', $html );
		$this->assertStringContainsString( 'Filters (2)', $html, 'The phone button counts filters in use.' );
	}
}
