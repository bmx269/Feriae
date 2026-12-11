<?php
/**
 * Upcoming events block.
 *
 * @package Feriae
 *
 * @var array $attributes Block attributes.
 */

use Feriae\Frontend\CalendarView;

defined( 'ABSPATH' ) || exit;

$feriae_items = feriae_get_upcoming(
	max( 1, min( 50, (int) $attributes['count'] ) ),
	array(
		'categories'   => array_map( 'absint', (array) $attributes['categories'] ),
		'count'        => false, // Not paginated.
		'prime_images' => (bool) $attributes['showImage'],
	)
);
// Whitelist the heading tag: anything outside h2-h6 falls back to h2.
$feriae_heading = 'h' . max( 2, min( 6, (int) $attributes['headingLevel'] ) );
$feriae_heading = in_array( $feriae_heading, array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $feriae_heading : 'h2';
$feriae_show    = array(
	'image'   => (bool) $attributes['showImage'],
	'excerpt' => (bool) $attributes['showExcerpt'],
	'venue'   => (bool) $attributes['showVenue'],
);
$feriae_design = Feriae\Frontend\Appearance::for_block( $attributes );
?>
<div <?php echo get_block_wrapper_attributes( array_filter( array( 'class' => trim( 'feriae-upcoming ' . $feriae_design['class'] ), 'style' => $feriae_design['style'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( $feriae_items ) : ?>
		<ul class="feriae-upcoming__items">
			<?php foreach ( $feriae_items as $feriae_occurrence ) : ?>
				<li>
					<?php echo CalendarView::list_item( $feriae_occurrence, $feriae_heading, $feriae_show ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in list_item(); the heading tag is whitelisted above. ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p class="feriae-upcoming__empty"><?php esc_html_e( 'There are no upcoming events.', 'feriae' ); ?></p>
	<?php endif; ?>
	<?php if ( $attributes['showViewAll'] ) : ?>
		<p class="feriae-upcoming__more"><a href="<?php echo esc_url( feriae_calendar_url() ); ?>"><?php esc_html_e( 'View all events', 'feriae' ); ?></a></p>
	<?php endif; ?>
</div>
