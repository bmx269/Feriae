<?php
/**
 * Hardening of content paths: copied dates, the create-event ability, saved
 * question sets, calendar imports, and date bounds.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Feriae\Attendance\FieldSets;
use Feriae\Content\Event;
use Feriae\Content\Meta;
use Feriae\Content\PostTypes;
use Feriae\Modules\Feeds\Feed;
use Feriae\Modules\Feeds\Fetcher;
use Feriae\Modules\Feeds\Importer;
use Feriae\Modules\Feeds\Parser;
use Feriae\Modules\Recurrence\Recurrence;
use Feriae\Modules\Recurrence\Series;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class ContentHardeningTest extends TestCase {

	private string $body = '';

	/** @var array<string, string|string[]> */
	private array $headers = array();

	public function set_up(): void {
		parent::set_up();
		add_filter( 'pre_http_request', array( $this, 'respond' ), 10, 3 );
		// No DNS in tests: feed hosts resolve to a documentation address.
		add_filter( 'feriae/feeds/host_address', array( $this, 'public_address' ) );
	}

	public function public_address(): string {
		return '203.0.113.10';
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'respond' ) );
		remove_filter( 'feriae/feeds/host_address', array( $this, 'public_address' ) );
		remove_shortcode( 'feriae_test_probe' );
		parent::tear_down();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function respond(): array {
		return array(
			'headers'  => $this->headers,
			'body'     => $this->body,
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private static function day( int $offset, string $format = 'Ymd' ): string {
		return ( new DateTimeImmutable( "today +{$offset} days", new DateTimeZone( 'America/Toronto' ) ) )->format( $format );
	}

	/**
	 * @param string[] $events VEVENT bodies.
	 */
	private static function calendar( array $events ): string {
		$lines = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test//EN', 'X-WR-TIMEZONE:America/Toronto' );
		foreach ( $events as $event ) {
			$lines[] = "BEGIN:VEVENT\r\n" . trim( $event ) . "\r\nEND:VEVENT";
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", $lines ) . "\r\n";
	}

	private static function vevent( string $uid, string $summary, string $location = '', int $day = 10 ): string {
		$date = self::day( $day );
		return "UID:{$uid}\r\nDTSTART;TZID=America/Toronto:{$date}T190000\r\nDTEND;TZID=America/Toronto:{$date}T200000\r\nSUMMARY:{$summary}" . ( '' !== $location ? "\r\nLOCATION:{$location}" : '' );
	}

	private function repeating_event( array $post = array() ): int {
		$day = current_datetime()->modify( '+1 days' )->format( 'Y-m-d' );
		return $this->event(
			array(
				'_feriae_start'      => "{$day} 19:00:00",
				'_feriae_end'        => "{$day} 21:00:00",
				Recurrence::META_KEY => array_merge( Recurrence::empty_meta(), array( 'rrule' => 'FREQ=DAILY;COUNT=4' ) ),
			),
			$post
		);
	}

	private function detach_third( int $id ): int {
		$items = feriae_get_upcoming( 10, array( 'event_ids' => array( $id ) ) );
		$new   = Series::detach( Event::get( $id ), $items[2] );
		$this->assertIsInt( $new );
		return $new;
	}

	// Note 1: copied dates get only the status and author the person copying may set.

	public function test_copied_dates_keep_status_and_author_for_editors(): void {
		$owner = self::factory()->user->create( array( 'role' => 'editor' ) );
		$id    = $this->repeating_event( array( 'post_author' => $owner, 'post_password' => 'members' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$copy = get_post( $this->detach_third( $id ) );

		$this->assertSame( $owner, (int) $copy->post_author, 'An editor may leave the author as it was.' );
		$this->assertSame( 'publish', $copy->post_status );
		$this->assertSame( 'members', $copy->post_password, 'A date of a protected event stays protected.' );
	}

	public function test_copied_dates_are_authored_by_who_copies_without_edit_others(): void {
		$owner = self::factory()->user->create( array( 'role' => 'editor' ) );
		$id    = $this->repeating_event( array( 'post_author' => $owner ) );

		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$copy = get_post( $this->detach_third( $id ) );

		$this->assertSame( $author, (int) $copy->post_author );
		$this->assertSame( 'publish', $copy->post_status, 'Authors can publish.' );
	}

	public function test_copied_dates_are_pending_without_publish_posts(): void {
		$owner = self::factory()->user->create( array( 'role' => 'editor' ) );
		$id    = $this->repeating_event( array( 'post_author' => $owner ) );

		$user = self::factory()->user->create( array( 'role' => 'contributor' ) );
		get_userdata( $user )->add_cap( 'edit_others_posts' ); // Can edit the event, can't publish.
		wp_set_current_user( $user );
		$copy = get_post( $this->detach_third( $id ) );

		$this->assertSame( 'pending', $copy->post_status );
		$this->assertSame( $owner, (int) $copy->post_author, 'edit_others_posts lets the author stay.' );
	}

	// Note 2: feed bookkeeping stays with the event the feed made.

	public function test_copied_dates_do_not_carry_feed_bookkeeping(): void {
		$id = $this->repeating_event();
		update_post_meta( $id, Importer::FEED, 7 );
		update_post_meta( $id, Importer::UID, 'weekly@example.com' );
		update_post_meta( $id, Importer::HASH, 'abc' );
		update_post_meta( $id, Importer::SYNCED, '2030-01-01 00:00:00' );
		update_post_meta( $id, Importer::REMOVED, 1 );
		update_post_meta( $id, '_feriae_cost', '12' );

		$copy = $this->detach_third( $id );

		foreach ( Importer::META_KEYS as $key ) {
			$this->assertSame( array(), get_post_meta( $copy, $key ), $key );
		}
		$this->assertSame( '12', get_post_meta( $copy, '_feriae_cost', true ), 'Other meta is still copied.' );
		$this->assertSame( 'weekly@example.com', get_post_meta( $id, Importer::UID, true ) );
		$this->assertSame( array( $id ), Importer::event_ids( 7 ) );
	}

	// Note 3: the create-event ability only takes usable venues.

	public function test_create_event_ability_checks_the_venue(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$create = wp_get_ability( 'feriae/create-event' );
		$input  = array(
			'title' => 'With a venue',
			'start' => '2030-05-05 10:00',
		);

		$page    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$private = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'private',
				'post_author' => self::factory()->user->create( array( 'role' => 'editor' ) ),
			)
		);
		$trashed = self::factory()->post->create( array( 'post_type' => PostTypes::VENUE, 'post_status' => 'trash' ) );
		foreach ( array( 'missing' => 999999, 'not a venue' => $page, 'private' => $private, 'trashed' => $trashed ) as $case => $venue ) {
			$result = $create->execute( $input + array( 'venue_id' => $venue ) );
			$this->assertWPError( $result, $case );
			$this->assertSame( 'feriae_invalid_venue', $result->get_error_code(), $case );
		}

		$venue   = self::factory()->post->create( array( 'post_type' => PostTypes::VENUE ) );
		$created = $create->execute( $input + array( 'venue_id' => $venue ) );
		$this->assertIsArray( $created );
		$this->assertSame( $venue, (int) get_post_meta( $created['id'], '_feriae_venue_id', true ) );
	}

	// Note 4: saved question sets are bounded.

	public function test_question_sets_are_bounded(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$post = static function ( string $name, array $fields ): \WP_REST_Response {
			$request = new \WP_REST_Request( 'POST', '/feriae/v1/field-sets' );
			$request->set_body_params(
				array(
					'name'   => $name,
					'fields' => $fields,
				)
			);
			return rest_do_request( $request );
		};

		$this->assertSame(
			200,
			$post(
				str_repeat( 'n', 500 ),
				array(
					array(
						'type'    => 'select',
						'label'   => str_repeat( 'L', 5000 ),
						'help'    => str_repeat( 'h', 5000 ),
						'options' => array_map( static fn( $i ) => $i . str_repeat( 'o', 500 ), range( 1, 300 ) ),
					),
				)
			)->get_status()
		);
		$set = FieldSets::all()[0];
		$this->assertSame( FieldSets::MAX_NAME, mb_strlen( $set['name'] ) );
		$this->assertSame( 300, mb_strlen( $set['fields'][0]['label'] ) );
		$this->assertSame( 1000, mb_strlen( $set['fields'][0]['help'] ) );
		$this->assertCount( 100, $set['fields'][0]['options'] );
		$this->assertSame( 200, mb_strlen( $set['fields'][0]['options'][0] ) );

		// Total size.
		$big = array_fill(
			0,
			30,
			array(
				'type'    => 'radio',
				'label'   => str_repeat( 'x', 300 ),
				'options' => array_map( static fn( $i ) => $i . str_repeat( 'y', 190 ), range( 1, 100 ) ),
			)
		);
		$too_big = $post( 'Huge', $big );
		$this->assertSame( 400, $too_big->get_status() );
		$this->assertSame( 'feriae_field_sets_limit', $too_big->get_data()['code'] );
		$this->assertCount( 1, FieldSets::all() );

		// Number of sets.
		$small = array( array( 'type' => 'text', 'label' => 'Name' ) );
		update_option( FieldSets::OPTION, array_map( static fn( $i ) => array( 'name' => "Set {$i}", 'fields' => $small, 'author' => get_current_user_id() ), range( 1, FieldSets::MAX_SETS ) ), false );
		$this->assertSame( 400, $post( 'One more', $small )->get_status() );
		$this->assertSame( 200, $post( 'Set 5', $small )->get_status(), 'Replacing a set at the limit works.' );
	}

	// Note 5: imported descriptions can't run shortcodes or add blocks.

	public function test_imported_descriptions_run_no_shortcodes_or_blocks(): void {
		$ran = false;
		add_shortcode(
			'feriae_test_probe',
			static function () use ( &$ran ) {
				$ran = true;
				return 'PROBE';
			}
		);

		$html  = Importer::content( '<p>Hi [feriae_test_probe] there</p><!-- wp:html --><div>raw</div><!-- /wp:html --><!-- wp:shortcode -->[feriae_test_probe]<!-- /wp:shortcode -->' );
		$plain = Importer::content( "Plain [feriae_test_probe]\n\nMore [feriae_test_probe]text[/feriae_test_probe]" );

		foreach ( array( 'html' => $html, 'plain' => $plain ) as $case => $content ) {
			$this->assertStringNotContainsString( '[feriae_test_probe]', $content, $case );
			$this->assertStringNotContainsString( '<!-- wp:html', $content, $case );
			$this->assertStringNotContainsString( '<!-- wp:shortcode', $content, $case );
			$this->assertSame( array(), array_values( array_filter( wp_list_pluck( parse_blocks( $content ), 'blockName' ), static fn( $name ) => $name && 'core/paragraph' !== $name ) ), $case );
			$out = apply_filters( 'the_content', $content );
			$this->assertStringNotContainsString( 'PROBE', $out, $case );
			$this->assertStringContainsString( '[feriae_test_probe]', html_entity_decode( wp_strip_all_tags( $out ) ), $case . ': the text still reads the same.' );
		}
		$this->assertFalse( $ran );
		$this->assertStringContainsString( 'Hi', $html );
		$this->assertStringContainsString( '<!-- wp:paragraph -->', $plain, 'Our own paragraph blocks stay.' );
	}

	// Note 6: scheduled syncs re-check the feed's author.

	private function feed_owned_by( string $role ): Feed {
		$owner = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $owner );
		$feed = Feed::create( array( 'url' => 'https://calendar.example.com/team.ics' ) );
		$this->assertInstanceOf( Feed::class, $feed );
		$user = new \WP_User( $owner );
		$user->set_role( $role );
		wp_set_current_user( 0 ); // Cron.
		$this->body = self::calendar( array( self::vevent( 'talk@example.com', 'Talk', 'Central Library, 350 W Georgia St' ) ) );
		return $feed;
	}

	public function test_sync_fails_when_the_author_can_no_longer_add_events(): void {
		$feed   = $this->feed_owned_by( 'subscriber' );
		$report = $feed->sync();

		$this->assertFalse( $report['ok'] );
		$this->assertStringContainsString( 'can no longer add events', $report['message'] );
		$this->assertSame( array(), Importer::event_ids( $feed->id() ) );
		$this->assertSame( $report, $feed->last(), 'Shown with the feed.' );
	}

	public function test_sync_fails_when_the_author_is_gone(): void {
		$feed = $this->feed_owned_by( 'administrator' );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $feed->author() );

		$report = Feed::get( $feed->id() )->sync();
		$this->assertFalse( $report['ok'] );
		$this->assertSame( array(), Importer::event_ids( $feed->id() ) );

		// Saving the calendar takes it over, and it syncs again.
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$feed = Feed::get( $feed->id() )->update( array() );
		$this->assertSame( $admin, $feed->author() );
		wp_set_current_user( 0 );
		$this->assertTrue( $feed->sync()['ok'] );
		$this->assertCount( 1, Importer::event_ids( $feed->id() ) );
	}

	public function test_sync_holds_events_for_review_when_the_author_cannot_publish(): void {
		$feed   = $this->feed_owned_by( 'contributor' );
		$report = $feed->sync();

		$this->assertTrue( $report['ok'], $report['message'] );
		$this->assertSame( 1, $report['created'] );
		$this->assertSame( 1, $report['held'] );
		$this->assertStringContainsString( 'held for review', $report['message'] );
		$ids = Importer::event_ids( $feed->id() );
		$this->assertSame( 'pending', get_post_status( $ids[0] ) );

		$venue = (int) get_post_meta( $ids[0], '_feriae_venue_id', true );
		$this->assertSame( 'pending', get_post_status( $venue ), 'Venues follow the same rule.' );
	}

	public function test_sync_publishes_for_an_author_who_can(): void {
		$feed   = $this->feed_owned_by( 'author' );
		$report = $feed->sync();
		$this->assertSame( 0, $report['held'] );
		$this->assertSame( 'publish', get_post_status( Importer::event_ids( $feed->id() )[0] ) );
	}

	// Note 7: venues are deduplicated and capped per import.

	public function test_import_venues_are_deduplicated_on_name_and_address(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$items = ( new Parser() )->parse(
			self::calendar(
				array(
					self::vevent( 'a', 'A', 'Central Library\\, 350 W Georgia St' ),
					self::vevent( 'b', 'B', 'central library\\, 350 W. Georgia St.' ),
					self::vevent( 'c', 'C', 'Central Library\\, 1 Main St' ),
				)
			)
		);
		( new Importer( 0, PostTypes::EVENT, 'publish', 0, get_current_user_id() ) )->import( $items, false );

		$venues = get_posts( array( 'post_type' => PostTypes::VENUE, 'post_status' => 'any', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
		$this->assertCount( 2, $venues, 'Same place written differently is one venue; another address is another.' );

		// A later import finds them again.
		$again = ( new Parser() )->parse( self::calendar( array( self::vevent( 'd', 'D', 'CENTRAL LIBRARY\\, 350 w georgia st' ) ) ) );
		( new Importer( 0, PostTypes::EVENT, 'publish', 0, get_current_user_id() ) )->import( $again, false );
		$this->assertCount( 2, get_posts( array( 'post_type' => PostTypes::VENUE, 'post_status' => 'any', 'posts_per_page' => -1 ) ) );
	}

	public function test_import_creates_a_limited_number_of_venues_per_run(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$events = array();
		for ( $i = 1; $i <= Importer::MAX_NEW_VENUES + 3; $i++ ) {
			$events[] = self::vevent( "e{$i}", "Event {$i}", "Hall {$i}\\, {$i} Main St" );
		}
		$this->body = self::calendar( $events );
		$feed       = Feed::create( array( 'url' => 'https://calendar.example.com/many.ics' ) );

		$report = $feed->sync();
		$this->assertSame( Importer::MAX_NEW_VENUES + 3, $report['created'] );
		$this->assertSame( 3, $report['venues_deferred'] );
		$this->assertCount( Importer::MAX_NEW_VENUES, get_posts( array( 'post_type' => PostTypes::VENUE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );

		// The next sync comes back for the rest.
		delete_post_meta( $feed->id(), '_feriae_feed_cache' );
		$next = Feed::get( $feed->id() )->sync();
		$this->assertSame( 3, $next['updated'] );
		$this->assertSame( 0, $next['venues_deferred'] );
		$this->assertCount( Importer::MAX_NEW_VENUES + 3, get_posts( array( 'post_type' => PostTypes::VENUE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
		foreach ( Importer::event_ids( $feed->id() ) as $id ) {
			$this->assertGreaterThan( 0, (int) get_post_meta( $id, '_feriae_venue_id', true ) );
		}
	}

	// Note 8: event dates stay within sensible years.

	/**
	 * @dataProvider years
	 */
	public function test_datetime_years_are_bounded( string $input, string $expected ): void {
		$this->assertSame( $expected, Meta::sanitize_datetime( $input ) );
	}

	public static function years(): array {
		return array(
			'year 1'    => array( '0001-01-01 10:00:00', '' ),
			'1899'      => array( '1899-12-31', '' ),
			'1900'      => array( '1900-01-01', '1900-01-01 00:00:00' ),
			'2200'      => array( '2200-12-31 23:59', '2200-12-31 23:59:00' ),
			'2201'      => array( '2201-01-01 00:00:00', '' ),
			'year 9999' => array( '9999-01-01T10:00:00', '' ),
		);
	}

	public function test_editor_saves_and_preview_reject_absurd_years(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$id      = $this->event( array( '_feriae_start' => '2030-05-05 10:00:00' ) );
		$request = new \WP_REST_Request( 'POST', rest_get_route_for_post( $id ) );
		$request->set_body_params( array( 'meta' => array( '_feriae_start' => '0001-01-01T10:00:00' ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'feriae_invalid_start', $response->get_data()['code'] );
		$this->assertSame( '2030-05-05 10:00:00', get_post_meta( $id, '_feriae_start', true ) );

		$request = new \WP_REST_Request( 'POST', rest_get_route_for_post( $id ) );
		$request->set_body_params( array( 'meta' => array( '_feriae_start' => '2031-05-05T10:00:00', '_feriae_end' => '' ) ) );
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status(), 'Real dates and an empty end still save.' );

		$preview = new \WP_REST_Request( 'POST', '/feriae/v1/recurrence/preview' );
		$preview->set_body_params(
			array(
				'start' => '0001-01-01 10:00:00',
				'rrule' => 'FREQ=DAILY;COUNT=3',
			)
		);
		$this->assertSame( 400, rest_get_server()->dispatch( $preview )->get_status() );
	}

	// WordPress.org review: detach and split create an event, so they need the type's create capability.

	public function test_detach_and_split_need_the_create_capability(): void {
		$cap      = get_post_type_object( Settings::EVENT_TYPE )->cap;
		$original = $cap->create_posts;
		$status   = array();
		try {
			$cap->create_posts = 'create_feriae_events'; // As sites do to let people edit events but not add any.
			$user              = self::factory()->user->create( array( 'role' => 'editor' ) );
			wp_set_current_user( $user );
			foreach ( array( 'detach', 'split', 'skip' ) as $action ) {
				$status[ $action ] = $this->act_on_third( $this->repeating_event(), $action )->get_status();
			}
			$before = (int) wp_count_posts( Settings::EVENT_TYPE )->publish;
			$this->assertSame( array( 'detach' => 403, 'split' => 403, 'skip' => 200 ), $status );
			$this->assertSame( 3, $before, 'No event was created.' );

			get_userdata( $user )->add_cap( 'create_feriae_events' );
			wp_set_current_user( 0 );
			wp_set_current_user( $user );
			$this->assertSame( 200, $this->act_on_third( $this->repeating_event(), 'detach' )->get_status() );
			$this->assertSame( 200, $this->act_on_third( $this->repeating_event(), 'split' )->get_status() );
		} finally {
			$cap->create_posts = $original;
		}
	}

	public function test_detach_and_split_still_need_edit_rights_on_the_event(): void {
		$id = $this->repeating_event( array( 'post_author' => self::factory()->user->create( array( 'role' => 'editor' ) ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) ); // Can create events, can't edit this one.
		$this->assertSame( 403, $this->act_on_third( $id, 'detach' )->get_status() );
		$this->assertSame( 403, $this->act_on_third( $id, 'split' )->get_status() );
	}

	private function act_on_third( int $id, string $action ): \WP_REST_Response {
		$items = feriae_get_upcoming( 10, array( 'event_ids' => array( $id ) ) );
		return rest_do_request( new \WP_REST_Request( 'POST', "/feriae/v1/events/{$id}/occurrences/{$items[2]->id}/{$action}" ) );
	}

	// WordPress.org review: what a feed's server sends is sanitized before it's stored.

	public function test_feed_response_headers_are_sanitized_before_storage(): void {
		$this->body    = self::calendar( array( self::vevent( 'a@example.com', 'A' ) ) );
		$this->headers = array(
			'etag'          => "\"abc\"<script>alert(1)</script>\r\nX-Evil: 1",
			'last-modified' => array( 'one', 'two' ),
		);
		$fetched = Fetcher::get( 'https://calendar.example.com/a.ics' );
		$this->assertStringNotContainsString( '<', $fetched['etag'] );
		$this->assertStringNotContainsString( "\n", $fetched['etag'] );
		$this->assertSame( '', $fetched['modified'] );

		$this->headers = array( 'etag' => 'W/"5f-1a2b"', 'last-modified' => 'Mon, 28 Dec 2026 10:00:00 GMT' );
		$fetched       = Fetcher::get( 'https://calendar.example.com/a.ics' );
		$this->assertSame( 'W/"5f-1a2b"', $fetched['etag'], 'An ordinary ETag is kept as sent.' );
		$this->assertSame( 'Mon, 28 Dec 2026 10:00:00 GMT', $fetched['modified'] );
	}

	public function test_feed_uids_that_are_not_plain_text_are_hashed_and_stay_distinct(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->body = self::calendar( array( self::vevent( '<1@example.com>', 'One' ), self::vevent( '<2@example.com>', 'Two' ), self::vevent( 'plain@example.com', 'Three' ) ) );
		$feed       = Feed::create( array( 'url' => 'https://calendar.example.com/uids.ics', 'name' => 'UIDs' ) );
		$this->assertSame( 3, $feed->sync()['created'] );

		$ids  = Importer::event_ids( $feed->id() );
		$uids = array_map( static fn( int $id ): string => (string) get_post_meta( $id, Importer::UID, true ), $ids );
		$this->assertCount( 3, array_unique( $uids ) );
		$this->assertContains( 'plain@example.com', $uids );
		$this->assertStringNotContainsString( '<', implode( '', $uids ) );

		// An event imported before, whose UID was stored as sent, is still recognised.
		$one = $ids[ array_search( 'feriae-' . md5( '<1@example.com>' ), $uids, true ) ];
		update_post_meta( $one, Importer::UID, '<1@example.com>' );
		$again = $feed->sync();
		$this->assertSame( array( 0, 0, 3 ), array( $again['created'], $again['removed'], $again['unchanged'] ) );
	}

	public function test_feed_errors_are_sanitized_before_storage(): void {
		$this->assertSame( 'Bad date', Importer::failure( '<b onclick="x">Bad</b> date' )['error'] );
	}
}
