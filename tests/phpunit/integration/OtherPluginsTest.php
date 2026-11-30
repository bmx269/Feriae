<?php
/**
 * Without an importer, the setup wizard still says what another plugin left
 * and points at Feriae Migrate; with one, it links to the importer.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Import\OtherPlugins;
use Feriae\Tests\TestCase;

final class OtherPluginsTest extends TestCase {

	public function test_nothing_found_on_a_site_without_other_plugins(): void {
		$this->assertSame(
			array(
				'sources' => array(),
				'url'     => '',
			),
			OtherPlugins::offer()
		);
	}

	public function test_counts_events_other_plugins_left(): void {
		self::factory()->post->create_many( 2, array( 'post_type' => 'tribe_events' ) );
		self::factory()->post->create( array( 'post_type' => 'espresso_events' ) );
		self::factory()->post->create( array( 'post_type' => 'tribe_events', 'post_status' => 'trash' ) );

		$found = array_column( OtherPlugins::offer()['sources'], 'remaining', 'label' );

		$this->assertSame(
			array(
				'The Events Calendar' => 2,
				'Event Espresso'      => 1,
			),
			$found
		);
	}

	public function test_an_importer_takes_over_the_offer(): void {
		add_filter( 'feriae/import/url', static fn() => 'https://example.com/wp-admin/admin.php?page=feriae-import' );
		add_filter( 'feriae/import/detected', static fn() => array( array( 'id' => 'tec', 'label' => 'The Events Calendar Pro', 'detected' => true, 'remaining' => 5, 'imported' => false ) ) );

		$offer = OtherPlugins::offer();

		$this->assertStringContainsString( 'page=feriae-import', $offer['url'] );
		$this->assertSame( 'The Events Calendar Pro', $offer['sources'][0]['label'] );
	}

	public function test_detection_is_two_counts(): void {
		$this->assertSame( 2, $this->count_queries( static fn() => OtherPlugins::detected() ) );
	}
}
