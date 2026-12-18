<?php
/**
 * Deletes attendance data with the event it belongs to.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

use Feriae\Content\PlainText;

defined( 'ABSPATH' ) || exit;

/**
 * When an event (or a series selling passes) is deleted permanently, its
 * attendees, ticket types, waitlist entries, and the orders that never took
 * money go with it. They hold names, emails, and answers, and with no event
 * they'd be invisible but still on file (Event Tickets leaves them behind).
 *
 * Orders that are financial records stay: paid and refunded ones, any with a
 * recorded payment, and ones still waiting on the payment provider (money
 * may yet arrive; a late payment is then flagged for the organiser). Free,
 * unpaid, expired, failed, and cancelled orders go. They
 * keep their line items and a snapshot of the event title, so the Orders
 * screen and accounting still make sense without the event. Uninstalling
 * with "remove all data" on drops the tables, kept orders included.
 *
 * Trashing keeps everything, so a restored event is whole.
 *
 * Registered by core, so it runs even when RSVP and Tickets are switched
 * off but their tables still hold data.
 */
final class Cleanup {

	public static function register(): void {
		add_action( 'before_delete_post', array( self::class, 'delete_for' ) );
	}

	/**
	 * @param int $post_id Post being deleted (any type; nothing happens unless rows reference it).
	 */
	public static function delete_for( int $post_id ): void {
		global $wpdb;
		if ( ! get_option( Schema::VERSION_OPTION ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$post_id = (int) $post_id;

		self::snapshot_titles( $post_id );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$counts = array(
			'attendees'    => (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE event_id = %d', Schema::attendees(), $post_id ) ),
			'waitlist'     => (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE event_id = %d', Schema::waitlist(), $post_id ) ),
			// MySQL can't select from the table it deletes from, but the items table is another one.
			// NOT ( … ) is the kept-orders condition, as in snapshot_titles().
			'order_items'  => (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE order_id IN (SELECT id FROM %i WHERE event_id = %d AND NOT ( total_minor > 0 AND ( status IN (%s, %s) OR gateway_txn <> '' OR ( status = %s AND gateway_ref <> '' ) ) ))", Schema::order_items(), Schema::orders(), $post_id, Order::COMPLETED, Order::REFUNDED, Order::PENDING ) ),
			'orders'       => (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE event_id = %d AND NOT ( total_minor > 0 AND ( status IN (%s, %s) OR gateway_txn <> '' OR ( status = %s AND gateway_ref <> '' ) ) )", Schema::orders(), $post_id, Order::COMPLETED, Order::REFUNDED, Order::PENDING ) ),
			'ticket_types' => (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE event_id = %d', Schema::ticket_types(), $post_id ) ),
		);
		// phpcs:enable

		if ( array_sum( $counts ) ) {
			/**
			 * Fires after an event's attendance data was deleted with it.
			 * Paid, refunded, and still-pending orders are kept and not counted.
			 *
			 * @param int               $post_id Deleted post id.
			 * @param array<string,int> $counts  Rows deleted per table.
			 */
			do_action( 'feriae/attendance/deleted', $post_id, $counts );
		}
	}

	/**
	 * Stores the event's title on each order that will outlive it.
	 *
	 * Orders kept when their event is deleted are ones with a price that were
	 * paid or refunded, have a payment on record, or are waiting on a payment
	 * provider. Free orders have no financial meaning. delete_for() deletes
	 * the rest with the same condition, written out in each query so each is
	 * one literal prepared statement.
	 */
	private static function snapshot_titles( int $post_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, meta FROM %i WHERE event_id = %d AND ( total_minor > 0 AND ( status IN (%s, %s) OR gateway_txn <> '' OR ( status = %s AND gateway_ref <> '' ) ) )", Schema::orders(), $post_id, Order::COMPLETED, Order::REFUNDED, Order::PENDING ) );
		if ( ! $rows ) {
			return;
		}
		$title = PlainText::title( $post_id );
		foreach ( $rows as $row ) {
			$meta = json_decode( (string) $row->meta, true );
			$meta = is_array( $meta ) ? $meta : array();
			if ( ! empty( $meta['event_title'] ) ) {
				continue;
			}
			$meta['event_title'] = $title;
			$wpdb->update( Schema::orders(), array( 'meta' => (string) wp_json_encode( $meta ) ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
