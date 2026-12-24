<?php
/**
 * Keeps private-link tokens out of Referer headers and analytics.
 *
 * @package Feriae
 */

namespace Feriae\Attendance;

defined( 'ABSPATH' ) || exit;

/**
 * RSVP change links, waitlist links, and order pages carry a private token
 * in the address. Those pages are never cached or indexed (each module sends
 * the headers); this also stops the token leaving in a Referer header, and
 * removes it from the address bar before other scripts on the page (such as
 * analytics, which record the full address) read it. The forms on the page
 * keep the token in their own hidden fields.
 */
final class PrivateLinks {

	/** Query parameters that carry a private token. */
	public const PARAMS = array( 'feriae_rsvp_token', 'feriae_waitlist', 'feriae_order_token' );

	/** Script handle; the code is added inline to it (it has no file). */
	public const HANDLE = 'feriae-private-links';

	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'send_headers' ) );
		// First in the queue and printed in the head, so it runs before
		// analytics tags read the address.
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 0 );
		add_action( 'wp_head', array( self::class, 'referrer_meta' ), 0 );
	}

	/**
	 * Whether this request opened a private link.
	 */
	public static function requested(): bool {
		foreach ( self::PARAMS as $param ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only whether it's there.
			if ( isset( $_GET[ $param ] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function send_headers(): void {
		if ( self::requested() && ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
		}
	}

	/**
	 * Whether this is a page a private link can land on: one event or series.
	 */
	public static function landing_page(): bool {
		return is_singular( array_merge( feriae_event_post_types(), array( \Feriae\Modules\Series\Module::POST_TYPE ) ) );
	}

	/**
	 * Moves the token from the address into the tab's history state, which
	 * stays with the tab and is never sent anywhere. Reloading the page (the
	 * address no longer has the token) puts it back for one request, so the
	 * page still shows the order or response; the next load clears it again.
	 */
	public static function enqueue(): void {
		if ( ! self::requested() && ! self::landing_page() ) {
			return;
		}
		wp_register_script( self::HANDLE, false, array(), \Feriae\VERSION, false );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script(
			self::HANDLE,
			sprintf(
				'(function(){if(!window.history||!history.replaceState||!window.URL){return;}var u=new URL(window.location.href),s=history.state&&typeof history.state==="object"?history.state:{},k={},n=0;%s.forEach(function(p){if(u.searchParams.has(p)){k[p]=u.searchParams.get(p);u.searchParams.delete(p);n++;}});if(n){s=Object.assign({},s,{feriaeLink:k});history.replaceState(s,"",u.pathname+u.search+u.hash);}else if(s.feriaeLink){Object.keys(s.feriaeLink).forEach(function(p){u.searchParams.set(p,s.feriaeLink[p]);});window.location.replace(u.href);}})();',
				(string) wp_json_encode( self::PARAMS )
			)
		);
	}

	/**
	 * Browsers that ignore the header still honour this.
	 */
	public static function referrer_meta(): void {
		if ( self::requested() ) {
			echo '<meta name="referrer" content="no-referrer">' . "\n";
		}
	}
}
