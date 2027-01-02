<?php
/**
 * Calendar filters: which ones a calendar offers, how each looks, what a
 * request chose, and what that means for the occurrence query.
 *
 * @package Feriae
 */

namespace Feriae\Frontend;

use Feriae\Content\Attributes;
use Feriae\Content\PlainText;
use Feriae\Content\PostTypes;
use Feriae\Integrations\AcfFields;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Every filter has a key ("category", "tax:feriae_audience", "acf:room"),
 * and an item that says whether it shows, its label, how it's displayed,
 * and whether it sits in the bar or behind "More filters". The site keeps
 * a list of items under Settings → Filters; a Calendar block can have its
 * own (its filterItems attribute).
 *
 * Values travel in the URL, so filtered calendars can be bookmarked and
 * shared, and the form works without JavaScript.
 */
final class Filters {

	/** Every display a filter can have. */
	public const DISPLAYS = array( 'dropdown', 'radio', 'checkbox', 'buttons', 'toggle', 'search' );

	/** Displays where a visitor picks one value. */
	private const SINGLE = array( 'dropdown', 'radio' );

	/** Date shortcuts, in display order. */
	public const DATES = array( 'today', 'tomorrow', 'weekend', 'week', 'next30' );

	/** Choice displays, for filters with a list of values. */
	private const CHOICES = array( 'dropdown', 'radio', 'checkbox', 'buttons' );

	/**
	 * Every filter this site can offer, in default order.
	 *
	 * @return array<string, array{key: string, label: string, group: string, displays: string[], display: string, place: string, note: string, show: bool}>
	 */
	public static function catalog(): array {
		$entry = static fn( string $key, string $label, string $group, array $displays, string $display, string $place, bool $show, string $note = '' ): array => compact( 'key', 'label', 'group', 'displays', 'display', 'place', 'note', 'show' );

		$catalog = array(
			'search'   => $entry( 'search', __( 'Search events', 'feriae' ), 'builtin', array( 'search' ), 'search', 'bar', true ),
			'category' => $entry( 'category', __( 'Category', 'feriae' ), 'builtin', self::CHOICES, 'dropdown', 'bar', true ),
			'date'     => $entry( 'date', __( 'When', 'feriae' ), 'builtin', array( 'buttons', 'dropdown', 'radio' ), 'buttons', 'bar', false, __( 'Shows matching dates as a list.', 'feriae' ) ),
			'venue'    => $entry( 'venue', __( 'Venue', 'feriae' ), 'builtin', self::CHOICES, 'dropdown', 'bar', false ),
			'free'     => $entry( 'free', __( 'Free events only', 'feriae' ), 'builtin', array( 'toggle' ), 'toggle', 'bar', false ),
			'weekday'  => $entry( 'weekday', __( 'Day of the week', 'feriae' ), 'builtin', array( 'checkbox', 'buttons', 'dropdown', 'radio' ), 'checkbox', 'more', true ),
		);
		foreach ( Attributes::all() as $taxonomy => $label ) {
			$catalog[ 'tax:' . $taxonomy ] = $entry( 'tax:' . $taxonomy, $label, 'attribute', self::CHOICES, 'checkbox', 'more', true, __( 'Event attribute', 'feriae' ) );
		}
		foreach ( AcfFields::fields() as $name => $field ) {
			$toggle                    = 'true_false' === $field['type'];
			$catalog[ 'acf:' . $name ] = $entry( 'acf:' . $name, $field['label'], 'acf', $toggle ? array( 'toggle' ) : self::CHOICES, $toggle ? 'toggle' : 'checkbox', 'more', false, __( 'Custom field (ACF)', 'feriae' ) );
		}

		/**
		 * Filters the filters calendars can offer. Each entry needs a key, a
		 * label, its displays, and defaults; an add-on's own keys also need
		 * the feriae/calendar_filter/* hooks to do anything.
		 *
		 * @param array<string, array<string, mixed>> $catalog Entries by key.
		 */
		return apply_filters( 'feriae/calendar_filters', $catalog );
	}

	/**
	 * A full, ordered list of items: stored ones in their order, then any
	 * filter the site gained since, with its defaults. Unknown keys and
	 * displays are dropped.
	 *
	 * @param mixed                $input  Stored items.
	 * @param array<string, mixed> $legacy Pre-items settings (category, search, weekdays, hidden_attributes), used when there are no items yet.
	 * @return array<int, array{key: string, show: bool, label: string, display: string, place: string}>
	 */
	public static function sanitize_items( mixed $input, array $legacy = array() ): array {
		$catalog = self::catalog();
		$out     = array();
		foreach ( is_array( $input ) ? $input : array() as $item ) {
			$key = is_array( $item ) ? (string) ( $item['key'] ?? '' ) : '';
			if ( ! isset( $catalog[ $key ] ) || isset( $out[ $key ] ) ) {
				continue;
			}
			$entry       = $catalog[ $key ];
			$display     = (string) ( $item['display'] ?? '' );
			$show        = $item['show'] ?? false;
			$out[ $key ] = array(
				'key'     => $key,
				// Editor previews send booleans as strings: "false" must stay false.
				'show'    => is_scalar( $show ) && rest_sanitize_boolean( $show ),
				'label'   => mb_substr( sanitize_text_field( (string) ( $item['label'] ?? '' ) ), 0, 60 ),
				'display' => in_array( $display, $entry['displays'], true ) ? $display : $entry['display'],
				'place'   => 'more' === ( $item['place'] ?? '' ) ? 'more' : ( 'bar' === ( $item['place'] ?? '' ) ? 'bar' : $entry['place'] ),
			);
		}
		$fresh = ! $out;
		foreach ( $catalog as $key => $entry ) {
			if ( isset( $out[ $key ] ) ) {
				continue;
			}
			$show = $entry['show'];
			if ( $fresh && $legacy ) {
				// Sites from before items: keep what the three switches chose.
				$show = match ( true ) {
					'category' === $key => (bool) ( $legacy['category'] ?? true ),
					'search' === $key => (bool) ( $legacy['search'] ?? true ),
					'weekday' === $key => (bool) ( $legacy['weekdays'] ?? true ),
					str_starts_with( $key, 'tax:' ) => ! in_array( substr( $key, 4 ), (array) ( $legacy['hidden_attributes'] ?? array() ), true ),
					default => $show,
				};
			}
			$display = $entry['display'];
			if ( $fresh && 'pills' === ( $legacy['choice_style'] ?? '' ) && 'checkbox' === $display ) {
				$display = 'buttons';
			}
			$out[ $key ] = array(
				'key'     => $key,
				'show'    => $show,
				'label'   => '',
				'display' => $display,
				'place'   => $entry['place'],
			);
		}
		return array_values( $out );
	}

	/**
	 * The site's items (Settings → Filters).
	 *
	 * @return array<int, array{key: string, show: bool, label: string, display: string, place: string}>
	 */
	public static function site_items(): array {
		return Appearance::filters()['items'];
	}

	/**
	 * The filters one calendar shows, in order: its own list, or the site's.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array<int, array{key: string, show: bool, label: string, display: string, place: string}>
	 */
	public static function for_block( array $attributes ): array {
		$own   = (array) ( $attributes['filterItems'] ?? array() );
		$items = $own ? self::sanitize_items( $own ) : self::site_items();
		// A block's own list may name filters the site no longer has; sanitize dropped them.
		return array_values( array_filter( $items, static fn( array $item ) => $item['show'] ) );
	}

	/**
	 * The query parameter a filter reads.
	 */
	public static function param( string $key ): string {
		return match ( true ) {
			'search' === $key => 'feriae_s',
			'category' === $key => 'feriae_cat',
			'venue' === $key => 'feriae_venue',
			'date' === $key => 'feriae_when',
			'free' === $key => 'feriae_free',
			'weekday' === $key => 'feriae_dow',
			str_starts_with( $key, 'tax:' ) => substr( $key, 4 ),
			str_starts_with( $key, 'acf:' ) => 'feriae_acf_' . substr( $key, 4 ),
			default => 'feriae_f_' . sanitize_key( $key ),
		};
	}

	/**
	 * Every parameter any filter on this site reads.
	 *
	 * @return string[]
	 */
	public static function params(): array {
		return array_values( array_unique( array_map( array( self::class, 'param' ), array_keys( self::catalog() ) ) ) );
	}

	/**
	 * The values a filter can take, as value => label, in display order.
	 * Category options carry their depth for indenting.
	 *
	 * @param int[] $allowed Block's category restriction (empty for all).
	 * @return array<string, array{label: string, depth: int, id: int}>
	 */
	public static function options( string $key, array $allowed = array() ): array {
		$out = array();
		if ( 'category' === $key ) {
			$terms = CategoryColors::terms();
			if ( $allowed ) {
				$terms = array_filter(
					$terms,
					static fn( WP_Term $t ) => (bool) array_intersect( array_merge( array( $t->term_id ), get_ancestors( $t->term_id, PostTypes::CATEGORY, 'taxonomy' ) ), $allowed )
				);
			}
			foreach ( self::ordered_terms( array_values( $terms ) ) as list( $term, $depth ) ) {
				$out[ $term->slug ] = array(
					'label' => $term->name,
					'depth' => $depth,
					'id'    => $term->term_id,
				);
			}
		} elseif ( 'venue' === $key ) {
			$venues = get_posts(
				array(
					'post_type'      => PostTypes::VENUE,
					'post_status'    => 'publish',
					'posts_per_page' => 200,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
			foreach ( $venues as $venue ) {
				$out[ (string) $venue->ID ] = array(
					'label' => PlainText::title( $venue ),
					'depth' => 0,
					'id'    => $venue->ID,
				);
			}
		} elseif ( 'date' === $key ) {
			foreach ( self::date_labels() as $value => $label ) {
				$out[ $value ] = array(
					'label' => $label,
					'depth' => 0,
					'id'    => 0,
				);
			}
		} elseif ( 'weekday' === $key ) {
			global $wp_locale;
			$sow = (int) get_option( 'start_of_week', 1 );
			for ( $i = 0; $i < 7; $i++ ) {
				$day                  = ( $sow + $i ) % 7;
				$out[ (string) $day ] = array(
					'label' => $wp_locale->get_weekday( $day ),
					'depth' => 0,
					'id'    => $day,
				);
			}
		} elseif ( str_starts_with( $key, 'tax:' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => substr( $key, 4 ),
					'hide_empty' => true,
					// Creation order: imported options keep their source order.
					'orderby'    => 'term_id',
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$out[ $term->slug ] = array(
					'label' => $term->name,
					'depth' => 0,
					'id'    => $term->term_id,
				);
			}
		} elseif ( str_starts_with( $key, 'acf:' ) ) {
			foreach ( AcfFields::fields()[ substr( $key, 4 ) ]['choices'] ?? array() as $value => $label ) {
				$out[ (string) $value ] = array(
					'label' => $label,
					'depth' => 0,
					'id'    => 0,
				);
			}
		}
		return $out;
	}

	/**
	 * Date shortcut labels.
	 *
	 * @return array<string, string>
	 */
	public static function date_labels(): array {
		return array(
			'today'    => __( 'Today', 'feriae' ),
			'tomorrow' => __( 'Tomorrow', 'feriae' ),
			'weekend'  => __( 'This weekend', 'feriae' ),
			'week'     => __( 'This week', 'feriae' ),
			'next30'   => __( 'Next 30 days', 'feriae' ),
		);
	}

	/**
	 * The local date range ["Y-m-d", "Y-m-d"] a date shortcut covers.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	public static function date_range( string $when ): ?array {
		$today = current_datetime()->setTime( 0, 0 );
		$sow   = (int) get_option( 'start_of_week', 1 );
		$range = match ( $when ) {
			'today'    => array( $today, $today ),
			'tomorrow' => array( $today->modify( '+1 day' ), $today->modify( '+1 day' ) ),
			// Saturday and Sunday; on a Sunday, just today.
			'weekend'  => 0 === (int) $today->format( 'w' ) ? array( $today, $today ) : array( max( $today, $today->modify( 'saturday this week' ) ), $today->modify( 'saturday this week' )->modify( '+1 day' ) ),
			// Today to the last day before the site's next week starts.
			'week'     => array( $today, $today->modify( '+' . ( ( $sow - (int) $today->format( 'w' ) + 6 ) % 7 ) . ' days' ) ),
			'next30'   => array( $today, $today->modify( '+29 days' ) ),
			default    => null,
		};
		return $range ? array( $range[0]->format( 'Y-m-d' ), $range[1]->format( 'Y-m-d' ) ) : null;
	}

	/**
	 * What this request chose, for the filters a calendar shows. Values a
	 * filter doesn't offer are ignored, so the URL can't widen a block's
	 * category restriction or name terms that don't exist.
	 *
	 * @param array<int, array<string, mixed>> $items   Shown items (for_block()).
	 * @param int[]                            $allowed Block's category restriction.
	 * @return array<string, mixed> Key => chosen values (strings), or a string for search and date, true for toggles.
	 */
	public static function chosen( array $items, array $allowed = array() ): array {
		$out = array();
		foreach ( $items as $item ) {
			$key   = $item['key'];
			$param = self::param( $key );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only filters.
			if ( ! isset( $_GET[ $param ] ) ) {
				continue;
			}
			if ( 'search' === $key ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$search = mb_substr( sanitize_text_field( wp_unslash( $_GET[ $param ] ) ), 0, 100 );
				if ( '' !== $search ) {
					$out[ $key ] = $search;
				}
				continue;
			}
			if ( 'toggle' === $item['display'] && ! str_starts_with( $key, 'acf:' ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( '1' === sanitize_key( wp_unslash( $_GET[ $param ] ) ) ) {
					$out[ $key ] = true;
				}
				continue;
			}
			$values = self::values( $key );
			if ( ! $values ) {
				continue;
			}
			$options = self::options( $key, $allowed );
			// Term slugs are stored percent-encoded; compare the same way.
			$picked = array_values(
				array_unique(
					array_filter(
						$values,
						static fn( string $v ) => isset( $options[ $v ] ) || isset( $options[ sanitize_title( $v ) ] )
					)
				)
			);
			$picked = array_map( static fn( string $v ) => isset( $options[ $v ] ) ? $v : sanitize_title( $v ), $picked );
			if ( 'date' === $key ) {
				if ( $picked ) {
					$out[ $key ] = $picked[0];
				}
				continue;
			}
			if ( 'weekday' === $key && count( $picked ) >= 7 ) {
				continue; // Every day is no filter.
			}
			if ( $picked ) {
				$out[ $key ] = in_array( $item['display'], self::SINGLE, true ) ? array( $picked[0] ) : $picked;
			}
		}
		return $out;
	}

	/**
	 * A list filter's values from the URL, cleaned as they're read. They come
	 * as a list (`?x[]=a&x[]=b`) or comma-separated (`?x=a,b`), so each value
	 * is cleaned on its own after the split: term slugs as slugs, which keeps
	 * the percent-encoded octets a non-Latin slug is stored as (where
	 * sanitize_text_field() would strip them), ids, days and date shortcuts
	 * as keys, and ACF choices as plain text. Anything that isn't a string
	 * (a nested list) is dropped.
	 *
	 * @return string[]
	 */
	private static function values( string $key ): array {
		$clean = match ( true ) {
			'category' === $key, str_starts_with( $key, 'tax:' ) => 'sanitize_title',
			str_starts_with( $key, 'acf:' ) => 'sanitize_text_field',
			default => 'sanitize_key',
		};
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned value by value with $clean, below.
		$raw    = wp_unslash( $_GET[ self::param( $key ) ] ?? '' );
		$values = is_array( $raw ) ? array_filter( $raw, 'is_string' ) : explode( ',', is_string( $raw ) ? $raw : '' );
		return array_values( array_filter( array_map( $clean, $values ), static fn( string $v ) => '' !== $v ) );
	}

	/**
	 * Occurrence query arguments for what was chosen.
	 *
	 * @param array<string, mixed> $chosen  chosen().
	 * @param int[]                $allowed Block's category restriction.
	 * @return array<string, mixed>
	 */
	public static function query( array $chosen, array $allowed = array() ): array {
		$args = array();
		foreach ( $chosen as $key => $values ) {
			if ( 'search' === $key ) {
				$args['search'] = $values;
			} elseif ( 'free' === $key ) {
				$args['free'] = true;
			} elseif ( 'category' === $key ) {
				$options            = self::options( 'category', $allowed );
				$args['categories'] = array_map( static fn( string $slug ) => $options[ $slug ]['id'], $values );
			} elseif ( 'venue' === $key ) {
				$args['venues'] = array_map( 'absint', $values );
			} elseif ( 'weekday' === $key ) {
				$args['weekdays'] = array_map( 'intval', $values );
			} elseif ( 'date' === $key ) {
				$range = self::date_range( $values );
				if ( $range ) {
					$args['local_from'] = $range[0] . ' 00:00:00';
					$args['local_to']   = $range[1] . ' 23:59:59';
				}
			} elseif ( str_starts_with( $key, 'tax:' ) ) {
				$options                        = self::options( $key );
				$args['terms'][ substr( $key, 4 ) ] = array_map( static fn( string $slug ) => $options[ $slug ]['id'], $values );
			} elseif ( str_starts_with( $key, 'acf:' ) ) {
				$field          = AcfFields::fields()[ substr( $key, 4 ) ] ?? null;
				$args['meta'][] = array(
					'key'      => substr( $key, 4 ),
					'values'   => true === $values ? array( '1' ) : (array) $values,
					'multiple' => (bool) ( $field['multiple'] ?? false ),
				);
			}
		}
		/**
		 * Filters the occurrence query arguments calendar filters produce.
		 * Add-ons with their own catalog keys translate them here.
		 *
		 * @param array<string, mixed> $args   Query args.
		 * @param array<string, mixed> $chosen Key => chosen values.
		 */
		return apply_filters( 'feriae/calendar_filter/query', $args, $chosen );
	}

	/**
	 * URL parameters for what was chosen (links keep them, the cache keys on them).
	 *
	 * @param array<string, mixed> $chosen chosen().
	 * @return array<string, mixed>
	 */
	public static function url_params( array $chosen ): array {
		$out = array();
		foreach ( $chosen as $key => $values ) {
			// One value stays a plain parameter (?feriae_cat=music); several are a list.
			if ( is_array( $values ) && 1 === count( $values ) ) {
				$values = reset( $values );
			}
			$out[ self::param( $key ) ] = true === $values ? '1' : $values;
		}
		return $out;
	}

	/**
	 * Parameters that clear every filter.
	 *
	 * @return array<string, null>
	 */
	public static function clear_params(): array {
		return array_fill_keys( self::params(), null );
	}

	/**
	 * Applied filters as chips, each with what's left when it's removed.
	 *
	 * @param array<int, array<string, mixed>> $items   Shown items.
	 * @param array<string, mixed>             $chosen  chosen().
	 * @param int[]                            $allowed Block's category restriction.
	 * @return array<int, array{label: string, params: array<string, mixed>}>
	 */
	public static function chips( array $items, array $chosen, array $allowed = array() ): array {
		$chips = array();
		foreach ( $items as $item ) {
			$key = $item['key'];
			if ( ! isset( $chosen[ $key ] ) ) {
				continue;
			}
			$param = self::param( $key );
			if ( 'search' === $key ) {
				$chips[] = array(
					/* translators: %s: search terms */
					'label'  => sprintf( __( '“%s”', 'feriae' ), $chosen[ $key ] ),
					'params' => array( $param => null ),
				);
				continue;
			}
			if ( true === $chosen[ $key ] ) {
				$chips[] = array(
					'label'  => self::label( $item ),
					'params' => array( $param => null ),
				);
				continue;
			}
			$options = self::options( $key, $allowed );
			foreach ( (array) $chosen[ $key ] as $value ) {
				$rest    = array_values( array_diff( (array) $chosen[ $key ], array( $value ) ) );
				$chips[] = array(
					'label'  => $options[ $value ]['label'] ?? $value,
					// As url_params(): one value plain, several a list.
					'params' => array( $param => match ( count( $rest ) ) { 0 => null, 1 => $rest[0], default => $rest } ),
				);
			}
		}
		return $chips;
	}

	/**
	 * A filter's label: the owner's, or the catalog's.
	 *
	 * @param array<string, mixed> $item Item.
	 */
	public static function label( array $item ): string {
		if ( '' !== ( $item['label'] ?? '' ) ) {
			return $item['label'];
		}
		return self::catalog()[ $item['key'] ]['label'] ?? $item['key'];
	}

	/**
	 * Whether a filter has enough to offer: a choice filter needs two or
	 * more values (one is no choice at all).
	 *
	 * @param array<string, mixed> $item    Item.
	 * @param int[]                $allowed Block's category restriction.
	 */
	public static function worth_showing( array $item, array $allowed = array() ): bool {
		if ( in_array( $item['display'], array( 'search', 'toggle' ), true ) ) {
			return true;
		}
		return count( self::options( $item['key'], $allowed ) ) > 1;
	}

	/**
	 * One filter's control.
	 *
	 * @param array<string, mixed> $item    Item.
	 * @param mixed                $value   Chosen value(s).
	 * @param string               $id      Form id, for unique element ids.
	 * @param int[]                $allowed Block's category restriction.
	 */
	public static function control( array $item, mixed $value, string $id, array $allowed = array() ): string {
		$key   = $item['key'];
		$name  = self::param( $key );
		$label = self::label( $item );
		$field = $id . '-' . ( array( 'category' => 'cat', 'search' => 's' )[ $key ] ?? sanitize_html_class( str_replace( ':', '-', $key ) ) );

		if ( 'search' === $item['display'] ) {
			return '<p class="feriae-calendar__filter is-search"><label for="' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $field ) . '" type="search" name="' . esc_attr( $name ) . '" maxlength="100" value="' . esc_attr( is_string( $value ) ? $value : '' ) . '" data-wp-on--input="actions.searchInput"></p>';
		}
		if ( 'toggle' === $item['display'] ) {
			return '<p class="feriae-calendar__filter is-toggle"><label class="feriae-calendar__choice"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( true === $value || array( '1' ) === $value, true, false ) . ' data-wp-on--change="actions.filterChange"> ' . esc_html( $label ) . '</label></p>';
		}

		$options = self::options( $key, $allowed );
		$values  = 'date' === $key ? array_filter( array( is_string( $value ) ? $value : '' ) ) : (array) $value;
		$any     = 'date' === $key ? __( 'Any time', 'feriae' ) : __( 'Any', 'feriae' );
		if ( 'category' === $key ) {
			$any = __( 'All categories', 'feriae' );
		}

		if ( 'dropdown' === $item['display'] ) {
			$html = '<p class="feriae-calendar__filter is-dropdown"><label for="' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $field ) . '" name="' . esc_attr( $name ) . '" data-wp-on--change="actions.filterChange"><option value="">' . esc_html( $any ) . '</option>';
			foreach ( $options as $option => $data ) {
				$html .= sprintf(
					'<option value="%s"%s>%s%s</option>',
					esc_attr( $option ),
					selected( in_array( (string) $option, $values, true ), true, false ),
					str_repeat( '— ', $data['depth'] ),
					esc_html( $data['label'] )
				);
			}
			return $html . '</select></p>';
		}

		$single = 'radio' === $item['display'] || 'date' === $key;
		$type   = $single ? 'radio' : 'checkbox';
		$inputs = '';
		if ( $single ) {
			$inputs .= '<label class="feriae-calendar__choice"><input type="radio" name="' . esc_attr( $name ) . '" value=""' . checked( ! $values, true, false ) . ' data-wp-on--change="actions.filterChange"> ' . esc_html( $any ) . '</label>';
		}
		foreach ( $options as $option => $data ) {
			$inputs .= sprintf(
				'<label class="feriae-calendar__choice"><input type="%1$s" name="%2$s" value="%3$s"%4$s data-wp-on--change="actions.filterChange"> %5$s</label>',
				$type,
				esc_attr( $name . ( $single ? '' : '[]' ) ),
				esc_attr( $option ),
				checked( in_array( (string) $option, $values, true ), true, false ),
				esc_html( $data['label'] )
			);
		}
		return '<fieldset class="feriae-calendar__choices' . ( 'buttons' === $item['display'] ? ' is-buttons' : '' ) . '"><legend>' . esc_html( $label ) . '</legend>' . $inputs . '</fieldset>';
	}

	/**
	 * Terms in parent → child order with depth, for an indented list.
	 *
	 * @param WP_Term[] $terms Terms.
	 * @return array<int, array{0: WP_Term, 1: int}>
	 */
	private static function ordered_terms( array $terms ): array {
		$by_parent = array();
		$ids       = wp_list_pluck( $terms, 'term_id' );
		foreach ( $terms as $term ) {
			$parent                 = in_array( $term->parent, $ids, true ) ? $term->parent : 0;
			$by_parent[ $parent ][] = $term;
		}
		$out  = array();
		$walk = static function ( int $parent, int $depth ) use ( &$walk, &$out, $by_parent ): void {
			foreach ( $by_parent[ $parent ] ?? array() as $term ) {
				$out[] = array( $term, $depth );
				$walk( $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/**
	 * Settings schema for an item list.
	 *
	 * @return array<string, mixed>
	 */
	public static function items_schema(): array {
		return array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'key'     => array( 'type' => 'string' ),
					'show'    => array( 'type' => 'boolean' ),
					'label'   => array( 'type' => 'string' ),
					'display' => array(
						'type' => 'string',
						'enum' => self::DISPLAYS,
					),
					'place'   => array(
						'type' => 'string',
						'enum' => array( 'bar', 'more' ),
					),
				),
			),
		);
	}

	/**
	 * The catalog as the settings screens need it.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function catalog_for_js(): array {
		return array_values(
			array_map(
				static fn( array $entry ) => array_intersect_key( $entry, array_flip( array( 'key', 'label', 'group', 'displays', 'display', 'place', 'note', 'show' ) ) ),
				self::catalog()
			)
		);
	}
}
