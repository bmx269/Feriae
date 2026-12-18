<?php
/**
 * Admin notices: where they show and what they cost.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Admin\AdminApp;
use Feriae\Attendance\Order;
use Feriae\Attendance\Orders;
use Feriae\Modules\Tickets\Admin as TicketsAdmin;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class AdminNoticesTest extends TestCase {

	private AdminApp $app;

	public function set_up(): void {
		parent::set_up();
		$this->app = new AdminApp( feriae()->settings(), feriae()->modules() );
		delete_option( Settings::SETUP_OPTION );
		delete_transient( Orders::OVERSOLD_CACHE );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		wp_dequeue_script( 'feriae-setup-notice' );
		wp_deregister_script( 'feriae-setup-notice' );
		parent::tear_down();
	}

	private function setup_notice_on( string $screen ): string {
		set_current_screen( $screen );
		ob_start();
		$this->app->setup_notice();
		return (string) ob_get_clean();
	}

	public function test_setup_notice_shows_only_on_dashboard_and_plugins(): void {
		$this->assertStringContainsString( 'feriae-setup-notice', $this->setup_notice_on( 'dashboard' ) );
		$this->assertStringContainsString( 'feriae-setup-notice', $this->setup_notice_on( 'plugins' ) );
		$this->assertSame( '', $this->setup_notice_on( 'edit-post' ) );
		$this->assertSame( '', $this->setup_notice_on( 'options-general' ) );
	}

	public function test_setup_notice_is_dismissible_and_sends_dismissal_to_the_server(): void {
		$html = $this->setup_notice_on( 'dashboard' );
		$this->assertStringContainsString( 'is-dismissible', $html );
		$this->assertTrue( wp_script_is( 'feriae-setup-notice', 'enqueued' ) );
		$inline = implode( '', (array) wp_scripts()->get_data( 'feriae-setup-notice', 'after' ) );
		$this->assertStringContainsString( AdminApp::DISMISS_ACTION, $inline );
		$this->assertStringContainsString( wp_create_nonce( AdminApp::DISMISS_ACTION ), $inline );
	}

	public function test_setup_notice_stays_hidden_once_dismissed(): void {
		update_user_option( get_current_user_id(), AdminApp::NOTICE_DISMISSED, 1 );
		$this->assertSame( '', $this->setup_notice_on( 'dashboard' ) );

		// Dismissal is per user: another admin still sees it.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( 'feriae-setup-notice', $this->setup_notice_on( 'dashboard' ) );
	}

	public function test_setup_notice_hidden_for_non_admins(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->setup_notice_on( 'dashboard' ) );
	}

	/**
	 * Order flagged as paid after its seats were resold.
	 */
	private function oversold_order(): int {
		return ( new Orders() )->create(
			array(
				'event_id'    => 1,
				'status'      => Order::COMPLETED,
				'total_minor' => 1000,
				'meta'        => '{"oversold":true}',
			),
			array()
		)->id;
	}

	private function oversold_notice_on( string $screen ): string {
		set_current_screen( $screen );
		ob_start();
		( new TicketsAdmin() )->oversold_notice();
		return (string) ob_get_clean();
	}

	public function test_oversold_notice_shows_only_on_dashboard_and_feriae_screens(): void {
		$this->oversold_order();
		$this->assertStringContainsString( 'over capacity', $this->oversold_notice_on( 'dashboard' ) );
		$this->assertStringContainsString( 'over capacity', $this->oversold_notice_on( 'edit-' . Settings::EVENT_TYPE ) );
		$this->assertStringContainsString( 'over capacity', $this->oversold_notice_on( 'toplevel_page_' . TicketsAdmin::SLUG ) );
		$this->assertSame( '', $this->oversold_notice_on( 'edit-post' ) );
		$this->assertSame( '', $this->oversold_notice_on( 'plugins' ) );
	}

	public function test_oversold_notice_skips_the_query_on_other_screens(): void {
		$this->oversold_order();
		set_current_screen( 'edit-post' );
		$this->assertSame( 0, $this->count_queries( static fn() => ( new TicketsAdmin() )->oversold_notice() ) );
	}

	public function test_oversold_count_is_cached_until_an_order_changes(): void {
		$orders = new Orders();
		$first  = $this->oversold_order();
		$this->assertSame( 1, $orders->oversold_count() );
		$this->assertSame( 0, $this->count_queries( static fn() => $orders->oversold_count() ), 'Served from cache.' );

		// A second order gets flagged (Checkout::retake_seats() goes through update()).
		$second = $orders->create(
			array(
				'event_id' => 1,
				'status'   => Order::COMPLETED,
			),
			array()
		)->id;
		$orders->update( $second, array( 'meta' => array( 'oversold' => true ) ) );
		$this->assertSame( 2, $orders->oversold_count(), 'Flagging an order clears the cache.' );

		// A status change (a refund) takes an order out of the count.
		$this->assertTrue( $orders->transition( $first, array( Order::COMPLETED ), Order::REFUNDED ) );
		$this->assertSame( 1, $orders->oversold_count(), 'A status change clears the cache.' );
	}
}
