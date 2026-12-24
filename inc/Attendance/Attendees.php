<?php
/**
 * Attendee storage.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes feriae_attendees. Responses and orders are groups of rows (one
 * per person) sharing a group_uuid.
 */
final class Attendees {

	/**
	 * Statuses of a group's rows while one request changes or cancels it
	 * (see claim_group()), by the status each row had.
	 */
	public const CLAIMED = array(
		Attendee::GOING     => 'chg_going',
		Attendee::NOT_GOING => 'chg_not_going',
		Attendee::CANCELLED => 'chg_cancelled',
	);

	/** Seconds after which a claim is treated as abandoned. */
	public const CLAIM_TTL = 300;

	/**
	 * Inserts `count` people for one response or order line. The first row is
	 * the respondent; extra rows are their guests ("Guest of …") unless
	 * $same_name (tickets bought by one person keep the buyer's name).
	 *
	 * @param array<string, mixed>             $data   name, email, status, ticket_type_id, event_id, token_hash, ip_hash.
	 * @param array<int, array<string, mixed>> $people Per person (by index): name, email, and fields
	 *                                                 (attendee field answers). Empty name or email
	 *                                                 falls back to the defaults above.
	 * @return string Group uuid.
	 */
	public function create_group( array $data, int $count, ?string $group_uuid = null, bool $same_name = false, array $people = array() ): string {
		global $wpdb;
		$group = $group_uuid ?? wp_generate_uuid4();
		$now   = gmdate( 'Y-m-d H:i:s' );
		for ( $i = 0; $i < max( 1, $count ); $i++ ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Schema::attendees(),
				array(
					'uuid'           => wp_generate_uuid4(),
					'group_uuid'     => $group,
					'token_hash'     => (string) ( $data['token_hash'] ?? '' ),
					'prev_token_hash' => (string) ( $data['prev_token_hash'] ?? '' ),
					'order_id'       => (int) ( $data['order_id'] ?? 0 ),
					'ticket_type_id' => (int) $data['ticket_type_id'],
					'event_id'       => (int) $data['event_id'],
					'occurrence_id'  => (int) ( $data['occurrence_id'] ?? 0 ),
					'name'           => '' !== (string) ( $people[ $i ]['name'] ?? '' ) ? (string) $people[ $i ]['name'] : ( 0 === $i || $same_name ? (string) $data['name'] : sprintf(
						/* translators: %s: name of the person who RSVP'd */
						__( 'Guest of %s', 'feriae' ),
						(string) $data['name']
					) ),
					'email'          => '' !== (string) ( $people[ $i ]['email'] ?? '' ) ? (string) $people[ $i ]['email'] : (string) $data['email'],
					'status'         => (string) $data['status'],
					'security_code'  => self::security_code(),
					'ip_hash'        => (string) ( $data['ip_hash'] ?? '' ),
					'created_utc'    => $now,
					'updated_utc'    => $now,
					'fields'         => (string) wp_json_encode( (object) ( $people[ $i ]['fields'] ?? array() ) ),
				)
			);
		}
		return $group;
	}

	/**
	 * @return Attendee[]
	 */
	public function group( string $group_uuid ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE group_uuid = %s ORDER BY id', Schema::attendees(), $group_uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( array( Attendee::class, 'from_row' ), (array) $rows );
	}

	/**
	 * The respondent's existing (not cancelled) group for an RSVP, by email.
	 * Only a group's lead row (its first) counts: guests' addresses are typed
	 * in by whoever responded, unverified, so they don't make a response the
	 * guest's own.
	 */
	public function find_group_by_email( int $ticket_type_id, string $email ): ?string {
		global $wpdb;
		$table = Schema::attendees();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$group = $wpdb->get_var( $wpdb->prepare( 'SELECT a.group_uuid FROM %i a WHERE a.ticket_type_id = %d AND a.email = %s AND a.status NOT IN (%s, %s) AND a.id = ( SELECT MIN(b.id) FROM %i b WHERE b.group_uuid = a.group_uuid ) ORDER BY a.id DESC LIMIT 1', $table, $ticket_type_id, $email, Attendee::CANCELLED, self::CLAIMED[ Attendee::CANCELLED ], $table ) );
		return $group ?: null;
	}

	/**
	 * Claims a group for one change or cancel: marks every row as being
	 * changed in one conditional UPDATE, so of two concurrent requests with
	 * the same link only one gets the rows. A claim left by a request that
	 * died midway can be taken over after CLAIM_TTL seconds.
	 *
	 * @return int|null Seats (going rows) the claim holds, or null when another request holds the group.
	 */
	public function claim_group( string $group_uuid ): ?int {
		global $wpdb;
		$table             = Schema::attendees();
		$now               = time();
		$claimed_going     = self::CLAIMED[ Attendee::GOING ];
		$claimed_not_going = self::CLAIMED[ Attendee::NOT_GOING ];
		$claimed_cancelled = self::CLAIMED[ Attendee::CANCELLED ];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$moved = (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = CASE status WHEN %s THEN %s WHEN %s THEN %s WHEN %s THEN %s ELSE status END, updated_utc = %s WHERE group_uuid = %s AND ( status IN (%s, %s, %s) OR ( status IN (%s, %s, %s) AND updated_utc < %s ) )',
				$table,
				Attendee::GOING,
				$claimed_going,
				Attendee::NOT_GOING,
				$claimed_not_going,
				Attendee::CANCELLED,
				$claimed_cancelled,
				gmdate( 'Y-m-d H:i:s', $now ),
				$group_uuid,
				Attendee::GOING,
				Attendee::NOT_GOING,
				Attendee::CANCELLED,
				$claimed_going,
				$claimed_not_going,
				$claimed_cancelled,
				gmdate( 'Y-m-d H:i:s', $now - self::CLAIM_TTL )
			)
		);
		// Counted from the stored rows this call now holds, not from what the caller read earlier.
		$seats = $moved ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE group_uuid = %s AND status = %s', $table, $group_uuid, $claimed_going ) ) : 0;
		// phpcs:enable
		return $moved ? $seats : null;
	}

	/**
	 * Gives a claimed group back unchanged (the change was refused).
	 */
	public function unclaim_group( string $group_uuid ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = CASE status WHEN %s THEN %s WHEN %s THEN %s WHEN %s THEN %s ELSE status END, updated_utc = %s WHERE group_uuid = %s',
				Schema::attendees(),
				self::CLAIMED[ Attendee::GOING ],
				Attendee::GOING,
				self::CLAIMED[ Attendee::NOT_GOING ],
				Attendee::NOT_GOING,
				self::CLAIMED[ Attendee::CANCELLED ],
				Attendee::CANCELLED,
				gmdate( 'Y-m-d H:i:s' ),
				$group_uuid
			)
		);
	}

	/**
	 * Deletes rows by id (a changed response's old rows, once its new ones exist).
	 *
	 * @param int[] $ids Row ids.
	 */
	public function delete_rows( array $ids ): void {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( Schema::attendees() ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function find_group_by_token( string $token ): ?string {
		global $wpdb;
		if ( strlen( $token ) < 20 ) {
			return null;
		}
		// The current link, or the one before it (see rotate_link()).
		$hash  = self::hash_token( $token );
		$group = $wpdb->get_var( $wpdb->prepare( 'SELECT group_uuid FROM %i WHERE token_hash = %s OR prev_token_hash = %s LIMIT 1', Schema::attendees(), $hash, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $group ?: null;
	}

	public function set_group_status( string $group_uuid, string $status ): void {
		global $wpdb;
		$wpdb->update( Schema::attendees(), array( 'status' => $status, 'updated_utc' => gmdate( 'Y-m-d H:i:s' ) ), array( 'group_uuid' => $group_uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Checks someone in unless they already are, in one conditional UPDATE,
	 * so two scanners at the door can't both succeed. Only a "going" row can
	 * be checked in, so a response being changed at that moment (see
	 * claim_group()) isn't.
	 *
	 * @return bool Whether this call checked them in.
	 */
	public function check_in( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET checked_in_utc = %s WHERE id = %d AND checked_in_utc IS NULL AND status = %s', Schema::attendees(), gmdate( 'Y-m-d H:i:s' ), $id, Attendee::GOING ) );
	}

	public function set_checked_in( int $id, bool $checked_in ): bool {
		global $wpdb;
		return false !== $wpdb->update( Schema::attendees(), array( 'checked_in_utc' => $checked_in ? gmdate( 'Y-m-d H:i:s' ) : null ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Moves one row from one status to another in one conditional UPDATE, so
	 * a change made meanwhile (a response being changed through its link,
	 * someone checked in at the door) isn't overwritten. A row leaving
	 * "going" must not be checked in, unless $undo_check_in clears the
	 * check-in in the same statement.
	 *
	 * @return bool Whether this call moved the row.
	 */
	public function transition( int $id, string $from, string $to, bool $undo_check_in = false ): bool {
		global $wpdb;
		$unchecked = Attendee::GOING === $from && Attendee::GOING !== $to && ! $undo_check_in;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_utc = %s, checked_in_utc = IF( %d, NULL, checked_in_utc ) WHERE id = %d AND status = %s AND ( %d = 0 OR checked_in_utc IS NULL )', Schema::attendees(), $to, gmdate( 'Y-m-d H:i:s' ), (int) $undo_check_in, $id, $from, (int) $unchecked ) );
	}

	/**
	 * Ends a response's private change link: the link finds nothing any more,
	 * so it can neither change nor cancel the response. Used when staff
	 * cancel someone, so the link can't undo that.
	 */
	public function revoke_link( string $group_uuid ): void {
		global $wpdb;
		$wpdb->update( Schema::attendees(), array( 'token_hash' => '', 'prev_token_hash' => '' ), array( 'group_uuid' => $group_uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Gives a response a new private link and keeps the one before it
	 * working. A link is sent again when someone submits the form with an
	 * address that already responded; if that replaced the old link, anyone
	 * knowing the address could break the link in its owner's inbox. One
	 * earlier link stays valid, so the owner always has a working link.
	 */
	public function rotate_link( string $group_uuid, string $token ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET prev_token_hash = token_hash, token_hash = %s WHERE group_uuid = %s', Schema::attendees(), self::hash_token( $token ), $group_uuid ) );
	}

	/**
	 * Whether a token is the response's current or previous private link.
	 */
	public function link_matches( string $group_uuid, string $token ): bool {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT token_hash, prev_token_hash FROM %i WHERE group_uuid = %s ORDER BY id LIMIT 1', Schema::attendees(), $group_uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row || '' === (string) $row->token_hash ) {
			return false; // Revoked.
		}
		$hash = self::hash_token( $token );
		return hash_equals( (string) $row->token_hash, $hash ) || ( '' !== (string) $row->prev_token_hash && hash_equals( (string) $row->prev_token_hash, $hash ) );
	}

	/**
	 * The hash of a response's previous private link ('' if none).
	 */
	public function prev_token_hash( string $group_uuid ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT prev_token_hash FROM %i WHERE group_uuid = %s ORDER BY id LIMIT 1', Schema::attendees(), $group_uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The hash of a response's private link ('' once revoked).
	 */
	public function token_hash( string $group_uuid ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT token_hash FROM %i WHERE group_uuid = %s ORDER BY id LIMIT 1', Schema::attendees(), $group_uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function set_status( int $id, string $status ): bool {
		global $wpdb;
		return false !== $wpdb->update( Schema::attendees(), array( 'status' => $status, 'updated_utc' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The attendee with a check-in code (codes are compared case-insensitively,
	 * as people type them).
	 */
	public function find_by_code( string $code ): ?Attendee {
		global $wpdb;
		$code = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $code ) );
		if ( '' === $code ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE security_code = %s LIMIT 1', Schema::attendees(), $code ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Attendee::from_row( $row ) : null;
	}

	public function find_by_uuid( string $uuid ): ?Attendee {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s LIMIT 1', Schema::attendees(), $uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Attendee::from_row( $row ) : null;
	}

	public function get( int $id ): ?Attendee {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::attendees(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? Attendee::from_row( $row ) : null;
	}

	/**
	 * Recent responses from one (hashed) IP, for rate limiting.
	 */
	public function count_recent_by_ip( string $ip_hash, int $seconds ): int {
		global $wpdb;
		if ( '' === $ip_hash ) {
			return 0;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT group_uuid) FROM %i WHERE ip_hash = %s AND created_utc >= %s', Schema::attendees(), $ip_hash, $since ) );
	}

	/**
	 * Paged, filterable list for the admin and REST.
	 *
	 * @param array<string, mixed> $args event_id, status, search, checked_in, sequence, per_page, page, orderby, order.
	 * @return array{items: Attendee[], total: int}
	 */
	public function query( array $args ): array {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'event_id'   => 0,
				'event_ids'  => array(),
				'status'     => '',
				'search'     => '',
				'checked_in' => null,
				'sequence'   => null, // One date of a repeating event (needs event_id).
				'per_page'   => 50,
				'page'       => 1,
				'orderby'    => 'created_utc',
				'order'      => 'DESC',
			)
		);
		// WHERE holds placeholders and fixed SQL only; every value goes into $values.
		$where  = array( '1=1' );
		$values = array( Schema::attendees() );
		if ( $args['event_id'] ) {
			$where[]  = 'event_id = %d';
			$values[] = $args['event_id'];
		}
		$ids = array_values( array_filter( array_map( 'absint', (array) $args['event_ids'] ) ) );
		if ( $ids ) {
			$where[] = 'event_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$values  = array_merge( $values, $ids );
		}
		if ( $args['status'] ) {
			$where[]  = 'status = %s';
			$values[] = $args['status'];
		}
		if ( null !== $args['checked_in'] ) {
			$where[] = $args['checked_in'] ? 'checked_in_utc IS NOT NULL' : 'checked_in_utc IS NULL';
		}
		if ( null !== $args['sequence'] && $args['event_id'] ) {
			$where[] = 'ticket_type_id IN (SELECT id FROM %i WHERE event_id = %d AND sequence = %d)';
			array_push( $values, Schema::ticket_types(), $args['event_id'], $args['sequence'] );
		}
		if ( '' !== (string) $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[] = '(name LIKE %s OR email LIKE %s OR security_code = %s)';
			array_push( $values, $like, $like, (string) $args['search'] );
		}
		// Column and direction come from whitelists.
		$orderby  = in_array( $args['orderby'], array( 'created_utc', 'name', 'email', 'status', 'checked_in_utc' ), true ) ? $args['orderby'] : 'created_utc';
		$order    = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$sql      = 'FROM %i WHERE ' . implode( ' AND ', $where );
		$per_page = (int) $args['per_page'];
		$limit    = $per_page > 0 ? ' LIMIT %d OFFSET %d' : '';
		$paged    = $per_page > 0 ? array( $per_page, max( 0, ( (int) $args['page'] - 1 ) * $per_page ) ) : array();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql and $limit are fixed SQL and placeholders, never values (those are in $values and $paged, in order); $order is ASC or DESC.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * {$sql} ORDER BY %i {$order}, id {$order}{$limit}", array_merge( $values, array( $orderby ), $paged ) ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$sql}", $values ) );
		// phpcs:enable

		return array(
			'items' => array_map( array( Attendee::class, 'from_row' ), $rows ),
			'total' => $total,
		);
	}

	/**
	 * Going / not going counts for an event, or one of its ticket types (such
	 * as one date's RSVP), in one query.
	 *
	 * @return array{going: int, not_going: int, checked_in: int}
	 */
	public function counts( int $event_id, int $ticket_type_id = 0 ): array {
		global $wpdb;
		// A ticket type id of 0 counts every type.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status = 'going') AS going, SUM(status = 'not_going') AS not_going, SUM(status = 'going' AND checked_in_utc IS NOT NULL) AS checked_in FROM %i WHERE event_id = %d AND ( %d = 0 OR ticket_type_id = %d )", Schema::attendees(), $event_id, $ticket_type_id, $ticket_type_id ) );
		return array(
			'going'      => (int) ( $row->going ?? 0 ),
			'not_going'  => (int) ( $row->not_going ?? 0 ),
			'checked_in' => (int) ( $row->checked_in ?? 0 ),
		);
	}

	public static function hash_token( string $token ): string {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * Short, unambiguous code for door check-in (no 0/O, 1/I).
	 */
	public static function security_code(): string {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$code     = '';
		for ( $i = 0; $i < 10; $i++ ) {
			$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
		}
		return $code;
	}
}
