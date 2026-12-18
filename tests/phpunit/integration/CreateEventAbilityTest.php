<?php
/**
 * The create-event ability needs the right to create posts of the event's
 * type, not only to edit them.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Settings;
use Feriae\Tests\TestCase;

final class CreateEventAbilityTest extends TestCase {

	private string $create_cap = '';

	public function set_up(): void {
		parent::set_up();
		$this->create_cap = get_post_type_object( Settings::EVENT_TYPE )->cap->create_posts;
	}

	public function tear_down(): void {
		get_post_type_object( Settings::EVENT_TYPE )->cap->create_posts = $this->create_cap;
		parent::tear_down();
	}

	private function create(): mixed {
		return wp_get_ability( 'feriae/create-event' )->execute(
			array(
				'title' => 'New event',
				'start' => '2030-05-05 10:00',
			)
		);
	}

	public function test_editors_can_create_events(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertIsInt( $this->create()['id'] ?? null );
	}

	public function test_users_who_can_edit_but_not_create_events_cannot_create_them(): void {
		get_post_type_object( Settings::EVENT_TYPE )->cap->create_posts = 'create_feriae_events';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertInstanceOf( \WP_Error::class, $this->create() );
		$this->assertSame( 0, (int) ( new \WP_Query( array( 'post_type' => Settings::EVENT_TYPE, 'post_status' => 'any', 'title' => 'New event', 'fields' => 'ids' ) ) )->found_posts );
	}
}
