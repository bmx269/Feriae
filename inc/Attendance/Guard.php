<?php
/**
 * Abuse protection for public forms.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the RSVP, ticket, and waitlist forms: a nonce on the no-JS form
 * posts, a honeypot, a signed timestamp that rejects instant (and very old)
 * submissions, and a per-IP rate limit on hashed IPs.
 *
 * A visitor's nonce outlives a cached page only for the nonce lifetime, so
 * a form handler that finds it expired sends the visitor back with the
 * "stale" outcome. Outcome pages are never cached, so the form there has a
 * fresh nonce to submit again with.
 */
final class Guard {

	public const MIN_FILL = 2; // Seconds.

	/**
	 * Oldest form timestamp accepted. The timestamp is printed into the page,
	 * so a full-page cache serves it as old as the cached copy, and the
	 * visitor's tab may stay open for days on top of that. Two weeks outlasts
	 * the default lifetime of the common page caches (LiteSpeed's is a week)
	 * while still stopping a bot from reusing one harvested timestamp forever.
	 * Filter with feriae/form_max_age; 0 turns the limit off.
	 */
	public const MAX_AGE = 14 * DAY_IN_SECONDS;

	/** POST field holding a no-JS form's nonce. Not _wpnonce, which the REST API reads as its own. */
	public const NONCE_FIELD = 'feriae_nonce';

	/** Emails per hour public forms may send to unconfirmed addresses (see take_mail_budget()). */
	public const MAIL_PER_HOUR = 200;

	/** Bucket used when the visitor IP is missing or not an IP address. */
	private const UNKNOWN_IP = 'unknown';

	/**
	 * Hidden nonce field for a public form that posts to admin-post.php.
	 * Its handler checks it with wp_verify_nonce() and the same action.
	 */
	public static function nonce_field( string $action ): string {
		return '<input type="hidden" name="' . esc_attr( self::NONCE_FIELD ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}

	public static function sign_timestamp( ?int $time = null ): string {
		$time ??= time();
		return $time . '.' . substr( hash_hmac( 'sha256', (string) $time, wp_salt( 'nonce' ) ), 0, 16 );
	}

	/**
	 * A genuine timestamp from a form that was open at least MIN_FILL seconds
	 * and at most the maximum age.
	 */
	public static function verify_timestamp( string $value ): bool {
		$time = self::signed_time( $value );
		if ( null === $time ) {
			return false;
		}
		$age = time() - $time;
		return $age >= self::MIN_FILL && ! self::too_old( $age );
	}

	/**
	 * Whether a genuine timestamp failed only because it is too old: the form
	 * came from a page cached (or left open) longer than the maximum age.
	 * Forms can then hand the visitor a fresh one instead of a dead end.
	 */
	public static function timestamp_expired( string $value ): bool {
		$time = self::signed_time( $value );
		return null !== $time && self::too_old( time() - $time );
	}

	/**
	 * A timestamp for a form whose own one expired (see timestamp_expired()),
	 * already past the minimum fill time so the visitor can resubmit at once.
	 * Public form endpoints send it with a "stale" reply.
	 */
	public static function fresh_timestamp(): string {
		return self::sign_timestamp( time() - self::MIN_FILL );
	}

	/**
	 * The message for a form whose timestamp expired.
	 */
	public static function stale_text(): string {
		return __( 'This page was open for a long time. Please submit the form again.', 'feriae' );
	}

	private static function signed_time( string $value ): ?int {
		$parts = explode( '.', $value );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return null;
		}
		$expected = substr( hash_hmac( 'sha256', $parts[0], wp_salt( 'nonce' ) ), 0, 16 );
		return hash_equals( $expected, $parts[1] ) ? (int) $parts[0] : null;
	}

	private static function too_old( int $age ): bool {
		/**
		 * Filters the oldest form timestamp, in seconds, that public forms
		 * accept. 0 accepts any age.
		 *
		 * @param int $max_age Seconds. Default two weeks.
		 */
		$max = (int) apply_filters( 'feriae/form_max_age', self::MAX_AGE );
		return $max > 0 && $age > $max;
	}

	/**
	 * Takes one email from the site-wide hourly budget for mail that public
	 * forms send to an address nobody has confirmed (a new RSVP, a waitlist
	 * sign-up, a free or pay-at-the-door order, a link sent again). Per-IP
	 * limits stop one connection; this stops many connections together from
	 * using the site to send its mail, with a name they typed, to any
	 * address. Returns false once the hour's budget is spent.
	 */
	public static function take_mail_budget(): bool {
		/**
		 * Filters how many emails public forms may send per hour to addresses
		 * nobody has confirmed. Mail after a payment, or to an address that
		 * already holds a private link, doesn't count. 0 turns the limit off.
		 *
		 * @param int $limit Emails per hour. Default 200.
		 */
		$limit = (int) apply_filters( 'feriae/public_mail_per_hour', self::MAIL_PER_HOUR );
		if ( $limit <= 0 ) {
			return true;
		}
		$key  = 'feriae_mail_' . gmdate( 'YmdH' );
		$sent = (int) get_transient( $key );
		if ( $sent >= $limit ) {
			return false;
		}
		set_transient( $key, $sent + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * The reply when the hourly mail budget is spent.
	 */
	public static function mail_budget_text(): string {
		return __( 'We’re getting a lot of sign-ups right now. Please try again in a few minutes.', 'feriae' );
	}

	/**
	 * Throttles mail that a form sends without creating a row (resending a
	 * manage link to someone who already responded), which the per-IP limits
	 * can't count. Returns true at most once per window for each key.
	 */
	public static function resend_allowed( string $key, int $window = 600 ): bool {
		$transient = 'feriae_resend_' . md5( $key );
		if ( get_transient( $transient ) ) {
			return false;
		}
		set_transient( $transient, 1, $window );
		return true;
	}

	/**
	 * Records a form attempt from one (hashed) IP that created no row (an
	 * address that already responded, a full event), so the per-IP limits,
	 * which count rows, can count it too. Kept for $window seconds from the
	 * first attempt.
	 */
	public static function note_attempt( string $scope, string $ip_hash, int $window ): void {
		if ( '' === $ip_hash ) {
			return;
		}
		$key   = self::attempts_key( $scope, $ip_hash );
		$state = get_transient( $key );
		$until = is_array( $state ) && (int) ( $state['until'] ?? 0 ) > time() ? (int) $state['until'] : time() + $window;
		$count = is_array( $state ) && $until === (int) ( $state['until'] ?? 0 ) ? (int) ( $state['count'] ?? 0 ) : 0;
		set_transient(
			$key,
			array(
				'count' => $count + 1,
				'until' => $until,
			),
			max( 1, $until - time() )
		);
	}

	/**
	 * Attempts recorded by note_attempt() in the current window.
	 */
	public static function attempts( string $scope, string $ip_hash ): int {
		if ( '' === $ip_hash ) {
			return 0;
		}
		$state = get_transient( self::attempts_key( $scope, $ip_hash ) );
		return is_array( $state ) && (int) ( $state['until'] ?? 0 ) > time() ? (int) ( $state['count'] ?? 0 ) : 0;
	}

	private static function attempts_key( string $scope, string $ip_hash ): string {
		return 'feriae_tries_' . md5( $scope . '|' . $ip_hash );
	}

	/**
	 * @param array<string, mixed> $input Submitted form.
	 */
	public static function is_bot( array $input ): bool {
		return '' !== trim( (string) ( $input['website'] ?? '' ) );
	}

	/**
	 * The hashed rate-limit bucket for a visitor IP. Never empty: a missing or
	 * malformed address shares one "unknown" bucket rather than escaping the
	 * limits.
	 */
	public static function hash_ip( string $ip ): string {
		return hash_hmac( 'sha256', self::ip_bucket( $ip ), wp_salt( 'auth' ) );
	}

	/**
	 * The rate-limit bucket for an IP: an IPv4 address as is, an IPv6 address
	 * by its /64 network (one subscriber usually holds a whole /64, so the
	 * full address would give them billions of buckets), anything else
	 * "unknown".
	 */
	public static function ip_bucket( string $ip ): string {
		$ip = trim( $ip );
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $ip;
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return self::UNKNOWN_IP;
		}
		$packed = (string) inet_pton( $ip );
		if ( str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return (string) inet_ntop( substr( $packed, 12 ) ); // IPv4-mapped (::ffff:192.0.2.1).
		}
		return inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}

	/**
	 * Counts one request from the visitor's IP under $scope and says whether
	 * the IP is over $limit for the current $window. For endpoints that create
	 * no row the per-IP limits could count.
	 */
	public static function rate_limited( string $scope, int $limit, int $window ): bool {
		$ip_hash = self::hash_ip( self::client_ip() );
		if ( self::attempts( $scope, $ip_hash ) >= $limit ) {
			return true;
		}
		self::note_attempt( $scope, $ip_hash, $window );
		return false;
	}

	public static function new_token(): string {
		return bin2hex( random_bytes( 24 ) );
	}

	public static function hash_token( string $token ): string {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	public static function client_ip(): string {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );

		/**
		 * Filters the visitor IP used for rate limiting. Behind a reverse
		 * proxy or CDN, REMOTE_ADDR is the proxy's, so every visitor shares
		 * one limit until this returns the real client address (from a header
		 * only your proxy can set). IPv6 addresses are limited per /64.
		 *
		 * @param string $ip IP address.
		 */
		return (string) apply_filters( 'feriae/client_ip', $ip );
	}
}
