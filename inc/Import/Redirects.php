<?php
/**
 * Old addresses of imported events.
 *
 * @package Feriae
 */

namespace Feriae\Import;

defined( 'ABSPATH' ) || exit;

/**
 * An imported event or venue whose address changed (another plugin used a
 * different base, or its slug was taken) keeps its old address in
 * _feriae_source_path; a visit there that would be a 404 is sent on to the
 * new address, permanently, so links and search results keep working.
 */
final class Redirects {

	public const META_KEY = '_feriae_source_path';

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 9 );
	}

	public function maybe_redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = trim( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared, not output.
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		if ( '' === $path ) {
			return;
		}
		$posts = get_posts(
			array(
				'post_type'        => 'any',
				'post_status'      => 'publish',
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery -- 404s only.
				'meta_value'       => $path, // phpcs:ignore WordPress.DB.SlowDBQuery
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		$target = $posts ? get_permalink( (int) $posts[0] ) : '';
		if ( $target && trim( (string) wp_parse_url( $target, PHP_URL_PATH ), '/' ) !== trim( $path, '/' ) ) {
			wp_safe_redirect( $target, 301, 'Feriae' );
			exit;
		}
	}
}
