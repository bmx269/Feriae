<?php
/**
 * One event date as calendar apps receive it.
 *
 * @package Feriae
 */

namespace Feriae\Content;

use Feriae\Frontend\Formatter;
use Feriae\Occurrences\Occurrence;

defined( 'ABSPATH' ) || exit;

/**
 * The fields of an iCalendar VEVENT (RFC 5545) for one occurrence, built in
 * one place so the iCal feed, "Download .ics", Google Calendar links, and the
 * event popup always say the same thing:
 *
 *   SUMMARY      title
 *   STATUS       cancelled / postponed (status, status_text)
 *   DTSTART/END  start, end, all_day, when (formatted)
 *   LOCATION     location: venue name and address; GEO: geo
 *   DESCRIPTION  description: the event's Description field (else the
 *                excerpt), or the full event text when the event's
 *                "Calendar description" is set to full details
 *   URL          url: the event page for this date
 *   ORGANIZER    organizers: name and email
 *   CATEGORIES   categories
 *
 * Sign-up links (registration, RSVP, tickets) have no iCal property of their
 * own: the popup shows them as buttons, and feeds list them under the
 * description (feed_description). A password-protected event sends only its
 * title, date, status, categories, and its own page's URL: no description,
 * sign-up links, venue, address, or organizers (see is_protected()).
 */
final class CalendarEntry {

	public const META_KEY = '_feriae_calendar_description';
	public const SHORT    = 'summary';
	public const FULL     = 'full';

	/** Longest description sent (Google Calendar keeps about 8,000 characters). */
	private const MAX_DESCRIPTION = 6000;

	/**
	 * @return array{
	 *   title: string, status: string, status_text: string,
	 *   start: \DateTimeImmutable, end: \DateTimeImmutable, all_day: bool, when: string,
	 *   venue: string, address: string, location: string, geo: array{0: float, 1: float}|null,
	 *   description: string, url: string,
	 *   organizers: array<int, array{name: string, email: string}>,
	 *   categories: \WP_Term[],
	 *   links: array<int, array{key: string, label: string, url: string}>,
	 *   feed_description: string
	 * }
	 */
	public static function for( Occurrence $occurrence ): array {
		$event     = $occurrence->event();
		$post      = $event->post;
		$protected = self::is_protected( $post );
		// A protected event's page keeps where it is and who runs it behind the
		// password (EventDetails::render()), so calendar apps don't get them either.
		$venue = $protected ? null : $event->venue();

		$status      = '';
		$status_text = '';
		if ( $occurrence->is_called_off() ) {
			$status      = EventStatus::CANCELLED === $occurrence->event_status ? 'CANCELLED' : 'TENTATIVE';
			$reason      = EventStatus::reason( $occurrence );
			$label       = EventStatus::label( $occurrence->event_status );
			/* translators: 1: status such as "Cancelled", 2: the organiser's note */
			$status_text = '' !== $reason ? sprintf( __( '%1$s: %2$s', 'feriae' ), $label, $reason ) : $label;
		}

		$name     = $venue ? self::plain( get_the_title( $venue ) ) : '';
		$address  = $venue ? Event::venue_address( $venue ) : '';
		$lat      = $venue ? get_post_meta( $venue->ID, '_feriae_lat', true ) : '';
		$lng      = $venue ? get_post_meta( $venue->ID, '_feriae_lng', true ) : '';
		$terms    = get_the_terms( $post, PostTypes::CATEGORY );

		$entry = array(
			'title'       => self::plain( get_the_title( $post ) ),
			'status'      => $status,
			'status_text' => $status_text,
			'start'       => $occurrence->start,
			'end'         => $occurrence->end,
			'all_day'     => $occurrence->all_day,
			'when'        => Formatter::range( $occurrence ),
			'venue'       => $name,
			'address'     => $address,
			'location'    => implode( ', ', array_filter( array( $name, $address ) ) ),
			'geo'         => is_numeric( $lat ) && is_numeric( $lng ) ? array( (float) $lat, (float) $lng ) : null,
			'description' => self::description( $post ),
			'url'         => feriae_occurrence_url( $occurrence ),
			'organizers'  => array_map(
				static fn( \WP_Post $o ) => array(
					'name'  => self::plain( get_the_title( $o ) ),
					'email' => (string) sanitize_email( (string) get_post_meta( $o->ID, '_feriae_email', true ) ),
				),
				$protected ? array() : $event->organizers()
			),
			'categories'  => is_array( $terms ) ? array_values( $terms ) : array(),
			'links'       => self::links( $occurrence, $event ),
		);
		// iCal has one URL per event: other links go under the description, where calendar apps make them clickable.
		$entry['feed_description'] = trim(
			$entry['description'] . "\n\n" . implode(
				"\n",
				array_map( static fn( array $link ) => $link['label'] . ': ' . $link['url'], $entry['links'] )
			)
		);

		/**
		 * Filters what calendar apps and the event popup receive for one date.
		 *
		 * @param array      $entry      Fields (see CalendarEntry::for()).
		 * @param Occurrence $occurrence Occurrence.
		 */
		return apply_filters( 'feriae/calendar_entry', $entry, $occurrence );
	}

	/**
	 * Ways to sign up: the event's registration link, plus RSVP and tickets
	 * on this site (added by those modules). None for a cancelled or
	 * postponed date, and none for a password-protected event: its page keeps
	 * booking behind the password (Event::open_to_visitor()), and the popup
	 * and feeds are public and cached, whoever entered it.
	 *
	 * @return array<int, array{key: string, label: string, url: string}>
	 */
	private static function links( Occurrence $occurrence, Event $event ): array {
		if ( $occurrence->is_called_off() || self::is_protected( $event->post ) ) {
			return array();
		}
		$links = array();
		$url   = (string) get_post_meta( $event->id(), '_feriae_registration_url', true );
		if ( '' !== $url ) {
			$links[] = array(
				'key'   => 'register',
				'label' => (string) get_post_meta( $event->id(), '_feriae_registration_label', true ) ?: __( 'Register', 'feriae' ),
				'url'   => esc_url_raw( $url ),
			);
		}

		/**
		 * Filters an event date's sign-up links (registration, RSVP, tickets),
		 * shown in the popup and listed under the description in calendar feeds.
		 *
		 * @param array<int, array{key: string, label: string, url: string}> $links      Links.
		 * @param Occurrence                                                $occurrence Occurrence.
		 * @param Event                                                     $event      Event.
		 */
		return array_values( (array) apply_filters( 'feriae/calendar_entry/links', $links, $occurrence, $event ) );
	}

	/**
	 * Plain-text description: the event's Description field, else the excerpt
	 * (written, or WordPress's automatic one); or the whole event text when
	 * the event asks for full details. None for a password-protected event.
	 * Paragraphs and list items keep their line breaks.
	 */
	public static function description( \WP_Post $post ): string {
		if ( self::is_protected( $post ) ) {
			return '';
		}
		if ( self::FULL !== get_post_meta( $post->ID, self::META_KEY, true ) ) {
			// The event's Description field; events without one fall back to the excerpt.
			$field = trim( (string) get_post_meta( $post->ID, '_feriae_description', true ) );
			return '' !== $field ? $field : self::plain( get_the_excerpt( $post ) );
		}
		// Blocks rendered, but not the_content filters: those add sharing bars, our own details panel, and the like.
		$html = do_blocks( strip_shortcodes( $post->post_content ) );
		// Plain text has no links: keep each address after its text ("register (https://…)"), which calendar apps make clickable.
		$html = preg_replace_callback(
			'#<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( array $m ): string {
				$url  = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
				$text = trim( wp_strip_all_tags( $m[3] ) );
				if ( ! preg_match( '#^(https?:|mailto:)#i', $url ) ) {
					return $m[3];
				}
				$shown = preg_replace( '#^mailto:#i', '', $url );
				return '' === $text || $text === $shown || $text === $url ? esc_html( $shown ) : $m[3] . ' (' . esc_html( $shown ) . ')';
			},
			$html
		);
		$html = preg_replace( '#<li[^>]*>#i', "\n• ", $html );
		$html = preg_replace( '#<(br|/p|/h[1-6]|/blockquote|/div|/figure|/ul|/ol)[^>]*>#i', "\n", $html ); // Each <li> starts its own line.
		$text = self::plain( $html );
		$text = trim( preg_replace( "/[ \t]+\n/", "\n", preg_replace( "/\n{3,}/", "\n\n", $text ) ) );
		if ( mb_strlen( $text ) > self::MAX_DESCRIPTION ) {
			$text = rtrim( mb_substr( $text, 0, self::MAX_DESCRIPTION - 1 ) ) . '…';
		}
		return $text;
	}

	/**
	 * The event's excerpt for listings (calendar lists, the upcoming-events
	 * block, the REST API): empty for a password-protected event.
	 */
	public static function excerpt( \WP_Post $post ): string {
		return self::is_protected( $post ) ? '' : get_the_excerpt( $post );
	}

	/**
	 * Whether an event's text, sign-up links, venue, and organizers stay out
	 * of listings, the popup, and feeds. Those are shared between visitors (cached HTML, public
	 * REST responses, calendar apps), so this asks whether the event has a
	 * password, not whether this visitor entered it: core's excerpt reveals
	 * protected text to anyone holding the password cookie.
	 */
	public static function is_protected( \WP_Post $post ): bool {
		return '' !== $post->post_password;
	}

	private static function plain( string $value ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) );
	}
}
