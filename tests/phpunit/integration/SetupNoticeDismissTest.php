<?php
/**
 * Dismissing the setup notice over AJAX.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Admin\AdminApp;

/**
 * @group ajax
 */
final class SetupNoticeDismissTest extends \WP_Ajax_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		// AdminApp registers its admin hooks only when booted inside wp-admin.
		$app = new AdminApp( feriae()->settings(), feriae()->modules() );
		add_action( 'wp_ajax_' . AdminApp::DISMISS_ACTION, array( $app, 'dismiss_setup_notice' ) );
		// _handleAjax() fires admin_init; keep core's update checks off the network.
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );
	}

	private function dismiss( string $nonce ): void {
		$_POST['_ajax_nonce']    = $nonce;
		$_REQUEST['_ajax_nonce'] = $nonce;
		try {
			$this->_handleAjax( AdminApp::DISMISS_ACTION );
		} catch ( \WPAjaxDieContinueException | \WPAjaxDieStopException $e ) {
			unset( $e );
		}
	}

	public function test_admin_dismissal_is_remembered(): void {
		$this->_setRole( 'administrator' );
		$this->dismiss( wp_create_nonce( AdminApp::DISMISS_ACTION ) );
		$this->assertTrue( json_decode( $this->_last_response, true )['success'] ?? false );
		$this->assertSame( '1', (string) get_user_option( AdminApp::NOTICE_DISMISSED ) );
	}

	public function test_dismissal_needs_a_valid_nonce(): void {
		$this->_setRole( 'administrator' );
		$this->dismiss( 'invalid' );
		$this->assertFalse( get_user_option( AdminApp::NOTICE_DISMISSED ) );
	}

	public function test_dismissal_needs_manage_options(): void {
		$this->_setRole( 'editor' );
		$this->dismiss( wp_create_nonce( AdminApp::DISMISS_ACTION ) );
		$this->assertFalse( get_user_option( AdminApp::NOTICE_DISMISSED ) );
	}
}
