<?php
/**
 * Calendar appearance and filter options.
 *
 * @package Feriae
 */

namespace Feriae\Frontend;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Colors, borders, shapes, the popup, and the filter bar, set under
 * Settings → Appearance. Each option is a CSS custom property the block
 * styles already read (with the theme-following look as its fallback), so
 * an empty option means "as the theme has it". The CSS is built here for
 * the site and for the settings preview alike.
 *
 * Filter options choose what the filter bar holds and how "More filters"
 * opens; they change markup, so they are read by CalendarView.
 */
final class Appearance {

	public const HANDLE = 'feriae-appearance';

	/**
	 * Every appearance option: type, CSS custom property (or a rule built in
	 * css()), and for choices the allowed values (first is the default).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		return array(
			// Calendar.
			'accent'            => array( 'type' => 'color', 'var' => '--feriae-accent' ),
			'on_accent'         => array( 'type' => 'color', 'var' => '--feriae-on-accent' ),
			'text'              => array( 'type' => 'color', 'var' => '--feriae-text' ),
			'background'        => array( 'type' => 'color', 'var' => '--feriae-bg' ),
			'muted'             => array( 'type' => 'color', 'var' => '--feriae-muted' ),
			'border'            => array( 'type' => 'color', 'var' => '--feriae-border' ),
			'grid'              => array( 'type' => 'color', 'var' => '--feriae-grid' ),
			'surface'           => array( 'type' => 'color', 'var' => '--feriae-surface' ),
			'today'             => array( 'type' => 'color', 'var' => '--feriae-today' ),
			'on_today'          => array( 'type' => 'color', 'var' => '--feriae-on-today' ),
			'border_width'      => array( 'type' => 'px', 'var' => '--feriae-border-width', 'max' => 8 ),
			'radius'            => array( 'type' => 'px', 'var' => '--feriae-radius', 'max' => 48 ),
			'day_height'        => array( 'type' => 'rem', 'var' => '--feriae-day-height', 'min' => 3, 'max' => 20 ),
			// Font sizes (px).
			'title_size'        => array( 'type' => 'px', 'min' => 10, 'max' => 72 ), // A rule, not a variable: unset, the theme's heading size stays.
			'event_size'        => array( 'type' => 'px', 'var' => '--feriae-event-size', 'min' => 8, 'max' => 32 ),
			'popup_title_size'  => array( 'type' => 'px', 'var' => '--feriae-popup-title-size', 'min' => 10, 'max' => 72 ),
			'popup_size'        => array( 'type' => 'px', 'var' => '--feriae-popup-size', 'min' => 10, 'max' => 32 ),
			// Events.
			'event'             => array( 'type' => 'color' ), // Default event color; see CategoryColors::style_for().
			'event_shape'       => array( 'type' => 'choice', 'options' => array( '', 'square', 'rounded', 'pill' ) ),
			'timed_style'       => array( 'type' => 'choice', 'options' => array( '', 'stripe', 'filled' ) ),
			'list_style'        => array( 'type' => 'choice', 'options' => array( '', 'tile', 'stripe', 'card' ) ),
			// Popup.
			'popup_background'  => array( 'type' => 'color', 'var' => '--feriae-popup-bg' ),
			'popup_text'        => array( 'type' => 'color', 'var' => '--feriae-popup-text' ),
			'popup_border'      => array( 'type' => 'color', 'var' => '--feriae-popup-border' ),
			'popup_radius'      => array( 'type' => 'px', 'var' => '--feriae-popup-radius', 'max' => 48 ),
			'popup_shadow'      => array( 'type' => 'choice', 'options' => array( '', 'none', 'soft', 'strong' ) ),
			'popup_backdrop'    => array( 'type' => 'percent' ),
			// Filter bar.
			'filters_background' => array( 'type' => 'color', 'var' => '--feriae-filters-bg' ),
			'filters_border'    => array( 'type' => 'color', 'var' => '--feriae-filters-border' ),
			'more_background'   => array( 'type' => 'color', 'var' => '--feriae-more-bg' ),
			'more_border'       => array( 'type' => 'color', 'var' => '--feriae-more-border' ),
			'more_radius'       => array( 'type' => 'px', 'var' => '--feriae-more-radius', 'max' => 48 ),
			'choice_style'      => array( 'type' => 'choice', 'options' => array( '', 'checkboxes', 'pills' ) ),
		);
	}

	/**
	 * Filter bar contents. Attributes are listed by what is hidden, so a new
	 * attribute shows up without a visit to the settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function filter_defaults(): array {
		return array(
			'category'          => true,
			'search'            => true,
			'weekdays'          => true,
			'hidden_attributes' => array(),
			'more_label'        => '',
			'more_mode'         => 'auto', // auto: open while in use; open; closed; inline: no disclosure.
		);
	}

	/**
	 * What the event popup can show, in its default order, and whether each
	 * is on by default (the popup as it was before these were options).
	 *
	 * @return array<string, bool>
	 */
	public static function popup_elements(): array {
		return array(
			'image'      => false,
			'categories' => false,
			'status'     => true,
			'date'       => true,
			'venue'      => true,
			'address'    => false,
			'organizers' => false,
			'cost'       => false,
			'excerpt'    => true,
			'links'      => true,
			'website'    => false,
			'ics'        => false,
			'google'     => false,
			'link'       => true,
		);
	}

	/**
	 * Popup contents: elements in display order with on/off, and the button
	 * label. The description is the event's calendar description (see
	 * Content\CalendarEntry), as calendar apps get it, so it is not trimmed here.
	 *
	 * @param mixed $input Raw options.
	 * @return array{elements: array<int, array{key: string, show: bool}>, button_label: string, labels: string}
	 */
	public static function sanitize_popup( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$known    = self::popup_elements();
		$elements = array();
		foreach ( (array) ( $input['elements'] ?? array() ) as $item ) {
			$key = is_array( $item ) ? (string) ( $item['key'] ?? '' ) : '';
			if ( isset( $known[ $key ] ) && ! isset( $elements[ $key ] ) ) {
				$elements[ $key ] = array(
					'key'  => $key,
					'show' => ! empty( $item['show'] ),
				);
			}
		}
		// Elements added in later versions join at their default place (after the
		// element before them in the default order), with their default.
		$ordered  = array_values( $elements );
		$defaults = array_keys( $known );
		$previous = null;
		foreach ( $known as $key => $show ) {
			if ( ! isset( $elements[ $key ] ) ) {
				if ( null !== $previous ) {
					$at = array_search( $previous, array_column( $ordered, 'key' ), true ) + 1;
				} else {
					// First in the default order: just before the next default element the site has.
					$at = count( $ordered );
					foreach ( array_slice( $defaults, (int) array_search( $key, $defaults, true ) + 1 ) as $next ) {
						$found = array_search( $next, array_column( $ordered, 'key' ), true );
						if ( false !== $found ) {
							$at = $found;
							break;
						}
					}
				}
				array_splice(
					$ordered,
					$at,
					0,
					array(
						array(
							'key'  => $key,
							'show' => $show,
						),
					)
				);
			}
			$previous = $key;
		}
		return array(
			'elements'      => $ordered,
			'button_label' => mb_substr( sanitize_text_field( (string) ( $input['button_label'] ?? '' ) ), 0, 60 ),
			// Row labels: none, text ("When", "Where"), or icons, as calendar apps show details.
			'labels'       => in_array( $input['labels'] ?? '', array( 'text', 'icons' ), true ) ? $input['labels'] : 'none',
		);
	}

	/**
	 * Saved popup options.
	 *
	 * @return array{elements: array<int, array{key: string, show: bool}>, button_label: string, labels: string}
	 */
	public static function popup(): array {
		return self::sanitize_popup( feriae()->settings()->get( 'popup' ) );
	}

	/**
	 * The popup's visible elements, in order.
	 *
	 * @return string[]
	 */
	public static function popup_shown(): array {
		return array_values( array_column( array_filter( self::popup()['elements'], static fn( $e ) => $e['show'] ), 'key' ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function popup_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'elements'      => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'key'  => array( 'type' => 'string' ),
							'show' => array( 'type' => 'boolean' ),
						),
					),
				),
				'button_label'  => array( 'type' => 'string' ),
				'labels'        => array(
					'type' => 'string',
					'enum' => array( 'none', 'text', 'icons' ),
				),
			),
			'additionalProperties' => false,
		);
	}

	/** Query parameter (a nonce) that shows the settings screen's unsaved draft. */
	public const PREVIEW_PARAM = 'feriae_preview';

	/** Whether this request is showing a draft. */
	private static bool $previewing = false;

	public static function previewing(): bool {
		return self::$previewing;
	}

	private static function draft_key(): string {
		return 'feriae_preview_' . get_current_user_id();
	}

	/**
	 * Settings as the settings screen has them, unsaved, for the preview page
	 * only: the admin who opened it, with its nonce. Everyone else (and every
	 * other request) gets the saved settings.
	 *
	 * @param mixed $value Saved option.
	 * @return mixed
	 */
	public function preview_settings( mixed $value ): mixed {
		// Worked out on every read, so it never outlives the request that set it.
		self::$previewing = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is the value, checked below.
		$token = isset( $_GET[ self::PREVIEW_PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PREVIEW_PARAM ] ) ) : '';
		if ( '' === $token || ! did_action( 'init' ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $token, 'feriae_preview' ) ) {
			return $value;
		}
		$draft = get_transient( self::draft_key() );
		if ( ! is_array( $draft ) ) {
			return $value;
		}
		self::$previewing = true;
		return $draft;
	}

	public function register(): void {
		add_filter( 'option_' . \Feriae\Settings::OPTION, array( $this, 'preview_settings' ) );
		add_action( 'init', array( $this, 'register_style' ), 30 );
		add_filter( 'render_block', array( $this, 'on_render' ), 10, 2 );
		add_action( 'enqueue_block_assets', array( $this, 'editor' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function register_style(): void {
		wp_register_style( self::HANDLE, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline only.
		$css = self::css( self::values() );
		// Always printed, even when empty, so the settings preview has a tag to replace.
		wp_add_inline_style( self::HANDLE, '' !== $css ? $css : '/* feriae: theme defaults */' );
	}

	/**
	 * Enqueues the appearance CSS wherever a Feriae block renders.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	public function on_render( string $content, array $block ): string {
		if ( str_starts_with( (string) ( $block['blockName'] ?? '' ), 'feriae/' ) ) {
			self::enqueue();
		}
		return $content;
	}

	public static function enqueue(): void {
		if ( wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_enqueue_style( self::HANDLE );
		}
	}

	/**
	 * The block editor shows blocks as the site will.
	 */
	public function editor(): void {
		if ( is_admin() ) {
			self::enqueue();
		}
	}

	/**
	 * Saved appearance options, sanitized.
	 *
	 * @return array<string, mixed>
	 */
	public static function values(): array {
		return self::sanitize( feriae()->settings()->get( 'appearance' ) );
	}

	/**
	 * Saved filter options, with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function filters(): array {
		return self::sanitize_filters( feriae()->settings()->get( 'filters' ) );
	}

	/**
	 * Known options only; anything empty or invalid is dropped ("theme default").
	 *
	 * @param mixed $input Raw options.
	 * @return array<string, mixed>
	 */
	public static function sanitize( mixed $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( self::fields() as $key => $field ) {
			$value = $input[ $key ] ?? '';
			if ( '' === $value || null === $value ) {
				continue;
			}
			switch ( $field['type'] ) {
				case 'color':
					$value = sanitize_hex_color( (string) $value );
					break;
				case 'px':
				case 'rem':
				case 'percent':
					$min   = (float) ( $field['min'] ?? 0 );
					$max   = (float) ( $field['max'] ?? 100 );
					$value = is_numeric( $value ) ? round( max( $min, min( $max, (float) $value ) ), 2 ) : null;
					break;
				case 'choice':
					$value = in_array( $value, $field['options'], true ) ? $value : null;
					break;
			}
			if ( null !== $value && '' !== $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * @param mixed $input Raw filter options.
	 * @return array<string, mixed>
	 */
	public static function sanitize_filters( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::filter_defaults();
		return array(
			'category'          => (bool) ( $input['category'] ?? $defaults['category'] ),
			'search'            => (bool) ( $input['search'] ?? $defaults['search'] ),
			'weekdays'          => (bool) ( $input['weekdays'] ?? $defaults['weekdays'] ),
			'hidden_attributes' => array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $input['hidden_attributes'] ?? array() ) ) ) ) ),
			'more_label'        => mb_substr( sanitize_text_field( (string) ( $input['more_label'] ?? '' ) ), 0, 60 ),
			'more_mode'         => in_array( $input['more_mode'] ?? '', array( 'auto', 'open', 'closed', 'inline' ), true ) ? $input['more_mode'] : $defaults['more_mode'],
		);
	}

	/**
	 * CSS for a set of options; '' when everything follows the theme.
	 *
	 * @param array<string, mixed> $values Sanitized options.
	 */
	public static function css( array $values ): string {
		$scope = ':is(.feriae-calendar, .feriae-upcoming, .feriae-details)';
		$vars  = array();
		foreach ( self::fields() as $key => $field ) {
			if ( ! isset( $values[ $key ], $field['var'] ) ) {
				continue;
			}
			$unit   = array(
				'px'  => 'px',
				'rem' => 'rem',
			)[ $field['type'] ] ?? '';
			$vars[] = $field['var'] . ':' . $values[ $key ] . $unit;
		}

		$radius = array(
			'square'  => '0',
			'rounded' => '6px',
			'pill'    => '999px',
		)[ $values['event_shape'] ?? '' ] ?? null;
		if ( null !== $radius ) {
			$vars[] = '--feriae-event-radius:' . $radius;
			$vars[] = '--feriae-bar-radius:' . $radius;
		}
		$shadow = array(
			'none'   => 'none',
			'soft'   => '0 8px 24px rgba(0,0,0,.12)',
			'strong' => '0 24px 60px rgba(0,0,0,.35)',
		)[ $values['popup_shadow'] ?? '' ] ?? null;
		if ( null !== $shadow ) {
			$vars[] = '--feriae-popup-shadow:' . $shadow;
		}
		if ( isset( $values['more_background'] ) || isset( $values['more_border'] ) ) {
			// A filled or outlined panel needs room inside it.
			$vars[] = '--feriae-more-padding:0.5em 1em';
		}
		if ( isset( $values['popup_backdrop'] ) ) {
			$vars[] = '--feriae-backdrop:rgba(0,0,0,' . round( $values['popup_backdrop'] / 100, 2 ) . ')';
		}

		$css = $vars ? $scope . '{' . implode( ';', $vars ) . '}' : '';
		if ( 'filled' === ( $values['timed_style'] ?? '' ) ) {
			// Timed events filled like all-day ones, not a stripe.
			$css .= '.feriae-month__event:not(.is-all-day){border-inline-start-color:var(--feriae-event-bg,var(--feriae-accent));background:var(--feriae-event-bg,var(--feriae-accent));color:var(--feriae-event-fg,var(--feriae-on-accent))}';
		}
		if ( isset( $values['title_size'] ) ) {
			$css .= '.feriae-calendar .feriae-calendar__title{font-size:' . $values['title_size'] . 'px}';
		}
		$list = $values['list_style'] ?? '';
		if ( 'stripe' === $list ) {
			// Color only as the stripe on a shaded date tile.
			$css .= '.feriae-event-card__date{background:var(--feriae-surface);color:inherit}';
		} elseif ( 'card' === $list ) {
			// The whole card in the category color.
			$css .= '.feriae-event-card{padding:var(--feriae-gap);border-radius:var(--feriae-radius);background:var(--feriae-event-bg,var(--feriae-surface));color:var(--feriae-event-fg,inherit)}'
				. '.feriae-event-card :is(a,.feriae-event-card__venue){color:inherit}'
				. '.feriae-event-card__date{border-top:0;background:transparent;color:inherit;box-shadow:inset 0 0 0 1px currentColor}';
		}
		return $css;
	}

	public function routes(): void {
		register_rest_route(
			'feriae/v1',
			'/appearance/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'args'                => array(
					'appearance' => array(
						'type'    => 'object',
						'default' => array(),
					),
					'settings'   => array(
						'type' => 'object',
					),
				),
			)
		);
	}

	/**
	 * Keeps the screen's unsaved settings for the preview page (this admin
	 * only, for half an hour), and returns their CSS and the preview nonce.
	 */
	public function preview( WP_REST_Request $request ): WP_REST_Response {
		$appearance = $request['appearance'];
		if ( is_array( $request['settings'] ) ) {
			$draft = \Feriae\Settings::sanitize( $request['settings'] );
			set_transient( self::draft_key(), $draft, 30 * MINUTE_IN_SECONDS );
			$appearance = $draft['appearance'];
		}
		return new WP_REST_Response(
			array(
				'css'   => self::css( self::sanitize( $appearance ) ),
				'token' => wp_create_nonce( 'feriae_preview' ),
			)
		);
	}

	/**
	 * REST schema for the settings endpoint.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		$properties = array();
		foreach ( self::fields() as $key => $field ) {
			$properties[ $key ] = in_array( $field['type'], array( 'px', 'rem', 'percent' ), true ) ? array( 'type' => array( 'number', 'string' ) ) : array( 'type' => 'string' );
		}
		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function filters_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'category'          => array( 'type' => 'boolean' ),
				'search'            => array( 'type' => 'boolean' ),
				'weekdays'          => array( 'type' => 'boolean' ),
				'hidden_attributes' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'more_label'        => array( 'type' => 'string' ),
				'more_mode'         => array(
					'type' => 'string',
					'enum' => array( 'auto', 'open', 'closed', 'inline' ),
				),
			),
			'additionalProperties' => false,
		);
	}
}
