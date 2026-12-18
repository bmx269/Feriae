<?php
/**
 * Waitlist outcome.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

/**
 * Codes: waitlisted, left (success); invalid, stale (form timestamp too old),
 * disabled, closed, available, rate_limited.
 * A join for an address already on the list answers "waitlisted", as a new
 * join does.
 */
final class WaitlistResult {

	private function __construct(
		public readonly bool $ok,
		public readonly string $code,
		public readonly string $message,
		public readonly ?WaitlistEntry $entry = null,
		public readonly string $token = '',
		public readonly int $position = 0,
	) {}

	public static function ok( string $code, string $message, ?WaitlistEntry $entry = null, string $token = '', int $position = 0 ): self {
		return new self( true, $code, $message, $entry, $token, $position );
	}

	public static function error( string $code, string $message ): self {
		return new self( false, $code, $message );
	}

	/**
	 * The public reply. No place in line: an address already on the list
	 * gets the same reply as a new join, so a join can't reveal who is on it.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'ok'       => $this->ok,
			'code'     => $this->code,
			'message'  => $this->message,
		);
	}
}
