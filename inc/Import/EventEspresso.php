<?php
/**
 * Importer for Event Espresso (4 and 5).
 *
 * @package Feriae
 */

namespace Feriae\Import;

use DateTimeImmutable;
use DateTimeZone;
use Feriae\Attendance\Fields;
use Feriae\Attendance\Money;
use Feriae\Attendance\Schema;
use Feriae\Attendance\TicketTypes;
use Feriae\Content\EventStatus;
use Feriae\Content\Meta;
use Feriae\Content\PostTypes;
use Feriae\Modules\Recurrence\Recurrence;
use Feriae\Modules\Tickets\Module as Tickets;
use Feriae\Occurrences\Sync;
use Feriae\Settings;

/**
 * Converts an Event Espresso site in place, as the TEC importer does: events
 * and venues keep their post ids, content, and images; their post type
 * changes, and Feriae meta is written next to EE's tables, which stay for a
 * rollback. Tickets, transactions (orders), registrations (attendees),
 * question answers, and wait-listed registrations are copied.
 *
 * EE stores times in UTC (wp_esp_datetime, wp_esp_ticket); they become local
 * times in the event's timezone (or the site's). An event's first date is
 * its date; further dates become extra dates (rdates). Each ticket's final
 * pre-tax price (TKT_price) is used as is: EE's price rows can disagree with
 * it. What has no equivalent (taxes, discounts, payment records, approval
 * workflow, ticket visibility) is left in EE's tables and listed in the report.
 *
 * Every step can run again: posts are matched by id, table rows by ImportMap.
 */
final class EventEspresso implements Source {

	public const ID = 'ee';

	/** EE post type => Feriae post type. */
	public const TYPES = array(
		'espresso_venues' => PostTypes::VENUE,
		'espresso_events' => PostTypes::EVENT,
	);

	private const FIELD_TYPES = array(
		'TEXT'          => 'text',
		'TEXTAREA'      => 'textarea',
		'HTML_TEXTAREA' => 'textarea',
		'EMAIL'         => 'email',
		'DECIMAL'       => 'number',
		'INTEGER'       => 'number',
		'DATE'          => 'date',
		'CHECKBOX'      => 'checkbox',
		'MULTI_SELECT'  => 'checkbox',
		'DROPDOWN'      => 'select',
		'RADIO_BTN'     => 'radio',
		'US_PHONE'      => 'tel',
		'INTL_PHONE'    => 'tel',
		'STATE'         => 'text',
		'COUNTRY'       => 'text',
		'YEAR'          => 'number',
	);

	/** Transaction status => order status. */
	private const ORDER_STATUSES = array(
		'TCM' => 'completed', // Complete.
		'TOP' => 'completed', // Overpaid.
		'TIN' => 'expired',   // Incomplete.
		'TAB' => 'expired',   // Abandoned.
		'TFL' => 'failed',
		'TPN' => 'pending',
	);

	/** Registration status => attendee status; null: not an attendee. */
	private const ATTENDEE_STATUSES = array(
		'RAP' => 'going',     // Approved.
		'RPP' => 'pending',   // Pending payment.
		'RNA' => 'pending',   // Not approved (yet).
		'RCN' => 'cancelled',
		'RDC' => 'cancelled', // Declined.
		'RWL' => null,        // Wait list: imported as waitlist entries.
		'RIC' => null,        // Incomplete checkout: skipped.
	);

	/** @var callable(string): void */
	private $log;

	/** @var array<string, mixed> */
	private array $report = array();

	/** @var array<int, array{fields: array, keys: array<int, string>, details: string}> Questions per event. */
	private array $questions = array();

	public function __construct( ?callable $log = null ) {
		$this->log = $log ?? static function ( string $message ): void {};
	}

	public static function id(): string {
		return self::ID;
	}

	public static function name(): string {
		return 'Event Espresso';
	}

	public static function label(): string {
		return self::profile()['edition'];
	}

	/**
	 * What this site's Event Espresso is, from its data (the plugin may be
	 * off by the time of an import): the version, and which parts have
	 * something to import. The import runs only the steps that apply.
	 *
	 * @return array{edition: string, version: string, features: array<string, bool>}
	 */
	public static function profile(): array {
		global $wpdb;
		$p       = $wpdb->prefix;
		$version = self::plugin_version();
		if ( '' === $version ) {
			// EE records each version it ran (espresso_db_update: version => times).
			$runs    = array_keys( (array) get_option( 'espresso_db_update', array() ) );
			$version = $runs ? (string) max( array_map( 'strval', $runs ) ) : '';
		}
		$has   = static fn( string $table ): bool => self::table_exists( $table );
		$count = static fn( string $sql ): int => (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
		// phpcs:disable WordPress.DB
		$features = array(
			'venues'                    => $count( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'espresso_venues' AND post_status <> 'auto-draft'" ) > 0,
			'categories'                => $count( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'espresso_event_categories'" ) > 0,
			'events with several dates' => $has( 'esp_datetime' ) && $count( "SELECT COUNT(*) FROM ( SELECT EVT_ID FROM {$p}esp_datetime WHERE DTT_deleted = 0 GROUP BY EVT_ID HAVING COUNT(*) > 1 ) x" ) > 0,
			'tickets'                   => $has( 'esp_ticket' ) && $count( "SELECT COUNT(*) FROM {$p}esp_ticket WHERE TKT_deleted = 0" ) > 0,
			'registrations'             => $has( 'esp_registration' ) && $count( "SELECT COUNT(*) FROM {$p}esp_registration WHERE REG_deleted = 0" ) > 0,
			'custom questions'          => $has( 'esp_question' ) && $count( "SELECT COUNT(*) FROM {$p}esp_question WHERE QST_deleted = 0 AND ( QST_system = '' OR QST_system IS NULL )" ) > 0,
			'wait lists'                => $has( 'esp_registration' ) && $count( "SELECT COUNT(*) FROM {$p}esp_registration WHERE STS_ID = 'RWL' AND REG_deleted = 0" ) > 0,
		);
		// phpcs:enable
		$major = (int) $version;
		return array(
			'edition'  => $major ? 'Event Espresso ' . $major : 'Event Espresso',
			'version'  => $version,
			'features' => $features,
		);
	}

	private static function plugin_version(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( str_starts_with( $file, 'event-espresso-core' ) ) {
				return (string) ( $data['Version'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * The profile as the preview and report show it.
	 *
	 * @param array<string, mixed> $profile profile().
	 * @return array<string, mixed>
	 */
	private static function describe( array $profile ): array {
		return array(
			'plugin'       => trim( 'Event Espresso ' . $profile['version'] ),
			'has data for' => array_keys( array_filter( $profile['features'] ) ) ?: array( 'events only' ),
		);
	}

	/**
	 * Whether the site has EE data to import (its tables and events).
	 */
	public static function detected(): bool {
		global $wpdb;
		if ( ! self::table_exists( 'esp_datetime' ) ) {
			return false;
		}
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->posts} WHERE post_type = 'espresso_events' AND post_status NOT IN ('auto-draft') LIMIT 1" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Plugin folders to turn off once the data is converted.
	 */
	public static function owns_plugin( string $dir ): bool {
		return str_starts_with( $dir, 'event-espresso' ) || str_starts_with( $dir, 'eea-' ) || str_starts_with( $dir, 'espresso-' );
	}

	public static function remaining(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'espresso_events' AND post_status NOT IN ('auto-draft')" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * @return array<string, mixed>
	 */
	public function preview(): array {
		global $wpdb;
		if ( ! self::table_exists( 'esp_datetime' ) ) {
			return array( 'error' => 'Event Espresso tables (wp_esp_datetime) not found.' );
		}
		$p   = $wpdb->prefix;
		$out = array( 'detected' => self::describe( self::profile() ) );
		// phpcs:disable WordPress.DB
		foreach ( self::TYPES as $from => $to ) {
			$out[ $from ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft'", $from ) );
		}
		$out['categories']               = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'espresso_event_categories'" );
		$out['events with several dates'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( SELECT EVT_ID FROM {$p}esp_datetime d JOIN {$wpdb->posts} e ON e.ID = d.EVT_ID WHERE d.DTT_deleted = 0 GROUP BY EVT_ID HAVING COUNT(*) > 1 ) x" );
		$out['tickets']                  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT t.TKT_ID) FROM {$p}esp_ticket t JOIN {$p}esp_datetime_ticket dt ON dt.TKT_ID = t.TKT_ID JOIN {$p}esp_datetime d ON d.DTT_ID = dt.DTT_ID JOIN {$wpdb->posts} e ON e.ID = d.EVT_ID WHERE t.TKT_deleted = 0" );
		$out['transactions (orders)']    = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT r.TXN_ID) FROM {$p}esp_registration r JOIN {$wpdb->posts} e ON e.ID = r.EVT_ID WHERE r.REG_deleted = 0 AND r.STS_ID <> 'RIC'" );
		$out['registrations (attendees)'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}esp_registration r JOIN {$wpdb->posts} e ON e.ID = r.EVT_ID WHERE r.REG_deleted = 0 AND r.STS_ID NOT IN ('RIC', 'RWL')" );
		$out['wait-listed registrations'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}esp_registration r JOIN {$wpdb->posts} e ON e.ID = r.EVT_ID WHERE r.REG_deleted = 0 AND r.STS_ID = 'RWL'" );
		$out['incomplete checkouts (skipped)'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}esp_registration WHERE STS_ID = 'RIC'" );
		// phpcs:enable
		return $out;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function run(): array {
		if ( ! self::table_exists( 'esp_datetime' ) ) {
			return array( 'error' => 'Event Espresso tables (wp_esp_datetime) not found.' );
		}
		ImportMap::install();
		Schema::maybe_install();
		$sync = Sync::instance();
		$sync->suspend();
		wp_defer_term_counting( true );

		$features               = self::profile()['features'];
		$this->report['source'] = self::describe( self::profile() );
		$steps                  = array(
			'settings'             => true,
			'categories'           => $features['categories'],
			'convert_posts'        => true,
			'venues'               => $features['venues'],
			'events'               => true,
			'tickets'              => $features['tickets'] || $features['registrations'],
			'orders_and_attendees' => $features['registrations'],
			'menus'                => true,
		);
		foreach ( $steps as $step => $applies ) {
			if ( $applies ) {
				$this->{$step}();
			}
		}

		wp_defer_term_counting( false );
		$sync->resume();
		$this->step( 'Rebuilding occurrences' );
		$this->report['occurrences'] = $sync->rebuild_all();
		update_option( \Feriae\Installer::FLUSH_OPTION, 1 );

		$this->report['not imported'] = array(
			'taxes, discounts, and surcharges (ticket prices are EE\'s final pre-tax prices)',
			'payment records and gateway details (orders keep their totals and status)',
			'registration approval workflow, ticket visibility, and minimum quantities',
		);
		$this->report['verify'] = $this->verify();
		return $this->report;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function verify(): array {
		global $wpdb;
		$p   = $wpdb->prefix;
		$out = array( 'detected' => self::describe( self::profile() ) );
		// phpcs:disable WordPress.DB
		foreach ( self::TYPES as $from => $to ) {
			$out[ $to ] = array(
				'converted'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_feriae_source_ee' AND m.meta_value = %s AND p.post_type = %s", $from, $to ) ),
				'still EE type' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft'", $from ) ),
			);
		}
		$out['attendees']    = array(
			'EE registrations' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}esp_registration r JOIN {$wpdb->posts} e ON e.ID = r.EVT_ID WHERE r.REG_deleted = 0 AND r.STS_ID NOT IN ('RIC', 'RWL')" ),
			'imported'         => count( ImportMap::all( 'ee_attendee' ) ),
		);
		$out['orders']       = array( 'imported' => count( ImportMap::all( 'ee_order' ) ) );
		$out['ticket types'] = array( 'imported' => count( ImportMap::all( 'ee_ticket' ) ) );

		// Every EE date of a published event must be a Feriae date.
		$have = array();
		foreach ( $wpdb->get_results( 'SELECT event_id, start_local FROM ' . \Feriae\Installer::occurrences_table() ) as $row ) {
			$have[ $row->event_id . '|' . $row->start_local ] = true;
		}
		$missing = array();
		$checked = 0;
		foreach ( $wpdb->get_results( "SELECT d.EVT_ID, d.DTT_EVT_start FROM {$p}esp_datetime d JOIN {$wpdb->posts} e ON e.ID = d.EVT_ID WHERE d.DTT_deleted = 0 AND e.post_status = 'publish' AND e.post_type = '" . PostTypes::EVENT . "'" ) as $row ) {
			++$checked;
			$local = self::local( (string) $row->DTT_EVT_start, self::timezone( (int) $row->EVT_ID ) );
			if ( $local && ! isset( $have[ $row->EVT_ID . '|' . $local ] ) ) {
				$missing[] = $row->EVT_ID . ' @ ' . $local;
			}
		}
		$out['dates'] = array(
			'EE dates checked'  => $checked,
			'missing in Feriae' => count( $missing ),
			'examples'          => array_slice( $missing, 0, 10 ),
		);
		// phpcs:enable
		return $out;
	}

	/**
	 * @return array<string, int>
	 */
	public function rollback(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB
		$out = array();
		foreach ( self::TYPES as $from => $to ) {
			$out[ $from ] = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_feriae_source_ee' AND m.meta_value = %s SET p.post_type = %s WHERE p.post_type = %s", $from, $from, $to ) );
		}
		// Post statuses (sold out, cancelled) and slugs that had to change.
		foreach ( $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_feriae_source_status', '_feriae_source_slug') AND post_id IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_feriae_source_ee' )" ) as $row ) {
			$wpdb->update( $wpdb->posts, array( '_feriae_source_status' === $row->meta_key ? 'post_status' : 'post_name' => $row->meta_value ), array( 'ID' => (int) $row->post_id ) );
			clean_post_cache( (int) $row->post_id );
		}
		$out['categories'] = (int) $wpdb->query( "UPDATE {$wpdb->term_taxonomy} tt JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = '_feriae_source_ee' SET tt.taxonomy = 'espresso_event_categories' WHERE tt.taxonomy = '" . PostTypes::CATEGORY . "'" );
		foreach ( array( 'ee_attendee' => Schema::attendees(), 'ee_order' => Schema::orders(), 'ee_ticket' => Schema::ticket_types(), 'ee_waitlist' => Schema::waitlist() ) as $source => $table ) {
			$ids = ImportMap::all( $source );
			foreach ( array_chunk( array_values( $ids ), 500 ) as $chunk ) {
				$in = implode( ',', array_map( 'intval', $chunk ) );
				if ( 'ee_order' === $source ) {
					$wpdb->query( 'DELETE FROM ' . Schema::order_items() . " WHERE order_id IN ({$in})" );
				}
				$wpdb->query( "DELETE FROM {$table} WHERE id IN ({$in})" );
			}
			$out[ $source ] = count( $ids );
			ImportMap::forget( $source );
		}
		foreach ( self::TYPES + array( 'espresso_event_categories' => PostTypes::CATEGORY ) as $from => $to ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} m JOIN {$wpdb->postmeta} s ON s.post_id = m.post_id AND s.meta_key = '_feriae_source_ee' SET m.meta_value = %s WHERE m.meta_key = '_menu_item_object' AND m.meta_value = %s", $from, $to ) );
		}
		$events = array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_feriae_source_ee' AND meta_value = 'espresso_events'" ) );
		foreach ( array_chunk( $events, 500 ) as $chunk ) {
			$wpdb->query( 'DELETE FROM ' . \Feriae\Installer::occurrences_table() . ' WHERE event_id IN (' . implode( ',', $chunk ) . ')' );
		}
		// phpcs:enable
		update_option( \Feriae\Installer::FLUSH_OPTION, 1 );
		return $out;
	}

	private function settings(): void {
		$this->step( 'Settings' );
		$settings = feriae()->settings();
		$current  = $settings->all();
		$config   = get_option( 'ee_config' );
		$currency = is_object( $config ) && isset( $config->currency->code ) ? strtoupper( (string) $config->currency->code ) : '';
		$changes  = array( 'register_event_type' => true );
		if ( preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			$changes['currency'] = $currency;
		}
		update_option( Settings::OPTION, Settings::sanitize( array_merge( $current, $changes ) ) );
		// Only the modules this site's data needs.
		$features = self::profile()['features'];
		$needed   = array( 'ical', 'recurrence' );
		if ( $features['tickets'] || $features['registrations'] ) {
			array_push( $needed, 'rsvp', 'tickets' );
		}
		update_option( Settings::MODULES_OPTION, array_values( array_unique( array_merge( $settings->enabled_modules(), $needed ) ) ) );
		update_option( 'feriae_setup_complete', 1 );
		$this->report['settings'] = array( 'currency' => $changes['currency'] ?? $current['currency'] );
	}

	private function categories(): void {
		global $wpdb;
		$this->step( 'Categories' );
		// phpcs:disable WordPress.DB
		$merged = 0;
		$moved  = array();
		foreach ( $wpdb->get_results( "SELECT tt.term_taxonomy_id, tt.term_id, t.slug FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'espresso_event_categories'" ) as $term ) {
			$existing = get_term_by( 'slug', $term->slug, PostTypes::CATEGORY );
			if ( $existing ) {
				// The site already has this category (from another import): add EE's events to it.
				foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $term->term_taxonomy_id ) ) as $object ) {
					wp_set_object_terms( (int) $object, array( $existing->term_id ), PostTypes::CATEGORY, true );
				}
				++$merged;
				continue;
			}
			update_term_meta( (int) $term->term_id, '_feriae_source_ee', 'espresso_event_categories' );
			$moved[] = (int) $term->term_id;
		}
		if ( $moved ) {
			$wpdb->query( "UPDATE {$wpdb->term_taxonomy} SET taxonomy = '" . PostTypes::CATEGORY . "' WHERE term_id IN (" . implode( ',', $moved ) . ") AND taxonomy = 'espresso_event_categories'" );
			clean_term_cache( $moved, '', false );
		}
		// phpcs:enable
		$this->report['categories'] = array(
			'converted'                  => count( $moved ),
			'joined an existing category' => $merged,
		);
	}

	/**
	 * Post types change in place. Sold-out events are published events in
	 * Feriae (tickets show sold out); cancelled and postponed ones are
	 * published with that status. A slug another Feriae post already uses
	 * gets a unique one; the old one is kept so old links redirect.
	 */
	private function convert_posts(): void {
		global $wpdb;
		$this->step( 'Events and venues' );
		// phpcs:disable WordPress.DB
		foreach ( self::TYPES as $from => $to ) {
			// Read from the table, not the post cache: this is what gets converted.
			$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status, post_name, post_parent FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft'", $from ) );
			$ids     = array_map( static fn( $row ) => (int) $row->ID, $rows );
			$renamed = 0;
			foreach ( $rows as $post ) {
				$id   = (int) $post->ID;
				$data = array( 'post_type' => $to );
				if ( in_array( $post->post_status, array( 'sold_out', 'cancelled', 'postponed' ), true ) ) {
					update_post_meta( $id, '_feriae_source_status', $post->post_status );
					$data['post_status'] = 'publish';
				}
				$clash = '' !== $post->post_name && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND ID <> %d LIMIT 1", $to, $post->post_name, $id ) );
				if ( $clash ) {
					update_post_meta( $id, '_feriae_source_slug', $post->post_name );
					add_post_meta( $id, '_wp_old_slug', $post->post_name );
					$data['post_name'] = wp_unique_post_slug( $post->post_name, $id, 'publish', $to, (int) $post->post_parent );
					++$renamed;
				}
				// The old address, for the redirect from EE's URL (see Redirects).
				clean_post_cache( $id );
				update_post_meta( $id, '_feriae_source_path', trim( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ), '/' ) );
				$wpdb->update( $wpdb->posts, $data, array( 'ID' => $id ) );
				update_post_meta( $id, '_feriae_source_ee', $from );
				clean_post_cache( $id );
			}
			$this->report['converted'][ $to ] = count( $ids );
			if ( $renamed ) {
				$this->report['notes'][] = sprintf( '%d %s had a slug another Feriae post already used; they got new slugs, and their old addresses redirect.', $renamed, PostTypes::EVENT === $to ? 'events' : 'venues' );
			}
		}
		// phpcs:enable
	}

	private function venues(): void {
		global $wpdb;
		$this->step( 'Venue details' );
		$p = $wpdb->prefix;
		// phpcs:ignore WordPress.DB
		$rows = $wpdb->get_results( "SELECT v.*, s.STA_abbrev, s.STA_name, c.CNT_name FROM {$p}esp_venue_meta v LEFT JOIN {$p}esp_state s ON s.STA_ID = v.STA_ID LEFT JOIN {$p}esp_country c ON c.CNT_ISO = v.CNT_ISO" );
		foreach ( $rows as $row ) {
			$id = (int) $row->VNU_ID;
			if ( PostTypes::VENUE !== get_post_type( $id ) ) {
				continue;
			}
			$values = array(
				'_feriae_address'     => trim( implode( ', ', array_filter( array( trim( (string) $row->VNU_address ), trim( (string) ( $row->VNU_address2 ?? '' ) ) ) ) ) ),
				'_feriae_city'        => trim( (string) $row->VNU_city ),
				'_feriae_region'      => trim( (string) ( $row->STA_name ?: $row->STA_abbrev ) ),
				'_feriae_postal_code' => trim( (string) $row->VNU_zip ),
				'_feriae_country'     => trim( (string) ( $row->CNT_name ?: $row->CNT_ISO ) ),
				'_feriae_phone'       => trim( (string) $row->VNU_phone ),
				'_feriae_website'     => esc_url_raw( trim( (string) $row->VNU_url ) ),
			);
			foreach ( $values as $key => $value ) {
				if ( '' !== $value ) {
					update_post_meta( $id, $key, $value );
				}
			}
		}
	}

	private function events(): void {
		global $wpdb;
		$this->step( 'Event dates, places, and links' );
		$p = $wpdb->prefix;
		// phpcs:disable WordPress.DB
		$meta = array();
		foreach ( $wpdb->get_results( "SELECT * FROM {$p}esp_event_meta" ) as $row ) {
			$meta[ (int) $row->EVT_ID ] = $row;
		}
		$legacy_venue = array();
		if ( self::table_exists( 'esp_event_venue' ) ) {
			foreach ( $wpdb->get_results( "SELECT EVT_ID, VNU_ID FROM {$p}esp_event_venue ORDER BY EVV_primary DESC" ) as $row ) {
				$legacy_venue[ (int) $row->EVT_ID ] ??= (int) $row->VNU_ID;
			}
		}
		$dates = array();
		foreach ( $wpdb->get_results( "SELECT * FROM {$p}esp_datetime WHERE DTT_deleted = 0 ORDER BY EVT_ID, DTT_order, DTT_EVT_start" ) as $row ) {
			$dates[ (int) $row->EVT_ID ][] = $row;
		}
		// phpcs:enable

		$several = 0;
		$undated = array();
		foreach ( $this->converted( PostTypes::EVENT ) as $id ) {
			$tz     = self::timezone( $id );
			$own    = $dates[ $id ] ?? array();
			$values = array( '_feriae_timezone' => $tz->getName() );
			if ( $own ) {
				$first                    = $own[0];
				$values['_feriae_start']  = (string) self::local( (string) $first->DTT_EVT_start, $tz );
				$values['_feriae_end']    = (string) self::local( (string) $first->DTT_EVT_end, $tz );
				$values['_feriae_all_day'] = false;
				if ( count( $own ) > 1 ) {
					// Further dates as extra dates of the same event.
					$values[ Recurrence::META_KEY ] = array(
						'rrule'   => '',
						'rdates'  => array_values( array_filter( array_map( static fn( $d ) => self::local( (string) $d->DTT_EVT_start, $tz ), array_slice( $own, 1 ) ) ) ),
						'exdates' => array(),
					);
					++$several;
				}
			} else {
				$undated[] = $id;
			}
			$m        = $meta[ $id ] ?? null;
			$venue_id = (int) ( $m->VNU_ID ?? 0 ) ?: (int) ( $own[0]->VNU_ID ?? 0 ) ?: (int) ( $legacy_venue[ $id ] ?? 0 );
			if ( $venue_id && PostTypes::VENUE === get_post_type( $venue_id ) ) {
				$values['_feriae_venue_id'] = $venue_id;
			}
			if ( ! empty( $m->EVT_external_URL ) ) {
				$values['_feriae_registration_url'] = esc_url_raw( (string) $m->EVT_external_URL );
			}
			$source = (string) get_post_meta( $id, '_feriae_source_status', true );
			if ( in_array( $source, array( 'cancelled', 'postponed' ), true ) ) {
				$values['_feriae_status'] = 'cancelled' === $source ? EventStatus::CANCELLED : EventStatus::POSTPONED;
			}
			foreach ( $values as $key => $value ) {
				update_post_meta( $id, $key, $value );
			}
		}
		$this->report['events with several dates'] = $several;
		if ( $several ) {
			$this->report['notes'][] = sprintf( '%d events had several EE dates: the first is the event date, the rest are extra dates. Each extra date takes the first one\'s length, and tickets now cover every date.', $several );
		}
		if ( $undated ) {
			$this->report['notes'][] = sprintf( '%d events had no dates in Event Espresso, so they are not on the calendar (ids: %s).', count( $undated ), implode( ', ', array_slice( $undated, 0, 20 ) ) );
		}
	}

	/**
	 * Questions asked for an event (its question groups, without EE's system
	 * questions: name, email, and address come with each attendee).
	 *
	 * @return array{fields: array<int, array<string, mixed>>, keys: array<int, string>, details: string}
	 */
	private function questions_for( int $event_id ): array {
		global $wpdb;
		if ( isset( $this->questions[ $event_id ] ) ) {
			return $this->questions[ $event_id ];
		}
		$p = $wpdb->prefix;
		// phpcs:disable WordPress.DB
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT q.*, MAX(e.EQG_additional) AS additional, MIN(g.QSG_ID) AS grp FROM {$p}esp_event_question_group e
				JOIN {$p}esp_question_group_question g ON g.QSG_ID = e.QSG_ID
				JOIN {$p}esp_question q ON q.QST_ID = g.QST_ID
				WHERE e.EVT_ID = %d AND q.QST_deleted = 0
				GROUP BY q.QST_ID ORDER BY MIN(g.QSG_ID), MIN(g.QGQ_order)",
				$event_id
			)
		);
		$personal_for_each = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$p}esp_event_question_group WHERE EVT_ID = %d AND QSG_ID = 1 AND EQG_additional = 1", $event_id ) );
		// phpcs:enable
		$fields = array();
		$keys   = array();
		$used   = array();
		foreach ( $rows as $q ) {
			if ( ! empty( $q->QST_system ) || ! isset( self::FIELD_TYPES[ strtoupper( (string) $q->QST_type ) ] ) || 'EMAIL_CONFIRM' === strtoupper( (string) $q->QST_type ) ) {
				continue;
			}
			$label = trim( wp_strip_all_tags( (string) ( $q->QST_display_text ?: $q->QST_admin_label ) ) );
			$key   = substr( sanitize_key( (string) ( $q->QST_admin_label ?: $label ) ), 0, 40 ) ?: 'question-' . (int) $q->QST_ID;
			$base  = $key;
			for ( $n = 2; in_array( $key, $used, true ); $n++ ) {
				$key = substr( $base, 0, 36 ) . '-' . $n;
			}
			$used[]                    = $key;
			$keys[ (int) $q->QST_ID ] = $key;
			$type                      = self::FIELD_TYPES[ strtoupper( (string) $q->QST_type ) ];
			$options                   = in_array( $type, Fields::CHOICE_TYPES, true )
				? array_values( array_map( 'strval', $wpdb->get_col( $wpdb->prepare( "SELECT QSO_value FROM {$wpdb->prefix}esp_question_option WHERE QST_ID = %d AND QSO_deleted = 0 ORDER BY QSO_order", (int) $q->QST_ID ) ) ) ) // phpcs:ignore WordPress.DB
				: array();
			$fields[] = array(
				'key'      => $key,
				'type'     => $type,
				'label'    => $label,
				'required' => ! empty( $q->QST_required ),
				'help'     => '',
				'options'  => $options,
			);
		}
		return $this->questions[ $event_id ] = array(
			'fields'  => Fields::sanitize( $fields ),
			'keys'    => $keys,
			// EE asking name and email of every seat: each attendee gives theirs.
			'details' => $personal_for_each ? 'required' : 'none',
		);
	}

	/**
	 * EE tickets become ticket types (with the event's questions); deleted
	 * tickets that sold seats become archived types.
	 */
	private function tickets(): void {
		global $wpdb;
		$this->step( 'Tickets and questions' );
		$p = $wpdb->prefix;
		// phpcs:ignore WordPress.DB
		$rows = $wpdb->get_results(
			"SELECT t.*, d.EVT_ID, MIN(NULLIF(d.DTT_reg_limit, -1)) AS reg_limit FROM {$p}esp_ticket t
			JOIN {$p}esp_datetime_ticket dt ON dt.TKT_ID = t.TKT_ID
			JOIN {$p}esp_datetime d ON d.DTT_ID = dt.DTT_ID
			GROUP BY t.TKT_ID, d.EVT_ID ORDER BY d.EVT_ID, t.TKT_order, t.TKT_ID"
		);
		$meta = array();
		foreach ( $wpdb->get_results( "SELECT EVT_ID, EVT_additional_limit FROM {$p}esp_event_meta" ) as $row ) { // phpcs:ignore WordPress.DB
			$meta[ (int) $row->EVT_ID ] = (int) $row->EVT_additional_limit;
		}
		$by_event = array();
		foreach ( $rows as $row ) {
			if ( PostTypes::EVENT === get_post_type( (int) $row->EVT_ID ) && get_post_meta( (int) $row->EVT_ID, '_feriae_source_ee', true ) ) {
				$by_event[ (int) $row->EVT_ID ][] = $row;
			}
		}

		$types    = new TicketTypes();
		$archived = 0;
		foreach ( $by_event as $event_id => $tickets ) {
			$asked   = $this->questions_for( $event_id );
			$tz      = self::timezone( $event_id );
			$entries = array_values( array_filter( (array) get_post_meta( $event_id, Tickets::META_KEY, true ), static fn( $e ) => is_array( $e ) && ! str_starts_with( (string) ( $e['key'] ?? '' ), 'ee' ) ) );
			$retired = array();
			foreach ( $tickets as $t ) {
				$qty      = (int) $t->TKT_qty;
				$limit    = (int) $t->reg_limit;
				$capacity = $qty > 0 && $limit > 0 ? min( $qty, $limit ) : max( $qty, $limit, 0 );
				$max      = (int) $t->TKT_max > 0 ? (int) $t->TKT_max : ( $meta[ $event_id ] ?? 10 );
				$entry    = array(
					'key'              => 'ee' . (int) $t->TKT_ID,
					'name'             => (string) $t->TKT_name,
					'description'      => wp_strip_all_tags( (string) $t->TKT_description ),
					'price'            => number_format( (float) $t->TKT_price, 2, '.', '' ),
					'capacity'         => $capacity,
					'max_per_order'    => max( 1, min( 100, $max ) ),
					'sale_start'       => (string) self::local( (string) $t->TKT_start_date, $tz ),
					'sale_end'         => (string) self::local( (string) $t->TKT_end_date, $tz ),
					'attendee_details' => $asked['details'],
					'fields'           => $asked['fields'],
				);
				if ( empty( $t->TKT_deleted ) ) {
					$entries[] = $entry;
				} else {
					$retired[] = $entry;
				}
			}
			update_post_meta( $event_id, Tickets::META_KEY, Tickets::sanitize_types( $entries ) );
			Tickets::sync( $event_id );
			foreach ( $tickets as $t ) {
				$type = $types->find( $event_id, Tickets::KEY_PREFIX . 'ee' . (int) $t->TKT_ID );
				if ( $type ) {
					ImportMap::set( 'ee_ticket', (int) $t->TKT_ID, $type->id );
				}
			}
			// Deleted tickets: kept as archived types only when they sold seats.
			foreach ( Tickets::sanitize_types( $retired ) as $entry ) {
				$source = (int) substr( $entry['key'], 2 );
				$sold   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}esp_registration WHERE TKT_ID = %d AND REG_deleted = 0", $source ) ); // phpcs:ignore WordPress.DB
				if ( ! $sold ) {
					continue;
				}
				$id = $types->upsert(
					$event_id,
					Tickets::KEY_PREFIX . $entry['key'],
					array(
						'kind'     => 'paid',
						'name'     => $entry['name'],
						'currency' => \Feriae\Modules\Tickets\Checkout::currency(),
						'status'   => 'archived',
						'settings' => array(
							'fields'           => $entry['fields'],
							'attendee_details' => $entry['attendee_details'],
						),
					)
				);
				ImportMap::set( 'ee_ticket', $source, $id );
				++$archived;
			}
		}
		$this->report['ticket types'] = count( ImportMap::all( 'ee_ticket' ) );
		if ( $archived ) {
			$this->report['notes'][] = "{$archived} deleted EE tickets were kept as archived ticket types, because they have attendees.";
		}
	}

	/**
	 * Transactions become orders; registrations become attendees (one per
	 * seat, with that seat's answers); wait-listed ones join the waitlist.
	 */
	private function orders_and_attendees(): void {
		global $wpdb;
		$this->step( 'Orders, attendees, and waitlists' );
		$p        = $wpdb->prefix;
		$tickets  = ImportMap::all( 'ee_ticket' );
		$orders   = ImportMap::all( 'ee_order' );
		$done     = ImportMap::all( 'ee_attendee' );
		$waiting  = ImportMap::all( 'ee_waitlist' );
		$types    = new TicketTypes();
		$currency = \Feriae\Modules\Tickets\Checkout::currency();
		$skipped  = array();
		$imported = 0;
		$listed   = 0;
		$now      = gmdate( 'Y-m-d H:i:s' );

		// phpcs:disable WordPress.DB
		$rows = $wpdb->get_results(
			"SELECT r.*, a.ATT_fname, a.ATT_lname, a.ATT_email, t.STS_ID AS TXN_STS, t.TXN_total, t.TXN_timestamp, t.PMD_ID
			FROM {$p}esp_registration r
			JOIN {$wpdb->posts} e ON e.ID = r.EVT_ID
			LEFT JOIN {$p}esp_attendee_meta a ON a.ATT_ID = r.ATT_ID
			LEFT JOIN {$p}esp_transaction t ON t.TXN_ID = r.TXN_ID
			WHERE r.REG_deleted = 0 AND e.post_type = '" . PostTypes::EVENT . "'
			ORDER BY r.TXN_ID, r.REG_count"
		);
		$gateways = array();
		foreach ( $wpdb->get_results( "SELECT PMD_ID, PMD_type FROM {$p}esp_payment_method" ) as $row ) {
			$gateways[ (int) $row->PMD_ID ] = strtolower( (string) $row->PMD_type );
		}

		foreach ( $rows as $row ) {
			$reg = (int) $row->REG_ID;
			if ( isset( $done[ $reg ] ) || isset( $waiting[ $reg ] ) ) {
				continue;
			}
			$type_id = $tickets[ (int) $row->TKT_ID ] ?? null;
			if ( ! $type_id ) {
				$skipped['ticket not imported'] = ( $skipped['ticket not imported'] ?? 0 ) + 1;
				continue;
			}
			$status = self::ATTENDEE_STATUSES[ $row->STS_ID ] ?? 'pending';
			$name   = trim( (string) $row->ATT_fname . ' ' . (string) $row->ATT_lname );
			$email  = (string) $row->ATT_email;

			if ( 'RWL' === $row->STS_ID ) {
				$occurrence = feriae()->occurrences()->by_sequence( (int) $row->EVT_ID, 0 );
				$wpdb->insert(
					Schema::waitlist(),
					array(
						'uuid'           => wp_generate_uuid4(),
						'ticket_type_id' => $type_id,
						'event_id'       => (int) $row->EVT_ID,
						'name'           => mb_substr( $name, 0, 200 ),
						'email'          => mb_substr( $email, 0, 200 ),
						'quantity'       => 1,
						'status'         => $occurrence && $occurrence->has_ended() ? 'expired' : 'waiting',
						'created_utc'    => (string) $row->REG_date,
						'updated_utc'    => (string) $row->REG_date,
					)
				);
				ImportMap::set( 'ee_waitlist', $reg, (int) $wpdb->insert_id );
				++$listed;
				continue;
			}
			if ( 'RIC' === $row->STS_ID ) {
				$skipped['incomplete checkout'] = ( $skipped['incomplete checkout'] ?? 0 ) + 1;
				continue;
			}

			$txn      = (int) $row->TXN_ID;
			$order_id = 0;
			$group    = wp_generate_uuid4();
			if ( $txn ) {
				if ( ! isset( $orders[ $txn ] ) ) {
					$gateway = $gateways[ (int) $row->PMD_ID ] ?? '';
					$total   = (float) $row->TXN_total;
					$wpdb->insert(
						Schema::orders(),
						array(
							'uuid'        => wp_generate_uuid4(),
							'event_id'    => (int) $row->EVT_ID,
							'status'      => self::ORDER_STATUSES[ $row->TXN_STS ] ?? 'completed',
							'gateway'     => $total <= 0 ? 'free' : ( str_contains( $gateway, 'paypal' ) ? 'paypal' : ( str_contains( $gateway, 'stripe' ) ? 'stripe' : 'manual' ) ),
							'gateway_ref' => '',
							'name'        => mb_substr( $name, 0, 200 ),
							'email'       => mb_substr( $email, 0, 200 ),
							'total_minor' => Money::to_minor( (string) $total, $currency ),
							'currency'    => $currency,
							'created_utc' => (string) ( $row->TXN_timestamp ?: $row->REG_date ),
							'updated_utc' => (string) ( $row->TXN_timestamp ?: $row->REG_date ),
							'meta'        => (string) wp_json_encode( array( 'imported_from' => 'event-espresso', 'ee_transaction_id' => $txn ) ),
						)
					);
					$orders[ $txn ] = (int) $wpdb->insert_id;
					ImportMap::set( 'ee_order', $txn, $orders[ $txn ] );
					// One item per ticket in the order, at the price paid.
					foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT TKT_ID, COUNT(*) AS qty, MAX(REG_final_price) AS price FROM {$p}esp_registration WHERE TXN_ID = %d AND REG_deleted = 0 AND STS_ID NOT IN ('RIC', 'RWL') GROUP BY TKT_ID", $txn ) ) as $item ) {
						if ( isset( $tickets[ (int) $item->TKT_ID ] ) ) {
							$wpdb->insert(
								Schema::order_items(),
								array(
									'order_id'         => $orders[ $txn ],
									'ticket_type_id'   => $tickets[ (int) $item->TKT_ID ],
									'quantity'         => (int) $item->qty,
									'unit_price_minor' => Money::to_minor( (string) $item->price, $currency ),
								)
							);
						}
					}
				}
				$order_id = $orders[ $txn ];
				$group    = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT uuid FROM ' . Schema::orders() . ' WHERE id = %d', $order_id ) ) ?: $group;
			}

			$answers = array();
			$keys    = $this->questions_for( (int) $row->EVT_ID )['keys'];
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT QST_ID, ANS_value FROM {$p}esp_answer WHERE REG_ID = %d", $reg ) ) as $answer ) {
				$key = $keys[ (int) $answer->QST_ID ] ?? null;
				if ( $key ) {
					// Registrants wrote these. EE stores checkbox answers serialized;
					// never let a stored answer become a PHP object.
					$raw             = (string) $answer->ANS_value;
					$value           = is_serialized( $raw ) ? @unserialize( trim( $raw ), array( 'allowed_classes' => false ) ) : $raw; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
					$value           = is_array( $value ) || is_scalar( $value ) ? $value : '';
					$answers[ $key ] = is_array( $value ) ? array_values( array_map( 'strval', $value ) ) : trim( (string) $value );
				}
			}

			$wpdb->insert(
				Schema::attendees(),
				array(
					'uuid'           => wp_generate_uuid4(),
					'group_uuid'     => $group,
					'order_id'       => $order_id,
					'ticket_type_id' => $type_id,
					'event_id'       => $types->get( $type_id )?->event_id ?? (int) $row->EVT_ID,
					'name'           => mb_substr( $name, 0, 200 ),
					'email'          => mb_substr( $email, 0, 200 ),
					'status'         => $status,
					'security_code'  => mb_substr( (string) $row->REG_code, 0, 16 ),
					'checked_in_utc' => null,
					'created_utc'    => (string) $row->REG_date,
					'updated_utc'    => (string) $row->REG_date,
					'fields'         => (string) wp_json_encode( (object) $answers ),
				)
			);
			ImportMap::set( 'ee_attendee', $reg, (int) $wpdb->insert_id );
			++$imported;
		}
		// phpcs:enable
		foreach ( $tickets as $type_id ) {
			$types->recount( $type_id );
		}
		$this->report['attendees imported'] = $imported;
		$this->report['orders imported']    = count( ImportMap::all( 'ee_order' ) );
		$this->report['waitlist entries']   = $listed;
		if ( $skipped ) {
			$this->report['registrations skipped'] = $skipped;
		}
		unset( $now );
	}

	private function menus(): void {
		global $wpdb;
		$this->step( 'Menus' );
		$changed = 0;
		foreach ( self::TYPES + array( 'espresso_event_categories' => PostTypes::CATEGORY ) as $from => $to ) {
			$changed += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = '_menu_item_object' AND meta_value = %s", $to, $from ) ); // phpcs:ignore WordPress.DB
		}
		$this->report['menu items'] = $changed;
	}

	/**
	 * An event's timezone: EE's per-event one, else the site's.
	 */
	public static function timezone( int $event_id ): DateTimeZone {
		global $wpdb;
		static $cache = array();
		if ( ! isset( $cache[ $event_id ] ) ) {
			$name = self::table_exists( 'esp_event_meta' ) ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT EVT_timezone_string FROM {$wpdb->prefix}esp_event_meta WHERE EVT_ID = %d", $event_id ) ) : ''; // phpcs:ignore WordPress.DB
			try {
				$cache[ $event_id ] = '' !== $name ? new DateTimeZone( $name ) : wp_timezone();
			} catch ( \Exception ) {
				$cache[ $event_id ] = wp_timezone();
			}
		}
		return $cache[ $event_id ];
	}

	/**
	 * An EE UTC datetime as local "Y-m-d H:i:s" in $tz; null when empty.
	 */
	public static function local( string $utc, DateTimeZone $tz ): ?string {
		$utc = trim( $utc );
		if ( '' === $utc || str_starts_with( $utc, '0000' ) ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $utc, new DateTimeZone( 'UTC' ) );
		return $date ? $date->setTimezone( $tz )->format( Meta::DATETIME_FORMAT ) : null;
	}

	/**
	 * @return int[] Converted posts of a Feriae type.
	 */
	private function converted( string $type ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_feriae_source_ee' WHERE p.post_type = %s", $type ) ) ); // phpcs:ignore WordPress.DB
	}

	private static function table_exists( string $name ): bool {
		global $wpdb;
		return $wpdb->prefix . $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $name ) ); // phpcs:ignore WordPress.DB
	}

	private function step( string $name ): void {
		( $this->log )( $name . '…' );
	}
}
