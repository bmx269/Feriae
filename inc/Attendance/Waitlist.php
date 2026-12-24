<?php
/**
 * Waitlist storage.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

final class Waitlist {

	/**
	 * @param array<string, mixed> $data Columns.
	 */
	public function add( array $data ): WaitlistEntry {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::waitlist(),
			array_merge(
				array(
					'uuid'        => wp_generate_uuid4(),
					'status'      => WaitlistEntry::WAITING,
					'created_utc' => $now,
					'updated_utc' => $now,
				),
				$data
			)
		);
		return $this->get( (int) $wpdb->insert_id );
	}

	public function get( int $id ): ?WaitlistEntry {
		return $this->find_by( 'id', $id );
	}

	/**
	 * The entry for a private link: its current one, or the one before it
	 * (see WaitlistService::set_token()).
	 */
	public function by_token( string $token ): ?WaitlistEntry {
		global $wpdb;
		if ( strlen( $token ) < 20 ) {
			return null;
		}
		$hash = Guard::hash_token( $token );
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s OR prev_token_hash = %s LIMIT 1', Schema::waitlist(), $hash, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? WaitlistEntry::from_row( $row ) : null;
	}

	private function find_by( string $column, string|int $value ): ?WaitlistEntry {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s LIMIT 1', Schema::waitlist(), $column, (string) $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? WaitlistEntry::from_row( $row ) : null;
	}

	/**
	 * Someone already waiting (or holding an offer) for this type with this email.
	 */
	public function active_for_email( int $ticket_type_id, string $email ): ?WaitlistEntry {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE ticket_type_id = %d AND email = %s AND status IN ('waiting','offered') ORDER BY id LIMIT 1", Schema::waitlist(), $ticket_type_id, $email ) );
		return $row ? WaitlistEntry::from_row( $row ) : null;
	}

	/**
	 * Waiting entries for a ticket type, oldest first.
	 *
	 * @return WaitlistEntry[]
	 */
	public function queue( int $ticket_type_id, int $limit = 100 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ticket_type_id = %d AND status = 'waiting' ORDER BY id LIMIT %d", Schema::waitlist(), $ticket_type_id, $limit ) );
		return array_map( array( WaitlistEntry::class, 'from_row' ), $rows );
	}

	/**
	 * 1-based place in line among waiting entries.
	 */
	public function position( WaitlistEntry $entry ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ticket_type_id = %d AND status = 'waiting' AND id < %d", Schema::waitlist(), $entry->ticket_type_id, $entry->id ) );
	}

	/**
	 * People waiting (sum of quantities) for one ticket type.
	 */
	/**
	 * Entries joined from one connection within the last $seconds.
	 */
	public function count_recent_by_ip( string $ip_hash, int $seconds ): int {
		global $wpdb;
		if ( '' === $ip_hash ) {
			return 0;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_utc >= %s', Schema::waitlist(), $ip_hash, $since ) );
	}

	public function waiting_count( int $ticket_type_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(quantity), 0) FROM %i WHERE ticket_type_id = %d AND status = 'waiting'", Schema::waitlist(), $ticket_type_id ) );
	}

	/**
	 * Conditional status change; false if someone else changed it first.
	 * Leaving the queue (claimed, left, expired) also drops the guests'
	 * details and answers: promotion has copied them to attendees, and
	 * otherwise they're no longer needed.
	 *
	 * @param string[]             $from  Allowed current statuses.
	 * @param array<string, mixed> $extra Other columns to set.
	 */
	public function transition( int $id, array $from, string $to, array $extra = array() ): bool {
		global $wpdb;
		if ( WaitlistEntry::WAITING !== $to && WaitlistEntry::OFFERED !== $to ) {
			$extra += array( 'people' => null );
		}
		if ( ! $from ) {
			return false; // No status to move from; nothing can match.
		}
		// One prepare for the whole statement: SET is built from placeholders only
		// ($sets holds no values), and the values follow in placeholder order.
		$sets   = array( 'status = %s', 'updated_utc = %s' );
		$values = array( Schema::waitlist(), $to, gmdate( 'Y-m-d H:i:s' ) );
		foreach ( $extra as $column => $value ) {
			$sets[]   = null === $value ? '%i = NULL' : '%i = %s';
			$values[] = $column;
			if ( null !== $value ) {
				$values[] = (string) $value;
			}
		}
		$values = array_merge( $values, array( $id ), $from );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sets is fixed SQL and placeholders (column names go through %i), never values; the values are in $values, in order.
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d AND status IN (' . implode( ', ', array_fill( 0, count( $from ), '%s' ) ) . ')', $values ) );
	}

	/**
	 * @return int[] Offered entries whose offer has run out.
	 */
	public function expired_offer_ids( int $limit = 100 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'offered' AND offer_expires_utc < %s ORDER BY offer_expires_utc LIMIT %d", Schema::waitlist(), gmdate( 'Y-m-d H:i:s' ), $limit ) ) );
	}

	/**
	 * Admin list.
	 *
	 * @param array<string, mixed> $args event_id, status, search, per_page, page.
	 * @return array{items: WaitlistEntry[], total: int}
	 */
	public function query( array $args ): array {
		global $wpdb;
		$args  = wp_parse_args( $args, array( 'event_id' => 0, 'status' => '', 'search' => '', 'per_page' => 50, 'page' => 1 ) );
		// WHERE holds placeholders only; every value goes through prepare() below.
		$where  = array( '1=1' );
		$values = array( Schema::waitlist() );
		if ( $args['event_id'] ) {
			$where[]  = 'event_id = %d';
			$values[] = $args['event_id'];
		}
		if ( $args['status'] ) {
			$where[]  = 'status = %s';
			$values[] = $args['status'];
		}
		if ( '' !== (string) $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(name LIKE %s OR email LIKE %s)';
			$values[] = $like;
			$values[] = $like;
		}
		$sql   = 'FROM %i WHERE ' . implode( ' AND ', $where );
		$paged = array( max( 1, (int) $args['per_page'] ), max( 0, ( (int) $args['page'] - 1 ) * (int) $args['per_page'] ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is fixed SQL and placeholders, never values; the values are in $values, in order.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * {$sql} ORDER BY id ASC LIMIT %d OFFSET %d", array_merge( $values, $paged ) ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$sql}", $values ) );
		// phpcs:enable
		return array(
			'items' => array_map( array( WaitlistEntry::class, 'from_row' ), $rows ),
			'total' => $total,
		);
	}
}
