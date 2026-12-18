<?php
/**
 * RFC 5545 writer.
 *
 * @package Feriae
 */

namespace Feriae\Modules\ICal;

use Feriae\Content\CalendarEntry;
use Feriae\Content\Event;
use Feriae\Occurrences\Occurrence;

defined( 'ABSPATH' ) || exit;

/**
 * Serialises occurrences as an iCalendar document. Times are written in UTC
 * ("Z") so no VTIMEZONE blocks are needed; all-day events use DATE values.
 */
final class Writer {

	/**
	 * @param Occurrence[] $occurrences Occurrences.
	 */
	public static function calendar( array $occurrences ): string {
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Feriae//' . self::text( get_bloginfo( 'name' ) ) . '//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::text( get_bloginfo( 'name' ) ),
		);

		foreach ( $occurrences as $occurrence ) {
			$event = $occurrence->event();
			if ( $event ) {
				array_push( $lines, ...self::vevent( $occurrence, $event ) );
			}
		}

		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( self::class, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * @return string[]
	 */
	private static function vevent( Occurrence $occurrence, Event $event ): array {
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VEVENT',
			'UID:' . $occurrence->event_id . '-' . $occurrence->sequence . '@' . $host,
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'LAST-MODIFIED:' . get_post_modified_time( 'Ymd\THis\Z', true, $event->post ),
		);

		if ( $occurrence->all_day ) {
			$lines[] = 'DTSTART;VALUE=DATE:' . $occurrence->start->format( 'Ymd' );
			$lines[] = 'DTEND;VALUE=DATE:' . $occurrence->end->modify( '+1 day' )->format( 'Ymd' );
		} else {
			$lines[] = 'DTSTART:' . $occurrence->start_utc()->format( 'Ymd\THis\Z' );
			$lines[] = 'DTEND:' . $occurrence->end_utc()->format( 'Ymd\THis\Z' );
		}

		// The same fields the event popup shows (CalendarEntry).
		$entry = CalendarEntry::for( $occurrence );
		$title = $entry['title'];
		if ( $entry['status'] ) {
			// STATUS for apps that show it (cancelled dates are struck through); the title for the rest.
			$lines[] = 'STATUS:' . $entry['status'];
			/* translators: 1: status such as "Cancelled", 2: event title */
			$title = sprintf( __( '%1$s: %2$s', 'feriae' ), \Feriae\Content\EventStatus::label( $occurrence->event_status ), $title );
		}
		$lines[] = 'SUMMARY:' . self::text( $title );
		if ( '' !== $entry['feed_description'] ) {
			$lines[] = 'DESCRIPTION:' . self::text( $entry['feed_description'] );
		}
		$lines[] = 'URL:' . $entry['url'];

		if ( '' !== $entry['location'] ) {
			$lines[] = 'LOCATION:' . self::text( $entry['location'] );
		}
		if ( $entry['geo'] ) {
			$lines[] = 'GEO:' . $entry['geo'][0] . ';' . $entry['geo'][1];
		}

		// RFC 5545 allows one ORGANIZER, and it must be an address: the first organizer with an email.
		foreach ( $entry['organizers'] as $organizer ) {
			if ( '' !== $organizer['email'] ) {
				$lines[] = 'ORGANIZER;CN=' . self::param( $organizer['name'] ) . ':mailto:' . $organizer['email'];
				break;
			}
		}

		if ( $entry['categories'] ) {
			$lines[] = 'CATEGORIES:' . implode( ',', array_map( static fn( \WP_Term $t ) => self::text( $t->name ), $entry['categories'] ) );
		}

		$lines[] = 'END:VEVENT';
		return $lines;
	}

	/**
	 * Escapes a TEXT value (RFC 5545 §3.3.11).
	 */
	public static function text( string $value ): string {
		$value = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' );
		$value = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), $value );
		return str_replace( array( "\r\n", "\n", "\r" ), '\\n', trim( $value ) );
	}

	/**
	 * A quoted parameter value (RFC 5545 §3.1, quoted-string) for text such as
	 * CN. Control characters, line breaks included, become spaces so the value
	 * can't end the line, and DQUOTE, which a quoted value can't hold, is dropped.
	 * Every free-text parameter goes through here; VALUE=DATE and the like are
	 * fixed tokens, not text.
	 */
	public static function param( string $value ): string {
		$value = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' );
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', str_replace( '"', '', $value ) );
		return '"' . trim( (string) preg_replace( '/ {2,}/', ' ', $value ) ) . '"';
	}

	/**
	 * Folds a content line at 75 octets without splitting UTF-8 characters (RFC 5545 §3.1).
	 */
	public static function fold( string $line ): string {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out    = '';
		$buffer = '';
		$limit  = 75;
		foreach ( mb_str_split( $line ) as $char ) {
			if ( strlen( $buffer ) + strlen( $char ) > $limit ) {
				$out   .= $buffer . "\r\n ";
				$buffer = '';
				$limit  = 74; // Continuation lines start with a space.
			}
			$buffer .= $char;
		}
		return $out . $buffer;
	}
}
