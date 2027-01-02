<?php
/**
 * Tickets REST routes.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Tickets;

use Feriae\Attendance\Fields;
use Feriae\Attendance\Guard;
use Feriae\Attendance\Order;
use Feriae\Attendance\Orders;
use Feriae\Content\PlainText;
use Feriae\Rest\Args;
use Feriae\Rest\Schemas;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /feriae/v1/events/{id}/orders     Place an order (public).
 * GET  /feriae/v1/orders/return          Buyers return from Stripe/PayPal (public).
 * POST /feriae/v1/gateways/{id}/webhook  Provider notifications (public, signature-checked).
 * GET  /feriae/v1/orders                 Order list (editors).
 * POST /feriae/v1/orders/{id}            mark_paid | refund | cancel (event editors).
 * GET|POST /feriae/v1/gateways           Gateway settings (administrators; secrets masked).
 */
final class Rest {

	private const NS   = 'feriae/v1';
	public const MASK  = '••••••••';

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/events/(?P<id>\d+)/orders',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'place' ),
					// Public: anyone can buy a ticket. Checkout::place() turns away
					// bots (honeypot, signed form timestamp), limits orders per IP, and
					// sells only for a published event whose tickets are on sale.
					'permission_callback' => '__return_true',
					'args'                => array(
						'name'           => Args::text(),
						'email'          => Args::email(),
						'sequence'       => array(
							'description' => __( 'Which date of a repeating event (an occurrence sequence; 0 is the event’s own date).', 'feriae' ),
							'type'        => 'integer',
							'minimum'     => 0,
							'default'     => 0,
						),
						'tickets'        => array(
							'description'          => __( 'Quantity per ticket type id.', 'feriae' ),
							'type'                 => 'object',
							'additionalProperties' => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
						),
						'attendees'      => Args::structured(
							array(
								'description'          => __( 'Per ticket type id, a list of people: name, email, and fields (answers by field key).', 'feriae' ),
								'type'                 => 'object',
								'additionalProperties' => Fields::people_schema(),
							)
						),
						'gateway'        => Args::key(),
						'waitlist_token' => Args::text(),
						'website'        => Args::text(),
						'ts'             => Args::text(),
					),
				),
				'schema' => array( Schemas::class, 'checkout' ),
			)
		);
		register_rest_route(
			self::NS,
			'/orders/return',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'return_from_gateway' ),
					// Public: the payment provider sends the buyer's browser here. It
					// only acts on what the provider confirms (paid or declined); a
					// cancel releases the order only with the order cookie's token.
					'permission_callback' => '__return_true',
					'args'                => array( 'feriae_order' => Args::text() ),
				),
				'schema' => array( Schemas::class, 'checkout_return' ),
			)
		);
		register_rest_route(
			self::NS,
			'/gateways/(?P<gateway>[a-z0-9_-]+)/webhook',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'webhook' ),
					'permission_callback' => '__return_true', // Each gateway verifies its provider's signature.
				),
				'schema' => array( Schemas::class, 'webhook' ),
			)
		);
		register_rest_route(
			self::NS,
			'/orders',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_orders' ),
					'permission_callback' => static fn( WP_REST_Request $r ) => (int) $r['event'] ? current_user_can( 'edit_post', (int) $r['event'] ) : \Feriae\Modules\Rsvp\Rest::can_view_all(),
					'args'                => array(
						'event'    => array( 'type' => 'integer', 'default' => 0 ),
						'status'   => array( 'type' => 'string', 'default' => '' ),
						'search'   => array( 'type' => 'string', 'default' => '' ),
						'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
						'per_page' => array( 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200 ),
					),
				),
				'schema' => array( Schemas::class, 'order' ),
			)
		);
		register_rest_route(
			self::NS,
			'/orders/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'order_action' ),
					'permission_callback' => static function ( WP_REST_Request $r ): bool {
						$order = ( new Orders() )->get( (int) $r['id'] );
						return $order && current_user_can( 'edit_post', $order->event_id );
					},
					'args'                => array(
						'action' => array(
							'type'     => 'string',
							'enum'     => array( 'mark_paid', 'refund', 'cancel' ),
							'required' => true,
						),
					),
				),
				'schema' => array( Schemas::class, 'order' ),
			)
		);
		register_rest_route(
			self::NS,
			'/gateways',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_gateways' ),
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_gateways' ),
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
					'args'                => array(
						'gateways' => array(
							'description'          => __( 'Changed settings per gateway id: setting key => text, or true/false for a toggle.', 'feriae' ),
							'type'                 => 'object',
							'default'              => array(),
							'additionalProperties' => array(
								'type'                 => 'object',
								'additionalProperties' => array( 'type' => array( 'string', 'boolean' ) ),
							),
						),
					),
				),
				'schema' => array( Schemas::class, 'gateways' ),
			)
		);
	}

	public function place( WP_REST_Request $request ): WP_REST_Response {
		$event_id = (int) $request['id'];
		if ( ! \Feriae\Content\Event::open_to_visitor( $event_id ) ) {
			return new WP_REST_Response( CheckoutResult::error( 'closed', __( 'This event isn’t selling tickets.', 'feriae' ) )->to_array(), 404 );
		}
		$result = ( new Checkout() )->place(
			$event_id,
			array(
				'name'    => (string) $request['name'],
				'email'   => (string) $request['email'],
				'sequence' => (int) $request['sequence'],
				'tickets' => array_map( 'absint', (array) $request['tickets'] ),
				'attendees' => (array) $request['attendees'],
				'gateway' => sanitize_key( (string) $request['gateway'] ),
				'waitlist_token' => (string) $request['waitlist_token'],
				'website' => (string) $request['website'],
				'ts'      => (string) $request['ts'],
				'ip'      => Guard::client_ip(),
			)
		);
		if ( $result->ok ) {
			Module::remember_order( $result );
		}
		$codes = array(
			'full'           => 409,
			'closed'         => 403,
			'rate_limited'   => 429,
			'mail_busy'      => 429,
			'held_limit'     => 429,
			'invalid'        => 422,
			'stale'          => 422,
			'payment_failed' => 502,
		);
		$data = $result->to_array();
		if ( $result->ok ) {
			$data['redirect'] = Module::payment_url( $result ); // The script follows it.
		}
		if ( 'stale' === $result->code ) {
			// The form's timestamp came from a page cached too long: hand the
			// script a fresh one (already past the minimum fill time) to resubmit with.
			$data['ts'] = Guard::fresh_timestamp();
		}
		// The reply's redirect can hold the private order token.
		return self::no_store( new WP_REST_Response( $data, $result->ok ? 200 : ( $codes[ $result->code ] ?? 400 ) ) );
	}

	/**
	 * The provider sends the buyer here. Confirm with the provider, then send
	 * the buyer to the event page with the outcome.
	 *
	 * Anyone can build this URL from an order's uuid, so only outcomes the
	 * provider confirms (paid, declined) act on the query string alone. A
	 * cancel is just a query flag, so it releases the hold only for the
	 * browser that placed the order (its order cookie); anyone else's cancel
	 * leaves the order to finish or expire on its own.
	 */
	public function return_from_gateway( WP_REST_Request $request ): WP_REST_Response {
		$orders = new Orders();
		$order  = $orders->by_uuid( sanitize_text_field( (string) $request['feriae_order'] ) );
		if ( ! $order ) {
			return $this->redirect( home_url( '/' ) );
		}
		$cookie   = 'feriae_order_' . $order->uuid;
		$token    = isset( $_COOKIE[ $cookie ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) : '';
		$is_buyer = $orders->token_matches( $order, $token );
		$checkout = new Checkout();
		$gateway  = Gateways::get( $order->gateway );
		$state    = 'pending';

		if ( Order::COMPLETED === $order->status ) {
			$state = 'done';
		} elseif ( $gateway && ! $order->is_final() ) {
			// Providers send flat strings; a list (`?token[]=x`) is nobody's.
			$query     = array_map( 'sanitize_text_field', array_filter( $request->get_query_params(), 'is_scalar' ) );
			$cancelled = 'cancel' === ( $query['feriae_checkout'] ?? '' );
			$result    = $gateway->handle_return( $order, $query );
			if ( 'paid' === $result->status ) {
				$checkout->complete( $order, $result->txn );
				$state = 'done';
			} elseif ( 'failed' === $result->status ) {
				if ( ! $cancelled || $is_buyer ) {
					$checkout->release( $order, $cancelled ? Order::CANCELLED : Order::FAILED );
				}
				$state = $cancelled ? 'cancelled' : 'failed';
			}
		} elseif ( $gateway instanceof AbstractGateway && Order::EXPIRED === $order->status && $gateway->return_only_confirms() ) {
			// Paid on the provider's page after the hold ran out. Without a
			// webhook this return is the only news of it, so record it:
			// complete() takes the seats back (and flags the order if they
			// were resold). Money is never kept without a ticket.
			$result = $gateway->handle_return( $order, array_map( 'sanitize_text_field', array_filter( $request->get_query_params(), 'is_scalar' ) ) );
			if ( 'paid' === $result->status && $checkout->complete( $order, $result->txn ) ) {
				$state = 'done';
			}
		}

		$args = array( 'feriae_checkout' => $state );
		if ( $is_buyer ) {
			$args['feriae_order_token'] = $token;
		}
		return $this->redirect( add_query_arg( $args, Checkout::order_page( $order ) ) . '#tickets' );
	}

	public function webhook( WP_REST_Request $request ): WP_REST_Response {
		$gateway = Gateways::get( (string) $request['gateway'] );
		return $gateway ? $gateway->handle_webhook( $request ) : new WP_REST_Response( array( 'ok' => false ), 404 );
	}

	public function list_orders( WP_REST_Request $request ): WP_REST_Response {
		$result = ( new Orders() )->query(
			array(
				'event_id' => (int) $request['event'],
				'status'   => sanitize_key( (string) $request['status'] ),
				'search'   => (string) $request['search'],
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
			)
		);
		$ids = array_values( array_unique( array_map( static fn( Order $o ) => $o->event_id, $result['items'] ) ) );
		if ( $ids ) {
			_prime_post_caches( $ids, false, false );
		}
		$items    = array_map(
			static fn( Order $o ) => array_merge(
				$o->to_array(),
				array(
					// A kept order of a deleted event shows the title saved when it was deleted.
					'event_title'   => get_post( $o->event_id ) ? PlainText::title( $o->event_id ) : (string) ( $o->meta['event_title'] ?? '' ),
					'gateway_label' => Gateways::get( $o->gateway )?->label() ?? ( 'free' === $o->gateway ? __( 'Free', 'feriae' ) : $o->gateway ),
					'oversold'      => ! empty( $o->meta['oversold'] ),
				)
			),
			$result['items']
		);
		$response = new WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		return $response;
	}

	public function order_action( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$orders   = new Orders();
		$order    = $orders->get( (int) $request['id'] );
		$checkout = new Checkout();
		switch ( $request['action'] ) {
			case 'mark_paid':
				if ( Order::UNPAID !== $order->status || ! $checkout->mark_paid( $order ) ) {
					return new WP_Error( 'feriae_order_state', __( 'Only unpaid orders can be marked as paid.', 'feriae' ), array( 'status' => 409 ) );
				}
				break;
			case 'refund':
				$result = $checkout->refund( $order );
				if ( is_wp_error( $result ) ) {
					$result->add_data( array( 'status' => 409 ) );
					return $result;
				}
				break;
			case 'cancel':
				if ( ! $checkout->release( $order, Order::CANCELLED ) ) {
					return new WP_Error( 'feriae_order_state', __( 'Only pending or unpaid orders can be cancelled. Refund paid orders instead.', 'feriae' ), array( 'status' => 409 ) );
				}
				break;
		}
		return new WP_REST_Response( $orders->get( $order->id )->to_array() );
	}

	/**
	 * Gateway settings for the admin. Secret values are never sent back.
	 */
	public function get_gateways(): WP_REST_Response {
		$out = array();
		foreach ( Gateways::all() as $id => $gateway ) {
			$fields = array();
			foreach ( $gateway->settings_fields() as $key => $field ) {
				$value          = $gateway instanceof AbstractGateway ? $gateway->setting( $key, '' ) : '';
				$fields[ $key ] = array_merge(
					$field,
					array(
						'value'    => 'secret' === $field['type'] ? ( '' !== (string) $value ? self::MASK . substr( (string) $value, -4 ) : '' ) : $value,
						'constant' => $gateway instanceof AbstractGateway && $gateway->is_constant( $key ),
					)
				);
			}
			$out[] = array(
				'id'        => $id,
				'label'     => $gateway->label(),
				'available' => $gateway->is_available( Checkout::currency() ),
				'webhook'   => rest_url( 'feriae/v1/gateways/' . $id . '/webhook' ),
				'fields'    => $fields,
			);
		}
		return new WP_REST_Response(
			array(
				'currency' => Checkout::currency(),
				'gateways' => $out,
			)
		);
	}

	public function save_gateways( WP_REST_Request $request ): WP_REST_Response {
		$stored = get_option( AbstractGateway::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( (array) $request['gateways'] as $id => $values ) {
			$gateway = Gateways::get( (string) $id );
			if ( ! $gateway || ! is_array( $values ) ) {
				continue;
			}
			foreach ( $gateway->settings_fields() as $key => $field ) {
				if ( ! array_key_exists( $key, $values ) ) {
					continue;
				}
				$value = $values[ $key ];
				if ( ! is_scalar( $value ) ) {
					continue; // Settings are text or toggles; the route's schema refuses anything else.
				}
				if ( 'secret' === $field['type'] && is_string( $value ) && str_starts_with( $value, self::MASK ) ) {
					continue; // Unchanged masked secret.
				}
				$stored[ $id ][ $key ] = match ( $field['type'] ) {
					'toggle' => (bool) $value,
					'select' => array_key_exists( (string) $value, (array) ( $field['options'] ?? array() ) ) ? (string) $value : '',
					default  => sanitize_text_field( (string) $value ),
				};
			}
		}
		update_option( AbstractGateway::OPTION, $stored, false );
		Gateways::reset();
		return $this->get_gateways();
	}

	/**
	 * The redirect can carry the buyer's private order token, so no cache
	 * (browser, proxy, or page cache) may keep it.
	 */
	private function redirect( string $url ): WP_REST_Response {
		$response = new WP_REST_Response( null, 302 );
		self::no_store( $response );
		$response->header( 'Location', $url );
		return $response;
	}

	/**
	 * Marks a response that carries a private order token as uncacheable.
	 */
	public static function no_store( WP_REST_Response $response ): WP_REST_Response {
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			if ( $value ) {
				$response->header( $name, $value );
			}
		}
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		return $response;
	}
}
