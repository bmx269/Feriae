<?php
/**
 * The Events menu sits with other plugins' menus, below core's content menus.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Admin\AdminApp;
use Feriae\Content\PostTypes;
use Feriae\Modules\Registry;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class MenuPositionTest extends TestCase {

	/** Core's last content menu (Comments). */
	private const COMMENTS = 25;

	public function test_the_events_post_type_menu_comes_after_comments(): void {
		$this->assertGreaterThan( self::COMMENTS, get_post_type_object( PostTypes::EVENT )->menu_position );
	}

	public function test_the_events_menu_added_without_the_post_type_comes_after_comments(): void {
		global $menu, $submenu, $_wp_real_parent_file;
		$menu                 = array();
		$submenu              = array();
		$_wp_real_parent_file = array();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( Settings::OPTION, array( 'register_event_type' => false ) );
		$settings = new Settings();

		( new AdminApp( $settings, new Registry( $settings ) ) )->menu();

		$positions = array_keys( array_filter( $menu, static fn( array $item ) => 'feriae' === $item[2] ) );
		$this->assertCount( 1, $positions );
		$this->assertGreaterThan( self::COMMENTS, $positions[0] );
	}
}
