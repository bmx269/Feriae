<?php
/**
 * Post titles and text for places that aren't HTML.
 *
 * @package Feriae
 */

namespace Feriae\Content;

defined( 'ABSPATH' ) || exit;

/**
 * get_the_title() returns HTML: wptexturize() turns "Trent's Gala" into
 * "Trent&#8217;s Gala". Email subjects and bodies, payment provider line
 * items, CSV cells, calendar files, and JSON read by scripts show that text
 * as is, so they need the tags removed and the entities decoded.
 */
final class PlainText {

	/**
	 * A post's title as plain text.
	 */
	public static function title( int|\WP_Post $post ): string {
		return self::of( get_the_title( $post ) );
	}

	/**
	 * HTML as plain text: tags stripped, then entities decoded. Decoding last
	 * means an encoded "&lt;b&gt;" in a title stays visible text.
	 */
	public static function of( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}
}
