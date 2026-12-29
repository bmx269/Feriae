<?php
/**
 * PayPal Checkout (Orders v2).
 *
 * @package Feriae
 */

namespace Feriae\Modules\Tickets\Gateways;

use Feriae\Attendance\Guard;
use Feriae\Attendance\Money;
use Feriae\Attendance\Order;
use Feriae\Attendance\Orders;
use Feriae\Attendance\TicketTypes;
use Feriae\Content\PlainText;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\PaymentResult;

defined( 'ABSPATH' ) || exit;

/**
 * The buyer approves on paypal.com and returns; the site then captures the
 * payment and checks the captured amount. A verified webhook also captures
 * approved orders whose buyers never came back, and records refunds made in
 * PayPal.
 */
final class PayPalGateway extends AbstractGateway {

	private const LIVE    = 'https://api-m.paypal.com';
	private const SANDBOX = 'https://api-m.sandbox.paypal.com';

	/** Webhook events acted on. Others are acknowledged without a signature check. */
	private const EVENTS = array( 'CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.REFUNDED' );

	/** Headers PayPal sends with every webhook, needed to verify it. */
	private const SIGNATURE_HEADERS = array( 'paypal-auth-algo', 'paypal-cert-url', 'paypal-transmission-id', 'paypal-transmission-sig', 'paypal-transmission-time' );

	/** PayPal webhook bodies are a few KB; anything far bigger isn't one. */
	private const MAX_WEBHOOK_BYTES = 131072;

	/** Webhooks verified per IP per minute. Over it, PayPal retries later. */
	private const WEBHOOK_RATE = 60;

	/**
	 * How far, in seconds, a webhook's signed transmission time may be from
	 * now. PayPal signs the time, so a captured delivery replayed later fails
	 * this even though its signature still verifies. Retries are new
	 * transmissions with a fresh time.
	 */
	private const TOLERANCE = 300;

	public function id(): string {
		return 'paypal';
	}

	public function label(): string {
		return __( 'PayPal', 'feriae' );
	}

	public function description(): string {
		return __( 'Pay with your PayPal account, Venmo, or a card on PayPal.', 'feriae' );
	}

	public function is_available( string $currency ): bool {
		return $this->enabled() && '' !== (string) $this->setting( 'client_id' ) && '' !== (string) $this->setting( 'client_secret' );
	}

	public function start_payment( Order $order ): PaymentResult {
		$items = array();
		$types = new TicketTypes();
		foreach ( ( new Orders() )->items( $order->id ) as $item ) {
			$type    = $types->get( (int) $item->ticket_type_id );
			$items[] = array(
				'name'        => mb_substr( $type ? $type->name : __( 'Ticket', 'feriae' ), 0, 127 ),
				'quantity'    => (string) (int) $item->quantity,
				'unit_amount' => array(
					'currency_code' => $order->currency,
					'value'         => Money::to_decimal( (int) $item->unit_price_minor, $order->currency ),
				),
				'category'    => 'DIGITAL_GOODS',
			);
		}
		$total = Money::to_decimal( $order->total_minor, $order->currency );

		$paypal = $this->request(
			'POST',
			'/v2/checkout/orders',
			array(
				'intent'         => 'CAPTURE',
				'purchase_units' => array(
					array(
						'reference_id' => $order->uuid,
						'custom_id'    => $order->uuid,
						'description'  => mb_substr( PlainText::title( $order->event_id ), 0, 127 ),
						'amount'       => array(
							'currency_code' => $order->currency,
							'value'         => $total,
							'breakdown'     => array(
								'item_total' => array(
									'currency_code' => $order->currency,
									'value'         => $total,
								),
							),
						),
						'items'        => $items,
					),
				),
				'payment_source' => array(
					'paypal' => array(
						'experience_context' => array(
							'brand_name'          => mb_substr( PlainText::of( get_bloginfo( 'name' ) ), 0, 127 ),
							'user_action'         => 'PAY_NOW',
							'shipping_preference' => 'NO_SHIPPING',
							'return_url'          => $this->return_url( $order, 'success' ),
							'cancel_url'          => $this->return_url( $order, 'cancel' ),
						),
					),
				),
			),
			'feriae-' . $order->uuid
		);
		if ( is_wp_error( $paypal ) ) {
			return PaymentResult::failed( $paypal->get_error_message() );
		}
		foreach ( (array) ( $paypal['links'] ?? array() ) as $link ) {
			if ( in_array( $link['rel'] ?? '', array( 'payer-action', 'approve' ), true ) ) {
				return PaymentResult::redirect( (string) $link['href'], (string) $paypal['id'] );
			}
		}
		return PaymentResult::failed( __( 'PayPal did not return an approval page.', 'feriae' ) );
	}

	public function handle_return( Order $order, array $query ): PaymentResult {
		if ( 'cancel' === ( $query['feriae_checkout'] ?? '' ) ) {
			return PaymentResult::failed( __( 'Payment was cancelled. Your tickets were not reserved.', 'feriae' ) );
		}
		// PayPal appends ?token=<PayPal order id>.
		if ( ( $query['token'] ?? '' ) !== $order->gateway_ref ) {
			return PaymentResult::pending();
		}
		return $this->capture( $order );
	}

	/**
	 * Captures an approved PayPal order and checks it paid what we expect.
	 */
	public function capture( Order $order ): PaymentResult {
		$result = $this->request( 'POST', '/v2/checkout/orders/' . rawurlencode( $order->gateway_ref ) . '/capture', null, 'feriae-capture-' . $order->uuid );
		if ( is_wp_error( $result ) && 'ORDER_ALREADY_CAPTURED' === $result->get_error_code() ) {
			$result = $this->request( 'GET', '/v2/checkout/orders/' . rawurlencode( $order->gateway_ref ) );
		}
		if ( is_wp_error( $result ) ) {
			return PaymentResult::pending();
		}
		$capture = $result['purchase_units'][0]['payments']['captures'][0] ?? array();
		if ( 'COMPLETED' === ( $result['status'] ?? '' ) && 'COMPLETED' === ( $capture['status'] ?? '' ) && $this->matches( $capture, $result, $order ) ) {
			return PaymentResult::paid( (string) $capture['id'], $order->gateway_ref );
		}
		if ( 'DECLINED' === ( $capture['status'] ?? '' ) ) {
			return PaymentResult::failed( __( 'PayPal declined the payment.', 'feriae' ) );
		}
		return PaymentResult::pending();
	}

	public function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		// Cheap checks first: verifying a signature is a call to PayPal, and
		// anyone can POST here.
		$body = $request->get_body();
		if ( strlen( $body ) > self::MAX_WEBHOOK_BYTES ) {
			return new \WP_REST_Response( array( 'ok' => false ), 413 );
		}
		foreach ( self::SIGNATURE_HEADERS as $header ) {
			if ( '' === trim( (string) $request->get_header( $header ) ) ) {
				return new \WP_REST_Response( array( 'ok' => false ), 400 );
			}
		}
		$sent = strtotime( (string) $request->get_header( 'paypal-transmission-time' ) );
		if ( ! $sent || abs( time() - $sent ) > self::TOLERANCE ) {
			return new \WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$event = json_decode( $body, true );
		if ( ! is_array( $event ) || '' === (string) $this->setting( 'webhook_id' ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$type = (string) ( $event['event_type'] ?? '' );
		if ( ! in_array( $type, self::EVENTS, true ) ) {
			return new \WP_REST_Response( array( 'ok' => true ) ); // Not one we act on: nothing to verify.
		}
		if ( Guard::rate_limited( 'paypal_webhook', self::WEBHOOK_RATE, MINUTE_IN_SECONDS ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 429 );
		}
		if ( ! $this->verify_webhook( $request ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$resource = $event['resource'] ?? array();
		$orders   = new Orders();
		$checkout = new Checkout();
		$recorded = true;

		switch ( $type ) {
			case 'CHECKOUT.ORDER.APPROVED':
				// The buyer approved but never returned to the site: capture now.
				$order = $orders->by_gateway_ref( $this->id(), (string) ( $resource['id'] ?? '' ) );
				if ( $order && ! $order->is_final() ) {
					$result = $this->capture( $order );
					if ( 'paid' === $result->status ) {
						$recorded = $checkout->record_payment( $order, $result->txn );
					}
				}
				break;
			case 'PAYMENT.CAPTURE.COMPLETED':
				$order = $orders->by_gateway_ref( $this->id(), (string) ( $resource['supplementary_data']['related_ids']['order_id'] ?? '' ) );
				if ( $order && ( $resource['custom_id'] ?? '' ) === $order->uuid && self::pays_total( (array) ( $resource['amount'] ?? array() ), $order ) ) {
					$recorded = $checkout->record_payment( $order, (string) ( $resource['id'] ?? '' ) );
				}
				break;
			case 'PAYMENT.CAPTURE.DENIED':
				$order = $orders->by_gateway_ref( $this->id(), (string) ( $resource['supplementary_data']['related_ids']['order_id'] ?? '' ) );
				if ( $order ) {
					$checkout->release( $order, Order::FAILED );
				}
				break;
			case 'PAYMENT.CAPTURE.REFUNDED':
				// The resource is the refund; its "up" link names the capture we stored.
				$order = $this->by_capture( self::refunded_capture_id( $resource ) );
				if ( $order && self::refunded_minor( $resource, $order ) >= $order->total_minor ) {
					$checkout->refunded_externally( $order ); // A partial refund leaves the tickets valid.
				}
				break;
		}
		// A payment that couldn't be recorded is an error, so PayPal retries.
		return $recorded ? new \WP_REST_Response( array( 'ok' => true ) ) : new \WP_REST_Response( array( 'ok' => false ), 500 );
	}

	/**
	 * The capture a PAYMENT.CAPTURE.REFUNDED refund belongs to, from its
	 * rel="up" link (…/v2/payments/captures/{id}).
	 *
	 * @param array<string, mixed> $refund Refund resource.
	 */
	public static function refunded_capture_id( array $refund ): string {
		foreach ( (array) ( $refund['links'] ?? array() ) as $link ) {
			if ( 'up' === ( $link['rel'] ?? '' ) && preg_match( '#/v2/payments/captures/([A-Za-z0-9_-]+)/?$#', (string) wp_parse_url( (string) ( $link['href'] ?? '' ), PHP_URL_PATH ), $match ) ) {
				return $match[1];
			}
		}
		return '';
	}

	/**
	 * How much of the capture has been refunded so far, in minor units: the
	 * running total PayPal reports, or this refund's amount.
	 *
	 * @param array<string, mixed> $refund Refund resource.
	 */
	private static function refunded_minor( array $refund, Order $order ): int {
		$amount = $refund['seller_payable_breakdown']['total_refunded_amount'] ?? ( $refund['amount'] ?? array() );
		if ( strtoupper( (string) ( $amount['currency_code'] ?? $order->currency ) ) !== $order->currency ) {
			return 0;
		}
		return Money::to_minor( (string) ( $amount['value'] ?? '' ), $order->currency );
	}

	public function refund( Order $order ): true|\WP_Error {
		if ( '' === $order->gateway_txn ) {
			return new \WP_Error( 'feriae_refund_missing_payment', __( 'No PayPal capture is recorded for this order.', 'feriae' ) );
		}
		$refund = $this->request( 'POST', '/v2/payments/captures/' . rawurlencode( $order->gateway_txn ) . '/refund', null, 'feriae-refund-' . $order->uuid );
		return is_wp_error( $refund ) ? $refund : true;
	}

	public function settings_fields(): array {
		return parent::settings_fields() + array(
			'mode'          => array(
				'label'   => __( 'Mode', 'feriae' ),
				'type'    => 'select',
				'options' => array(
					'sandbox' => __( 'Sandbox (testing)', 'feriae' ),
					'live'    => __( 'Live', 'feriae' ),
				),
			),
			'client_id'     => array(
				'label' => __( 'Client ID', 'feriae' ),
				'type'  => 'text',
				'help'  => __( 'From developer.paypal.com → Apps & Credentials, for the mode above.', 'feriae' ),
			),
			'client_secret' => array(
				'label' => __( 'Secret', 'feriae' ),
				'type'  => 'secret',
			),
			'webhook_id'    => array(
				'label' => __( 'Webhook ID', 'feriae' ),
				'type'  => 'text',
				/* translators: %s: webhook URL */
				'help'  => sprintf( __( 'Add a webhook at %s for CHECKOUT.ORDER.APPROVED and PAYMENT.CAPTURE.* events, then paste its ID.', 'feriae' ), $this->webhook_url() ),
			),
		);
	}

	/**
	 * The approval page ("payer-action" or "approve" link) for the mode in use.
	 */
	public function redirect_hosts(): array {
		return array( 'live' === $this->setting( 'mode', 'sandbox' ) ? 'www.paypal.com' : 'www.sandbox.paypal.com' );
	}

	private function base(): string {
		return 'live' === $this->setting( 'mode', 'sandbox' ) ? self::LIVE : self::SANDBOX;
	}

	/**
	 * Asks PayPal whether the webhook's signature headers are genuine. The
	 * caller has already checked that the body is a JSON object or array.
	 */
	private function verify_webhook( \WP_REST_Request $request ): bool {
		$webhook_id = (string) $this->setting( 'webhook_id' );
		if ( '' === $webhook_id ) {
			return false;
		}
		$fields = (string) wp_json_encode(
			array(
				'auth_algo'         => (string) $request->get_header( 'paypal-auth-algo' ),
				'cert_url'          => (string) $request->get_header( 'paypal-cert-url' ),
				'transmission_id'   => (string) $request->get_header( 'paypal-transmission-id' ),
				'transmission_sig'  => (string) $request->get_header( 'paypal-transmission-sig' ),
				'transmission_time' => (string) $request->get_header( 'paypal-transmission-time' ),
				'webhook_id'        => $webhook_id,
			)
		);
		// The signature covers the body exactly as PayPal sent it, so send
		// those bytes back: decoding and re-encoding can change them (escaped
		// slashes, "10.00" becoming 10, {} becoming []) and fail a genuine
		// notification.
		$result = $this->request( 'POST', '/v1/notifications/verify-webhook-signature', substr( $fields, 0, -1 ) . ',"webhook_event":' . trim( $request->get_body() ) . '}' );
		return ! is_wp_error( $result ) && 'SUCCESS' === ( $result['verification_status'] ?? '' );
	}

	/**
	 * @param array<string, mixed> $capture Capture object.
	 * @param array<string, mixed> $paypal  PayPal order.
	 */
	private function matches( array $capture, array $paypal, Order $order ): bool {
		$unit = $paypal['purchase_units'][0] ?? array();
		return ( $unit['reference_id'] ?? ( $capture['custom_id'] ?? '' ) ) === $order->uuid
			&& self::pays_total( (array) ( $capture['amount'] ?? array() ), $order );
	}

	/**
	 * Whether a PayPal amount is the order's full total in the order's
	 * currency. The value alone isn't enough: 50.00 JPY is not 50.00 USD.
	 *
	 * @param array<string, mixed> $amount PayPal amount: currency_code and value.
	 */
	private static function pays_total( array $amount, Order $order ): bool {
		return strtoupper( (string) ( $amount['currency_code'] ?? '' ) ) === $order->currency
			&& Money::to_minor( (string) ( $amount['value'] ?? '' ), $order->currency ) === $order->total_minor;
	}

	private function by_capture( string $capture_id ): ?Order {
		global $wpdb;
		if ( '' === $capture_id ) {
			return null;
		}
		$table = \Feriae\Attendance\Schema::orders();
		$id    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE gateway = 'paypal' AND gateway_txn = %s", $table, $capture_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $id ? ( new Orders() )->get( (int) $id ) : null;
	}

	/**
	 * OAuth access token, cached until shortly before it expires.
	 */
	private function access_token(): string|\WP_Error {
		$key   = 'feriae_paypal_token_' . md5( $this->base() . $this->setting( 'client_id' ) );
		$token = get_transient( $key );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}
		$response = wp_remote_post(
			$this->base() . '/v1/oauth2/token',
			array(
				'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $this->setting( 'client_id' ) . ':' . $this->setting( 'client_secret' ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				'body'    => array( 'grant_type' => 'client_credentials' ),
				'timeout' => 20,
			)
		);
		$data  = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		$token = self::sanitize_token( is_array( $data ) ? ( $data['access_token'] ?? '' ) : '' );
		if ( '' === $token ) {
			return new \WP_Error( 'feriae_paypal_auth', __( 'Could not sign in to PayPal. Check the client ID and secret.', 'feriae' ) );
		}
		// Kept a little less long than PayPal says, and never longer than a day.
		$expires = min( DAY_IN_SECONDS, absint( $data['expires_in'] ?? HOUR_IN_SECONDS ) );
		set_transient( $key, $token, max( MINUTE_IN_SECONDS, $expires - 5 * MINUTE_IN_SECONDS ) );
		return $token;
	}

	/**
	 * A bearer token as RFC 6750 spells one, or '' for anything else. It is
	 * stored, and sent back in a request header.
	 */
	private static function sanitize_token( mixed $token ): string {
		return is_string( $token ) && preg_match( '#^[A-Za-z0-9._~+/-]+=*$#D', $token ) ? sanitize_text_field( $token ) : '';
	}

	/**
	 * @param array<string, mixed>|string|null $body JSON body, or a body already encoded as JSON.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function request( string $method, string $path, array|string|null $body = null, string $request_id = '' ) {
		$token = $this->access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json',
			'Prefer'        => 'return=representation',
		);
		if ( $request_id ) {
			$headers['PayPal-Request-Id'] = $request_id;
		}
		$response = wp_remote_request(
			$this->base() . $path,
			array(
				'method'  => $method,
				'headers' => $headers,
				'body'    => null === $body ? ( 'POST' === $method ? '{}' : null ) : ( is_string( $body ) ? $body : wp_json_encode( $body ) ),
				'timeout' => 20,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 400 || ! is_array( $data ) ) {
			$issue = (string) ( $data['details'][0]['issue'] ?? 'feriae_paypal' );
			return new \WP_Error( $issue, (string) ( $data['details'][0]['description'] ?? $data['message'] ?? __( 'PayPal request failed.', 'feriae' ) ), array( 'status' => $code ) );
		}
		return $data;
	}
}
