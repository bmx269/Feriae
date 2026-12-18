<?php
/**
 * Public names Feriae adds to WordPress carry its prefix, so they can't
 * clash with other plugins.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Modules\ICal\Module as ICal;
use Feriae\Tests\TestCase;

final class PrefixedNamesTest extends TestCase {

	public function test_the_ical_query_var_is_prefixed(): void {
		global $wp;
		$wp->query_vars = array();
		$vars           = apply_filters( 'query_vars', $wp->public_query_vars );

		$this->assertContains( ICal::QUERY_VAR, $vars );
		$this->assertNotContains( 'ical', $vars, 'A bare ical query var would clash with other plugins.' );
	}

	public function test_calendar_links_use_the_prefixed_query_var(): void {
		$links = ( new ICal() )->calendar_links( array() );

		$this->assertStringContainsString( 'feriae_ical=1', $links[0]['url'] );
	}

	public function test_series_have_a_prefixed_rest_route(): void {
		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( '/wp/v2/feriae-series', $routes );
		$this->assertArrayNotHasKey( '/wp/v2/series', $routes );
	}
}
