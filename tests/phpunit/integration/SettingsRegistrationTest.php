<?php
/**
 * Every option Feriae registers is sanitized when saved.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Settings;
use Feriae\Tests\TestCase;

final class SettingsRegistrationTest extends TestCase {

	public function test_every_registered_setting_has_a_sanitize_callback(): void {
		$ours = array_filter( get_registered_settings(), static fn( array $args ) => 'feriae' === $args['group'] );

		$this->assertNotEmpty( $ours );
		foreach ( $ours as $name => $args ) {
			$this->assertIsCallable( $args['sanitize_callback'] ?? null, "{$name} has no sanitize callback." );
		}
	}

	public function test_setup_done_is_stored_as_a_boolean(): void {
		update_option( Settings::SETUP_OPTION, 'yes please' );
		$this->assertTrue( get_option( Settings::SETUP_OPTION ) );

		update_option( Settings::SETUP_OPTION, '0' );
		$this->assertFalse( get_option( Settings::SETUP_OPTION ) );
	}
}
