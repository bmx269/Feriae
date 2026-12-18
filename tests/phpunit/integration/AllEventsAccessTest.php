<?php
/**
 * Lists across all events (attendees, orders, waitlist) need the right to
 * edit others' events of every event post type, not only others' posts.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Modules\Rsvp\Rest;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class AllEventsAccessTest extends TestCase {

	private const OWN_CAP = 'edit_others_feriae_events';

	private string $edit_others = '';

	public function set_up(): void {
		parent::set_up();
		$this->edit_others = get_post_type_object( Settings::EVENT_TYPE )->cap->edit_others_posts;
	}

	public function tear_down(): void {
		get_post_type_object( Settings::EVENT_TYPE )->cap->edit_others_posts = $this->edit_others;
		parent::tear_down();
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function lists(): array {
		return array(
			'attendees' => array( '/feriae/v1/attendees' ),
			'orders'    => array( '/feriae/v1/orders' ),
			'waitlist'  => array( '/feriae/v1/waitlist' ),
		);
	}

	private function status( string $route ): int {
		return rest_do_request( new \WP_REST_Request( 'GET', $route ) )->get_status();
	}

	/**
	 * @dataProvider lists
	 */
	public function test_editors_see_every_events_list( string $route ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertTrue( Rest::can_view_all() );
		$this->assertSame( 200, $this->status( $route ) );
	}

	/**
	 * @dataProvider lists
	 */
	public function test_editing_others_posts_is_not_enough_when_events_have_their_own_capability( string $route ): void {
		get_post_type_object( Settings::EVENT_TYPE )->cap->edit_others_posts = self::OWN_CAP;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertFalse( Rest::can_view_all() );
		$this->assertSame( 403, $this->status( $route ) );

		wp_get_current_user()->add_cap( self::OWN_CAP );
		$this->assertSame( 200, $this->status( $route ), 'Allowed once they can edit others’ events.' );
	}
}
