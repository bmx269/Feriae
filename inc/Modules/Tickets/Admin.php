<?php
/**
 * Orders admin screen.
 *
 * @package Feriae
 */

namespace Feriae\Modules\Tickets;

use Feriae\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Events → Orders, rendered by the attendance admin entry (DataViews).
 */
final class Admin {

	public const SLUG = 'feriae-orders';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 21 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'oversold_notice' ) );
	}

	public function menu(): void {
		add_submenu_page( PostTypes::menu_parent( feriae()->settings() ), __( 'Orders', 'feriae' ), __( 'Orders', 'feriae' ), 'edit_posts', self::SLUG, array( $this, 'render' ) );
	}

	public function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ) {
			\Feriae\Modules\Rsvp\Admin::enqueue_bundle();
		}
	}

	public function render(): void {
		printf(
			'<div id="feriae-attendance" class="feriae-admin" data-screen="orders" data-events="%s" data-event="%d"></div>',
			esc_attr( (string) wp_json_encode( \Feriae\Modules\Rsvp\Admin::events() ) ),
			absint( $_GET['event'] ?? 0 ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
	}

	/**
	 * Late payments that landed after their seats were resold need a human.
	 * Shown on the Dashboard and Feriae's own screens only.
	 */
	public function oversold_notice(): void {
		if ( ! self::is_notice_screen( get_current_screen() ) || ! \Feriae\Modules\Rsvp\Rest::can_view_all() ) {
			return;
		}
		$count = ( new \Feriae\Attendance\Orders() )->oversold_count();
		if ( $count ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				/* translators: %d: number of orders */
				esc_html( sprintf( _n( '%d paid order arrived after its tickets were resold, so the event may be over capacity.', '%d paid orders arrived after their tickets were resold, so events may be over capacity.', $count, 'feriae' ), $count ) ),
				esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
				esc_html__( 'Review orders', 'feriae' )
			);
		}
	}

	/**
	 * The Dashboard and Feriae's own screens: its admin pages and its post
	 * types' list and edit screens all carry "feriae" in the screen id.
	 */
	public static function is_notice_screen( ?\WP_Screen $screen ): bool {
		return $screen && ( 'dashboard' === $screen->id || str_contains( $screen->id, 'feriae' ) );
	}
}
