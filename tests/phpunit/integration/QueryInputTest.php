<?php
/**
 * Query values are cleaned where they're read, and a list where text is
 * expected (`?code[]=x`) is dropped, never cast to "Array".
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Attendance\CheckIn;
use Feriae\Content\PostTypes;
use Feriae\Frontend\Filters;
use Feriae\Tests\TestCase;

final class QueryInputTest extends TestCase {

	public function tear_down(): void {
		unset( $_GET['code'], $_GET['feriae_cat'], $_GET['feriae_s'], $_GET['feriae_venue'] );
		parent::tear_down();
	}

	public function test_check_in_code_list_is_dropped(): void {
		$_GET['code'] = array( 'ABC' );
		ob_start();
		( new CheckIn() )->render();
		$this->assertStringContainsString( 'data-code=""', (string) ob_get_clean() );
	}

	public function test_filter_values_are_cleaned_per_value_and_keep_encoded_slugs(): void {
		$term = self::factory()->term->create_and_get(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'name'     => 'Музыка',
			)
		);
		$event = $this->event( array( '_feriae_start' => current_datetime()->modify( '+10 days' )->format( 'Y-m-d' ) . ' 19:00:00' ) );
		wp_set_object_terms( $event, array( $term->term_id ), PostTypes::CATEGORY );
		$this->assertStringStartsWith( '%', $term->slug, 'A non-Latin slug is stored percent-encoded.' );
		$items = array(
			array( 'key' => 'category', 'display' => 'dropdown' ),
			array( 'key' => 'search', 'display' => 'search' ),
			array( 'key' => 'venue', 'display' => 'checkboxes' ),
		);

		// The filter form posts the option value, the encoded slug, as is.
		$_GET['feriae_cat']   = $term->slug;
		$_GET['feriae_s']     = array( 'jazz' );
		$_GET['feriae_venue'] = array( array( '1' ) );
		$this->assertSame( array( 'category' => array( $term->slug ) ), Filters::chosen( $items ) );

		// A link carries it decoded.
		$_GET['feriae_cat'] = 'Музыка,nope';
		$this->assertSame( array( 'category' => array( $term->slug ) ), Filters::chosen( $items ) );
	}
}
