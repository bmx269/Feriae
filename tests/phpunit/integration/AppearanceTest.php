<?php
/**
 * Settings → Appearance: option sanitizing, generated CSS, and filter options.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Frontend\Appearance;
use Feriae\Frontend\CalendarView;
use Feriae\Settings;
use Feriae\Tests\TestCase;

final class AppearanceTest extends TestCase {

	public function test_unknown_empty_and_invalid_options_are_dropped(): void {
		$this->assertSame(
			array(
				'accent'       => '#045191',
				'border_width' => 8.0,
				'event_shape'  => 'pill',
			),
			Appearance::sanitize(
				array(
					'accent'       => '#045191',
					'text'         => '',
					'border'       => 'red; } body { display:none',
					'border_width' => 40,
					'event_shape'  => 'pill',
					'timed_style'  => 'sparkly',
					'evil'         => '#000000',
				)
			)
		);
	}

	public function test_nothing_chosen_means_no_css(): void {
		$this->assertSame( '', Appearance::css( array() ) );
	}

	public function test_css_sets_the_custom_properties_the_styles_read(): void {
		$css = Appearance::css(
			Appearance::sanitize(
				array(
					'accent'          => '#045191',
					'grid'            => '#dddddd',
					'border_width'    => 2,
					'day_height'      => 9,
					'event_shape'     => 'square',
					'popup_shadow'    => 'none',
					'popup_backdrop'  => 30,
					'more_background' => '#eeeeee',
					'timed_style'     => 'filled',
				)
			)
		);
		foreach ( array( '--feriae-accent:#045191', '--feriae-grid:#dddddd', '--feriae-border-width:2px', '--feriae-day-height:9rem', '--feriae-event-radius:0', '--feriae-bar-radius:0', '--feriae-popup-shadow:none', '--feriae-backdrop:rgba(0,0,0,0.3)', '--feriae-more-bg:#eeeeee', '--feriae-more-padding:' ) as $expected ) {
			$this->assertStringContainsString( $expected, $css );
		}
		$this->assertStringNotContainsString( 'feriae-month__event', $css, 'Filled timed events are a class, so a block can differ.' );
		$this->assertSame( 'is-timed-filled', Appearance::classes( array( 'timed_style' => 'filled' ) ) );
	}

	public function test_popup_details_load_on_demand_not_inline(): void {
		$event = $this->event(
			array(
				'_feriae_start'       => '2030-05-12 10:00:00',
				'_feriae_end'         => '2030-05-12 11:00:00',
				'_feriae_description' => str_repeat( 'Long description. ', 200 ),
			),
			array( 'post_title' => 'Talk' )
		);
		update_option( Settings::OPTION, array( 'register_event_type' => true ) );
		$_GET['feriae_month'] = '2030-05';
		$html                 = ( new CalendarView(
			array(
				'views'       => array( 'month' ),
				'clickAction' => 'popup',
			)
		) )->render();
		unset( $_GET['feriae_month'] );

		$this->assertStringNotContainsString( 'Long description.', $html, 'Descriptions are not in the page.' );
		$this->assertStringContainsString( 'feriae\/v1\/popup\/' . $event . '\/0', html_entity_decode( $html ), 'Each link says where its details are.' );
		$this->assertStringContainsString( 'actions.prefetchEvent', $html );

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/popup/' . $event . '/0' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringStartsWith( 'Long description.', $response->get_data()['excerpt'] );
		$this->assertSame( 'public, max-age=300', $response->get_headers()['Cache-Control'] );

		wp_update_post( array( 'ID' => $event, 'post_status' => 'draft' ) );
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( new \WP_REST_Request( 'GET', '/feriae/v1/popup/' . $event . '/0' ) )->get_status(), 'Drafts stay private.' );
	}

	public function test_font_sizes(): void {
		$css = Appearance::css( Appearance::sanitize( array( 'event_size' => 13, 'popup_title_size' => 24, 'popup_size' => 15, 'title_size' => 200 ) ) );
		$this->assertStringContainsString( '--feriae-event-size:13px', $css );
		$this->assertStringContainsString( '--feriae-popup-title-size:24px', $css );
		$this->assertStringContainsString( '--feriae-popup-size:15px', $css );
		$this->assertStringContainsString( '--feriae-title-size:72px', $css, 'Clamped.' );
		$this->assertSame( 'has-title-size', Appearance::classes( array( 'title_size' => 72 ) ), 'Applied through a class…' );
		$this->assertSame( '', Appearance::classes( array() ), '…so unset leaves the theme heading alone.' );
	}

	public function test_popup_labels_as_text_or_icons(): void {
		$this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ), array( 'post_title' => 'Talk' ) );
		$_GET['feriae_month'] = '2030-05';
		$dialog               = function ( string $labels ): string {
			update_option(
				Settings::OPTION,
				array(
					'register_event_type' => true,
					'popup'               => array( 'labels' => $labels ),
				)
			);
			$html = ( new CalendarView(
				array(
					'views'       => array( 'month' ),
					'clickAction' => 'popup',
				)
			) )->render();
			preg_match( '/<dialog.*<\/dialog>/s', $html, $m );
			return $m[0];
		};

		$none = $dialog( 'none' );
		$this->assertStringNotContainsString( 'feriae-popup__row', $none, 'No labels: as before.' );

		$text = $dialog( 'text' );
		$this->assertMatchesRegularExpression( '/<div class="feriae-popup__row feriae-popup__row--date" data-wp-bind--hidden="!context.popup.when"><span class="feriae-popup__label">When<\/span>/', $text );
		$this->assertStringContainsString( 'has-labels is-text', $text );

		$icons = $dialog( 'icons' );
		$this->assertMatchesRegularExpression( '/feriae-popup__label is-icon"><svg[^>]*aria-hidden="true".*?<span class="feriae-visually-hidden">When<\/span>/s', $icons, 'Icons keep the label for screen readers.' );
		unset( $_GET['feriae_month'] );
	}

	public function test_list_view_color_styles(): void {
		$this->assertSame( '', Appearance::css( Appearance::sanitize( array( 'list_style' => 'tile' ) ) ), 'The colored date tile is the stylesheet default.' );
		$this->assertSame( '', Appearance::classes( array( 'list_style' => 'tile' ) ) );
		$this->assertSame( 'is-list-stripe', Appearance::classes( array( 'list_style' => 'stripe' ) ) );
		$this->assertSame( 'is-list-card', Appearance::classes( array( 'list_style' => 'card' ) ) );
	}

	public function test_palette_colors_are_kept_by_reference(): void {
		$this->assertSame(
			array(
				'accent' => 'var:preset|color|primary',
				'error'  => '#cc0000',
			),
			Appearance::sanitize(
				array(
					'accent' => 'var:preset|color|primary',
					'error'  => '#cc0000',
					'focus'  => 'var:preset|color|bad slug;}',
				)
			)
		);
		$this->assertStringContainsString( '--feriae-accent:var(--wp--preset--color--primary)', Appearance::css( array( 'accent' => 'var:preset|color|primary' ) ) );
	}

	public function test_shapes_and_sizes_set_their_properties(): void {
		$css = Appearance::css( Appearance::sanitize( array( 'today_shape' => 'square', 'badge_shape' => 'rounded', 'popup_width' => 100, 'week_height' => 12 ) ) );
		$this->assertStringContainsString( '--feriae-today-radius:0', $css );
		$this->assertStringContainsString( '--feriae-badge-radius:var(--feriae-radius)', $css );
		$this->assertStringContainsString( '--feriae-popup-width:60rem', $css, 'Clamped.' );
		$this->assertStringContainsString( '--feriae-week-height:12rem', $css );
	}

	public function test_a_block_overrides_the_site_on_itself(): void {
		$this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ), array( 'post_title' => 'Talk' ) );
		update_option(
			Settings::OPTION,
			array(
				'register_event_type' => true,
				'appearance'          => array(
					'accent'      => '#111111',
					'timed_style' => 'filled',
					'list_style'  => 'card',
				),
			)
		);
		$_GET['feriae_month'] = '2030-05';
		$render               = static fn( array $attributes ) => ( new CalendarView( array( 'views' => array( 'month' ) ) + $attributes ) )->render();

		$site = $render( array() );
		$this->assertMatchesRegularExpression( '/<div class="feriae-calendar feriae-calendar--month is-timed-filled is-list-card"/', $site, 'Site settings switch classes on every calendar.' );
		$this->assertDoesNotMatchRegularExpression( '/<div class="feriae-calendar [^>]*style=/', $site, 'Site values come from the stylesheet.' );

		$block = $render(
			array(
				'design' => array(
					'accent'      => 'var:preset|color|primary',
					'timed_style' => 'stripe',
					'list_style'  => 'evil',
				),
			)
		);
		$this->assertMatchesRegularExpression( '/<div class="feriae-calendar feriae-calendar--month is-list-card"[^>]*style="--feriae-accent:var\(--wp--preset--color--primary\)"/', $block, 'The block\'s own choices win; invalid ones fall back to the site.' );

		$colored = $render(
			array(
				'backgroundColor' => 'base',
				'style'           => array( 'color' => array( 'text' => '#222222' ) ),
			)
		);
		$this->assertStringContainsString( '--feriae-text:currentColor;--feriae-popup-text:#222222;--feriae-bg:transparent;--feriae-popup-bg:var(--wp--preset--color--base)', $colored, 'The block\'s colours beat the site\'s and reach the popup.' );
		unset( $_GET['feriae_month'] );
	}

	public function test_default_event_color_applies_to_events_without_a_colored_category(): void {
		$event = $this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ) );
		$this->assertSame( '', \Feriae\Frontend\CategoryColors::style_for( $event ) );

		update_option( Settings::OPTION, array( 'appearance' => array( 'event' => '#045191' ) ) );
		$this->assertStringContainsString( '--feriae-event-bg:#045191', \Feriae\Frontend\CategoryColors::style_for( $event ) );
	}

	public function test_a_palette_default_event_color_stays_a_palette_reference(): void {
		$event = $this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ) );

		// Core's default palette: black is #000000, white is #ffffff.
		update_option( Settings::OPTION, array( 'appearance' => array( 'event' => 'var:preset|color|black' ) ) );
		$this->assertSame( '--feriae-event-bg:var(--wp--preset--color--black);--feriae-event-fg:#ffffff;', \Feriae\Frontend\CategoryColors::style_for( $event ) );

		update_option( Settings::OPTION, array( 'appearance' => array( 'event' => 'var:preset|color|white' ) ) );
		$this->assertSame( '--feriae-event-bg:var(--wp--preset--color--white);--feriae-event-fg:#000000;', \Feriae\Frontend\CategoryColors::style_for( $event ) );

		update_option( Settings::OPTION, array( 'appearance' => array( 'event' => 'var:preset|color|not-in-the-palette' ) ) );
		$this->assertSame( '--feriae-event-bg:var(--wp--preset--color--not-in-the-palette);', \Feriae\Frontend\CategoryColors::style_for( $event ), 'Nothing to measure: the stylesheet picks the text colour.' );
	}

	public function test_calendar_per_page_is_bounded(): void {
		update_option( Settings::OPTION, array( 'register_event_type' => true, 'per_page' => 2 ) );
		add_filter( 'feriae/calendar/cache', '__return_false' );
		$day = current_datetime()->modify( '+3 days' )->format( 'Y-m-d' );
		foreach ( array( 'Alpha', 'Beta', 'Gamma' ) as $i => $title ) {
			$this->rows( $this->event( array( '_feriae_start' => "{$day} 1{$i}:00:00" ), array( 'post_title' => "{$title} night" ) ) );
		}
		$html = do_blocks( '<!-- wp:feriae/calendar {"views":["list"],"perPage":-1} /-->' );
		remove_filter( 'feriae/calendar/cache', '__return_false' );
		$this->assertSame( 2, substr_count( $html, ' night<' ), 'A list page of -1 shows the site setting\'s two.' );

		$this->assertSame( 2, CalendarView::per_page( -1 ), '-1 is not "every event".' );
		$this->assertSame( 2, CalendarView::per_page( 0 ) );
		$this->assertSame( 2, CalendarView::per_page( 'many' ) );
		$this->assertSame( 7, CalendarView::per_page( 7 ) );
		$this->assertSame( 100, CalendarView::per_page( 5000 ) );
	}

	public function test_popup_options_keep_order_and_fill_in_new_elements(): void {
		$popup = Appearance::sanitize_popup(
			array(
				'elements'      => array(
					array( 'key' => 'link', 'show' => true ),
					array( 'key' => 'evil', 'show' => true ),
					array( 'key' => 'date', 'show' => false ),
				),
			)
		);
		$keys = array_column( $popup['elements'], 'key' );
		$this->assertSame( array( 'link', 'date' ), array_values( array_intersect( $keys, array( 'link', 'date' ) ) ), 'Saved order kept.' );
		$this->assertSame( 'link', $keys[0] );
		$this->assertNotContains( 'evil', $keys );
		$this->assertCount( count( Appearance::popup_elements() ), $keys, 'Every element listed.' );
	}

	public function test_popup_shows_the_chosen_elements_in_order(): void {
		$venue = self::factory()->post->create( array( 'post_type' => 'feriae_venue', 'post_title' => 'Hall', 'post_status' => 'publish' ) );
		update_post_meta( $venue, '_feriae_city', 'Vancouver' );
		$event = $this->event(
			array(
				'_feriae_start'    => '2030-05-12 10:00:00',
				'_feriae_end'      => '2030-05-12 11:00:00',
				'_feriae_venue_id' => $venue,
				'_feriae_cost'     => '$10',
			),
			array( 'post_title' => 'Talk' )
		);
		update_option(
			Settings::OPTION,
			array(
				'register_event_type' => true,
				'popup'               => array(
					'elements'     => array(
						array( 'key' => 'link', 'show' => true ),
						array( 'key' => 'address', 'show' => true ),
						array( 'key' => 'cost', 'show' => true ),
						array( 'key' => 'ics', 'show' => true ),
						array( 'key' => 'date', 'show' => false ),
						array( 'key' => 'venue', 'show' => false ),
						array( 'key' => 'excerpt', 'show' => false ),
						array( 'key' => 'status', 'show' => false ),
					),
					'button_label' => 'Details',
				),
			)
		);

		$occurrence = feriae()->occurrences()->on_date( $event, '2030-05-12' );
		$data       = CalendarView::popup_data( $occurrence );
		$this->assertSame( 'Vancouver', $data['address'] );
		$this->assertSame( '$10', $data['cost'] );
		$this->assertStringContainsString( 'feriae_ical=1', $data['ics'] );
		$this->assertArrayNotHasKey( 'when', $data, 'Hidden elements send nothing.' );
		$this->assertArrayNotHasKey( 'venue', $data );

		$_GET['feriae_month'] = '2030-05';
		$html                 = ( new CalendarView(
			array(
				'views'       => array( 'month' ),
				'clickAction' => 'popup',
			)
		) )->render();
		preg_match( '/<dialog.*<\/dialog>/s', $html, $dialog );
		$this->assertLessThan( strpos( $dialog[0], 'feriae-popup__address' ), strpos( $dialog[0], '>Details</a>' ), 'Button first, as ordered.' );
		$this->assertLessThan( strpos( $dialog[0], 'feriae-popup__links' ), strpos( $dialog[0], 'feriae-popup__cost' ) );
		$this->assertStringNotContainsString( 'feriae-popup__when', $dialog[0] );
	}

	public function test_preview_shows_the_draft_only_to_its_admin_with_the_nonce(): void {
		update_option( Settings::OPTION, array( 'register_event_type' => true, 'per_page' => 10 ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$request = new \WP_REST_Request( 'POST', '/feriae/v1/appearance/preview' );
		$request->set_body_params( array( 'settings' => array( 'register_event_type' => true, 'per_page' => 3, 'appearance' => array( 'accent' => '#ff0000' ) ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( '--feriae-accent:#ff0000', $response->get_data()['css'] );
		$token = $response->get_data()['token'];

		$this->assertSame( 10, (int) get_option( Settings::OPTION )['per_page'], 'No preview parameter: saved settings.' );

		$_GET[ Appearance::PREVIEW_PARAM ] = 'not-a-nonce';
		$this->assertSame( 10, (int) get_option( Settings::OPTION )['per_page'], 'Bad nonce: saved settings.' );

		$_GET[ Appearance::PREVIEW_PARAM ] = $token;
		$this->assertSame( 3, (int) get_option( Settings::OPTION )['per_page'], 'The draft, for its admin.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 10, (int) get_option( Settings::OPTION )['per_page'], 'Anyone else: saved settings.' );
		unset( $_GET[ Appearance::PREVIEW_PARAM ] );
	}

	public function test_filter_options_choose_what_the_filter_bar_holds(): void {
		$this->event( array( '_feriae_start' => '2030-05-12 10:00:00' ), array( 'post_title' => 'Talk' ) );
		$_GET['feriae_month'] = '2030-05';
		$render               = static fn() => ( new CalendarView(
			array(
				'views'       => array( 'month' ),
				'showFilters' => true,
			)
		) )->render();

		$html = $render();
		$this->assertStringContainsString( 'name="feriae_s"', $html );
		$this->assertStringContainsString( '<details class="feriae-calendar__more"', $html );
		$this->assertStringContainsString( '>More filters<', $html );

		update_option(
			Settings::OPTION,
			array(
				'filters'    => array(
					'search'     => false,
					'more_mode'  => 'open',
					'more_label' => 'Narrow it down',
				),
				'appearance' => array( 'choice_style' => 'pills' ),
			)
		);
		$html = $render();
		$this->assertStringNotContainsString( 'name="feriae_s"', $html, 'Search turned off.' );
		$this->assertMatchesRegularExpression( '/<details class="feriae-calendar__more"[^>]* open>/', $html, 'Open by default.' );
		$this->assertStringContainsString( '>Narrow it down<', $html );
		$this->assertStringContainsString( 'feriae-calendar__filters is-pills', $html );

		update_option( Settings::OPTION, array( 'filters' => array( 'more_mode' => 'inline' ) ) );
		$html = $render();
		$this->assertStringNotContainsString( '<details', $html, 'Inline: no toggle.' );
		$this->assertStringContainsString( 'feriae-calendar__more is-inline', $html );

		update_option( Settings::OPTION, array( 'filters' => array( 'category' => false, 'search' => false, 'weekdays' => false ) ) );
		$this->assertStringNotContainsString( 'feriae-calendar__filters', $render(), 'Nothing left to filter by: no form.' );
	}
}
