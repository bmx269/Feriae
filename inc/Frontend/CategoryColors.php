<?php
/**
 * Category colours.
 *
 * @package Feriae
 */

namespace Feriae\Frontend;

use Feriae\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Per-category background colour (term meta), with a text colour picked for
 * contrast so labels stay readable whatever colour an editor chooses.
 */
final class CategoryColors {

	public const META_KEY = 'feriae_color';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
	}

	public static function register_meta(): void {
		register_term_meta(
			PostTypes::CATEGORY,
			self::META_KEY,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => static fn( $value ) => (string) sanitize_hex_color( (string) $value ),
			)
		);
	}

	public static function color( int $term_id ): string {
		return (string) sanitize_hex_color( (string) get_term_meta( $term_id, self::META_KEY, true ) );
	}

	/**
	 * Inline CSS custom properties for one category, or '' when it has no colour.
	 */
	public static function style_for_term( int $term_id ): string {
		$color = self::color( $term_id );
		return $color ? self::style( $color ) : '';
	}

	/**
	 * Inline CSS custom properties for an event, from its first coloured category.
	 */
	public static function style_for( int $post_id ): string {
		$terms = get_the_terms( $post_id, PostTypes::CATEGORY );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$color = self::color( $term->term_id );
			if ( $color ) {
				return self::style( $color );
			}
		}
		// No coloured category: the default event color from Settings → Appearance, if set.
		$default = (string) ( Appearance::values()['event'] ?? '' );
		return $default ? self::style( $default ) : '';
	}

	/**
	 * Categories with events, by name, their meta loaded in the same pass.
	 * The calendar's filter and legend both read this one list: the same
	 * arguments make the second call a cache hit instead of another query.
	 *
	 * @return \WP_Term[]
	 */
	public static function terms(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::CATEGORY,
				'hide_empty' => true,
				'orderby'    => 'name',
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Categories that have a colour, for the legend.
	 *
	 * @param int[] $limit_to Term ids to restrict to; empty for all.
	 * @return \WP_Term[]
	 */
	public static function legend_terms( array $limit_to = array() ): array {
		return array_values(
			array_filter(
				self::terms(),
				static fn( \WP_Term $term ) => ( ! $limit_to || in_array( $term->term_id, $limit_to, true ) ) && '' !== self::color( $term->term_id )
			)
		);
	}

	/**
	 * Fill colour for labels in a category's colour. Light colours keep black
	 * text. Others get white text and are darkened, keeping the hue, until
	 * white reaches 4.5:1. WCAG 2 rates black on mid-tones (e.g. #059669, 5.6:1)
	 * as passing, but at small sizes it reads as muddy, so mid-tones go dark.
	 */
	public static function fill( string $hex ): string {
		$rgb = self::rgb( $hex );
		for ( $step = 0; $step <= 20; $step++ ) {
			$mixed = array_map( static fn( int $c ): int => (int) round( $c * ( 1 - $step / 20 ) ), $rgb );
			if ( 0 === $step && self::ratio( self::luminance( $mixed ), 0.0 ) >= self::LIGHT ) {
				break;
			}
			if ( self::ratio( 1.0, self::luminance( $mixed ) ) >= 4.5 ) {
				$rgb = $mixed;
				break;
			}
		}
		return vsprintf( '#%02x%02x%02x', $rgb );
	}

	/**
	 * Text colour for a fill() colour: black on light colours, otherwise white.
	 */
	public static function contrast( string $hex ): string {
		return self::ratio( self::luminance( self::rgb( $hex ) ), 0.0 ) >= self::LIGHT ? '#000000' : '#ffffff';
	}

	/**
	 * Black-text contrast at or above which a colour counts as light.
	 */
	private const LIGHT = 8.0;

	/**
	 * Category colours are hex. The default event colour can also be a theme
	 * palette reference ("var:preset|color|slug"), which the hex maths can't
	 * read, so it gets its own rules.
	 */
	private static function style( string $color ): string {
		if ( str_starts_with( $color, 'var:preset|color|' ) ) {
			return self::palette_style( $color );
		}
		$hex = sanitize_hex_color( $color );
		if ( ! $hex ) {
			return '';
		}
		$fill = self::fill( $hex );
		return sprintf( '--feriae-event-bg:%s;--feriae-event-fg:%s;', $fill, self::contrast( $fill ) );
	}

	/**
	 * A palette colour stays a reference, so the fill follows the theme when
	 * its palette changes, and isn't darkened. The text is black or white,
	 * whichever contrasts more with the palette's current value. When that
	 * value isn't a hex colour, the stylesheet's own text colour applies.
	 */
	private static function palette_style( string $color ): string {
		$style = '--feriae-event-bg:' . Appearance::color_css( $color ) . ';';
		$hex   = self::palette_hex( substr( $color, strlen( 'var:preset|color|' ) ) );
		if ( $hex ) {
			$luminance = self::luminance( self::rgb( $hex ) );
			$style    .= '--feriae-event-fg:' . ( self::ratio( $luminance, 0.0 ) >= self::ratio( 1.0, $luminance ) ? '#000000' : '#ffffff' ) . ';';
		}
		return $style;
	}

	/**
	 * The hex value behind a palette slug, from the origin whose
	 * --wp--preset--color--{slug} wins in the page's CSS: the user's custom
	 * palette, then the theme's, then core's.
	 */
	private static function palette_hex( string $slug ): string {
		$palette = (array) wp_get_global_settings( array( 'color', 'palette' ) );
		foreach ( array( 'custom', 'theme', 'default' ) as $origin ) {
			foreach ( (array) ( $palette[ $origin ] ?? array() ) as $entry ) {
				if ( $slug === ( $entry['slug'] ?? '' ) ) {
					return (string) sanitize_hex_color( (string) ( $entry['color'] ?? '' ) );
				}
			}
		}
		return '';
	}

	/**
	 * @return int[] Red, green, blue (0-255).
	 */
	private static function rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return array_map( 'hexdec', str_split( substr( $hex, 0, 6 ), 2 ) );
	}

	/**
	 * @param int[] $rgb Red, green, blue (0-255).
	 */
	private static function luminance( array $rgb ): float {
		$channel = static function ( int $value ): float {
			$c = $value / 255;
			return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		};
		return 0.2126 * $channel( $rgb[0] ) + 0.7152 * $channel( $rgb[1] ) + 0.0722 * $channel( $rgb[2] );
	}

	private static function ratio( float $lighter, float $darker ): float {
		return ( max( $lighter, $darker ) + 0.05 ) / ( min( $lighter, $darker ) + 0.05 );
	}
}
