<?php
/**
 * Ticket checkout and order lifecycle.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Tickets;

use Feriae\Attendance\Attendee;
use Feriae\Attendance\Attendees;
use Feriae\Attendance\Guard;
use Feriae\Attendance\Money;
use Feriae\Attendance\Order;
use Feriae\Attendance\Orders;
use Feriae\Attendance\Schema;
use Feriae\Attendance\TicketType;
use Feriae\Attendance\TicketTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Places orders and moves them through their lifecycle. Every status change
 * goes through Orders::transition(), a conditional UPDATE, so completing,
 * expiring, and refunding each happen exactly once even when a webhook and a
 * return URL race each other.
 *
 *   pending ──paid──▶ completed ──refund──▶ refunded
 *      │  └──expire/fail/cancel──▶ expired | failed | cancelled
 *      └──manual──▶ unpaid ──mark paid──▶ completed
 */
final class Checkout {

	public const HOLD_MINUTES = 20;
	public const MAX_TICKETS  = 50;
	public const RATE         = 10;  // Orders per IP per window.
	public const RATE_SPAN    = 600; // Seconds.
	public const MAX_HELD     = 20;  // Unpaid seats per IP or email per event (see held_seats()).
	public const HELD_SPAN    = DAY_IN_SECONDS;

	public function __construct(
		private TicketTypes $types = new TicketTypes(),
		private Orders $orders = new Orders(),
		private Attendees $attendees = new Attendees(),
		private ?Mailer $mailer = null,
	) {
		$this->mailer ??= new Mailer();
	}

	public static function currency(): string {
		return strtoupper( (string) ( feriae()->settings()->get( 'currency' ) ?: 'USD' ) );
	}

	/**
	 * Active, on-sale paid ticket types for one date of an event (0 is the
	 * event's own date), keyed by id. A repeating event's other dates have
	 * their own rows, created on first use, so only dates that are really on
	 * the schedule get any.
	 *
	 * @return array<int, TicketType>
	 */
	public function ticket_types( int $event_id, bool $on_sale_only = false, int $sequence = 0 ): array {
		global $wpdb;
		if ( $sequence && ! feriae()->occurrences()->by_sequence( $event_id, $sequence ) ) {
			return array();
		}
		$table = Schema::ticket_types();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE event_id = %d AND sequence = 0 AND kind = 'paid' AND status = 'active' ORDER BY id", $table, $event_id ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$type = $this->types->for_date( TicketType::from_row( $row ), $sequence );
			if ( ! $type ) {
				continue;
			}
			if ( ! $on_sale_only || null === $this->sale_state( $type ) ) {
				$out[ $type->id ] = $type;
			}
		}
		return $out;
	}

	/**
	 * Why a ticket type can't be bought right now ("cancelled", "postponed",
	 * "not_started", "ended", "event_started", "sold_out"), or null when it can.
	 */
	public function sale_state( TicketType $type ): ?string {
		// Its date called off (a series pass covers many dates, so not one).
		$date = TicketTypes::date_of( $type );
		if ( $date && $date->is_called_off() ) {
			return $date->event_status;
		}
		$now   = gmdate( 'Y-m-d H:i:s' );
		$start = (string) $type->setting( 'sale_start_utc', '' );
		if ( '' !== $start && $now < $start ) {
			return 'not_started';
		}
		if ( $type->sale_end_utc && $now > $type->sale_end_utc ) {
			return 'ended';
		}
		// Until its date starts (a series pass: the series' last date).
		$occurrence = TicketTypes::occurrence( $type );
		if ( ! $type->sale_end_utc && ( ! $occurrence || $now >= $occurrence->start_utc()->format( 'Y-m-d H:i:s' ) ) ) {
			return 'event_started';
		}
		return $type->is_full() ? 'sold_out' : null;
	}

	/**
	 * Places an order. $input: name, email, sequence (which date of a
	 * repeating event; 0 by default), tickets (type id => quantity, ids of
	 * that date's types), gateway, website (honeypot), ts (signed timestamp),
	 * ip, and waitlist_token (claims held tickets, on the offer's date).
	 *
	 * @param array<string, mixed> $input Raw input.
	 */
	public function place( int $event_id, array $input ): CheckoutResult {
		$this->expire_due( 20 );

		// Checked here, not in each controller, so the no-JS form and REST agree.
		if ( ! \Feriae\Content\Event::open_to_visitor( $event_id ) ) {
			return CheckoutResult::error( 'closed', __( 'This event isn’t selling tickets.', 'feriae' ) );
		}
		if ( Guard::is_bot( $input ) ) {
			return CheckoutResult::error( 'invalid', __( 'Please try again.', 'feriae' ) );
		}
		if ( ! Guard::verify_timestamp( (string) ( $input['ts'] ?? '' ) ) ) {
			if ( Guard::timestamp_expired( (string) ( $input['ts'] ?? '' ) ) ) {
				// From a page cached or left open too long: the form gets a fresh timestamp.
				return CheckoutResult::error( 'stale', __( 'This page was open for a long time. Please submit the form again.', 'feriae' ) );
			}
			return CheckoutResult::error( 'invalid', __( 'Please wait a moment and submit the form again.', 'feriae' ) );
		}

		$name  = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		$email = sanitize_email( (string) ( $input['email'] ?? '' ) );
		if ( '' === $name || mb_strlen( $name ) > 200 ) {
			return CheckoutResult::error( 'invalid', __( 'Please enter your name.', 'feriae' ) );
		}
		if ( ! is_email( $email ) ) {
			return CheckoutResult::error( 'invalid', __( 'Please enter a valid email address.', 'feriae' ) );
		}

		$ip_hash = Guard::hash_ip( (string) ( $input['ip'] ?? '' ) );
		if ( $this->recent_orders( $ip_hash ) >= self::RATE ) {
			return CheckoutResult::error( 'rate_limited', __( 'Too many orders from your connection. Please try again later.', 'feriae' ) );
		}

		$currency = self::currency();
		$lines    = array();

		// Claiming a waitlist offer: exactly the held tickets, whose seats are already reserved.
		$offer = null;
		if ( '' !== (string) ( $input['waitlist_token'] ?? '' ) ) {
			$offer      = ( new \Feriae\Attendance\WaitlistService() )->offer_for_token( (string) $input['waitlist_token'] );
			$offer_type = $offer ? $this->types->get( $offer->ticket_type_id ) : null;
			$types      = $offer_type ? $this->ticket_types( $event_id, false, $offer_type->sequence ) : array();
			if ( ! $offer || $offer->event_id !== $event_id || ! isset( $types[ $offer->ticket_type_id ] ) ) {
				return CheckoutResult::error( 'invalid', __( 'This waitlist offer has expired or was already used.', 'feriae' ) );
			}
			$input['tickets'] = array( $offer->ticket_type_id => $offer->quantity );
		} else {
			$types = $this->ticket_types( $event_id, false, absint( $input['sequence'] ?? 0 ) );
		}
		// One line per ticket type: keys that name the same type ("5", "05")
		// are added together, so max_per_order applies to the order's total.
		$requested = array();
		foreach ( (array) ( $input['tickets'] ?? array() ) as $type_id => $quantity ) {
			$quantity = (int) $quantity;
			if ( $quantity > 0 ) {
				$requested[ (int) $type_id ] = ( $requested[ (int) $type_id ] ?? 0 ) + $quantity;
			}
		}
		$count = 0;
		$total = 0;
		foreach ( $requested as $type_id => $quantity ) {
			$type = $types[ $type_id ] ?? null;
			if ( ! $type ) {
				return CheckoutResult::error( 'invalid', __( 'One of those tickets is no longer available.', 'feriae' ) );
			}
			$state = $this->sale_state( $type );
			if ( $state && 'sold_out' !== $state ) {
				/* translators: %s: ticket name */
				return CheckoutResult::error( 'closed', sprintf( __( '“%s” tickets aren’t on sale.', 'feriae' ), $type->name ) );
			}
			$max = $offer ? $offer->quantity : (int) $type->setting( 'max_per_order', 10 );
			if ( $quantity > $max ) {
				/* translators: 1: maximum, 2: ticket name */
				return CheckoutResult::error( 'invalid', sprintf( __( 'You can buy up to %1$d “%2$s” tickets per order.', 'feriae' ), $max, $type->name ) );
			}
			$people = array();
			if ( \Feriae\Attendance\Fields::asks( $type ) ) {
				$answers = \Feriae\Attendance\Fields::people(
					$type,
					$input['attendees'][ $type->id ] ?? array(),
					$quantity,
					array(
						'name'  => $name,
						'email' => $email,
					),
					false,
					$type->name
				);
				if ( $answers['error'] ) {
					return CheckoutResult::error( 'fields', $answers['error'] );
				}
				$people = $answers['people'];
			}
			$price   = (int) $type->setting( 'price_minor', 0 );
			$lines[] = array(
				'type'     => $type,
				'quantity' => $quantity,
				'price'    => $price,
				'people'   => $people,
			);
			$count  += $quantity;
			$total  += $price * $quantity;
		}
		if ( 0 === $count ) {
			return CheckoutResult::error( 'invalid', __( 'Choose at least one ticket.', 'feriae' ) );
		}
		if ( $count > self::MAX_TICKETS ) {
			/* translators: %d: maximum tickets */
			return CheckoutResult::error( 'invalid', sprintf( __( 'You can buy up to %d tickets in one order.', 'feriae' ), self::MAX_TICKETS ) );
		}
		// Seats not yet paid for, per IP and per email. The order limit above
		// counts orders, so without this one script could keep most of an
		// event on hold, or take it with free or pay-at-the-door orders.
		if ( ! $offer ) {
			$largest = max( array_map( static fn( array $line ) => (int) $line['type']->setting( 'max_per_order', 10 ), $lines ) );
			/**
			 * Filters how many unpaid seats (held for payment, free, or pay at
			 * the door) one IP address or email address may take for an event
			 * in a day. Never less than the largest order allowed.
			 *
			 * @param int $limit    Seats. Default 20.
			 * @param int $event_id Event ID.
			 */
			$limit = max( $largest, (int) apply_filters( 'feriae/checkout/max_held_seats', self::MAX_HELD, $event_id ) );
			if ( $this->held_seats( $event_id, $ip_hash, $email ) + $count > $limit ) {
				return CheckoutResult::error( 'held_limit', self::held_limit_text() );
			}
		}

		$gateway = null;
		if ( $total > 0 ) {
			$gateway = Gateways::get( (string) ( $input['gateway'] ?? '' ) );
			if ( ! $gateway || ! $gateway->is_available( $currency ) ) {
				return CheckoutResult::error( 'invalid', __( 'Please choose how you’d like to pay.', 'feriae' ) );
			}
		}

		// Free and pay-at-the-door orders are confirmed by email straight away,
		// to an address nobody has confirmed. (A paid order is emailed only
		// once the provider confirms payment; a waitlist offer was already
		// emailed to its owner.)
		$mails_now = ! $offer && ( null === $gateway || 'manual' === $gateway->id() );
		if ( $mails_now && ! Guard::take_mail_budget() ) {
			return CheckoutResult::error( 'mail_busy', Guard::mail_budget_text() );
		}

		// A waitlist offer's seats belong to whichever request moves it from
		// OFFERED to CLAIMED. Do that first: a second claim with the same link,
		// or one racing "leave" or expiry, gets no order.
		$waitlist = $offer ? new \Feriae\Attendance\WaitlistService() : null;
		if ( $offer && ! $waitlist->mark_claimed( $offer, 0 ) ) {
			return CheckoutResult::error( 'invalid', __( 'This waitlist offer has expired or was already used.', 'feriae' ) );
		}

		// Hold every line's seats, or none.
		$held = array();
		foreach ( $lines as $line ) {
			if ( $offer ) {
				break; // Seats were reserved when the offer was made.
			}
			if ( ! $this->types->reserve( $line['type']->id, $line['quantity'] ) ) {
				foreach ( $held as $h ) {
					$this->types->release( $h['type']->id, $h['quantity'] );
				}
				$left = $this->types->get( $line['type']->id )?->remaining() ?? 0;
				return CheckoutResult::error(
					'full',
					$left > 0
						/* translators: 1: number left, 2: ticket name */
						? sprintf( _n( 'Only %1$d “%2$s” ticket is left.', 'Only %1$d “%2$s” tickets are left.', $left, 'feriae' ), $left, $line['type']->name )
						/* translators: %s: ticket name */
						: sprintf( __( '“%s” is sold out.', 'feriae' ), $line['type']->name )
				);
			}
			$held[] = $line;
		}

		$token = Guard::new_token();
		$order = $this->orders->create(
			array(
				'event_id'    => $event_id,
				'gateway'     => $gateway ? $gateway->id() : 'free',
				'name'        => $name,
				'email'       => $email,
				'total_minor' => $total,
				'currency'    => $currency,
				'token_hash'  => Guard::hash_token( $token ),
				'ip_hash'     => $ip_hash,
				'expires_utc' => gmdate( 'Y-m-d H:i:s', time() + self::HOLD_MINUTES * MINUTE_IN_SECONDS ),
			),
			array_map(
				static fn( $l ) => array(
					'ticket_type_id'   => $l['type']->id,
					'quantity'         => $l['quantity'],
					'unit_price_minor' => $l['price'],
				),
				$lines
			)
		);
		foreach ( $lines as $line ) {
			$this->attendees->create_group(
				array(
					'name'           => $name,
					'email'          => $email,
					'status'         => 'pending',
					'ticket_type_id' => $line['type']->id,
					'event_id'       => $event_id,
					'order_id'       => $order->id,
					'ip_hash'        => $ip_hash,
				),
				$line['quantity'],
				$order->uuid,
				true,
				$line['people']
			);
		}

		if ( $offer ) {
			$waitlist->attach_order( $offer, $order->id );
		}

		if ( ! $gateway ) {
			$this->complete( $order );
			return CheckoutResult::confirmed( $order, $token, __( 'You’re all set! Your tickets are on their way to your inbox.', 'feriae' ) );
		}

		$result = $gateway->start_payment( $order );
		switch ( $result->status ) {
			case 'redirect':
				$this->orders->update( $order->id, array( 'gateway_ref' => sanitize_text_field( $result->reference ) ) );
				return CheckoutResult::redirect( $order, $token, $result->url );
			case 'paid':
				$this->complete( $this->orders->get( $order->id ), $result->txn );
				return CheckoutResult::confirmed( $order, $token, __( 'Payment received. Your tickets are on their way to your inbox.', 'feriae' ) );
			case 'unpaid':
				$this->confirm_unpaid( $this->orders->get( $order->id ) );
				return CheckoutResult::confirmed( $order, $token, __( 'Your tickets are reserved. We’ve emailed you the details.', 'feriae' ) );
			default:
				// The provider's own error can describe the site's account or
				// settings: keep it with the order for the organiser, and tell
				// the buyer only that it didn't work.
				$failed  = $this->orders->get( $order->id );
				$message = mb_substr( sanitize_text_field( $result->message ), 0, 500 );
				if ( $failed && '' !== $message ) {
					$this->orders->update( $failed->id, array( 'meta' => array_merge( $failed->meta, array( 'payment_error' => $message ) ) ) );
				}
				$this->release( $this->orders->get( $order->id ), Order::FAILED );
				/**
				 * Fires when a payment provider refused to start a payment.
				 *
				 * @param Order  $order   The failed order.
				 * @param string $message The provider's error message (not shown to the buyer).
				 */
				do_action( 'feriae/tickets/payment_start_failed', $this->orders->get( $order->id ), $message );
				return CheckoutResult::error( 'payment_failed', __( 'We couldn’t start the payment. Please try again, or contact the organiser if it keeps happening.', 'feriae' ) );
		}
	}

	/**
	 * Marks an order paid and its tickets valid. Safe to call repeatedly (a
	 * webhook and the return URL may both arrive). A payment that lands after
	 * the hold expired is still honoured: seats are re-taken if possible, and
	 * the order is flagged for the organiser if not.
	 */
	public function complete( Order $order, string $txn = '' ): bool {
		$txn = sanitize_text_field( $txn ); // The provider's payment id.
		// Completion, expiry, failure, and cancellation are each a conditional
		// UPDATE from the status this request read, so only one of them wins.
		// If another request moved the order in between (the hold expired just
		// as the payment arrived), read it again and take the path for its new
		// status: a payment is never left on an order that stays expired.
		$fresh = null;
		for ( $attempt = 0; $attempt < 3 && ! $fresh; $attempt++ ) {
			$read = $this->orders->get( $order->id );
			if ( ! $read || ! in_array( $read->status, array( Order::PENDING, Order::UNPAID, Order::EXPIRED, Order::FAILED, Order::CANCELLED ), true ) ) {
				return false; // Gone, or already completed (or refunded) by another request.
			}
			if ( $this->orders->transition( $read->id, array( $read->status ), Order::COMPLETED, array( 'gateway_txn' => $txn, 'expires_utc' => null ) ) ) {
				$fresh = $read;
			}
		}
		if ( ! $fresh ) {
			return false;
		}

		// A late payment: its hold was released, so take the seats back.
		if ( in_array( $fresh->status, array( Order::EXPIRED, Order::FAILED, Order::CANCELLED ), true ) ) {
			$this->retake_seats( $fresh );
		}

		$this->attendees->set_group_status( $fresh->uuid, Attendee::GOING );
		$order = $this->orders->get( $fresh->id );
		if ( Order::UNPAID !== $fresh->status ) {
			$this->mailer->confirmation( $order );
		}

		/**
		 * Fires once when an order is paid (or free) and its tickets are valid.
		 *
		 * @param Order $order Order.
		 */
		do_action( 'feriae/tickets/order_completed', $order );
		return true;
	}

	/**
	 * Records a payment the provider confirmed (from a webhook). True when the
	 * order is paid now or already was (a repeated delivery, or refunded
	 * since); false when the payment couldn't be recorded, so the webhook can
	 * answer with an error and the provider retries instead of being told all
	 * is well.
	 */
	public function record_payment( Order $order, string $txn ): bool {
		if ( $this->complete( $order, $txn ) ) {
			return true;
		}
		$fresh = $this->orders->get( $order->id );
		return $fresh && in_array( $fresh->status, array( Order::COMPLETED, Order::REFUNDED ), true );
	}

	/**
	 * Takes back the seats of an order completed after its hold was released.
	 * If they were resold, it adds them anyway (money is never kept without a
	 * ticket) and flags the order for the organiser.
	 */
	private function retake_seats( Order $order ): void {
		$oversold = false;
		foreach ( $this->orders->items( $order->id ) as $item ) {
			if ( ! $this->types->reserve( (int) $item->ticket_type_id, (int) $item->quantity ) ) {
				$this->types->force_add( (int) $item->ticket_type_id, (int) $item->quantity );
				$oversold = true;
			}
		}
		if ( ! $oversold ) {
			return;
		}
		$this->orders->update( $order->id, array( 'meta' => array_merge( $this->orders->get( $order->id )?->meta ?? array(), array( 'oversold' => true ) ) ) );

		/**
		 * Fires when a late payment completed an order whose seats had been resold.
		 *
		 * @param Order $order Order.
		 */
		do_action( 'feriae/tickets/oversold', $this->orders->get( $order->id ) );
	}

	/**
	 * Manual gateway: tickets valid now, payment collected later.
	 */
	public function confirm_unpaid( Order $order ): bool {
		if ( ! $this->orders->transition( $order->id, array( Order::PENDING ), Order::UNPAID, array( 'expires_utc' => null ) ) ) {
			return false;
		}
		$this->attendees->set_group_status( $order->uuid, Attendee::GOING );
		$this->mailer->confirmation( $this->orders->get( $order->id ) );
		do_action( 'feriae/tickets/order_unpaid', $this->orders->get( $order->id ) );
		return true;
	}

	/**
	 * Organiser recorded payment for an unpaid (manual) order.
	 */
	public function mark_paid( Order $order ): bool {
		return $this->complete( $order, 'manual:' . get_current_user_id() );
	}

	/**
	 * Ends an order without payment and frees its seats.
	 *
	 * @param string $status Order::EXPIRED, FAILED, or CANCELLED.
	 */
	public function release( Order $order, string $status ): bool {
		$from = Order::CANCELLED === $status ? array( Order::PENDING, Order::UNPAID ) : array( Order::PENDING );
		if ( ! $this->orders->transition( $order->id, $from, $status ) ) {
			return false;
		}
		$this->free_seats( $order );
		$this->attendees->set_group_status( $order->uuid, Attendee::CANCELLED );
		do_action( 'feriae/tickets/order_released', $this->orders->get( $order->id ), $status );
		return true;
	}

	/**
	 * Refunds through the gateway, then frees the seats.
	 */
	public function refund( Order $order ): true|\WP_Error {
		if ( ! in_array( $order->status, array( Order::COMPLETED, Order::UNPAID ), true ) ) {
			return new \WP_Error( 'feriae_not_refundable', __( 'Only paid or unpaid orders can be refunded.', 'feriae' ) );
		}
		if ( $order->total_minor > 0 && Order::COMPLETED === $order->status ) {
			$gateway = Gateways::get( $order->gateway );
			$result  = $gateway ? $gateway->refund( $order ) : new \WP_Error( 'feriae_gateway_missing', __( 'The payment method for this order is no longer available.', 'feriae' ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( ! $this->orders->transition( $order->id, array( Order::COMPLETED, Order::UNPAID ), Order::REFUNDED ) ) {
			return new \WP_Error( 'feriae_refund_conflict', __( 'This order changed while refunding. Reload and check its status.', 'feriae' ) );
		}
		$this->free_seats( $order );
		$this->attendees->set_group_status( $order->uuid, 'refunded' );
		do_action( 'feriae/tickets/order_refunded', $this->orders->get( $order->id ) );
		return true;
	}

	/**
	 * Records a refund made in the provider's dashboard (from a webhook).
	 */
	public function refunded_externally( Order $order ): bool {
		if ( ! $this->orders->transition( $order->id, array( Order::COMPLETED ), Order::REFUNDED ) ) {
			return false;
		}
		$this->free_seats( $order );
		$this->attendees->set_group_status( $order->uuid, 'refunded' );
		do_action( 'feriae/tickets/order_refunded', $this->orders->get( $order->id ) );
		return true;
	}

	/**
	 * Releases seats held by abandoned checkouts.
	 */
	public function expire_due( int $limit = 50 ): int {
		$count = 0;
		foreach ( $this->orders->expired_ids( $limit ) as $id ) {
			$order = $this->orders->get( $id );
			if ( $order && $this->release( $order, Order::EXPIRED ) ) {
				++$count;
			}
		}
		return $count;
	}

	private function free_seats( Order $order ): void {
		foreach ( $this->orders->items( $order->id ) as $item ) {
			$this->types->release( (int) $item->ticket_type_id, (int) $item->quantity );
		}
	}

	/**
	 * Seats in this event's recent orders from this IP or email that hold
	 * seats without payment: waiting for the provider, free, or pay at the
	 * door.
	 */
	private function held_seats( int $event_id, string $ip_hash, string $email ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE( SUM( i.quantity ), 0 ) FROM %i o INNER JOIN %i i ON i.order_id = o.id
				WHERE o.event_id = %d AND ( o.ip_hash = %s OR o.email = %s ) AND o.created_utc >= %s
				AND ( o.status IN ( %s, %s ) OR ( o.status = %s AND o.total_minor = 0 ) )',
				Schema::orders(),
				Schema::order_items(),
				$event_id,
				$ip_hash,
				$email,
				gmdate( 'Y-m-d H:i:s', time() - self::HELD_SPAN ),
				Order::PENDING,
				Order::UNPAID,
				Order::COMPLETED
			)
		);
	}

	private function recent_orders( string $ip_hash ): int {
		global $wpdb;
		if ( '' === $ip_hash ) {
			return 0;
		}
		$table = Schema::orders();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_utc >= %s', $table, $ip_hash, gmdate( 'Y-m-d H:i:s', time() - self::RATE_SPAN ) ) );
	}

	/**
	 * Where the buyer lands after checkout: the event page with their order.
	 */
	public static function confirmation_url( Order $order, string $token = '' ): string {
		$args = array( 'feriae_checkout' => 'done' );
		if ( '' !== $token ) {
			$args['feriae_order_token'] = $token;
		}
		return add_query_arg( $args, self::order_page( $order ) ) . '#tickets';
	}

	/**
	 * A ticket type the order is for. An order is for one date: its lines are
	 * that date's types.
	 */
	public static function order_type( Order $order ): ?TicketType {
		$items = ( new \Feriae\Attendance\Orders() )->items( $order->id );
		return $items ? ( new TicketTypes() )->get( (int) $items[0]->ticket_type_id ) : null;
	}

	/**
	 * The page of the order's date (or of the event or series).
	 */
	public static function held_limit_text(): string {
		return __( 'You already have the most tickets you can reserve for this event without paying. Please complete or cancel an earlier order.', 'feriae' );
	}

	public static function order_page( Order $order ): string {
		$type = self::order_type( $order );
		return $type ? TicketTypes::url( $type ) : (string) get_permalink( $order->event_id );
	}
}
