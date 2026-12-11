<?php
/**
 * One source for what calendar apps get and what the popup shows.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Content\CalendarEntry;
use Feriae\Frontend\CalendarView;
use Feriae\Modules\ICal\Writer;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class CalendarEntryTest extends TestCase {

	private function occurrence( int $event ) {
		return feriae()->occurrences()->on_date( $event, '2030-05-12' );
	}

	private function make_event( array $meta = array(), array $post = array() ): int {
		$venue     = self::factory()->post->create( array( 'post_type' => 'feriae_venue', 'post_title' => 'Hall', 'post_status' => 'publish' ) );
		$organizer = self::factory()->post->create( array( 'post_type' => 'feriae_organizer', 'post_title' => 'Pat Lee', 'post_status' => 'publish' ) );
		update_post_meta( $venue, '_feriae_city', 'Vancouver' );
		update_post_meta( $organizer, '_feriae_email', 'pat@example.org' );
		return $this->event(
			$meta + array(
				'_feriae_start'         => '2030-05-12 10:00:00',
				'_feriae_end'           => '2030-05-12 11:00:00',
				'_feriae_venue_id'      => $venue,
				'_feriae_organizer_ids' => array( $organizer ),
			),
			$post + array(
				'post_title'   => 'Talk',
				'post_excerpt' => 'A short summary.',
				'post_content' => "<!-- wp:paragraph -->\n<p>First paragraph.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:list -->\n<ul><li>One</li><li>Two</li></ul>\n<!-- /wp:list -->",
			)
		);
	}

	public function test_short_summary_by_default_full_details_when_chosen(): void {
		$event = $this->make_event();
		$this->assertSame( 'A short summary.', CalendarEntry::for( $this->occurrence( $event ) )['description'] );

		update_post_meta( $event, CalendarEntry::META_KEY, CalendarEntry::FULL );
		$description = CalendarEntry::for( $this->occurrence( $event ) )['description'];
		$this->assertStringContainsString( 'First paragraph.', $description );
		$this->assertMatchesRegularExpression( "/First paragraph\.\n+• One\n• Two/", $description, 'Paragraphs and list items keep their lines.' );
		$this->assertStringNotContainsString( '<', $description );

		wp_update_post(
			array(
				'ID'           => $event,
				'post_content' => '<p>Please <a href="https://example.org/register?a=1&amp;b=2">click here</a> to register, or write to <a href="mailto:info@example.org">info@example.org</a>.</p>',
			)
		);
		$this->assertSame(
			'Please click here (https://example.org/register?a=1&b=2) to register, or write to info@example.org.',
			CalendarEntry::for( $this->occurrence( $event ) )['description'],
			'Link addresses survive as text.'
		);
	}

	public function test_feed_and_popup_say_the_same(): void {
		$event = $this->make_event( array( CalendarEntry::META_KEY => CalendarEntry::FULL ) );
		update_option(
			Settings::OPTION,
			array(
				'register_event_type' => true,
				'popup'               => array(
					'elements' => array(
						array( 'key' => 'excerpt', 'show' => true ),
						array( 'key' => 'venue', 'show' => true ),
						array( 'key' => 'address', 'show' => true ),
						array( 'key' => 'organizers', 'show' => true ),
					),
				),
			)
		);
		$occurrence = $this->occurrence( $event );
		$popup      = CalendarView::popup_data( $occurrence );
		$ics        = str_replace( "\r\n ", '', Writer::calendar( array( $occurrence ) ) ); // Unfold.

		$this->assertStringContainsString( 'SUMMARY:' . $popup['title'], $ics );
		$this->assertStringContainsString( 'DESCRIPTION:' . Writer::text( $popup['excerpt'] ), $ics, 'Same description, full details included.' );
		$this->assertStringNotContainsString( 'Register:', $ics, 'No sign-up links: nothing added.' );
		$this->assertStringContainsString( 'LOCATION:' . Writer::text( $popup['venue'] . ', ' . $popup['address'] ), $ics );
		$this->assertStringContainsString( 'ORGANIZER;CN="Pat Lee":mailto:pat@example.org', $ics );
		$this->assertSame( 'Pat Lee (pat@example.org)', $popup['organizers'] );
		$this->assertStringContainsString( 'URL:' . $popup['url'], $ics );
	}

	public function test_organizer_name_cannot_break_the_feed_line(): void {
		// Entities survive kses in a title and decode to real line breaks.
		$organizer = self::factory()->post->create( array( 'post_type' => 'feriae_organizer', 'post_title' => 'Pat&#13;&#10;X-INJECTED: Lee', 'post_status' => 'publish' ) );
		update_post_meta( $organizer, '_feriae_email', 'pat@example.org' );
		$event = $this->make_event( array( '_feriae_organizer_ids' => array( $organizer ) ) );

		$ics = Writer::calendar( array( $this->occurrence( $event ) ) );
		$this->assertDoesNotMatchRegularExpression( '/\r(?!\n)|(?<!\r)\n/', $ics, 'Only CRLF line endings.' );
		$lines = explode( "\r\n", str_replace( "\r\n ", '', $ics ) ); // Unfolded.
		$this->assertContains( 'ORGANIZER;CN="Pat X-INJECTED: Lee":mailto:pat@example.org', $lines, $ics );
		$this->assertSame( array(), preg_grep( '/^X-INJECTED/', $lines ) );

		$this->assertSame( '"a b c d"', Writer::param( "a\tb\x0Bc\x7F \"d\"" ) );
		$this->assertSame( '"Kids; families: all, welcome"', Writer::param( 'Kids; families: all, welcome' ), 'Quoted, so ; : and , are allowed.' );
		$this->assertSame( '"Tom & Jerry"', Writer::param( 'Tom &amp; Jerry' ) );
	}

	public function test_registration_rsvp_and_ticket_links_in_popup_and_feeds(): void {
		$event = $this->make_event(
			array(
				'_feriae_registration_url'   => 'https://zoom.example/register/1',
				'_feriae_registration_label' => 'Register on Zoom',
				'_feriae_rsvp'               => array( 'enabled' => true ),
			)
		);
		$this->rows( $event );
		update_post_meta( $event, \Feriae\Modules\Tickets\Module::META_KEY, array( array( 'key' => 'general', 'name' => 'General', 'price' => '10', 'capacity' => 50 ) ) );
		update_option( Settings::OPTION, array( 'register_event_type' => true ) ); // Default popup: links shown.

		$occurrence = $this->occurrence( $event );
		$page       = feriae_occurrence_url( $occurrence );
		$this->assertSame(
			array(
				array( 'label' => 'Register on Zoom', 'url' => 'https://zoom.example/register/1' ),
				array( 'label' => 'RSVP', 'url' => $page . '#rsvp' ),
				array( 'label' => 'Get tickets', 'url' => $page . '#tickets' ),
			),
			CalendarView::popup_data( $occurrence )['links']
		);

		$ics = str_replace( "\r\n ", '', Writer::calendar( array( $occurrence ) ) );
		$this->assertStringContainsString( Writer::text( "A short summary.\n\nRegister on Zoom: https://zoom.example/register/1\nRSVP: {$page}#rsvp\nGet tickets: {$page}#tickets" ), $ics, 'Feeds list the same links under the description.' );

		$google = \Feriae\Modules\ICal\Module::google_url( $occurrence, feriae_get_event( $event ) );
		parse_str( (string) wp_parse_url( $google, PHP_URL_QUERY ), $query );
		$this->assertStringContainsString( 'Register on Zoom: https://zoom.example/register/1', $query['details'] );

		update_post_meta( $event, '_feriae_status', 'cancelled' );
		$this->rows( $event );
		$this->assertSame( array(), CalendarEntry::for( $this->occurrence( $event ) )['links'], 'Cancelled: no sign-up links.' );
	}

	public function test_new_popup_elements_join_saved_settings_at_their_default_place(): void {
		$saved = array_map( static fn( $key ) => array( 'key' => $key, 'show' => true ), array( 'link', 'date', 'excerpt', 'ics' ) );
		$keys  = array_column( \Feriae\Frontend\Appearance::sanitize_popup( array( 'elements' => $saved ) )['elements'], 'key' );
		$this->assertSame( array_search( 'excerpt', $keys, true ) + 1, array_search( 'links', $keys, true ), 'Links follow the description, not the end of the list.' );
		$this->assertSame( 'link', $keys[0], 'Saved order kept.' );
	}

	public function test_google_link_carries_the_same_description_within_a_safe_length(): void {
		$long  = str_repeat( 'Word ', 600 );
		$event = $this->make_event( array( CalendarEntry::META_KEY => CalendarEntry::FULL ), array( 'post_content' => "<p>{$long}</p>" ) );
		$url   = \Feriae\Modules\ICal\Module::google_url( $this->occurrence( $event ), feriae_get_event( $event ) );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertLessThan( 1600, mb_strlen( $query['details'] ) );
		$this->assertStringEndsWith( feriae_occurrence_url( $this->occurrence( $event ) ), $query['details'], 'Cut short with a link to the rest.' );
		$this->assertSame( 'Hall, Vancouver', $query['location'] );
	}

	public function test_protected_event_sends_calendar_apps_only_what_the_popup_shows(): void {
		$event      = $this->make_event(
			array(
				'_feriae_cost' => '25',
				'_feriae_url'  => 'https://tickets.example.org/talk',
			),
			array( 'post_password' => 'secret' )
		);
		$occurrence = $this->occurrence( $event );
		$entry      = CalendarEntry::for( $occurrence );

		$this->assertStringContainsString( 'Talk', $entry['title'], 'Title stays.' );
		$this->assertSame( '', $entry['venue'] );
		$this->assertSame( '', $entry['address'] );
		$this->assertSame( '', $entry['location'] );
		$this->assertNull( $entry['geo'] );
		$this->assertSame( array(), $entry['organizers'] );
		$this->assertSame( feriae_occurrence_url( $occurrence ), $entry['url'], 'The event’s own page.' );

		$ics = str_replace( "\r\n ", '', Writer::calendar( array( $occurrence ) ) ); // Unfold.
		$this->assertStringContainsString( 'SUMMARY:' . Writer::text( $entry['title'] ), $ics );
		$this->assertStringContainsString( 'DTSTART:', $ics );
		$this->assertStringContainsString( 'URL:' . $entry['url'], $ics );
		foreach ( array( 'LOCATION', 'GEO', 'ORGANIZER', 'DESCRIPTION' ) as $property ) {
			$this->assertStringNotContainsString( "\r\n{$property}", $ics, "No {$property} for a protected event." );
		}
		foreach ( array( 'Hall', 'Vancouver', 'Pat Lee', 'pat@example.org', 'tickets.example.org' ) as $detail ) {
			$this->assertStringNotContainsString( $detail, $ics );
		}

		$google = \Feriae\Modules\ICal\Module::google_url( $occurrence, feriae_get_event( $event ) );
		parse_str( (string) wp_parse_url( $google, PHP_URL_QUERY ), $query );
		$this->assertSame( $entry['title'], $query['text'] );
		$this->assertSame( '', $query['location'] ?? '' );
		$this->assertSame( '', $query['details'] ?? '' );
		foreach ( array( 'Hall', 'Vancouver', 'Pat', 'tickets.example.org' ) as $detail ) {
			$this->assertStringNotContainsString( $detail, rawurldecode( $google ) );
		}
	}
}
