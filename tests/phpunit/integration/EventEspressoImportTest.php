<?php
/**
 * Event Espresso importer against a small EE database (the tables and
 * columns the importer reads, as EE 5 has them).
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Schema;
use Feriae\Import\EventEspresso;
use Feriae\Import\ImportMap;
use Feriae\Tests\TestCase;

final class EventEspressoImportTest extends TestCase {

	private const TABLES = array(
		'esp_datetime'                => 'DTT_ID bigint, EVT_ID bigint, DTT_EVT_start datetime, DTT_EVT_end datetime, DTT_reg_limit int, DTT_deleted tinyint, DTT_order int, VNU_ID bigint',
		'esp_event_meta'              => 'EVT_ID bigint, EVT_timezone_string varchar(50), EVT_external_URL varchar(200), EVT_additional_limit int, VNU_ID bigint',
		'esp_venue_meta'              => 'VNU_ID bigint, VNU_address varchar(200), VNU_address2 varchar(200), VNU_city varchar(100), STA_ID int, CNT_ISO varchar(2), VNU_zip varchar(20), VNU_phone varchar(50), VNU_url varchar(200)',
		'esp_state'                   => 'STA_ID int, STA_abbrev varchar(10), STA_name varchar(100)',
		'esp_country'                 => 'CNT_ISO varchar(2), CNT_name varchar(100)',
		'esp_ticket'                  => 'TKT_ID bigint, TKT_name varchar(200), TKT_description text, TKT_qty int, TKT_max int, TKT_price decimal(12,3), TKT_start_date datetime, TKT_end_date datetime, TKT_deleted tinyint, TKT_order int',
		'esp_datetime_ticket'         => 'DTT_ID bigint, TKT_ID bigint',
		'esp_registration'            => 'REG_ID bigint, EVT_ID bigint, ATT_ID bigint, TXN_ID bigint, TKT_ID bigint, STS_ID varchar(3), REG_date datetime, REG_final_price decimal(12,3), REG_code varchar(50), REG_count int, REG_deleted tinyint',
		'esp_attendee_meta'           => 'ATT_ID bigint, ATT_fname varchar(100), ATT_lname varchar(100), ATT_email varchar(200)',
		'esp_transaction'             => 'TXN_ID bigint, STS_ID varchar(3), TXN_total decimal(12,3), TXN_timestamp datetime, PMD_ID int',
		'esp_payment_method'          => 'PMD_ID int, PMD_type varchar(50)',
		'esp_answer'                  => 'REG_ID bigint, QST_ID bigint, ANS_value text',
		'esp_event_question_group'    => 'EVT_ID bigint, QSG_ID int, EQG_primary tinyint, EQG_additional tinyint',
		'esp_question_group_question' => 'QSG_ID int, QST_ID bigint, QGQ_order int',
		'esp_question'                => 'QST_ID bigint, QST_display_text text, QST_admin_label varchar(100), QST_system varchar(25), QST_type varchar(25), QST_required tinyint, QST_deleted tinyint',
		'esp_question_option'         => 'QST_ID bigint, QSO_value varchar(255), QSO_order int, QSO_deleted tinyint',
	);

	private int $event;
	private int $sold_out;
	private int $cancelled;
	private int $venue;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		// Real tables (the importer looks them up with SHOW TABLES), dropped in tear_down().
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		foreach ( self::TABLES as $table => $columns ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB
			$wpdb->query( "CREATE TABLE {$wpdb->prefix}{$table} ({$columns})" ); // phpcs:ignore WordPress.DB
		}
		update_option( 'timezone_string', 'America/Vancouver' );

		register_post_type( 'espresso_events', array( 'public' => true ) );
		register_post_type( 'espresso_venues', array( 'public' => true ) );
		$this->venue     = self::factory()->post->create( array( 'post_type' => 'espresso_venues', 'post_title' => 'Rogers Forum', 'post_status' => 'publish' ) );
		$this->event     = self::factory()->post->create( array( 'post_type' => 'espresso_events', 'post_title' => 'Canucks Game', 'post_name' => 'canucks-game', 'post_status' => 'publish' ) );
		$this->sold_out  = self::factory()->post->create( array( 'post_type' => 'espresso_events', 'post_title' => 'Movie Night', 'post_status' => 'publish' ) );
		$this->cancelled = self::factory()->post->create( array( 'post_type' => 'espresso_events', 'post_title' => 'Picnic', 'post_status' => 'publish' ) );
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'sold_out' ), array( 'ID' => $this->sold_out ) );
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'cancelled' ), array( 'ID' => $this->cancelled ) );

		$p   = $wpdb->prefix;
		$ins = static fn( string $table, array $row ) => $wpdb->insert( $p . $table, $row );
		$ins( 'esp_state', array( 'STA_ID' => 61, 'STA_abbrev' => 'BC', 'STA_name' => 'British Columbia' ) );
		$ins( 'esp_country', array( 'CNT_ISO' => 'CA', 'CNT_name' => 'Canada' ) );
		$ins( 'esp_venue_meta', array( 'VNU_ID' => $this->venue, 'VNU_address' => '33800 King Rd', 'VNU_address2' => '', 'VNU_city' => 'Abbotsford', 'STA_ID' => 61, 'CNT_ISO' => 'CA', 'VNU_zip' => 'V2S 7M8', 'VNU_phone' => '', 'VNU_url' => '' ) );
		foreach ( array( $this->event, $this->sold_out, $this->cancelled ) as $id ) {
			$ins( 'esp_event_meta', array( 'EVT_ID' => $id, 'EVT_timezone_string' => '', 'EVT_external_URL' => '', 'EVT_additional_limit' => 6, 'VNU_ID' => $id === $this->event ? $this->venue : 0 ) );
		}
		// UTC, as EE stores them: 2030-05-12 02:00 UTC is 2030-05-11 19:00 in Vancouver (PDT).
		$ins( 'esp_datetime', array( 'DTT_ID' => 1, 'EVT_ID' => $this->event, 'DTT_EVT_start' => '2030-05-12 02:00:00', 'DTT_EVT_end' => '2030-05-12 05:00:00', 'DTT_reg_limit' => 100, 'DTT_deleted' => 0, 'DTT_order' => 1, 'VNU_ID' => 0 ) );
		$ins( 'esp_datetime', array( 'DTT_ID' => 2, 'EVT_ID' => $this->sold_out, 'DTT_EVT_start' => '2030-06-01 17:00:00', 'DTT_EVT_end' => '2030-06-01 19:00:00', 'DTT_reg_limit' => -1, 'DTT_deleted' => 0, 'DTT_order' => 1, 'VNU_ID' => 0 ) );
		$ins( 'esp_datetime', array( 'DTT_ID' => 3, 'EVT_ID' => $this->cancelled, 'DTT_EVT_start' => '2030-07-01 17:00:00', 'DTT_EVT_end' => '2030-07-01 19:00:00', 'DTT_reg_limit' => -1, 'DTT_deleted' => 0, 'DTT_order' => 1, 'VNU_ID' => 0 ) );
		$ins( 'esp_ticket', array( 'TKT_ID' => 10, 'TKT_name' => 'Member', 'TKT_description' => '', 'TKT_qty' => 150, 'TKT_max' => -1, 'TKT_price' => 25, 'TKT_start_date' => '2030-01-01 08:00:00', 'TKT_end_date' => '2030-05-11 06:59:00', 'TKT_deleted' => 0, 'TKT_order' => 1 ) );
		$ins( 'esp_ticket', array( 'TKT_ID' => 11, 'TKT_name' => 'Old guest', 'TKT_description' => '', 'TKT_qty' => -1, 'TKT_max' => 2, 'TKT_price' => 0, 'TKT_start_date' => '2030-01-01 08:00:00', 'TKT_end_date' => '2030-05-11 06:59:00', 'TKT_deleted' => 1, 'TKT_order' => 2 ) );
		$ins( 'esp_datetime_ticket', array( 'DTT_ID' => 1, 'TKT_ID' => 10 ) );
		$ins( 'esp_datetime_ticket', array( 'DTT_ID' => 1, 'TKT_ID' => 11 ) );
		$ins( 'esp_question', array( 'QST_ID' => 1, 'QST_display_text' => 'First name', 'QST_admin_label' => 'fname', 'QST_system' => 'fname', 'QST_type' => 'TEXT', 'QST_required' => 1, 'QST_deleted' => 0 ) );
		$ins( 'esp_question', array( 'QST_ID' => 21, 'QST_display_text' => 'Meal', 'QST_admin_label' => 'meal', 'QST_system' => '', 'QST_type' => 'CHECKBOX', 'QST_required' => 0, 'QST_deleted' => 0 ) );
		$ins( 'esp_question_option', array( 'QST_ID' => 21, 'QSO_value' => 'BEEF', 'QSO_order' => 1, 'QSO_deleted' => 0 ) );
		$ins( 'esp_question_option', array( 'QST_ID' => 21, 'QSO_value' => 'VEGGIE', 'QSO_order' => 2, 'QSO_deleted' => 0 ) );
		$ins( 'esp_question_group_question', array( 'QSG_ID' => 1, 'QST_ID' => 1, 'QGQ_order' => 1 ) );
		$ins( 'esp_question_group_question', array( 'QSG_ID' => 5, 'QST_ID' => 21, 'QGQ_order' => 1 ) );
		$ins( 'esp_event_question_group', array( 'EVT_ID' => $this->event, 'QSG_ID' => 1, 'EQG_primary' => 1, 'EQG_additional' => 1 ) );
		$ins( 'esp_event_question_group', array( 'EVT_ID' => $this->event, 'QSG_ID' => 5, 'EQG_primary' => 1, 'EQG_additional' => 1 ) );
		$ins( 'esp_payment_method', array( 'PMD_ID' => 3, 'PMD_type' => 'PayPal_Express' ) );
		$ins( 'esp_transaction', array( 'TXN_ID' => 900, 'STS_ID' => 'TCM', 'TXN_total' => 25, 'TXN_timestamp' => '2030-02-01 18:00:00', 'PMD_ID' => 3 ) );
		$ins( 'esp_attendee_meta', array( 'ATT_ID' => 500, 'ATT_fname' => 'Ada', 'ATT_lname' => 'Lovelace', 'ATT_email' => 'ada@example.org' ) );
		$ins( 'esp_attendee_meta', array( 'ATT_ID' => 501, 'ATT_fname' => 'Bo', 'ATT_lname' => 'Lee', 'ATT_email' => 'bo@example.org' ) );
		$reg = static fn( int $id, int $att, int $txn, int $tkt, string $sts, int $count ) => $ins( 'esp_registration', array( 'REG_ID' => $id, 'EVT_ID' => 0, 'ATT_ID' => $att, 'TXN_ID' => $txn, 'TKT_ID' => $tkt, 'STS_ID' => $sts, 'REG_date' => '2030-02-01 18:00:00', 'REG_final_price' => 10 === $tkt ? 25 : 0, 'REG_code' => "900-{$id}-{$count}-abcd", 'REG_count' => $count, 'REG_deleted' => 0 ) );
		$reg( 1, 500, 900, 10, 'RAP', 1 );
		$reg( 2, 500, 900, 11, 'RAP', 2 ); // A seat on the deleted ticket.
		$reg( 3, 501, 0, 10, 'RWL', 1 );
		$reg( 4, 501, 0, 10, 'RIC', 1 );
		$wpdb->query( $wpdb->prepare( "UPDATE {$p}esp_registration SET EVT_ID = %d", $this->event ) ); // phpcs:ignore WordPress.DB
		$ins( 'esp_answer', array( 'REG_ID' => 1, 'QST_ID' => 21, 'ANS_value' => serialize( array( 'BEEF' ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- EE stores checkbox answers this way.
	}

	public function tear_down(): void {
		global $wpdb;
		foreach ( array_keys( self::TABLES ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB
		}
		parent::tear_down();
	}

	public function test_converts_events_venues_tickets_orders_and_attendees(): void {
		$this->assertTrue( EventEspresso::detected() );
		$report = ( new EventEspresso() )->run();

		$this->assertSame( 'feriae_event', get_post_type( $this->event ) );
		$this->assertSame( 'canucks-game', get_post_field( 'post_name', $this->event ), 'Ids and slugs stay.' );
		$this->assertSame( '2030-05-11 19:00:00', get_post_meta( $this->event, '_feriae_start', true ), 'UTC to local time.' );
		$this->assertSame( '2030-05-11 22:00:00', get_post_meta( $this->event, '_feriae_end', true ) );
		$this->assertSame( 'America/Vancouver', get_post_meta( $this->event, '_feriae_timezone', true ) );
		$this->assertSame( $this->venue, (int) get_post_meta( $this->event, '_feriae_venue_id', true ) );
		$this->assertSame( 'British Columbia', get_post_meta( $this->venue, '_feriae_region', true ) );
		$this->assertSame( 'Canada', get_post_meta( $this->venue, '_feriae_country', true ) );

		$this->assertSame( 'publish', get_post_status( $this->sold_out ), 'Sold out is a published event.' );
		$this->assertSame( 'publish', get_post_status( $this->cancelled ) );
		$this->assertSame( 'cancelled', get_post_meta( $this->cancelled, '_feriae_status', true ) );

		$tickets = get_post_meta( $this->event, '_feriae_tickets', true );
		$this->assertSame( 'Member', $tickets[0]['name'] );
		$this->assertSame( '25.00', $tickets[0]['price'] );
		$this->assertSame( 100, $tickets[0]['capacity'], 'The date\'s limit caps the ticket.' );
		$this->assertSame( 6, $tickets[0]['max_per_order'], 'No ticket maximum: the event\'s.' );
		$this->assertSame( 'meal', $tickets[0]['fields'][0]['key'], 'Custom questions only; name and email come with each attendee.' );
		$this->assertSame( 'required', $tickets[0]['attendee_details'] );
		$this->assertCount( 1, $tickets, 'Deleted tickets are not for sale…' );
		$this->assertSame( 2, $report['ticket types'], '…but one with seats is kept, archived.' );

		global $wpdb;
		$order = $wpdb->get_row( 'SELECT * FROM ' . Schema::orders() . ' WHERE id = ' . (int) ImportMap::get( 'ee_order', 900 ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 'completed', $order->status );
		$this->assertSame( 'paypal', $order->gateway );
		$this->assertSame( 2500, (int) $order->total_minor );

		$this->assertSame( 2, $report['attendees imported'], 'Two seats; wait list and incomplete checkout are not attendees.' );
		$ada = $wpdb->get_row( 'SELECT * FROM ' . Schema::attendees() . ' WHERE id = ' . (int) ImportMap::get( 'ee_attendee', 1 ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 'Ada Lovelace', $ada->name );
		$this->assertSame( (int) $order->id, (int) $ada->order_id );
		$this->assertSame( array( 'meal' => array( 'BEEF' ) ), json_decode( $ada->fields, true ), 'Checkbox answers unserialized.' );
		$this->assertSame( 1, $report['waitlist entries'] );
		$this->assertSame( array( 'incomplete checkout' => 1 ), $report['registrations skipped'] );
		$this->assertSame( 0, $report['verify']['dates']['missing in Feriae'] );
	}

	public function test_runs_again_without_copies_and_rolls_back(): void {
		( new EventEspresso() )->run();
		$again = ( new EventEspresso() )->run();
		$this->assertSame( 0, $again['attendees imported'], 'Nothing copied twice.' );

		$undo = ( new EventEspresso() )->rollback();
		$this->assertSame( 'espresso_events', get_post_type( $this->event ) );
		$this->assertSame( 'sold_out', get_post_status( $this->sold_out ), 'Statuses come back.' );
		$this->assertSame( 2, $undo['ee_attendee'] );
		$this->assertSame( array(), ImportMap::all( 'ee_attendee' ) );
	}

	public function test_utc_to_local(): void {
		$tz = new \DateTimeZone( 'America/Vancouver' );
		$this->assertSame( '2030-05-11 19:00:00', EventEspresso::local( '2030-05-12 02:00:00', $tz ) );
		$this->assertNull( EventEspresso::local( '0000-00-00 00:00:00', $tz ) );
		$this->assertTrue( EventEspresso::owns_plugin( 'event-espresso-core-reg' ) );
		$this->assertTrue( EventEspresso::owns_plugin( 'eea-wait-lists' ) );
		$this->assertFalse( EventEspresso::owns_plugin( 'the-events-calendar' ) );
	}
}
