<?php
/**
 * Events in the classic editor, and the event Description field.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Content\CalendarEntry;
use Feriae\Frontend\Editor;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class ClassicEditorTest extends TestCase {

	public function test_description_field_then_excerpt_then_full_content(): void {
		$event = $this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ), array( 'post_excerpt' => 'The excerpt.', 'post_content' => '<p>All of it.</p>' ) );
		$post  = get_post( $event );
		$this->assertSame( 'The excerpt.', CalendarEntry::description( $post ), 'No Description: the excerpt.' );

		update_post_meta( $event, '_feriae_description', "Line one.\nLine two." );
		$this->assertSame( "Line one.\nLine two.", CalendarEntry::description( $post ), 'The Description field, line breaks kept.' );

		update_post_meta( $event, CalendarEntry::META_KEY, CalendarEntry::FULL );
		$this->assertSame( 'All of it.', CalendarEntry::description( $post ), 'Full content when chosen.' );
	}

	public function test_classic_setting_switches_events_to_the_classic_editor(): void {
		$this->assertTrue( use_block_editor_for_post_type( Settings::EVENT_TYPE ), 'Block editor by default.' );
		$this->settings( array( 'event_editor' => 'classic' ) );
		$this->assertFalse( use_block_editor_for_post_type( Settings::EVENT_TYPE ) );
		$this->assertTrue( use_block_editor_for_post_type( 'post' ), 'Other post types keep their editor.' );
	}

	public function test_classic_box_saves_changed_meta_through_the_rest_handler(): void {
		$this->settings( array( 'event_editor' => 'classic' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$event = $this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ) );

		$_POST['feriae_classic_event']  = wp_create_nonce( 'feriae_classic_event' );
		$_POST[ Editor::CLASSIC_FIELD ] = wp_slash(
			wp_json_encode(
				array(
					'_feriae_description' => "Talk & tea.\nBring a mug.",
					'_feriae_end'         => '2030-05-12 12:00:00',
					'_feriae_status'      => 'not-a-status',
				)
			)
		);
		( new Editor() )->save_classic( $event, get_post( $event ) );

		$this->assertSame( "Talk & tea.\nBring a mug.", get_post_meta( $event, '_feriae_description', true ) );
		$this->assertSame( '2030-05-12 12:00:00', get_post_meta( $event, '_feriae_end', true ) );
		$this->assertNotSame( 'not-a-status', get_post_meta( $event, '_feriae_status', true ), 'Validated by the meta schema.' );

		$_POST['feriae_classic_event'] = 'bad';
		$_POST[ Editor::CLASSIC_FIELD ] = wp_slash( wp_json_encode( array( '_feriae_description' => 'Forged' ) ) );
		( new Editor() )->save_classic( $event, get_post( $event ) );
		$this->assertNotSame( 'Forged', get_post_meta( $event, '_feriae_description', true ), 'Bad nonce: nothing saved.' );
		unset( $_POST['feriae_classic_event'], $_POST[ Editor::CLASSIC_FIELD ] );
	}

	public function test_classic_box_keeps_only_registered_meta_and_sanitizes_each_value(): void {
		$organizer = self::factory()->post->create( array( 'post_type' => 'feriae_organizer' ) );
		$clean     = Editor::sanitize_classic(
			Settings::EVENT_TYPE,
			wp_json_encode(
				array(
					'_feriae_organizer_ids' => array( (string) $organizer, 'nine', -3, $organizer ),
					'_feriae_featured'      => 'yes',
					'_feriae_cost'          => '<b>$10</b>',
					'_feriae_url'           => null,
					'_wp_page_template'     => 'evil.php',
					'_edit_lock'            => '1',
				)
			)
		);

		$this->assertSame(
			array(
				'_feriae_organizer_ids' => array( $organizer ),
				'_feriae_featured'      => true,
				'_feriae_cost'          => '$10',
				'_feriae_url'           => null,
			),
			$clean,
			'Unregistered keys dropped, values sanitized, null kept to delete.'
		);
		$this->assertSame( array(), Editor::sanitize_classic( Settings::EVENT_TYPE, 'not json' ) );
	}

	public function test_every_meta_field_feriae_registers_has_a_sanitize_callback(): void {
		$types = array_merge( feriae_event_post_types(), array( 'feriae_venue', 'feriae_organizer' ) );
		foreach ( $types as $type ) {
			foreach ( get_registered_meta_keys( 'post', $type ) as $key => $args ) {
				if ( str_starts_with( $key, '_feriae_' ) ) {
					$this->assertIsCallable( $args['sanitize_callback'] ?? null, "{$type} {$key} has no sanitize callback." );
				}
			}
		}
		foreach ( get_registered_meta_keys( 'term', 'feriae_event_category' ) as $key => $args ) {
			$this->assertIsCallable( $args['sanitize_callback'] ?? null, "Category {$key} has no sanitize callback." );
		}
	}
}
