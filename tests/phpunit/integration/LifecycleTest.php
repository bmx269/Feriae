<?php
/**
 * Deactivation, switching modules off, and uninstall.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\WaitlistService;
use Feriae\Content\Attributes;
use Feriae\Content\PostTypes;
use Feriae\Import\Redirects;
use Feriae\Installer;
use Feriae\Modules\Feeds\Feed;
use Feriae\Modules\Feeds\Module as Feeds;
use Feriae\Modules\Recurrence\Module as Recurrence;
use Feriae\Modules\Recurrence\Recurrence as Rule;
use Feriae\Modules\Recurrence\Series as RecurrenceSeries;
use Feriae\Modules\Registry;
use Feriae\Modules\Series\Module as Series;
use Feriae\Modules\Tickets\Module as Tickets;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class LifecycleTest extends TestCase {

	private const HOOKS = array( Feeds::CRON_HOOK, Recurrence::CRON_HOOK, WaitlistService::CRON_HOOK, Tickets::CRON_HOOK );

	public function set_up(): void {
		parent::set_up();
		foreach ( self::HOOKS as $hook ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + 300, 'hourly', $hook );
			}
		}
	}

	/**
	 * @return string[] Feriae hooks still scheduled.
	 */
	private function scheduled(): array {
		return array_values( array_filter( self::HOOKS, static fn( string $hook ) => (bool) wp_next_scheduled( $hook ) ) );
	}

	/**
	 * Boots a fresh registry with only $ids switched on, as the next request
	 * after the setting changed would.
	 *
	 * @param string[] $ids Enabled module ids.
	 */
	private function boot_with( array $ids ): void {
		$filter = static fn() => $ids;
		add_filter( 'pre_option_' . Settings::MODULES_OPTION, $filter, 20 );
		( new Registry( feriae()->settings() ) )->boot_enabled();
		remove_filter( 'pre_option_' . Settings::MODULES_OPTION, $filter, 20 );
	}

	public function test_every_feriae_cron_hook_belongs_to_a_module(): void {
		$this->assertEqualsCanonicalizing( self::HOOKS, feriae()->modules()->cron_hooks() );
	}

	public function test_deactivation_clears_cron_and_feriae_rewrite_rules(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$this->assertNotEmpty( get_option( 'rewrite_rules' ) );

		Installer::deactivate();

		$this->assertSame( array(), $this->scheduled() );
		// Deleted, not rebuilt while Feriae's post types are still registered.
		$this->assertEmpty( get_option( 'rewrite_rules' ) );
	}

	public function test_switching_modules_off_clears_their_cron_hooks(): void {
		$this->boot_with( array( 'ical' ) );
		$this->assertSame( array(), $this->scheduled() );
	}

	public function test_a_hook_shared_with_an_enabled_module_is_kept(): void {
		$this->boot_with( array( 'rsvp' ) );
		$this->assertSame( array( WaitlistService::CRON_HOOK ), $this->scheduled(), 'RSVP still uses the waitlist sweep.' );
	}

	public function test_switching_a_module_back_on_schedules_its_hooks_again(): void {
		$this->boot_with( array( 'ical' ) );
		$this->boot_with( array( 'tickets' ) );
		// The waitlist sweep hooks init once per request, which this process already used.
		Tickets::schedule_cron();
		$this->assertContains( Tickets::CRON_HOOK, $this->scheduled() );
	}

	/**
	 * Modules boot before init, when asking for the schedules' translated names
	 * makes WordPress log a notice on the first request after activation.
	 */
	public function test_modules_leave_scheduling_to_init(): void {
		$this->boot_with( array( 'ical' ) );
		$asked = did_filter( 'cron_schedules' );
		$this->boot_with( array( 'feeds', 'recurrence', 'rsvp', 'tickets' ) );

		$this->assertSame( $asked, did_filter( 'cron_schedules' ) );
		$this->assertSame( array(), $this->scheduled() );
		foreach ( array( Feeds::class, Recurrence::class, WaitlistService::class, Tickets::class ) as $class ) {
			$this->assertNotFalse( has_action( 'init', array( $class, 'schedule_cron' ) ), $class );
			$class::schedule_cron();
		}
		$this->assertSame( self::HOOKS, $this->scheduled() );
	}

	/**
	 * Uninstall as the delete-plugin request runs it: nothing booted, so no
	 * listener on feriae/uninstall.
	 */
	private function uninstall(): void {
		remove_all_actions( 'feriae/uninstall' );
		Installer::uninstall();
	}

	public function test_uninstall_without_remove_data_keeps_data_but_clears_cron(): void {
		$post = self::factory()->post->create();
		update_post_meta( $post, Rule::META_KEY, array( 'freq' => 'weekly' ) );

		$this->uninstall();

		$this->assertSame( array(), $this->scheduled() );
		$this->assertNotEmpty( get_post_meta( $post, Rule::META_KEY, true ) );
	}

	public function test_uninstall_removes_trashed_posts_and_auto_drafts(): void {
		$this->settings( array( 'remove_data_on_uninstall' => true ) );
		$ids = array();
		foreach ( array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER, Series::POST_TYPE, Feed::POST_TYPE ) as $type ) {
			foreach ( array( 'trash', 'auto-draft', 'private' ) as $status ) {
				$ids[ "$type $status" ] = self::factory()->post->create( array( 'post_type' => $type, 'post_status' => $status ) );
			}
		}
		$kept = self::factory()->post->create( array( 'post_status' => 'trash' ) );

		$this->uninstall();

		$this->assertSame( array(), array_filter( array_map( 'get_post', $ids ) ) );
		$this->assertNotNull( get_post( $kept ) );
	}

	public function test_uninstall_removes_module_and_import_data_attributes_and_transients(): void {
		global $wpdb;
		$this->settings(
			array(
				'remove_data_on_uninstall' => true,
				'attributes'               => array(
					array(
						'slug'  => 'audience',
						'label' => 'Audience',
					),
				),
			)
		);
		Attributes::register_taxonomies();
		$series = self::factory()->post->create( array( 'post_type' => Series::POST_TYPE ) );
		$post   = self::factory()->post->create();
		$term   = self::factory()->term->create(
			array(
				'taxonomy' => 'feriae_audience',
				'name'     => 'Kids',
			)
		);
		$meta   = array(
			Rule::META_KEY               => array( 'freq' => 'weekly' ),
			Series::META_KEY             => $series,
			RecurrenceSeries::PARENT_KEY => 1,
			Redirects::META_KEY          => 'event/old-slug',
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post, $key, $value );
		}
		set_transient( 'feriae_cal_test', 'x', HOUR_IN_SECONDS );
		set_transient( 'feriae_resend_test', 1, HOUR_IN_SECONDS );
		set_transient( 'other_plugin_test', 1, HOUR_IN_SECONDS );

		$this->uninstall();

		$this->assertNull( get_post( $series ), 'Series posts are deleted.' );
		$this->assertNotNull( get_post( $post ), 'Posts of other types stay.' );
		foreach ( array_keys( $meta ) as $key ) {
			$this->assertSame( array(), get_post_meta( $post, $key ), $key );
		}
		$this->assertNull( get_term( $term, 'feriae_audience' ), 'Attribute terms are deleted.' );
		$transients = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, '%\_transient\_%\_test' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertEqualsCanonicalizing( array( '_transient_other_plugin_test', '_transient_timeout_other_plugin_test' ), $transients, 'Only Feriae transients are deleted.' );
		$this->assertSame( array(), $this->scheduled() );
	}
}
