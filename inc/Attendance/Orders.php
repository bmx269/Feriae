<?php
/**
 * Order storage.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

final class Orders {

	/**
	 * Cached number of completed orders flagged oversold, shown in an admin
	 * notice. Cleared whenever an order's meta or status changes.
	 */
	public const OVERSOLD_CACHE = 'feriae_oversold_count';

	/**
	 * @param array<string, mixed>                                     $data  Order columns.
	 * @param array<int, array{ticket_type_id: int, quantity: int, unit_price_minor: int}> $items Line items.
	 */
	public function create( array $data, array $items ): Order {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::orders(),
			array_merge(
				array(
					'uuid'        => wp_generate_uuid4(),
					'status'      => Order::PENDING,
					'created_utc' => $now,
					'updated_utc' => $now,
					'meta'        => '{}',
				),
				$data
			)
		);
		$order_id = (int) $wpdb->insert_id;
		foreach ( $items as $item ) {
			$wpdb->insert( Schema::order_items(), array_merge( $item, array( 'order_id' => $order_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $this->get( $order_id );
	}

	public function get( int $id ): ?Order {
		return $this->find_by( 'id', $id );
	}

	public function by_uuid( string $uuid ): ?Order {
		return $this->find_by( 'uuid', $uuid );
	}

	public function by_gateway_ref( string $gateway, string $ref ): ?Order {
		global $wpdb;
		if ( '' === $ref ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE gateway = %s AND gateway_ref = %s LIMIT 1', Schema::orders(), $gateway, $ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Order::from_row( $row ) : null;
	}

	public function by_token( string $token ): ?Order {
		return strlen( $token ) < 20 ? null : $this->find_by( 'token_hash', Guard::hash_token( $token ) );
	}

	/**
	 * Whether $token is this order's private token (compared in constant time).
	 */
	public function token_matches( Order $order, string $token ): bool {
		global $wpdb;
		if ( strlen( $token ) < 20 ) {
			return false;
		}
		$hash = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT token_hash FROM %i WHERE id = %d', Schema::orders(), $order->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return '' !== $hash && hash_equals( $hash, Guard::hash_token( $token ) );
	}

	private function find_by( string $column, string|int $value ): ?Order {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s LIMIT 1', Schema::orders(), $column, (string) $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Order::from_row( $row ) : null;
	}

	/**
	 * @param array<string, mixed> $data Columns to update.
	 */
	public function update( int $id, array $data ): void {
		global $wpdb;
		if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
			$data['meta'] = (string) wp_json_encode( $data['meta'] );
		}
		$data['updated_utc'] = gmdate( 'Y-m-d H:i:s' );
		$wpdb->update( Schema::orders(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		delete_transient( self::OVERSOLD_CACHE );
	}

	/**
	 * Moves an order between statuses only if it is still in one of $from.
	 * Returns false when another request got there first, so completion,
	 * expiry, and refunds each happen exactly once.
	 *
	 * @param string[]             $from  Allowed current statuses.
	 * @param array<string, mixed> $extra More columns to set with the status.
	 */
	public function transition( int $id, array $from, string $to, array $extra = array() ): bool {
		global $wpdb;
		if ( ! $from ) {
			return false; // No status to move from; nothing can match.
		}
		// One prepare for the whole statement: SET is built from placeholders only
		// ($sets holds no values), and the values follow in placeholder order.
		$sets   = array( 'status = %s', 'updated_utc = %s' );
		$values = array( Schema::orders(), $to, gmdate( 'Y-m-d H:i:s' ) );
		foreach ( $extra as $column => $value ) {
			$sets[]   = null === $value ? '%i = NULL' : '%i = %s';
			$values[] = $column;
			if ( null !== $value ) {
				$values[] = (string) $value;
			}
		}
		$values = array_merge( $values, array( $id ), $from );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sets is fixed SQL and placeholders (column names go through %i), never values; the values are in $values, in order.
		$moved = 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d AND status IN (' . implode( ', ', array_fill( 0, count( $from ), '%s' ) ) . ')', $values ) );
		if ( $moved ) {
			delete_transient( self::OVERSOLD_CACHE );
		}
		return $moved;
	}

	/**
	 * Completed orders flagged oversold (paid after their seats were resold).
	 * Cached because the admin notice asks on every page it shows on, and the
	 * flag lives in the JSON meta column, which no index covers.
	 */
	public function oversold_count(): int {
		global $wpdb;
		$count = get_transient( self::OVERSOLD_CACHE );
		if ( false === $count ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND meta LIKE %s', Schema::orders(), Order::COMPLETED, '%' . $wpdb->esc_like( '"oversold":true' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			set_transient( self::OVERSOLD_CACHE, $count, DAY_IN_SECONDS );
		}
		return (int) $count;
	}

	/**
	 * @return array<int, object{ticket_type_id: string, quantity: string, unit_price_minor: string}>
	 */
	public function items( int $order_id ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id', Schema::order_items(), $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Pending orders whose hold has run out.
	 *
	 * @return int[]
	 */
	public function expired_ids( int $limit = 50 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND expires_utc IS NOT NULL AND expires_utc < %s ORDER BY expires_utc LIMIT %d', Schema::orders(), Order::PENDING, gmdate( 'Y-m-d H:i:s' ), $limit ) ) );
	}

	/**
	 * Paged list for the admin.
	 *
	 * @param array<string, mixed> $args event_id, status, search, per_page, page.
	 * @return array{items: Order[], total: int}
	 */
	public function query( array $args ): array {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'event_id' => 0,
				'status'   => '',
				'search'   => '',
				'per_page' => 50,
				'page'     => 1,
			)
		);
		// WHERE holds placeholders only; every value goes through prepare() below.
		$where  = array( '1=1' );
		$values = array( Schema::orders() );
		if ( $args['event_id'] ) {
			$where[]  = 'event_id = %d';
			$values[] = $args['event_id'];
		}
		if ( $args['status'] ) {
			$where[]  = 'status = %s';
			$values[] = $args['status'];
		}
		if ( '' !== (string) $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[] = '(name LIKE %s OR email LIKE %s OR uuid = %s OR gateway_ref = %s)';
			array_push( $values, $like, $like, (string) $args['search'], (string) $args['search'] );
		}
		$sql   = 'FROM %i WHERE ' . implode( ' AND ', $where );
		$paged = array( max( 1, (int) $args['per_page'] ), max( 0, ( (int) $args['page'] - 1 ) * (int) $args['per_page'] ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is fixed SQL and placeholders, never values; the values are in $values, in order.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $values, $paged ) ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$sql}", $values ) );
		// phpcs:enable
		return array(
			'items' => array_map( array( Order::class, 'from_row' ), $rows ),
			'total' => $total,
		);
	}
}
