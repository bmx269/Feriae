<?php
/**
 * The one-time redirect to the setup wizard after activation.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Admin\AdminApp;
use Feriae\Installer;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class ActivationRedirectTest extends TestCase {

	private AdminApp $app;
	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->app   = new AdminApp( feriae()->settings(), feriae()->modules() );
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		delete_option( Settings::SETUP_OPTION );
		delete_transient( AdminApp::REDIRECT_TRANSIENT );
		wp_set_current_user( $this->admin );
		set_current_screen( 'dashboard' );
		add_filter( 'wp_redirect', array( $this, 'catch_redirect' ) );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'catch_redirect' ) );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function catch_redirect( string $location ): string {
		throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Where maybe_redirect() sent the current user, or '' if it did not.
	 */
	private function redirect(): string {
		try {
			$this->app->maybe_redirect();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	}

	public function test_activation_flags_the_activating_admin_briefly(): void {
		Installer::activate();
		$this->assertSame( $this->admin, (int) get_transient( AdminApp::REDIRECT_TRANSIENT ) );
		$this->assertNotFalse( get_option( '_transient_timeout_' . AdminApp::REDIRECT_TRANSIENT ), 'Expires on its own.' );
		$this->assertFalse( get_option( AdminApp::REDIRECT_OPTION ), 'No permanent flag.' );
	}

	public function test_network_activation_does_not_flag(): void {
		Installer::activate( true );
		$this->assertFalse( get_transient( AdminApp::REDIRECT_TRANSIENT ) );
	}

	public function test_activation_without_a_user_does_not_flag(): void {
		wp_set_current_user( 0 );
		Installer::activate();
		$this->assertFalse( get_transient( AdminApp::REDIRECT_TRANSIENT ) );
	}

	public function test_activating_admin_is_redirected_once(): void {
		Installer::activate();
		$this->assertSame( AdminApp::setup_url(), $this->redirect() );
		$this->assertFalse( get_transient( AdminApp::REDIRECT_TRANSIENT ) );
		$this->assertSame( '', $this->redirect(), 'Only once.' );
	}

	public function test_another_admin_is_not_redirected(): void {
		Installer::activate();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', $this->redirect() );
		$this->assertSame( $this->admin, (int) get_transient( AdminApp::REDIRECT_TRANSIENT ), 'Still waiting for the activating admin.' );
	}

	public function test_network_admin_is_not_redirected(): void {
		Installer::activate();
		set_current_screen( 'dashboard-network' );
		$this->assertTrue( is_network_admin() );
		$this->assertSame( '', $this->redirect() );
	}

	public function test_ajax_and_cron_requests_do_not_use_up_the_redirect(): void {
		Installer::activate();
		foreach ( array( 'wp_doing_ajax', 'wp_doing_cron' ) as $filter ) {
			add_filter( $filter, '__return_true' );
			$this->assertSame( '', $this->redirect(), $filter );
			remove_filter( $filter, '__return_true' );
		}
		$this->assertSame( $this->admin, (int) get_transient( AdminApp::REDIRECT_TRANSIENT ) );
		$this->assertSame( AdminApp::setup_url(), $this->redirect(), 'The next normal screen redirects.' );
	}

	public function test_upgrade_removes_the_old_permanent_flag(): void {
		update_option( AdminApp::REDIRECT_OPTION, 1 );
		update_option( Installer::DB_VERSION_OPTION, '3' );
		Installer::maybe_upgrade();
		$this->assertFalse( get_option( AdminApp::REDIRECT_OPTION ) );
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::DB_VERSION_OPTION ) );
	}
}
