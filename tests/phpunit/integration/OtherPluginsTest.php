<?php
/**
 * The setup wizard offers to move another plugin's events only when an
 * importer is active, and then links to it.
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

	public function test_no_offer_without_an_importer(): void {
		self::factory()->post->create( array( 'post_type' => 'tribe_events' ) );

		$this->assertSame( array(), OtherPlugins::offer()['sources'] );
	}

	public function test_counts_events_other_plugins_left(): void {
		self::factory()->post->create_many( 2, array( 'post_type' => 'tribe_events' ) );
		self::factory()->post->create( array( 'post_type' => 'espresso_events' ) );
		self::factory()->post->create( array( 'post_type' => 'tribe_events', 'post_status' => 'trash' ) );
		add_filter( 'feriae/import/url', static fn() => 'https://example.com/wp-admin/admin.php?page=feriae-import' );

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

	/**
	 * Events Manager and others share the "event" post type: it counts as
	 * Events Manager's only where its table is.
	 */
	public function test_a_shared_post_type_needs_the_plugins_table(): void {
		global $wpdb;
		register_post_type( 'event' );
		self::factory()->post->create( array( 'post_type' => 'event' ) );
		$this->assertSame( array(), OtherPlugins::detected(), 'Another plugin\'s "event" posts.' );

		// A real table: the check looks it up with SHOW TABLES.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}em_events (event_id bigint)" ); // phpcs:ignore WordPress.DB
		$found = array_column( OtherPlugins::detected(), 'remaining', 'label' );
		$wpdb->query( "DROP TABLE {$wpdb->prefix}em_events" ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( 'Events Manager' => 1 ), $found );
	}

	public function test_detection_is_one_count(): void {
		$this->assertSame( 1, $this->count_queries( static fn() => OtherPlugins::detected() ) );
	}
}
