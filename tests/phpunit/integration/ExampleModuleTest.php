<?php
/**
 * The sample add-on in examples/feriae-online-events works against the real
 * hooks, so it stays a correct starting point as Feriae changes.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Content\CalendarEntry;
use Feriae\Modules\Module as ModuleContract;
use Feriae\Modules\Rsvp\Service;
use Feriae\Tests\TestCase;
use FeriaeOnlineEvents\Module;

final class ExampleModuleTest extends TestCase {

	private const URL = 'https://meet.example.com/pottery';

	private static ?Module $registered = null;

	private Module $module;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		// Loaded as WordPress loads a plugin, then asked for its modules as
		// Feriae's registry asks. Kept, because the suite restores hooks.
		require_once dirname( __DIR__, 3 ) . '/examples/feriae-online-events/feriae-online-events.php';
		foreach ( apply_filters( 'feriae/modules', array() ) as $module ) {
			if ( $module instanceof Module ) {
				self::$registered = $module;
			}
		}
	}

	public function set_up(): void {
		parent::set_up();
		$this->assertNotNull( self::$registered, 'The example registers its module with feriae/modules.' );
		$this->module = self::$registered;
		$this->module->boot(); // As the registry does when the module is switched on.
	}

	/**
	 * The next date of a new event with a meeting link.
	 *
	 * @param array<string, mixed> $meta Extra meta.
	 */
	private function occurrence( string $offset = '+2 days', array $meta = array() ): \Feriae\Occurrences\Occurrence {
		$day = current_datetime()->modify( $offset )->format( 'Y-m-d' );
		$id  = $this->event(
			array(
				'_feriae_start'    => "{$day} 10:00:00",
				'_feriae_end'      => "{$day} 11:00:00",
				Module::META_KEY   => self::URL,
			) + $meta
		);
		return feriae_get_occurrences(
			array(
				'event_ids' => array( $id ),
				'per_page'  => 1,
			)
		)['items'][0];
	}

	public function test_it_is_a_module_with_a_stable_id(): void {
		$this->assertInstanceOf( ModuleContract::class, $this->module );
		$this->assertSame( 'feriae-online-events', $this->module->id() );
		$this->assertNotSame( '', $this->module->label() );
	}

	public function test_the_link_is_event_meta_on_every_event_type(): void {
		foreach ( feriae_event_post_types() as $type ) {
			$fields = apply_filters( 'feriae/meta_fields', array(), $type );
			$this->assertSame( array( Module::class, 'sanitize_url' ), $fields[ Module::META_KEY ]['sanitize_callback'] ?? null );
			$this->assertSame( 'boolean', $fields[ Module::PRIVATE_KEY ]['type'] ?? null );
		}
		$this->assertArrayNotHasKey( Module::META_KEY, apply_filters( 'feriae/meta_fields', array(), 'feriae_venue' ) );
	}

	public function test_keys_and_id_carry_the_plugin_prefix(): void {
		$this->assertStringStartsWith( '_feriae_online_events_', Module::META_KEY );
		$this->assertStringStartsWith( '_feriae_online_events_', Module::PRIVATE_KEY );
		$editor = (string) file_get_contents( dirname( __DIR__, 3 ) . '/examples/feriae-online-events/assets/editor.js' );
		$this->assertStringContainsString( "'" . Module::META_KEY . "'", $editor, 'editor.js edits the same key.' );
		$this->assertStringContainsString( "'" . Module::PRIVATE_KEY . "'", $editor );
	}

	public function test_the_link_is_only_in_rest_for_people_who_can_edit_the_event(): void {
		$id = $this->occurrence()->event_id;
		( new \Feriae\Content\Meta( feriae()->settings() ) )->register_meta(); // With the module's fields.
		$get = static function ( string $context ) use ( $id ): array {
			$request = new \WP_REST_Request( 'GET', rest_get_route_for_post( $id ) );
			$request->set_param( 'context', $context );
			return rest_do_request( $request )->get_data()['meta'] ?? array();
		};

		$this->assertArrayNotHasKey( Module::META_KEY, $get( 'view' ), 'Not for visitors, even when the link is public.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( self::URL, $get( 'edit' )[ Module::META_KEY ] ?? null, 'The editor still reads it.' );
	}

	public function test_uninstall_php_removes_the_links(): void {
		$occurrence = $this->occurrence();
		update_post_meta( $occurrence->event_id, Module::PRIVATE_KEY, true );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'feriae-online-events/feriae-online-events.php' );
		}
		include dirname( __DIR__, 3 ) . '/examples/feriae-online-events/uninstall.php';
		$this->assertSame( '', get_post_meta( $occurrence->event_id, Module::META_KEY, true ) );
		$this->assertSame( '', get_post_meta( $occurrence->event_id, Module::PRIVATE_KEY, true ) );
	}

	public function test_only_a_full_link_is_saved(): void {
		$this->assertSame( self::URL, Module::sanitize_url( ' ' . self::URL . ' ' ) );
		$this->assertSame( 'http://meet.example.com/a', Module::sanitize_url( 'http://meet.example.com/a' ) );
		// esc_url_raw() alone would keep these as http://tbd and http://meet.example.com.
		foreach ( array( 'TBD', 'meet.example.com/a', 'https://tbd', 'javascript:alert(1)', '' ) as $bad ) {
			$this->assertSame( '', Module::sanitize_url( $bad ), $bad );
		}
	}

	public function test_an_upcoming_date_shows_the_link_on_the_page_and_in_calendars(): void {
		$occurrence = $this->occurrence();

		$rows = apply_filters( 'feriae/event_details/rows', array(), $occurrence->event(), $occurrence );
		$this->assertStringContainsString( self::URL, $rows['online']['html'] );

		$links = array_column( CalendarEntry::for( $occurrence )['links'], 'url', 'key' );
		$this->assertSame( self::URL, $links['online'] ?? null );
	}

	public function test_a_past_or_cancelled_date_shows_no_link(): void {
		foreach ( array( $this->occurrence( '-2 days' ), $this->occurrence( '+3 days', array( '_feriae_status' => 'cancelled' ) ) ) as $occurrence ) {
			$rows = apply_filters( 'feriae/event_details/rows', array(), $occurrence->event(), $occurrence );
			$this->assertArrayNotHasKey( 'online', $rows );
			$this->assertNotContains( 'online', array_column( CalendarEntry::for( $occurrence )['links'], 'key' ) );
		}
	}

	public function test_a_private_link_is_kept_off_the_page_popup_and_feeds(): void {
		$occurrence = $this->occurrence( '+2 days', array( Module::PRIVATE_KEY => true ) );

		$rows = apply_filters( 'feriae/event_details/rows', array(), $occurrence->event(), $occurrence );
		$this->assertArrayNotHasKey( 'online', $rows );
		$entry = CalendarEntry::for( $occurrence );
		$this->assertNotContains( 'online', array_column( $entry['links'], 'key' ) );
		$this->assertStringNotContainsString( self::URL, $entry['feed_description'] );
	}

	public function test_a_private_link_goes_only_to_people_going_in_their_confirmation(): void {
		$occurrence = $this->occurrence( '+2 days', array( Module::PRIVATE_KEY => true ) );
		update_post_meta( $occurrence->event_id, Service::META_KEY, array( 'enabled' => true ) );
		$this->rows( $occurrence->event_id );
		reset_phpmailer_instance();

		$respond = fn( string $email, string $status ) => ( new Service() )->respond(
			$occurrence->event_id,
			array(
				'name'     => 'Ada Lovelace',
				'email'    => $email,
				'status'   => $status,
				'quantity' => 1,
				'ts'       => Service::sign_timestamp( time() - 10 ),
				'ip'       => '203.0.113.' . wp_rand( 1, 250 ),
			)
		);
		$mailer = tests_retrieve_phpmailer_instance();

		$this->assertTrue( $respond( 'ada@example.com', 'going' )->ok );
		$this->assertStringContainsString( self::URL, $mailer->get_sent( count( $mailer->mock_sent ) - 1 )->body );

		$this->assertTrue( $respond( 'bob@example.com', 'not_going' )->ok );
		$this->assertStringNotContainsString( self::URL, $mailer->get_sent( count( $mailer->mock_sent ) - 1 )->body );
	}

	public function test_the_editor_field_loads_in_both_editors_for_events_only(): void {
		foreach ( array( 'block', 'classic' ) as $editor ) {
			wp_dequeue_script( 'feriae-online-events-editor' );
			do_action( 'feriae/editor/enqueue', $editor, 'feriae_venue' );
			$this->assertFalse( wp_script_is( 'feriae-online-events-editor' ), "Not on venues ({$editor})." );

			do_action( 'feriae/editor/enqueue', $editor, 'feriae_event' );
			$this->assertTrue( wp_script_is( 'feriae-online-events-editor' ), "On events ({$editor})." );
		}
	}

	public function test_uninstall_removes_the_links(): void {
		$occurrence = $this->occurrence();
		update_post_meta( $occurrence->event_id, Module::PRIVATE_KEY, true );
		do_action( 'feriae/uninstall' );
		$this->assertSame( '', get_post_meta( $occurrence->event_id, Module::META_KEY, true ) );
		$this->assertSame( '', get_post_meta( $occurrence->event_id, Module::PRIVATE_KEY, true ) );
	}
}
