<?php
/**
 * Downloads iCalendar feeds.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Feeds;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches a feed with wp_safe_remote_get(), a size cap, and conditional
 * requests, so an unchanged calendar costs one 304.
 *
 * The feed's host is looked up once, its address checked (no private,
 * loopback, link-local such as cloud metadata, or reserved addresses), and
 * the connection pinned to that address, so a host that answers DNS with a
 * public address for the check and a private one for the connection gets
 * nowhere. Redirects are followed here, one hop at a time, the same way.
 */
final class Fetcher {

	public const MAX_BYTES = 10 * MB_IN_BYTES;

	public const MAX_REDIRECTS = 3;

	/**
	 * @return array{body: ?string, etag: string, modified: string}|WP_Error Body is null when unchanged (304).
	 */
	public static function get( string $url, string $etag = '', string $modified = '' ): array|WP_Error {
		$response = new WP_Error( 'feriae_feed_redirects', __( 'The calendar address redirects too many times.', 'feriae' ) );
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$response = self::request( $url, $etag, $modified );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$location = (string) ( is_wp_error( $response ) ? '' : wp_remote_retrieve_header( $response, 'location' ) );
			if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) || '' === $location ) {
				break;
			}
			$url      = \WP_Http::make_absolute_url( $location, $url );
			$response = new WP_Error( 'feriae_feed_redirects', __( 'The calendar address redirects too many times.', 'feriae' ) );
		}

		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message */
			return new WP_Error( 'feriae_feed_unreachable', sprintf( __( 'The calendar couldn’t be reached: %s', 'feriae' ), $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 304 === $code ) {
			return array(
				'body'     => null,
				'etag'     => $etag,
				'modified' => $modified,
			);
		}
		if ( 200 !== $code ) {
			return new WP_Error( 'feriae_feed_http', self::http_error( $code ) );
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) >= self::MAX_BYTES ) {
			/* translators: %s: size such as "10 MB" */
			return new WP_Error( 'feriae_feed_size', sprintf( __( 'The calendar is larger than %s. Use a calendar with fewer past events, or split it.', 'feriae' ), size_format( self::MAX_BYTES ) ) );
		}
		if ( ! Parser::is_calendar( $body ) ) {
			return new WP_Error( 'feriae_feed_format', __( 'That address didn’t return a calendar in iCal format. In Google Calendar, copy “Public address in iCal format” or “Secret address in iCal format”, not the calendar’s web page or embed link.', 'feriae' ) );
		}

		return array(
			'body'     => $body,
			'etag'     => self::validator( $response, 'etag' ),
			'modified' => self::validator( $response, 'last-modified' ),
		);
	}

	/**
	 * A response header kept to ask later whether the calendar changed. One
	 * that sanitizing alters won't match again, which only means the calendar
	 * is downloaded in full next time.
	 *
	 * @param array<string, mixed> $response HTTP response.
	 */
	private static function validator( array $response, string $header ): string {
		$value = wp_remote_retrieve_header( $response, $header );
		return is_string( $value ) ? mb_substr( sanitize_text_field( $value ), 0, 500 ) : ''; // An array when sent twice.
	}

	/**
	 * One request, without following redirects, connected to the address
	 * pin() checked.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private static function request( string $url, string $etag, string $modified ): array|WP_Error {
		$pin = self::pin( $url );
		if ( is_wp_error( $pin ) ) {
			return $pin;
		}
		$resolve = static function ( $handle, array $args, string $request_url ) use ( $url, $pin ): void {
			if ( $request_url === $url && null !== $pin ) {
				curl_setopt( $handle, CURLOPT_RESOLVE, array( $pin ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- pins the address checked in pin(); WordPress has no API for it.
			}
		};
		add_action( 'http_api_curl', $resolve, 10, 3 );
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'user-agent'          => 'Feriae/' . \Feriae\VERSION . '; ' . home_url( '/' ),
				'headers'             => array_filter(
					array(
						'Accept'            => 'text/calendar, text/plain;q=0.9, */*;q=0.5',
						'If-None-Match'     => $etag,
						'If-Modified-Since' => $modified,
					)
				),
			)
		);
		remove_action( 'http_api_curl', $resolve, 10 );
		return $response;
	}

	/**
	 * Looks up the URL's host once and checks the address: the cURL
	 * CURLOPT_RESOLVE entry ("host:port:address") to connect with, null when
	 * the site allows this host as internal (see http_request_host_is_external,
	 * or its own host), or an error for an address that isn't public.
	 */
	public static function pin( string $url ): string|WP_Error|null {
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( '' === $host || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'feriae_feed_unreachable', __( 'The calendar couldn’t be reached: that isn’t a web address.', 'feriae' ) );
		}
		$port = (int) ( $parts['port'] ?? ( 'https' === strtolower( (string) $parts['scheme'] ) ? 443 : 80 ) );
		// The same exceptions WordPress makes for its safe requests, so a host
		// a site allows on purpose isn't refused here.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter, read the way wp_http_validate_url() reads it.
		if ( wp_parse_url( home_url(), PHP_URL_HOST ) === $host || apply_filters( 'http_request_host_is_external', false, $host, $url ) ) {
			return null;
		}
		$literal = trim( $host, '[]' );
		$address = filter_var( $literal, FILTER_VALIDATE_IP ) ? $literal : self::resolve( $host );
		if ( '' === $address || ! filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return new WP_Error( 'feriae_feed_unreachable', __( 'The calendar couldn’t be reached: its address isn’t a public one.', 'feriae' ) );
		}
		return $host . ':' . $port . ':' . ( str_contains( $address, ':' ) ? '[' . $address . ']' : $address );
	}

	/**
	 * The host's first IPv4 address, else its first IPv6 address ('' if none).
	 */
	private static function resolve( string $host ): string {
		/**
		 * Filters the address a feed host is looked up to, before DNS. Return
		 * an IP address to use it instead (it is still checked to be public),
		 * or null to look the host up.
		 *
		 * @param string|null $address IP address, or null.
		 * @param string      $host    Feed host.
		 */
		$address = apply_filters( 'feriae/feeds/host_address', null, $host );
		if ( is_string( $address ) && '' !== $address ) {
			return $address;
		}
		$v4 = gethostbynamel( $host );
		if ( $v4 ) {
			return (string) $v4[0];
		}
		$v6 = function_exists( 'dns_get_record' ) ? @dns_get_record( $host, DNS_AAAA ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed lookup is an unreachable feed.
		return is_array( $v6 ) && isset( $v6[0]['ipv6'] ) ? (string) $v6[0]['ipv6'] : '';
	}

	private static function http_error( int $code ): string {
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			/* translators: %d: HTTP status code */
			return sprintf( __( 'The calendar refused access (HTTP %d). For a private Google calendar, use its secret address in iCal format.', 'feriae' ), $code );
		}
		if ( in_array( $code, array( 404, 410 ), true ) ) {
			/* translators: %d: HTTP status code */
			return sprintf( __( 'There is no calendar at that address any more (HTTP %d). If its secret address was reset, copy the new one.', 'feriae' ), $code );
		}
		/* translators: %d: HTTP status code */
		return sprintf( __( 'The calendar’s server answered with an error (HTTP %d). The next sync will try again.', 'feriae' ), $code );
	}
}
