<?php
/**
 * TEC importer: parsing TEC Pro rsets and Event Tickets Plus questions.
 *
 * The full conversion is exercised against a real TEC site; these cover the
 * format translations, which are where data could quietly change.
 *
 * @package Feriae
 */

namespace Feriae\Tests\Integration;

use Feriae\Import\Tec;
use Feriae\Tests\TestCase;

final class TecImportTest extends TestCase {

	public function test_rset_with_a_weekly_rule(): void {
		$rset = "DTSTART;TZID=America/Toronto:20261027T103000\nDTEND;TZID=America/Toronto:20261027T113000\nRRULE:FREQ=WEEKLY;INTERVAL=1;UNTIL=20261202T065959Z;WKST=SU;BYDAY=TU";
		$this->assertSame(
			array(
				'rrule'   => 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20261202T065959Z;WKST=SU',
				'rdates'  => array(),
				'exdates' => array(),
			),
			Tec::recurrence( $rset )
		);
	}

	public function test_rset_lines_can_be_escaped_newlines(): void {
		// TEC stores some rsets with literal "\n" between lines.
		$rset = 'DTSTART;TZID=America/Toronto:20261027T103000\nRRULE:FREQ=DAILY;COUNT=3';
		$this->assertSame( 'FREQ=DAILY;COUNT=3', Tec::recurrence( $rset )['rrule'] );
	}

	public function test_rdate_periods_and_exdates(): void {
		$rset = "DTSTART;TZID=America/Toronto:20260101T180000\nRRULE:FREQ=WEEKLY;COUNT=4\nRDATE;TZID=America/Toronto;VALUE=PERIOD:20260210T180000/20260210T193000,20260215T100000/20260215T110000\nEXDATE;TZID=America/Toronto:20260108T180000\nEXDATE:20260115T230000Z";
		$this->assertSame(
			array(
				'rrule'   => 'FREQ=WEEKLY;COUNT=4',
				'rdates'  => array( '2026-02-10 18:00:00', '2026-02-15 10:00:00' ),
				'exdates' => array( '2026-01-08', '2026-01-15' ),
			),
			Tec::recurrence( $rset ),
			'UTC exdates are read in the event timezone (23:00Z is 18:00 in Toronto).'
		);
	}

	public function test_tec_post_types_cannot_carry_feriae_dates(): void {
		register_post_type(
			'tribe_events',
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		);
		update_option(
			\Feriae\Settings::OPTION,
			array(
				'register_event_type' => true,
				'event_post_types'    => array( 'tribe_events', 'post' ),
			)
		);

		$this->assertArrayNotHasKey( 'tribe_events', \Feriae\Settings::eligible_post_types(), 'Not offered in setup or settings.' );
		$this->assertSame( array( 'post' ), \Feriae\Settings::sanitize( array( 'event_post_types' => array( 'tribe_events', 'post' ) ) )['event_post_types'], 'Dropped on save.' );
		$this->assertNotContains( 'tribe_events', feriae()->settings()->event_post_types(), 'Ignored when already stored.' );
		$this->assertContains( 'post', feriae()->settings()->event_post_types() );

		unregister_post_type( 'tribe_events' );
	}

	public function test_template_blocks_become_feriae_blocks_in_place(): void {
		$template = '<!-- wp:template-part {"slug":"header"} /-->

<!-- wp:group {"backgroundColor":"blue"} -->
<div class="wp-block-group has-blue-background-color"><!-- wp:post-terms {"term":"tribe_events_cat","fontSize":"medium"} /-->

<!-- wp:group {"textColor":"base"} -->
<div class="wp-block-group has-base-color"><!-- wp:tribe/event-datetime /--></div>
<!-- /wp:group -->

<!-- wp:tribe/event-venue /-->

<!-- wp:tribe/event-tickets /--></div>
<!-- /wp:group -->

<!-- wp:tec/archive-events /-->';

		$result = Tec::convert_blocks( $template );
		$blocks = parse_blocks( $result['content'] );
		$names  = static function ( array $blocks ) use ( &$names ): array {
			$out = array();
			foreach ( $blocks as $block ) {
				if ( $block['blockName'] ) {
					$out[] = $block['blockName'] . ( isset( $block['attrs']['metadata']['bindings'] ) ? ':' . $block['attrs']['metadata']['bindings']['content']['args']['key'] : '' );
				}
				array_push( $out, ...$names( $block['innerBlocks'] ) );
			}
			return $out;
		};

		$this->assertSame(
			array( 'core/template-part', 'core/group', 'core/post-terms', 'core/group', 'core/paragraph:date', 'core/paragraph:venue', 'core/paragraph:venue_address', 'core/group', 'feriae/calendar' ),
			$names( $blocks )
		);
		$this->assertStringContainsString( '"term":"feriae_event_category"', $result['content'] );
		$this->assertStringContainsString( 'has-blue-background-color', $result['content'], 'The design around the blocks stays.' );
		$this->assertSame( array( 'tribe/event-tickets' ), $result['removed'] );
	}

	public function test_category_color_from_tec_or_the_category_colors_addon(): void {
		$tec   = self::factory()->term->create( array( 'taxonomy' => 'category' ) );
		$addon = self::factory()->term->create( array( 'taxonomy' => 'category', 'slug' => 'agm' ) );
		update_term_meta( $tec, 'tec-events-cat-colors-primary', '' );
		update_term_meta( $tec, 'tec-events-cat-colors-secondary', '#045191' );

		$this->assertSame( '#045191', Tec::category_color( $tec, 'x', array() ), 'TEC 6: "secondary" is the background.' );
		$this->assertSame( '#a81039', Tec::category_color( $addon, 'agm', array( 'agm-background' => '#a81039', 'agm_text' => '#fff' ) ) );
		$this->assertSame( '', Tec::category_color( $addon, 'agm', array( 'agm-background' => 'no_color' ) ) );
	}

	public function test_rset_without_a_repeat_is_null(): void {
		$this->assertNull( Tec::recurrence( "DTSTART;TZID=America/Toronto:20260101T180000\nDTEND;TZID=America/Toronto:20260101T190000" ) );
	}

	public function test_event_tickets_plus_questions(): void {
		$long   = str_repeat( 'i-understand-this-is-collected-', 5 );
		$result = Tec::questions(
			array(
				array(
					'type'     => 'text',
					'label'    => 'Name',
					'slug'     => 'name',
					'required' => 'on',
				),
				array(
					'type'     => 'telephone',
					'label'    => 'Phone Number',
					'slug'     => 'phone-number',
					'required' => '',
				),
				array(
					'type'     => 'checkbox',
					'label'    => 'Consent',
					'slug'     => $long,
					'required' => 'on',
					'extra'    => array( 'options' => array( 'Yes' ) ),
				),
				array(
					'type'  => 'hidden',
					'label' => 'Ignored',
					'slug'  => 'ignored',
				),
			)
		);

		$this->assertSame( array( 'text', 'tel', 'checkbox' ), array_column( $result['fields'], 'type' ) );
		$this->assertSame( array( true, false, true ), array_column( $result['fields'], 'required' ) );
		$this->assertSame( substr( $long, 0, 40 ), $result['keys'][ $long ], 'Long ET+ slugs are shortened to a stable key.' );
	}

	public function test_event_tickets_plus_answers(): void {
		$long = str_repeat( 'consent-', 10 );
		$keys = Tec::questions(
			array(
				array(
					'type'  => 'telephone',
					'label' => 'Phone',
					'slug'  => 'phone-number',
				),
				array(
					'type'  => 'checkbox',
					'label' => 'Days',
					'slug'  => $long,
					'extra' => array( 'options' => array( 'Mon', 'Tue' ) ),
				),
			)
		)['keys'];

		$answers = Tec::answers(
			array(
				'tribe-tickets-plus-iac-name'      => 'Kid One',
				'phone-number'                     => '604 555 0100',
				$long . '_' . md5( 'Mon' )         => 'Mon',
				$long . '_' . md5( 'Tue' )         => 'Tue',
				'removed-question'                 => 'Old answer',
				0                                  => '',
			),
			$keys
		);

		$this->assertSame(
			array(
				'phone-number'          => '604 555 0100',
				$keys[ $long ]          => array( 'Mon', 'Tue' ),
				'removed-question'      => 'Old answer',
			),
			$answers,
			'Per-option checkbox answers join into one list; IAC name and email are not answers; removed questions are kept.'
		);
	}
}
