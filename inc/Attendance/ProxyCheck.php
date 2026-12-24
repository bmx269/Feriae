<?php
/**
 * Site Health check: rate limits behind a reverse proxy.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

/**
 * Public forms limit attempts per visitor IP (Guard::client_ip()), which is
 * REMOTE_ADDR unless a site filters it. Behind a reverse proxy or CDN that
 * address is the proxy's, so every visitor shares one limit, and one person
 * can use it up for everyone. WordPress can't trust forwarding headers by
 * itself (anyone can send them), so this only tells the site owner, from
 * their own request, when it looks like a proxy sits in front of the site.
 */
final class ProxyCheck {

	/** Headers a reverse proxy or CDN adds with the visitor's address. */
	private const HEADERS = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_FORWARDED' );

	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
	}

	/**
	 * @param array<string, mixed> $tests Site Health tests.
	 * @return array<string, mixed>
	 */
	public static function tests( array $tests ): array {
		$tests['direct']['feriae_client_ip'] = array(
			'label' => __( 'Feriae can tell visitors apart', 'feriae' ),
			'test'  => array( self::class, 'result' ),
		);
		return $tests;
	}

	/**
	 * Whether this request came through a proxy that Feriae doesn't see past:
	 * a forwarding header is present and the address used for rate limits is
	 * still the one the request arrived from, a private or loopback one.
	 */
	public static function behind_unconfigured_proxy(): bool {
		$forwarded = false;
		foreach ( self::HEADERS as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$forwarded = true;
				break;
			}
		}
		if ( ! $forwarded ) {
			return false;
		}
		$remote = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$used   = Guard::client_ip();
		if ( $used !== $remote ) {
			return false; // The site already returns the client address.
		}
		// A public REMOTE_ADDR could be a CDN's; a private one is surely a proxy.
		return '' === $remote || false === filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) || ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function result(): array {
		$result = array(
			'label'       => __( 'Feriae can tell visitors apart', 'feriae' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'feriae' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'RSVP, ticket, and waitlist forms limit how often each visitor can submit them, by the visitor’s IP address.', 'feriae' ) . '</p>',
			'actions'     => '',
			'test'        => 'feriae_client_ip',
		);
		if ( self::behind_unconfigured_proxy() ) {
			$result['label']        = __( 'Feriae sees every visitor as your proxy', 'feriae' );
			$result['status']       = 'recommended';
			$result['description'] .= '<p>' . esc_html__( 'This site appears to be behind a reverse proxy or CDN, and Feriae sees the proxy’s address instead of each visitor’s. All visitors then share one limit, so one person can use it up for everyone. Return the visitor’s real address with the feriae/client_ip filter, read from the header only your proxy sets.', 'feriae' ) . '</p>';
			$result['actions']      = sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( 'https://bmx269.github.io/Feriae/docs/developers/hooks/' ),
				esc_html__( 'How to set the visitor address', 'feriae' )
			);
		}
		return $result;
	}
}
