<?php
/**
 * The Online events module.
 *
 * @package FeriaeOnlineEvents
 */

namespace FeriaeOnlineEvents;

use Feriae\Attendance\Attendee;
use Feriae\Content\Event;
use Feriae\Modules\AbstractModule;
use Feriae\Occurrences\Occurrence;

defined( 'ABSPATH' ) || exit;

/**
 * Adds an "Online meeting link" field to events and shows it:
 *
 * 1. in the editor, in Feriae's Event panel (block and classic editor);
 * 2. on the event page, as a row in the event details;
 * 3. in the event popup and in calendar apps (iCal feeds), as a link.
 *
 * 4. in the RSVP confirmation email of people who are going.
 *
 * 2 and 3 are public: anyone who can see the event can see the link. An
 * event can keep it private, and then it goes only in the email.
 *
 * Each numbered step below is one Feriae extension point. Rename the
 * namespace, module id, meta key, and text domain when you copy this.
 */
final class Module extends AbstractModule {

	/** Post meta holding the link. Prefix keys with your plugin's name. */
	public const META_KEY = '_feriae_online_events_url';

	/** Post meta: true to send the link only to people who RSVP "going". */
	public const PRIVATE_KEY = '_feriae_online_events_private';

	/*
	 * Identity. The id is stored in the site's settings when the module is
	 * switched on, so never change it after release. The label and
	 * description show under Events → Settings → Modules.
	 */

	public function id(): string {
		return 'feriae-online-events';
	}

	public function label(): string {
		return __( 'Online events', 'feriae-online-events' );
	}

	public function description(): string {
		return __( 'Adds an online meeting link to events, shown on the event page, in the popup, and in calendar apps, or sent only to people who RSVP.', 'feriae-online-events' );
	}

	/*
	 * Optional methods, shown here with what AbstractModule already does:
	 *
	 * requires(): ids of modules this one needs, e.g. array( 'rsvp' ).
	 *     Switching this module on boots them too.
	 * install():  creates tables or default options. Runs the first time the
	 *     module boots and whenever version() changes; keep it safe to re-run.
	 * version():  bump it after changing what install() creates.
	 * cron_hooks(): WP-Cron hooks the module schedules in boot(). Feriae
	 *     clears them when the module is switched off or Feriae is deactivated.
	 */

	/**
	 * Registers this module's hooks. Feriae calls it on every request while
	 * the module is switched on, and never while it is off, so nothing here
	 * needs to check whether the module is enabled.
	 */
	public function boot(): void {
		// 1. Store the link, and edit it in the editor.
		add_filter( 'feriae/meta_fields', array( $this, 'meta_fields' ), 10, 2 );
		add_action( 'feriae/editor/enqueue', array( $this, 'enqueue_editor' ), 10, 2 );

		// 2. Show it on the event page.
		add_filter( 'feriae/event_details/rows', array( $this, 'details_row' ), 10, 3 );

		// 3. Offer it in the popup and calendar feeds.
		add_filter( 'feriae/calendar_entry/links', array( $this, 'calendar_link' ), 10, 3 );

		// 4. Send it with the RSVP confirmation (the only place, if private).
		add_filter( 'feriae/rsvp/email', array( $this, 'rsvp_email' ), 10, 4 );
	}

	/**
	 * 1a. Registers the meta on every event post type. Feriae passes these
	 * arguments to register_post_meta(), shows the fields in the REST API, and
	 * lets anyone who can edit the event change them.
	 *
	 * 'feriae_private' keeps the link out of REST responses for anyone who
	 * can't edit the event. Visitors get a public link from the page, popup,
	 * and feeds, which respect the private option; the REST API would hand
	 * them every link, private ones included. The editor still reads it.
	 *
	 * @param array<string, array<string, mixed>> $fields    Meta key => register_post_meta() args.
	 * @param string                              $post_type Post type.
	 * @return array<string, array<string, mixed>>
	 */
	public function meta_fields( array $fields, string $post_type ): array {
		if ( in_array( $post_type, feriae_event_post_types(), true ) ) {
			$fields[ self::META_KEY ]     = array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_url' ),
				'feriae_private'    => true,
			);
			$fields[ self::PRIVATE_KEY ] = array(
				'type'    => 'boolean',
				'default' => false,
			);
		}
		return $fields;
	}

	/**
	 * Keeps a full web address and drops anything else. esc_url_raw() alone
	 * would turn "TBD" into "http://tbd", a link that goes nowhere. The
	 * editor field warns about these as they're typed, so nothing is lost
	 * without notice.
	 *
	 * @param mixed $value Submitted value.
	 */
	public static function sanitize_url( mixed $value ): string {
		$value = trim( (string) $value );
		$host  = (string) wp_parse_url( $value, PHP_URL_HOST );
		if ( ! preg_match( '#^https?://#i', $value ) || ! str_contains( $host, '.' ) ) {
			return '';
		}
		return esc_url_raw( $value, array( 'http', 'https' ) );
	}

	/**
	 * 1b. Loads the editor field wherever Feriae's event panel loads. It's
	 * plain JavaScript using the wp.* globals, so there's no build step.
	 *
	 * @param string $editor    'block' or 'classic'.
	 * @param string $post_type Post type being edited.
	 */
	public function enqueue_editor( string $editor, string $post_type ): void {
		if ( ! in_array( $post_type, feriae_event_post_types(), true ) ) {
			return; // Venues, organizers, and series don't need it.
		}
		wp_enqueue_script(
			'feriae-online-events-editor',
			plugins_url( 'assets/editor.js', FILE ),
			array( 'wp-plugins', 'wp-components', 'wp-element', 'wp-i18n' ),
			VERSION,
			true
		);
		wp_set_script_translations( 'feriae-online-events-editor', 'feriae-online-events' );

		// The "only for people who RSVP" option needs the RSVP module.
		wp_add_inline_script(
			'feriae-online-events-editor',
			'window.feriaeOnlineEvents = ' . wp_json_encode( array( 'rsvp' => feriae_is_module_enabled( 'rsvp' ) ) ) . ';',
			'before'
		);
	}

	/**
	 * 2. Adds a row to the event details on the event page. Rows are keyed by
	 * id, in display order; 'html' must already be escaped.
	 *
	 * @param array<string, array{label: string, html: string}> $rows       Rows.
	 * @param Event                                             $event      Event.
	 * @param Occurrence                                        $occurrence The date being shown.
	 * @return array<string, array{label: string, html: string}>
	 */
	public function details_row( array $rows, Event $event, Occurrence $occurrence ): array {
		$url = self::url_for( $event, $occurrence );
		if ( $url ) {
			$rows['online'] = array(
				'label' => __( 'Online', 'feriae-online-events' ),
				'html'  => sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Join the meeting', 'feriae-online-events' ) ),
			);
		}
		return $rows;
	}

	/**
	 * 3. Adds a link to the popup's buttons and to the description calendar
	 * apps receive. Feriae already leaves out links for cancelled and
	 * postponed dates before this filter runs.
	 *
	 * @param array<int, array{key: string, label: string, url: string}> $links      Links.
	 * @param Occurrence                                                $occurrence Date.
	 * @param Event                                                     $event      Event.
	 * @return array<int, array{key: string, label: string, url: string}>
	 */
	public function calendar_link( array $links, Occurrence $occurrence, Event $event ): array {
		$url = self::url_for( $event, $occurrence );
		if ( $url ) {
			$links[] = array(
				'key'   => 'online',
				'label' => __( 'Join online', 'feriae-online-events' ),
				'url'   => $url,
			);
		}
		return $links;
	}

	/**
	 * 4. Adds the link to the confirmation email of people who RSVP "going",
	 * public or private. For a private link it's the only place it goes:
	 * people RSVP without an account, so a page can't tell who has. Anyone
	 * who RSVP'd before the link was added gets it when they next change
	 * their RSVP.
	 *
	 * @param array<string, mixed> $email    to, subject, message, headers.
	 * @param string               $type     "confirmation" or "manage_link".
	 * @param int                  $event_id Event id.
	 * @param Attendee[]           $people   Response rows; the first is the respondent.
	 * @return array<string, mixed>
	 */
	public function rsvp_email( array $email, string $type, int $event_id, array $people ): array {
		if ( ! $email || 'confirmation' !== $type || ! $people || Attendee::GOING !== $people[0]->status ) {
			return $email;
		}
		$event = feriae_get_event( $event_id );
		// The date this RSVP is for: each date of a repeating event has its own.
		// Like feriae_get_event(), it's Feriae's public PHP API (inc/functions.php):
		// use those functions rather than Feriae's internal classes.
		$date = feriae_attendee_occurrence( $people[0] );
		$url  = ( $event && $date ) ? self::url_for( $event, $date, true ) : '';
		if ( $url ) {
			$email['message'] .= "\n\n" . __( 'Join online:', 'feriae-online-events' ) . "\n" . $url;
		}
		return $email;
	}

	/**
	 * The link for one date of an event, or '' when there's nothing to join:
	 * no link set, or the date is over, cancelled, or postponed. A private
	 * link is '' unless $private_ok, which only the RSVP email passes.
	 */
	private static function url_for( Event $event, Occurrence $occurrence, bool $private_ok = false ): string {
		if ( $occurrence->has_ended() || $occurrence->is_called_off() ) {
			return '';
		}
		if ( ! $private_ok && $event->meta( self::PRIVATE_KEY ) ) {
			return '';
		}
		return (string) $event->meta( self::META_KEY );
	}

	/**
	 * Runs when the site owner deletes Feriae with "Remove all data on
	 * uninstall" on, whether or not this module is switched on. boot() has not
	 * run then, so hooks added there can't do this. Also delete any tables or
	 * options install() created.
	 * Deleting this add-on on its own runs uninstall.php, which removes the
	 * same keys: keep the two lists in step.
	 */
	public function remove_data(): void {
		delete_post_meta_by_key( self::META_KEY );
		delete_post_meta_by_key( self::PRIVATE_KEY );
	}
}
