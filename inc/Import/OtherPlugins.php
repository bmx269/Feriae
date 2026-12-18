<?php
/**
 * Other events plugins' data on this site.
 *
 * @package Feriae
 */

namespace Feriae\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Finds events left by other events plugins (see SIGNATURES). Feriae doesn't
 * convert them itself: an importer plugin registers its screen with the
 * feriae/import/url filter, and only then does the setup wizard offer to move
 * what it found (adjusted through feriae/import/detected).
 */
final class OtherPlugins {

	/**
	 * How each plugin's events are recognised: id => [name, post type, a table
	 * of its own that must exist]. Several plugins use the "event" post type,
	 * so those also name their table.
	 */
	private const SIGNATURES = array(
		'tec' => array( 'The Events Calendar', 'tribe_events', '' ),
		'ee'  => array( 'Event Espresso', 'espresso_events', '' ),
		'em'  => array( 'Events Manager', 'event', 'em_events' ),
	);

	/**
	 * What the setup wizard shows, and where its link goes. Nothing without
	 * an importer, so the wizard never offers a move it can't make.
	 *
	 * @return array{sources: array<int, array<string, mixed>>, url: string}
	 */
	public static function offer(): array {
		/**
		 * Filters the URL of the screen that imports other plugins' events.
		 * Empty unless an importer plugin is active.
		 *
		 * @param string $url Import screen URL.
		 */
		$url = (string) apply_filters( 'feriae/import/url', '' );
		if ( '' === $url ) {
			return array(
				'sources' => array(),
				'url'     => '',
			);
		}

		/**
		 * Filters the other events plugins with data on this site, each
		 * ['id', 'label', 'detected', 'remaining', 'imported'].
		 *
		 * @param array<int, array<string, mixed>> $sources Detected plugins.
		 */
		$sources = (array) apply_filters( 'feriae/import/detected', self::detected() );

		return array(
			'sources' => array_values( $sources ),
			'url'     => $url,
		);
	}

	/**
	 * Events still in another plugin's post type: one count for all of them,
	 * and a table check only for a shared post type that has posts. Nothing
	 * reads the other plugin's own tables.
	 *
	 * @return array<int, array{id: string, label: string, detected: bool, remaining: int, imported: bool}>
	 */
	public static function detected(): array {
		global $wpdb;
		$types  = array_values( array_unique( array_column( self::SIGNATURES, 1 ) ) );
		$counts = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT post_type, COUNT(*) AS n FROM %i WHERE post_status NOT IN (%s, %s) AND post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') GROUP BY post_type', array_merge( array( $wpdb->posts, 'auto-draft', 'trash' ), $types ) ) ) as $row ) {
			$counts[ $row->post_type ] = (int) $row->n;
		}
		$out = array();
		foreach ( self::SIGNATURES as $id => [ $label, $post_type, $table ] ) {
			$remaining = $counts[ $post_type ] ?? 0;
			if ( ! $remaining || ( '' !== $table && $wpdb->prefix . $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $table ) ) ) ) ) { // phpcs:ignore WordPress.DB
				continue;
			}
			$out[] = array(
				'id'        => $id,
				'label'     => $label,
				'detected'  => true,
				'remaining' => $remaining,
				'imported'  => false,
			);
		}
		return $out;
	}
}
