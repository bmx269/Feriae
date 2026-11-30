<?php
/**
 * Other events plugins' data on this site.
 *
 * @package Feriae
 */

namespace Feriae\Import;

/**
 * Finds events left by The Events Calendar or Event Espresso, so the setup
 * wizard can say what this site has. Converting them is Feriae Migrate's job,
 * a separate add-on; with it active, it reports these itself (the
 * feriae/import/detected and feriae/import/url filters) and the wizard links
 * to its import screen instead.
 */
final class OtherPlugins {

	/** About Feriae Migrate, for sites that don't have it. */
	public const MIGRATE_URL = 'https://bmx269.github.io/Feriae/migrate/';

	/**
	 * What the setup wizard shows, and where its link goes.
	 *
	 * @return array{sources: array<int, array<string, mixed>>, url: string}
	 */
	public static function offer(): array {
		/**
		 * Filters the URL of the screen that imports other plugins' events.
		 * Empty unless an importer (Feriae Migrate) is active.
		 *
		 * @param string $url Import screen URL.
		 */
		$url = (string) apply_filters( 'feriae/import/url', '' );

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
	 * Events still in another plugin's post type. Counts only; nothing reads
	 * the other plugin's own tables.
	 *
	 * @return array<int, array{id: string, label: string, detected: bool, remaining: int, imported: bool}>
	 */
	public static function detected(): array {
		global $wpdb;
		$out = array();
		foreach ( array(
			'tec' => array( 'The Events Calendar', 'tribe_events' ),
			'ee'  => array( 'Event Espresso', 'espresso_events' ),
		) as $id => [ $label, $post_type ] ) {
			$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('auto-draft', 'trash')", $post_type ) ); // phpcs:ignore WordPress.DB
			if ( $remaining ) {
				$out[] = array(
					'id'        => $id,
					'label'     => $label,
					'detected'  => true,
					'remaining' => $remaining,
					'imported'  => false,
				);
			}
		}
		return $out;
	}
}
