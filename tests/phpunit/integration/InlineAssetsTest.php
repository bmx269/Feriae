<?php
/**
 * Inline styles and scripts go through the enqueue API on Feriae's own
 * handles, never echoed as tags or added to core handles.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Admin\AdminColumns;
use Feriae\Attendance\Pass;
use Feriae\Content\PostTypes;
use Feriae\Frontend\Appearance;
use Feriae\Tests\TestCase;

final class InlineAssetsTest extends TestCase {

	public function tear_down(): void {
		$GLOBALS['current_screen'] = null;
		parent::tear_down();
	}

	public function test_pass_page_styles_come_from_its_registered_handle(): void {
		$first  = Pass::page( null );
		$second = Pass::page( null );

		$this->assertTrue( wp_style_is( 'feriae-pass', 'registered' ) );
		$this->assertMatchesRegularExpression( '#<style id=[\'"]feriae-pass-inline-css[\'"][^>]*>\s*body\{margin:0;#', $first );
		$this->assertStringContainsString( '@media print{body{background:#fff}', $first );
		$this->assertStringContainsString( 'feriae-pass-inline-css', $second, 'A second page in the same request is styled too.' );
		$this->assertLessThan( strpos( $first, '</head>' ), strpos( $first, 'feriae-pass-inline-css' ), 'In the head.' );
	}

	public function test_block_editor_data_prints_before_every_block_script(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );
		do_action( 'enqueue_block_editor_assets' );

		$this->assertStringNotContainsString( 'feriae', wp_scripts()->get_inline_script_data( 'wp-block-editor', 'before' ), 'Nothing on the core handle.' );
		$this->assertStringContainsString( 'window.feriaeDesign', wp_scripts()->get_inline_script_data( Appearance::EDITOR_DATA, 'after' ) );

		ob_start();
		wp_scripts()->do_items();
		$html = (string) ob_get_clean();
		$data = strpos( $html, 'window.feriaeDesign' );
		$this->assertNotFalse( $data );
		$this->assertNotFalse( strpos( $html, 'window.feriaeFilters' ) );
		foreach ( array( 'calendar', 'event-details', 'upcoming-events' ) as $block ) {
			$script = strpos( $html, 'build/blocks/' . $block . '/index.js' );
			$this->assertNotFalse( $script, $block );
			$this->assertLessThan( $script, $data, "Data before the {$block} block's script." );
		}
	}

	public function test_category_colour_picker_starts_from_its_own_handle(): void {
		set_current_screen( 'edit-' . PostTypes::CATEGORY );
		( new AdminColumns() )->enqueue_color_picker( 'edit-tags.php' );

		$this->assertTrue( wp_script_is( 'feriae-category-color', 'enqueued' ) );
		$this->assertStringContainsString( 'wpColorPicker', wp_scripts()->get_inline_script_data( 'feriae-category-color', 'after' ) );
		$this->assertSame( '', wp_scripts()->get_inline_script_data( 'wp-color-picker', 'after' ), 'Nothing on the core handle.' );
	}
}
