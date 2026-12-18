<?php
/**
 * The no-JS checkout redirects only to the order's own payment provider.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Guard;
use Feriae\Attendance\TicketTypes;
use Feriae\Modules\Tickets\AbstractGateway;
use Feriae\Modules\Tickets\Checkout;
use Feriae\Modules\Tickets\CheckoutResult;
use Feriae\Modules\Tickets\Gateways;
use Feriae\Modules\Tickets\Module;
use Feriae\Tests\TestCase;

final class CheckoutRedirectTest extends TestCase {

	private ?string $location = null;

	/**
	 * A Stripe order, placed, with the provider's checkout page to go to.
	 */
	private function stripe_order(): CheckoutResult {
		$day   = current_datetime()->modify( '+10 days' )->format( 'Y-m-d' );
		$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ) );
		update_post_meta( $event, Module::META_KEY, array( array( 'key' => 'adult', 'name' => 'Adult', 'price' => '25', 'capacity' => 5 ) ) );
		$this->rows( $event );
		update_option( AbstractGateway::OPTION, array( 'stripe' => array( 'enabled' => true, 'secret_key' => 'sk_test_x' ) ) );
		Gateways::reset();
		$mock = static fn( $pre, $args, $url ) => str_contains( $url, 'stripe.com' ) ? array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'cs_r', 'url' => 'https://checkout.stripe.com/c/pay/cs_r' ) ) ) : $pre;
		add_filter( 'pre_http_request', $mock, 10, 3 );
		$result = ( new Checkout() )->place(
			$event,
			array(
				'name'    => 'Ada',
				'email'   => 'ada@example.com',
				'tickets' => array( ( new TicketTypes() )->find( $event, Module::KEY_PREFIX . 'adult' )->id => 1 ),
				'gateway' => 'stripe',
				'ts'      => Guard::sign_timestamp( time() - 10 ),
			)
		);
		remove_filter( 'pre_http_request', $mock, 10 );
		return $result;
	}

	private function redirected( CheckoutResult $result ): ?string {
		$this->location = null;
		$catch          = function ( $location ) {
			$this->location = $location;
			return false; // Stop before headers.
		};
		add_filter( 'wp_redirect', $catch );
		Module::redirect_to_payment( $result );
		remove_filter( 'wp_redirect', $catch );
		return $this->location;
	}

	public function test_no_js_checkout_redirects_only_to_the_orders_provider(): void {
		$result = $this->stripe_order();
		$this->assertSame( 'https://checkout.stripe.com/c/pay/cs_r', $this->redirected( $result ) );
		$this->assertSame( 'no', wp_validate_redirect( 'https://checkout.stripe.com/x', 'no' ), 'The host is allowed only for that redirect.' );

		$elsewhere = CheckoutResult::redirect( $result->order, $result->token, 'https://www.paypal.com/checkoutnow?token=x' );
		$this->assertSame( Checkout::order_page( $result->order ) . '#tickets', $this->redirected( $elsewhere ), 'Another provider’s host is refused for a Stripe order.' );

		$evil = CheckoutResult::redirect( $result->order, $result->token, 'https://evil.example/pay' );
		$this->assertSame( Checkout::order_page( $result->order ) . '#tickets', $this->redirected( $evil ) );
	}
}
