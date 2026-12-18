<?php
/**
 * Tickets module wiring: editor data, checkout form, REST, returns, settings.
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
use Feriae\Modules\Tickets\Module;
use Feriae\Modules\Tickets\TicketForm;
use Feriae\Tests\TestCase;

final class TicketsModuleTest extends TestCase {

	private int $event;

	public function set_up(): void {
		parent::set_up();
		update_option( AbstractGateway::OPTION, array( 'manual' => array( 'enabled' => true ) ) );
		Gateways::reset();
		reset_phpmailer_instance();
		$day         = current_datetime()->modify( '+10 days' )->format( 'Y-m-d' );
		$this->event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ), array( 'post_title' => 'Concert' ) );
		$this->rows( $this->event );
		update_post_meta(
			$this->event,
			Module::META_KEY,
			array(
				array( 'key' => 'adult', 'name' => 'Adult', 'price' => '25.00', 'capacity' => 2, 'max_per_order' => 4 ),
				array( 'key' => 'child', 'name' => 'Child', 'price' => '0', 'capacity' => 0, 'max_per_order' => 4 ),
			)
		);
	}

	private function type( string $key ) {
		return ( new TicketTypes() )->find( $this->event, Module::KEY_PREFIX . $key );
	}

	public function test_editor_ticket_list_syncs_to_ticket_types(): void {
		$adult = $this->type( 'adult' );
		$this->assertSame( 'Adult', $adult->name );
		$this->assertSame( 2500, $adult->setting( 'price_minor' ) );
		$this->assertSame( 2, $adult->capacity );
		$this->assertNull( $this->type( 'child' )->capacity, '0 is unlimited.' );

		update_post_meta( $this->event, Module::META_KEY, array( array( 'key' => 'adult', 'name' => 'Grown-up', 'price' => '30', 'capacity' => 5 ) ) );
		$this->assertSame( 'Grown-up', $this->type( 'adult' )->name );
		$this->assertSame( $adult->id, $this->type( 'adult' )->id, 'Same row: sold counts survive edits.' );
		$this->assertSame( 'archived', $this->type( 'child' )->status, 'Removed types are archived, not deleted.' );
	}

	public function test_emptying_the_ticket_list_archives_every_ticket_type(): void {
		update_post_meta( $this->event, Module::META_KEY, array() );
		Module::sync( $this->event );
		$this->assertSame( 'archived', $this->type( 'adult' )->status );
		$this->assertSame( 'archived', $this->type( 'child' )->status );
	}

	public function test_sanitizer_rejects_bad_prices_and_keeps_keys_unique(): void {
		$clean = Module::sanitize_types(
			array(
				array( 'key' => 'a', 'name' => 'One', 'price' => '-4' ),
				array( 'key' => 'a', 'name' => 'Two', 'price' => '12,5' ),
				array( 'name' => '' ),
			)
		);
		$this->assertCount( 2, $clean );
		$this->assertSame( '0', $clean[0]['price'] );
		$this->assertSame( '12.5', $clean[1]['price'] );
		$this->assertNotSame( $clean[0]['key'], $clean[1]['key'] );
	}

	public function test_checkout_form_is_accessible(): void {
		$checkout = new Checkout();
		$html     = TicketForm::render( feriae_get_event( $this->event ), $checkout->ticket_types( $this->event ), $checkout );
		$adult    = $this->type( 'adult' );

		$this->assertStringContainsString( '<caption class="feriae-visually-hidden">Ticket types</caption>', $html );
		$this->assertStringContainsString( '<th scope="col">Quantity</th>', $html );
		$this->assertMatchesRegularExpression( '/<label for="(feriae-tickets-\d+-qty-' . $adult->id . ')">Adult<\/label><span class="feriae-tickets__availability" id="\1-help">2 left<\/span>/', $html );
		$this->assertStringContainsString( 'aria-describedby="feriae-tickets-' . $this->event . '-qty-' . $adult->id . '-help"', $html );
		$this->assertStringContainsString( '<legend>Payment</legend>', $html );
		$this->assertStringContainsString( 'Pay at the door', $html );
		$this->assertStringNotContainsString( 'Stripe', $html, 'Only configured gateways are offered.' );
		preg_match( '/<select id="feriae-tickets-\d+-qty-' . $adult->id . '"[^>]*>(.*?)<\/select>/s', $html, $select );
		$this->assertSame( 3, substr_count( $select[1], '<option value=' ), 'Quantity options capped by seats left (0, 1, 2).' );
	}

	public function test_rest_checkout_status_codes(): void {
		$adult   = $this->type( 'adult' );
		$request = function ( array $tickets, array $extra = array() ) {
			$r = new \WP_REST_Request( 'POST', "/feriae/v1/events/{$this->event}/orders" );
			$r->set_body_params( array_merge( array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => $tickets, 'gateway' => 'manual', 'ts' => Guard::sign_timestamp( time() - 10 ) ), $extra ) );
			return rest_do_request( $r );
		};

		$ok = $request( array( $adult->id => 2 ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertStringContainsString( 'feriae_order_token=', $ok->get_data()['redirect'] );

		$this->assertSame( 409, $request( array( $adult->id => 1 ) )->get_status(), 'Sold out.' );
		$this->assertSame( 422, $request( array( $adult->id => 1 ), array( 'email' => 'nope' ) )->get_status() );
	}

	public function test_confirmation_view_shows_check_in_codes(): void {
		$adult  = $this->type( 'adult' );
		$result = ( new Checkout() )->place( $this->event, array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => array( $adult->id => 2 ), 'gateway' => 'manual', 'ts' => Guard::sign_timestamp( time() - 10 ) ) );
		$html   = TicketForm::render( feriae_get_event( $this->event ), ( new Checkout() )->ticket_types( $this->event ), new Checkout(), $result->token );

		$this->assertStringContainsString( 'Your order', $html );
		$this->assertStringContainsString( 'Reserved — payment due', $html );
		$this->assertSame( 2, substr_count( $html, '<code>' ) );
	}

	public function test_return_from_stripe_completes_and_redirects_to_the_event(): void {
		update_option( AbstractGateway::OPTION, array( 'stripe' => array( 'enabled' => true, 'secret_key' => 'sk_test_x' ) ) );
		Gateways::reset();
		$uuid = '';
		$mock = static function ( $pre, $args, $url ) use ( &$uuid ) {
			if ( str_contains( $url, '/checkout/sessions/cs_9' ) ) {
				return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'cs_9', 'payment_status' => 'paid', 'payment_intent' => 'pi_9', 'amount_total' => 2500, 'currency' => 'usd', 'client_reference_id' => $uuid ) ) );
			}
			if ( str_contains( $url, '/checkout/sessions' ) ) {
				return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'cs_9', 'url' => 'https://checkout.stripe.com/x' ) ) );
			}
			return $pre;
		};
		add_filter( 'pre_http_request', $mock, 10, 3 );

		$adult  = $this->type( 'adult' );
		$result = ( new Checkout() )->place( $this->event, array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => array( $adult->id => 1 ), 'gateway' => 'stripe', 'ts' => Guard::sign_timestamp( time() - 10 ) ) );
		$uuid   = $result->order->uuid;

		$return = new \WP_REST_Request( 'GET', '/feriae/v1/orders/return' );
		$return->set_query_params( array( 'feriae_order' => $uuid, 'feriae_checkout' => 'success', 'session_id' => 'cs_9' ) );
		$response = rest_do_request( $return );
		remove_filter( 'pre_http_request', $mock, 10 );

		$this->assertSame( 302, $response->get_status() );
		$this->assertStringContainsString( 'feriae_checkout=done', $response->get_headers()['Location'] );
		$this->assertSame( Order::COMPLETED, ( new Orders() )->get( $result->order->id )->status );
	}

	/**
	 * A Stripe order mid-payment, as placed from this browser.
	 */
	private function stripe_pending_order( int $quantity = 2 ) {
		update_option( AbstractGateway::OPTION, array( 'stripe' => array( 'enabled' => true, 'secret_key' => 'sk_test_x' ) ) );
		Gateways::reset();
		$mock = static fn( $pre, $args, $url ) => str_contains( $url, 'stripe.com' ) ? array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'cs_c', 'url' => 'https://checkout.stripe.com/x' ) ) ) : $pre;
		add_filter( 'pre_http_request', $mock, 10, 3 );
		$result = ( new Checkout() )->place( $this->event, array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => array( $this->type( 'adult' )->id => $quantity ), 'gateway' => 'stripe', 'ts' => Guard::sign_timestamp( time() - 10 ) ) );
		remove_filter( 'pre_http_request', $mock, 10 );
		return $result;
	}

	private function cancel_return( string $uuid ): \WP_REST_Response {
		$return = new \WP_REST_Request( 'GET', '/feriae/v1/orders/return' );
		$return->set_query_params( array( 'feriae_order' => $uuid, 'feriae_checkout' => 'cancel' ) );
		return rest_do_request( $return );
	}

	public function test_cancelled_return_releases_the_hold(): void {
		$result = $this->stripe_pending_order();
		$_COOKIE[ 'feriae_order_' . $result->order->uuid ] = $result->token; // The buyer's browser.

		$response = $this->cancel_return( $result->order->uuid );
		unset( $_COOKIE[ 'feriae_order_' . $result->order->uuid ] );

		$this->assertStringContainsString( 'feriae_checkout=cancelled', $response->get_headers()['Location'] );
		$this->assertSame( 0, $this->type( 'adult' )->sold );
		$this->assertSame( Order::CANCELLED, ( new Orders() )->get( $result->order->id )->status );
	}

	public function test_forged_cancel_return_does_not_release_someone_elses_order(): void {
		$result = $this->stripe_pending_order();

		$this->cancel_return( $result->order->uuid ); // No order cookie.
		$_COOKIE[ 'feriae_order_' . $result->order->uuid ] = str_repeat( 'a', 48 ); // Wrong token.
		$response = $this->cancel_return( $result->order->uuid );
		unset( $_COOKIE[ 'feriae_order_' . $result->order->uuid ] );

		$this->assertSame( Order::PENDING, ( new Orders() )->get( $result->order->id )->status, 'Still held for the buyer.' );
		$this->assertSame( 2, $this->type( 'adult' )->sold );
		$this->assertStringNotContainsString( 'feriae_order_token', $response->get_headers()['Location'] );
	}

	public function test_responses_carrying_the_order_token_are_not_cached(): void {
		$result = $this->stripe_pending_order( 1 );
		$_COOKIE[ 'feriae_order_' . $result->order->uuid ] = $result->token;
		$return = new \WP_REST_Request( 'GET', '/feriae/v1/orders/return' );
		$return->set_query_params( array( 'feriae_order' => $result->order->uuid, 'feriae_checkout' => 'success' ) );
		$headers = rest_do_request( $return )->get_headers();
		unset( $_COOKIE[ 'feriae_order_' . $result->order->uuid ] );

		$this->assertStringContainsString( 'feriae_order_token=' . $result->token, $headers['Location'] );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] );

		$place = new \WP_REST_Request( 'POST', "/feriae/v1/events/{$this->event}/orders" );
		$place->set_body_params( array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => array( $this->type( 'child' )->id => 1 ), 'ts' => Guard::sign_timestamp( time() - 10 ) ) );
		$placed = rest_do_request( $place );
		$this->assertStringContainsString( 'feriae_order_token=', $placed->get_data()['redirect'] );
		$this->assertStringContainsString( 'no-store', $placed->get_headers()['Cache-Control'] );
	}

	public function test_a_stale_form_timestamp_gets_a_fresh_one(): void {
		$place = new \WP_REST_Request( 'POST', "/feriae/v1/events/{$this->event}/orders" );
		$place->set_body_params( array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => array( $this->type( 'child' )->id => 1 ), 'ts' => Guard::sign_timestamp( time() - Guard::MAX_AGE - 60 ) ) );
		$stale = rest_do_request( $place );

		$this->assertSame( 422, $stale->get_status() );
		$this->assertSame( 'stale', $stale->get_data()['code'] );
		$this->assertTrue( Guard::verify_timestamp( $stale->get_data()['ts'] ), 'The fresh timestamp is accepted straight away.' );

		$place->set_param( 'ts', $stale->get_data()['ts'] );
		$this->assertSame( 200, rest_do_request( $place )->get_status() );
	}

	public function test_gateway_settings_never_return_secrets(): void {
		update_option( AbstractGateway::OPTION, array( 'stripe' => array( 'enabled' => true, 'secret_key' => 'sk_test_supersecret1234' ) ) );
		Gateways::reset();
		$get = new \WP_REST_Request( 'GET', '/feriae/v1/gateways' );

		$this->assertGreaterThanOrEqual( 401, rest_do_request( $get )->get_status(), 'Admins only.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$body   = wp_json_encode( rest_do_request( $get )->get_data() );
		$stripe = array_values( array_filter( rest_do_request( $get )->get_data()['gateways'], static fn( $g ) => 'stripe' === $g['id'] ) )[0];
		$this->assertStringNotContainsString( 'supersecret', $body );
		$this->assertStringEndsWith( '1234', $stripe['fields']['secret_key']['value'] );

		$save = new \WP_REST_Request( 'POST', '/feriae/v1/gateways' );
		$save->set_body_params( array( 'gateways' => array( 'stripe' => array( 'secret_key' => $stripe['fields']['secret_key']['value'], 'webhook_secret' => 'whsec_new' ) ) ) );
		rest_do_request( $save );
		$stored = get_option( AbstractGateway::OPTION );
		$this->assertSame( 'sk_test_supersecret1234', $stored['stripe']['secret_key'], 'Masked value leaves the secret unchanged.' );
		$this->assertSame( 'whsec_new', $stored['stripe']['webhook_secret'] );
	}

	public function test_order_actions_need_edit_rights(): void {
		$adult  = $this->type( 'adult' );
		$result = ( new Checkout() )->place( $this->event, array( 'name' => 'Ada', 'email' => 'ada@example.com', 'tickets' => array( $adult->id => 1 ), 'gateway' => 'manual', 'ts' => Guard::sign_timestamp( time() - 10 ) ) );
		$action = new \WP_REST_Request( 'POST', '/feriae/v1/orders/' . $result->order->id );
		$action->set_body_params( array( 'action' => 'mark_paid' ) );

		$this->assertGreaterThanOrEqual( 401, rest_do_request( $action )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'completed', rest_do_request( $action )->get_data()['status'] );
		$this->assertSame( 409, rest_do_request( $action )->get_status(), 'Already paid.' );
	}

	public function test_unknown_webhook_gateway_is_404(): void {
		$this->assertSame( 404, rest_do_request( new \WP_REST_Request( 'POST', '/feriae/v1/gateways/nope/webhook' ) )->get_status() );
	}
}
