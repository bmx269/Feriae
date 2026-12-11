<?php
/**
 * Abuse protection shared by the public forms: timestamps and IP buckets.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\Guard;
use Feriae\Tests\TestCase;

final class GuardTest extends TestCase {

	public function test_timestamps_have_a_minimum_and_a_maximum_age(): void {
		$this->assertFalse( Guard::verify_timestamp( Guard::sign_timestamp() ), 'Too fast.' );
		$this->assertTrue( Guard::verify_timestamp( Guard::sign_timestamp( time() - 10 ) ) );
		$this->assertTrue( Guard::verify_timestamp( Guard::sign_timestamp( time() - 3 * DAY_IN_SECONDS ) ), 'A page cached for days still works.' );

		$old = Guard::sign_timestamp( time() - Guard::MAX_AGE - 1 );
		$this->assertFalse( Guard::verify_timestamp( $old ) );
		$this->assertTrue( Guard::timestamp_expired( $old ) );
		$this->assertFalse( Guard::timestamp_expired( Guard::sign_timestamp( time() - 10 ) ) );
		$this->assertFalse( Guard::timestamp_expired( ( time() - Guard::MAX_AGE - 1 ) . '.forgedforgedforg' ), 'Only a genuine timestamp counts as expired.' );

		add_filter( 'feriae/form_max_age', '__return_zero' );
		$this->assertTrue( Guard::verify_timestamp( $old ), '0 turns the limit off.' );
		remove_filter( 'feriae/form_max_age', '__return_zero' );
	}

	public function test_ipv6_is_bucketed_by_64(): void {
		$this->assertSame( Guard::hash_ip( '2001:db8:1:2:aaaa::1' ), Guard::hash_ip( '2001:db8:1:2:ffff:ffff:ffff:ffff' ), 'Same /64.' );
		$this->assertNotSame( Guard::hash_ip( '2001:db8:1:2::1' ), Guard::hash_ip( '2001:db8:1:3::1' ), 'Another /64.' );
		$this->assertSame( '2001:db8:1:2::/64', Guard::ip_bucket( '2001:0db8:0001:0002:0000:0000:0000:0009' ) );
		$this->assertSame( '192.0.2.1', Guard::ip_bucket( '::ffff:192.0.2.1' ), 'IPv4-mapped IPv6 is IPv4.' );
		$this->assertNotSame( Guard::hash_ip( '192.0.2.1' ), Guard::hash_ip( '192.0.2.2' ), 'IPv4 per address.' );
	}

	public function test_a_missing_or_invalid_ip_shares_one_bucket_instead_of_escaping_the_limit(): void {
		$this->assertNotSame( '', Guard::hash_ip( '' ) );
		$this->assertSame( Guard::hash_ip( '' ), Guard::hash_ip( 'not-an-ip' ) );
		$this->assertNotSame( Guard::hash_ip( '' ), Guard::hash_ip( '192.0.2.1' ) );

		$_SERVER['REMOTE_ADDR'] = '';
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertFalse( Guard::rate_limited( 'guard_test', 3, 60 ) );
		}
		$this->assertTrue( Guard::rate_limited( 'guard_test', 3, 60 ), 'No address is still limited.' );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	public function test_empty_remote_addr_is_rate_limited_at_checkout(): void {
		$day   = current_datetime()->modify( '+10 days' )->format( 'Y-m-d' );
		$event = $this->event( array( '_feriae_start' => "{$day} 19:00:00" ) );
		$this->rows( $event );
		$type     = ( new \Feriae\Attendance\TicketTypes() )->upsert( $event, 'free', array( 'kind' => 'paid', 'name' => 'Free', 'capacity' => 100, 'status' => 'active', 'settings' => array( 'price_minor' => 0, 'max_per_order' => 10 ) ) );
		$checkout = new \Feriae\Modules\Tickets\Checkout();
		$codes    = array();
		for ( $i = 0; $i <= \Feriae\Modules\Tickets\Checkout::RATE; $i++ ) {
			$codes[] = $checkout->place( $event, array( 'name' => 'Ada', 'email' => "ada{$i}@example.com", 'tickets' => array( $type => 1 ), 'ts' => Guard::sign_timestamp( time() - 10 ), 'ip' => '' ) )->code;
		}
		$this->assertSame( 'confirmed', $codes[0] );
		$this->assertSame( 'rate_limited', end( $codes ) );
	}
}
