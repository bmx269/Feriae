<?php
/**
 * Gateway base class.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Tickets;

use Feriae\Attendance\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Settings live in the feriae_gateways option (not autoloaded, never in
 * REST settings). Any setting can instead come from a constant such as
 * FERIAE_STRIPE_SECRET_KEY in wp-config.php, which wins over the option.
 */
abstract class AbstractGateway implements Gateway {

	public const OPTION = 'feriae_gateways';

	public function description(): string {
		return '';
	}

	public function setting( string $key, mixed $default = '' ): mixed {
		$constant = 'FERIAE_' . strtoupper( $this->id() . '_' . $key );
		if ( defined( $constant ) ) {
			return constant( $constant );
		}
		$all = get_option( self::OPTION, array() );
		return $all[ $this->id() ][ $key ] ?? $default;
	}

	public function is_constant( string $key ): bool {
		return defined( 'FERIAE_' . strtoupper( $this->id() . '_' . $key ) );
	}

	public function enabled(): bool {
		return (bool) $this->setting( 'enabled', false );
	}

	public function handle_return( Order $order, array $query ): PaymentResult {
		return PaymentResult::pending();
	}

	/**
	 * Whether handle_return() only confirms a payment the buyer already made
	 * (it never takes money itself). The return then also completes an
	 * order whose hold expired while the buyer was paying, the way a webhook
	 * would; a gateway that captures on return must not, or a buyer could be
	 * charged after their hold ran out.
	 */
	public function return_only_confirms(): bool {
		return false;
	}

	public function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'ok' => false ), 404 );
	}

	public function refund( Order $order ): true|\WP_Error {
		return new \WP_Error( 'feriae_refund_unsupported', __( 'This payment method can’t issue refunds. Refund the buyer directly.', 'feriae' ) );
	}

	public function settings_fields(): array {
		return array(
			'enabled' => array(
				'label' => __( 'Enabled', 'feriae' ),
				'type'  => 'toggle',
			),
		);
	}

	/**
	 * Hosts of the provider's own payment pages that start_payment() can
	 * send the buyer to. Checkout, with or without JavaScript, refuses any
	 * other host and shows the event page instead.
	 *
	 * @return string[]
	 */
	public function redirect_hosts(): array {
		return array();
	}

	/**
	 * Where the provider sends the buyer back to.
	 */
	protected function return_url( Order $order, string $outcome ): string {
		return add_query_arg(
			array(
				'feriae_checkout' => $outcome,
				'feriae_order'    => $order->uuid,
			),
			rest_url( 'feriae/v1/orders/return' )
		);
	}

	protected function webhook_url(): string {
		return rest_url( 'feriae/v1/gateways/' . $this->id() . '/webhook' );
	}
}
