<?php
/**
 * Stripe and PayPal gateways against mocked provider APIs.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Guard;
use Feriae\Attendance\Order;
use Feriae\Attendance\Orders;
use Feriae\Attendance\TicketTypes;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\Gateways;
use Feriae\Modules\Tickets\Gateways\PayPalGateway;
use Feriae\Modules\Tickets\Gateways\StripeGateway;
use Feriae\Tests\TestCase;

final class GatewaysTest extends TestCase {

	/** @var array<int, array{url: string, args: array}> */
	private array $requests = array();

	/** @var array<string, callable> URL fragment => fn( args ) => [ code, body ] */
	private array $routes = array();

	private int $event;
	private int $type;

	public function set_up(): void {
		parent::set_up();
		update_option(
			AbstractGateway::OPTION,
			array(
				'stripe' => array( 'enabled' => true, 'secret_key' => 'sk_test_123', 'webhook_secret' => 'whsec_test' ),
				'paypal' => array( 'enabled' => true, 'mode' => 'sandbox', 'client_id' => 'cid', 'client_secret' => 'sec', 'webhook_id' => 'WH-1' ),
			)
		);
		Gateways::reset();
		reset_phpmailer_instance();
		add_filter( 'pre_http_request', array( $this, 'route' ), 10, 3 );

		$day        = current_datetime()->modify( '+10 days' )->format( 'Y-m-d' );
		$this->event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ), array( 'post_title' => 'Gala' ) );
		$this->rows( $this->event );
		$this->type = ( new TicketTypes() )->upsert(
			$this->event,
			'general',
			array( 'kind' => 'paid', 'name' => 'General', 'capacity' => 10, 'status' => 'active', 'settings' => array( 'price_minor' => 2500, 'max_per_order' => 10 ) )
		);
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'route' ), 10 );
		parent::tear_down();
	}

	public function route( $pre, array $args, string $url ) {
		$this->requests[] = array( 'url' => $url, 'args' => $args );
		foreach ( $this->routes as $fragment => $handler ) {
			if ( str_contains( $url, $fragment ) ) {
				list( $code, $body ) = $handler( $args );
				return array( 'response' => array( 'code' => $code ), 'body' => wp_json_encode( $body ), 'headers' => array() );
			}
		}
		return array( 'response' => array( 'code' => 500 ), 'body' => '{}', 'headers' => array() );
	}

	private function place( string $gateway, int $quantity = 2 ) {
		return ( new Checkout() )->place(
			$this->event,
			array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => array( $this->type => $quantity ), 'gateway' => $gateway, 'ts' => Guard::sign_timestamp( time() - 10 ), 'ip' => '203.0.113.9' )
		);
	}

	private function last_request( string $fragment ): array {
		foreach ( array_reverse( $this->requests ) as $r ) {
			if ( str_contains( $r['url'], $fragment ) ) {
				return $r;
			}
		}
		$this->fail( "No request to {$fragment}" );
	}

	private function order( $result ): Order {
		return ( new Orders() )->get( $result->order->id );
	}

	// ── Stripe ────────────────────────────────────────────────────────────

	private function stripe_session_routes( string $status = 'paid', int $amount = 5000 ): void {
		$this->routes['/v1/checkout/sessions/cs_1'] = static fn() => array( 200, array( 'id' => 'cs_1', 'payment_status' => $status, 'payment_intent' => 'pi_1', 'amount_total' => $amount, 'currency' => 'usd', 'client_reference_id' => $GLOBALS['feriae_test_uuid'] ?? '' ) );
		$this->routes['/v1/checkout/sessions']      = static fn() => array( 200, array( 'id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1' ) );
	}

	public function test_stripe_creates_a_checkout_session_and_redirects(): void {
		$this->stripe_session_routes();
		$result = $this->place( 'stripe' );

		$this->assertSame( 'redirect', $result->code );
		$this->assertSame( 'https://checkout.stripe.com/c/pay/cs_1', $result->redirect );
		$this->assertSame( 'cs_1', $this->order( $result )->gateway_ref );

		$request = $this->last_request( '/v1/checkout/sessions' );
		parse_str( $request['args']['body'], $body );
		$this->assertSame( 'Bearer sk_test_123', $request['args']['headers']['Authorization'] );
		$this->assertSame( 'feriae-' . $result->order->uuid, $request['args']['headers']['Idempotency-Key'] );
		$this->assertSame( '2500', $body['line_items'][0]['price_data']['unit_amount'] );
		$this->assertSame( '2', $body['line_items'][0]['quantity'] );
		$this->assertSame( 'usd', $body['line_items'][0]['price_data']['currency'] );
		$this->assertSame( $result->order->uuid, $body['client_reference_id'] );
		$this->assertStringContainsString( 'session_id={CHECKOUT_SESSION_ID}', $body['success_url'] );
	}

	public function test_stripe_return_confirms_with_stripe_before_completing(): void {
		$this->stripe_session_routes();
		$result                  = $this->place( 'stripe' );
		$GLOBALS['feriae_test_uuid'] = $result->order->uuid;
		$gateway                 = Gateways::get( 'stripe' );

		$this->assertSame( 'pending', $gateway->handle_return( $this->order( $result ), array( 'feriae_checkout' => 'success', 'session_id' => 'cs_other' ) )->status, 'A different session id is ignored.' );

		$paid = $gateway->handle_return( $this->order( $result ), array( 'feriae_checkout' => 'success', 'session_id' => 'cs_1' ) );
		$this->assertSame( 'paid', $paid->status );
		$this->assertSame( 'pi_1', $paid->txn );

		$this->stripe_session_routes( 'paid', 100 ); // Amount doesn't match the order.
		$this->assertSame( 'pending', $gateway->handle_return( $this->order( $result ), array( 'feriae_checkout' => 'success', 'session_id' => 'cs_1' ) )->status );
		unset( $GLOBALS['feriae_test_uuid'] );
	}

	private function stripe_webhook( array $event, ?int $time = null, string $secret = 'whsec_test' ): \WP_REST_Response {
		$payload = wp_json_encode( $event );
		$time  ??= time();
		$request = new \WP_REST_Request( 'POST', '/feriae/v1/gateways/stripe/webhook' );
		$request->set_body( $payload );
		$request->set_header( 'stripe-signature', 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . $payload, $secret ) );
		return Gateways::get( 'stripe' )->handle_webhook( $request );
	}

	private function expire( $result ): void {
		( new Orders() )->update( $result->order->id, array( 'expires_utc' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		( new Checkout() )->expire_due();
		$this->assertSame( Order::EXPIRED, $this->order( $result )->status );
	}

	private function return_to_site( string $uuid, array $query ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'GET', '/feriae/v1/orders/return' );
		$request->set_query_params( array( 'feriae_order' => $uuid, 'feriae_checkout' => 'success' ) + $query );
		return rest_do_request( $request );
	}

	public function test_a_stripe_payment_after_the_hold_expired_is_recorded_on_return(): void {
		$this->stripe_session_routes();
		$result                      = $this->place( 'stripe' );
		$GLOBALS['feriae_test_uuid'] = $result->order->uuid;
		$this->expire( $result );

		$this->assertStringNotContainsString( 'feriae_checkout=done', $this->return_to_site( $result->order->uuid, array( 'session_id' => 'cs_other' ) )->get_headers()['Location'] );
		$this->assertSame( Order::EXPIRED, $this->order( $result )->status, 'Another session proves nothing.' );

		$this->assertStringContainsString( 'feriae_checkout=done', $this->return_to_site( $result->order->uuid, array( 'session_id' => 'cs_1' ) )->get_headers()['Location'] );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status, 'Paid without a webhook: the return is the only news of it.' );
		$this->assertSame( 2, ( new TicketTypes() )->get( $this->type )->sold, 'Seats taken back.' );
		unset( $GLOBALS['feriae_test_uuid'] );
	}

	public function test_an_expired_paypal_order_is_not_captured_on_return(): void {
		$this->paypal_routes();
		$result                      = $this->place( 'paypal' );
		$GLOBALS['feriae_test_uuid'] = $result->order->uuid;
		$this->expire( $result );

		$this->return_to_site( $result->order->uuid, array( 'token' => 'PP-1' ) );
		$this->assertSame( Order::EXPIRED, $this->order( $result )->status, 'Returning only approves: capturing now would take money for seats no longer held.' );
		$this->assertSame( array(), array_filter( $this->requests, static fn( $r ) => str_contains( $r['url'], '/capture' ) ) );
		unset( $GLOBALS['feriae_test_uuid'] );
	}

	public function test_stripe_webhooks_are_signed_and_complete_orders_once(): void {
		$this->stripe_session_routes();
		$result  = $this->place( 'stripe' );
		$session = array( 'id' => 'cs_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1', 'amount_total' => 5000, 'currency' => 'usd', 'client_reference_id' => $result->order->uuid );
		$event   = array( 'type' => 'checkout.session.completed', 'data' => array( 'object' => $session ) );

		$this->assertSame( 400, $this->stripe_webhook( $event, null, 'whsec_wrong' )->get_status(), 'Forged signature.' );
		$this->assertSame( 400, $this->stripe_webhook( $event, time() - 600 )->get_status(), 'Replayed old event.' );
		$this->assertSame( Order::PENDING, $this->order( $result )->status );

		$this->assertSame( 200, $this->stripe_webhook( $event )->get_status() );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status );
		$this->assertSame( 'pi_1', $this->order( $result )->gateway_txn );

		$this->stripe_webhook( $event );
		$this->assertCount( 1, tests_retrieve_phpmailer_instance()->mock_sent, 'Duplicate delivery sends no second email.' );

		// Refunded from the Stripe dashboard.
		$this->stripe_webhook( array( 'type' => 'charge.refunded', 'data' => array( 'object' => array( 'payment_intent' => 'pi_1', 'refunded' => true ) ) ) );
		$this->assertSame( Order::REFUNDED, $this->order( $result )->status );
		$this->assertSame( 0, ( new TicketTypes() )->get( $this->type )->sold );
	}

	public function test_stripe_expired_session_releases_seats(): void {
		$this->stripe_session_routes();
		$result = $this->place( 'stripe' );
		$this->stripe_webhook( array( 'type' => 'checkout.session.expired', 'data' => array( 'object' => array( 'id' => 'cs_1' ) ) ) );

		$this->assertSame( Order::EXPIRED, $this->order( $result )->status );
		$this->assertSame( 0, ( new TicketTypes() )->get( $this->type )->sold );
	}

	public function test_stripe_refund_calls_the_refunds_api(): void {
		$this->stripe_session_routes();
		$this->routes['/v1/refunds'] = static fn() => array( 200, array( 'id' => 're_1', 'status' => 'succeeded' ) );
		$result                      = $this->place( 'stripe' );
		( new Checkout() )->complete( $this->order( $result ), 'pi_1' );

		$this->assertTrue( ( new Checkout() )->refund( $this->order( $result ) ) );
		parse_str( $this->last_request( '/v1/refunds' )['args']['body'], $body );
		$this->assertSame( 'pi_1', $body['payment_intent'] );
	}

	public function test_stripe_failure_releases_seats_and_reports_the_error(): void {
		$this->routes['/v1/checkout/sessions'] = static fn() => array( 400, array( 'error' => array( 'message' => 'Invalid currency' ) ) );
		$result                                = $this->place( 'stripe' );

		$this->assertSame( 'payment_failed', $result->code );
		$this->assertStringNotContainsString( 'Invalid currency', $result->message, 'Provider errors are not shown to buyers.' );
		$this->assertSame( 0, ( new TicketTypes() )->get( $this->type )->sold );
	}

	public function test_payment_start_failures_are_kept_for_the_organiser(): void {
		$seen = array();
		$spy  = static function ( $order, $message ) use ( &$seen ) {
			$seen[] = array( $order->id, $message );
		};
		add_action( 'feriae/tickets/payment_start_failed', $spy, 10, 2 );
		$this->routes['/v1/checkout/sessions'] = static fn() => array( 400, array( 'error' => array( 'message' => 'Invalid currency' ) ) );
		$this->place( 'stripe' );
		remove_action( 'feriae/tickets/payment_start_failed', $spy, 10 );

		$this->assertCount( 1, $seen );
		$this->assertSame( 'Invalid currency', $seen[0][1] );
		$this->assertSame( 'Invalid currency', ( new Orders() )->get( $seen[0][0] )->meta['payment_error'] ?? null, 'Kept on the order for the organiser.' );
	}

	// ── PayPal ────────────────────────────────────────────────────────────

	private function paypal_routes( string $capture_value = '50.00', string $uuid = '' ): void {
		$this->routes['/v1/oauth2/token']                       = static fn() => array( 200, array( 'access_token' => 'A21', 'expires_in' => 32400 ) );
		$this->routes['/v2/checkout/orders/PP-1/capture']       = static fn() => array(
			201,
			array(
				'id'             => 'PP-1',
				'status'         => 'COMPLETED',
				'purchase_units' => array(
					array(
						'reference_id' => $uuid ?: ( $GLOBALS['feriae_test_uuid'] ?? '' ),
						'payments'     => array( 'captures' => array( array( 'id' => 'CAP-1', 'status' => 'COMPLETED', 'amount' => array( 'currency_code' => 'USD', 'value' => $capture_value ) ) ) ),
					),
				),
			),
		);
		$this->routes['/v2/checkout/orders']                    = static fn() => array( 201, array( 'id' => 'PP-1', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => array( array( 'rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PP-1' ) ) ) );
		$this->routes['/v1/notifications/verify-webhook-signature'] = static fn( $args ) => array( 200, array( 'verification_status' => 'transmission-sig-ok' === ( json_decode( $args['body'], true )['transmission_sig'] ?? '' ) ? 'SUCCESS' : 'FAILURE' ) );
		$this->routes['/v2/payments/captures/CAP-1/refund']     = static fn() => array( 201, array( 'id' => 'REF-1', 'status' => 'COMPLETED' ) );
	}

	public function test_paypal_creates_an_order_and_redirects_to_approval(): void {
		$this->paypal_routes();
		$result = $this->place( 'paypal' );

		$this->assertSame( 'redirect', $result->code );
		$this->assertSame( 'https://www.sandbox.paypal.com/checkoutnow?token=PP-1', $result->redirect );
		$this->assertSame( 'PP-1', $this->order( $result )->gateway_ref );

		$request = $this->last_request( '/v2/checkout/orders' );
		$body    = json_decode( $request['args']['body'], true );
		$this->assertStringStartsWith( 'https://api-m.sandbox.paypal.com', $request['url'], 'Sandbox mode.' );
		$this->assertSame( 'Bearer A21', $request['args']['headers']['Authorization'] );
		$this->assertSame( 'feriae-' . $result->order->uuid, $request['args']['headers']['PayPal-Request-Id'] );
		$this->assertSame( 'CAPTURE', $body['intent'] );
		$this->assertSame( '50.00', $body['purchase_units'][0]['amount']['value'] );
		$this->assertSame( '25.00', $body['purchase_units'][0]['items'][0]['unit_amount']['value'] );
		$this->assertSame( 'NO_SHIPPING', $body['payment_source']['paypal']['experience_context']['shipping_preference'] );
	}

	public function test_paypal_return_captures_and_checks_the_amount(): void {
		$this->paypal_routes();
		$result                  = $this->place( 'paypal' );
		$GLOBALS['feriae_test_uuid'] = $result->order->uuid;
		$gateway                 = Gateways::get( 'paypal' );

		$this->assertSame( 'pending', $gateway->handle_return( $this->order( $result ), array( 'feriae_checkout' => 'success', 'token' => 'PP-OTHER' ) )->status );

		$paid = $gateway->handle_return( $this->order( $result ), array( 'feriae_checkout' => 'success', 'token' => 'PP-1' ) );
		$this->assertSame( 'paid', $paid->status );
		$this->assertSame( 'CAP-1', $paid->txn );

		$this->paypal_routes( '1.00', $result->order->uuid ); // Underpaid capture.
		$this->assertSame( 'pending', $gateway->handle_return( $this->order( $result ), array( 'feriae_checkout' => 'success', 'token' => 'PP-1' ) )->status );
		unset( $GLOBALS['feriae_test_uuid'] );
	}

	public function test_paypal_access_token_is_cached(): void {
		$this->paypal_routes();
		$this->place( 'paypal' );
		$this->place( 'paypal', 1 );

		$tokens = array_filter( $this->requests, static fn( $r ) => str_contains( $r['url'], '/v1/oauth2/token' ) );
		$this->assertCount( 1, $tokens );
	}

	private function paypal_webhook( array|string $event, string $signature = 'transmission-sig-ok', ?int $time = null ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/feriae/v1/gateways/paypal/webhook' );
		$request->set_body( is_string( $event ) ? $event : wp_json_encode( $event ) );
		foreach ( array( 'paypal-auth-algo' => 'SHA256withRSA', 'paypal-cert-url' => 'https://api.paypal.com/cert', 'paypal-transmission-id' => 't1', 'paypal-transmission-sig' => $signature, 'paypal-transmission-time' => gmdate( 'Y-m-d\TH:i:s\Z', $time ?? time() ) ) as $k => $v ) {
			$request->set_header( $k, $v );
		}
		return Gateways::get( 'paypal' )->handle_webhook( $request );
	}

	public function test_paypal_webhooks_are_verified_and_capture_abandoned_approvals(): void {
		$this->paypal_routes();
		$result                  = $this->place( 'paypal' );
		$GLOBALS['feriae_test_uuid'] = $result->order->uuid;
		$approved                = array( 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => array( 'id' => 'PP-1' ) );

		$this->assertSame( 400, $this->paypal_webhook( $approved, 'forged' )->get_status() );
		$this->assertSame( Order::PENDING, $this->order( $result )->status );

		$this->assertSame( 200, $this->paypal_webhook( $approved )->get_status() );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status, 'Captured even though the buyer never came back.' );

		$this->paypal_webhook( $this->paypal_refund( '50.00' ) );
		$this->assertSame( Order::REFUNDED, $this->order( $result )->status );
		unset( $GLOBALS['feriae_test_uuid'] );
	}

	public function test_paypal_verification_sends_the_event_exactly_as_received(): void {
		$this->paypal_routes();
		// Escaped slashes, a decimal that would lose its zero, an empty object
		// and spacing: all change if the body is decoded and encoded again.
		$raw = '{ "id":"WH-9", "event_type":"PAYMENT.CAPTURE.COMPLETED", "create_time":"2026\/12\/23", "summary":"x", "resource":{"id":"CAP-404","amount":{"value":10.50},"supplementary_data":{}} }';

		$this->assertSame( 200, $this->paypal_webhook( $raw )->get_status() );

		$sent = $this->last_request( 'verify-webhook-signature' )['args']['body'];
		$this->assertStringEndsWith( ',"webhook_event":' . trim( $raw ) . '}', $sent );
		$body = json_decode( $sent, true );
		$this->assertIsArray( $body, 'Still valid JSON.' );
		$this->assertSame( 'WH-1', $body['webhook_id'] );
		$this->assertSame( 'WH-9', $body['webhook_event']['id'] );
	}

	/**
	 * A PAYMENT.CAPTURE.REFUNDED event as PayPal sends it: the resource is the
	 * refund, with its own id, and links up to the capture.
	 */
	private function paypal_refund( string $refunded_total, string $capture = 'CAP-1' ): array {
		return array(
			'event_type' => 'PAYMENT.CAPTURE.REFUNDED',
			'resource'   => array(
				'id'                       => 'REF-9',
				'status'                   => 'COMPLETED',
				'amount'                   => array( 'currency_code' => 'USD', 'value' => '10.00' ),
				'seller_payable_breakdown' => array( 'total_refunded_amount' => array( 'currency_code' => 'USD', 'value' => $refunded_total ) ),
				'links'                    => array(
					array( 'rel' => 'self', 'href' => 'https://api.sandbox.paypal.com/v2/payments/refunds/REF-9', 'method' => 'GET' ),
					array( 'rel' => 'up', 'href' => "https://api.sandbox.paypal.com/v2/payments/captures/{$capture}", 'method' => 'GET' ),
				),
			),
		);
	}

	public function test_paypal_dashboard_refunds_match_the_order_by_capture(): void {
		$this->paypal_routes();
		$result = $this->place( 'paypal' );
		( new Checkout() )->complete( $this->order( $result ), 'CAP-1' );

		$this->paypal_webhook( $this->paypal_refund( '50.00', 'CAP-OTHER' ) );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status, 'Another capture\'s refund.' );

		$this->paypal_webhook( $this->paypal_refund( '10.00' ) );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status, 'A partial refund keeps the tickets.' );

		$this->assertSame( 200, $this->paypal_webhook( $this->paypal_refund( '50.00' ) )->get_status() );
		$this->assertSame( Order::REFUNDED, $this->order( $result )->status, 'Refunded in full, found by the capture id, not the refund id.' );
		$this->assertSame( 0, ( new TicketTypes() )->get( $this->type )->sold );
	}

	private function verify_calls(): int {
		return count( array_filter( $this->requests, static fn( $r ) => str_contains( $r['url'], 'verify-webhook-signature' ) ) );
	}

	public function test_paypal_webhook_prechecks_run_before_calling_paypal(): void {
		$this->paypal_routes();
		$approved = array( 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => array( 'id' => 'PP-1' ) );

		$bare = new \WP_REST_Request( 'POST', '/feriae/v1/gateways/paypal/webhook' );
		$bare->set_body( wp_json_encode( $approved ) );
		$this->assertSame( 400, Gateways::get( 'paypal' )->handle_webhook( $bare )->get_status(), 'No PayPal transmission headers.' );

		$this->assertSame( 200, $this->paypal_webhook( array( 'event_type' => 'BILLING.PLAN.CREATED', 'resource' => array() ) )->get_status(), 'Events we ignore are acknowledged.' );

		$huge = $approved + array( 'padding' => str_repeat( 'x', 200000 ) );
		$this->assertSame( 413, $this->paypal_webhook( $huge )->get_status() );

		$this->assertSame( 0, $this->verify_calls(), 'None of those reached PayPal.' );
	}

	public function test_paypal_webhook_verification_is_rate_limited_per_ip(): void {
		$this->paypal_routes();
		$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
		$approved               = array( 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => array( 'id' => 'PP-NONE' ) );
		$statuses               = array();
		for ( $i = 0; $i < 61; $i++ ) {
			$statuses[] = $this->paypal_webhook( $approved, 'forged' )->get_status();
		}
		$this->assertSame( 400, $statuses[59] );
		$this->assertSame( 429, $statuses[60] );
		$this->assertSame( 60, $this->verify_calls() );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.78';
		$this->assertSame( 400, $this->paypal_webhook( $approved, 'forged' )->get_status(), 'Another IP has its own limit.' );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	public function test_a_payment_for_an_order_that_expired_meanwhile_is_still_recorded(): void {
		$this->paypal_routes();
		$result = $this->place( 'paypal' );
		( new Checkout() )->release( $this->order( $result ), Order::EXPIRED );
		$this->assertSame( 0, ( new TicketTypes() )->get( $this->type )->sold );

		$capture = array(
			'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
			'resource'   => array(
				'id'                 => 'CAP-1',
				'custom_id'          => $result->order->uuid,
				'amount'             => array( 'currency_code' => 'USD', 'value' => '50.00' ),
				'supplementary_data' => array( 'related_ids' => array( 'order_id' => 'PP-1' ) ),
			),
		);
		$this->assertSame( 200, $this->paypal_webhook( $capture )->get_status() );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status );
		$this->assertSame( 2, ( new TicketTypes() )->get( $this->type )->sold, 'Seats taken back.' );
	}

	public function test_paypal_webhook_replays_outside_the_time_window_are_refused(): void {
		$this->paypal_routes();
		$result                      = $this->place( 'paypal' );
		$GLOBALS['feriae_test_uuid'] = $result->order->uuid;
		$approved                    = array( 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => array( 'id' => 'PP-1' ) );

		$this->assertSame( 400, $this->paypal_webhook( $approved, 'transmission-sig-ok', time() - 600 )->get_status(), 'Sent ten minutes ago.' );
		$this->assertSame( 400, $this->paypal_webhook( $approved, 'transmission-sig-ok', time() + 600 )->get_status(), 'Dated ten minutes ahead.' );
		$this->assertSame( 0, $this->verify_calls(), 'Refused before asking PayPal.' );
		$this->assertSame( Order::PENDING, $this->order( $result )->status );

		$this->assertSame( 200, $this->paypal_webhook( $approved, 'transmission-sig-ok', time() - 60 )->get_status(), 'A minute of clock drift is fine.' );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status );
		unset( $GLOBALS['feriae_test_uuid'] );
	}

	public function test_paypal_capture_webhook_in_another_currency_does_not_complete_the_order(): void {
		$this->paypal_routes();
		$result  = $this->place( 'paypal' );
		$capture = array(
			'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
			'resource'   => array(
				'id'                 => 'CAP-1',
				'custom_id'          => $result->order->uuid,
				'amount'             => array( 'currency_code' => 'JPY', 'value' => '50.00' ),
				'supplementary_data' => array( 'related_ids' => array( 'order_id' => 'PP-1' ) ),
			),
		);

		$this->assertSame( 200, $this->paypal_webhook( $capture )->get_status() );
		$this->assertSame( Order::PENDING, $this->order( $result )->status, '50 yen is not 50 dollars.' );

		$capture['resource']['amount']['currency_code'] = 'USD';
		$this->paypal_webhook( $capture );
		$this->assertSame( Order::COMPLETED, $this->order( $result )->status );
	}

	public function test_event_titles_reach_providers_and_emails_as_plain_text(): void {
		wp_update_post( array( 'ID' => $this->event, 'post_title' => "Trent's <em>Gala</em> & Ball" ) );
		$plain = "Trent\u{2019}s Gala & Ball"; // wptexturize() curls the apostrophe; the entity is decoded.

		$this->stripe_session_routes();
		$stripe = $this->place( 'stripe' );
		parse_str( $this->last_request( '/v1/checkout/sessions' )['args']['body'], $body );
		$this->assertStringStartsWith( $plain . ' — ', $body['line_items'][0]['price_data']['product_data']['name'] );

		$this->paypal_routes();
		$this->place( 'paypal' );
		$body = json_decode( $this->last_request( '/v2/checkout/orders' )['args']['body'], true );
		$this->assertSame( $plain, $body['purchase_units'][0]['description'] );

		reset_phpmailer_instance();
		( new Checkout() )->complete( $this->order( $stripe ), 'pi_1' );
		$email = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertStringContainsString( $plain, $email->subject );
		$this->assertStringContainsString( $plain, $email->body );
		$this->assertStringNotContainsString( '&#', $email->subject . $email->body );
	}

	public function test_paypal_refund_calls_the_captures_api(): void {
		$this->paypal_routes();
		$result = $this->place( 'paypal' );
		( new Checkout() )->complete( $this->order( $result ), 'CAP-1' );

		$this->assertTrue( ( new Checkout() )->refund( $this->order( $result ) ) );
		$this->assertSame( 'https://api-m.sandbox.paypal.com/v2/payments/captures/CAP-1/refund', $this->last_request( '/refund' )['url'] );
	}

	public function test_gateways_need_credentials_and_constants_win(): void {
		update_option( AbstractGateway::OPTION, array( 'stripe' => array( 'enabled' => true ) ) );
		$this->assertFalse( ( new StripeGateway() )->is_available( 'USD' ), 'No key, not available.' );
		$this->assertFalse( ( new PayPalGateway() )->is_available( 'USD' ) );
	}

	// WordPress.org review: what a payment provider sends is sanitized before it's stored.

	public function test_a_malformed_paypal_token_is_refused_and_not_cached(): void {
		$key = 'feriae_paypal_token_' . md5( 'https://api-m.sandbox.paypal.comcid' );
		foreach ( array( "A21\r\nX-Evil: 1", '<script>alert(1)</script>', 'two words', '<b>A21</b>', array( 'A21' ), 42 ) as $token ) {
			$this->paypal_routes();
			$this->routes['/v1/oauth2/token'] = static fn() => array( 200, array( 'access_token' => $token, 'expires_in' => 32400 ) );
			$this->assertSame( 'payment_failed', $this->place( 'paypal' )->code );
			$this->assertFalse( get_transient( $key ) );
		}

		$this->routes['/v1/oauth2/token'] = static fn() => array( 200, array( 'access_token' => 'A21AAF_x-9.~+/w==', 'expires_in' => 32400 ) );
		$this->place( 'paypal' );
		$this->assertSame( 'A21AAF_x-9.~+/w==', get_transient( $key ), 'A real token is kept exactly.' );
	}

	public function test_provider_ids_and_errors_are_sanitized_before_storage(): void {
		$this->routes['checkout/sessions'] = static fn() => array( 200, array( 'id' => 'cs_1<img src=x onerror=alert(1)>', 'url' => 'https://checkout.stripe.com/c/1' ) );
		$order = $this->order( $this->place( 'stripe' ) );
		$this->assertSame( 'cs_1', $order->gateway_ref );

		( new Checkout() )->record_payment( $order, 'pi_1<script>alert(1)</script>' );
		$this->assertSame( 'pi_1', $this->order_by_id( $order->id )->gateway_txn );

		$message = '';
		$spy     = static function ( $failed, $error ) use ( &$message ) {
			$message = $failed->meta['payment_error'] . '|' . $error;
		};
		add_action( 'feriae/tickets/payment_start_failed', $spy, 10, 2 );
		$this->routes['checkout/sessions'] = static fn() => array( 400, array( 'error' => array( 'message' => '<b>No such</b> key' ) ) );
		$this->place( 'stripe' );
		remove_action( 'feriae/tickets/payment_start_failed', $spy, 10 );
		$this->assertSame( 'No such key|No such key', $message );
	}

	private function order_by_id( int $id ): Order {
		return ( new Orders() )->get( $id );
	}
}
