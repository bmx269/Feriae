---
title: Hooks
description: Every Feriae action and filter, grouped by area, with its arguments and what it is for.
sidebar:
  order: 3
---

All Feriae hooks start with `feriae/`. Filters are marked **filter** and actions **action**. Class names in the argument lists are short for these:

| Short name | Class |
| --- | --- |
| `Event` | `Feriae\Content\Event` |
| `Occurrence` | `Feriae\Occurrences\Occurrence` |
| `Attendee` | `Feriae\Attendance\Attendee` |
| `Order` | `Feriae\Attendance\Order` |
| `WaitlistEntry` | `Feriae\Attendance\WaitlistEntry` |

## Lifecycle and modules

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/loaded` | action | `Feriae\Plugin $plugin` | Fires once core services are registered, on `plugins_loaded`. |
| `feriae/modules` | filter | `Module[] $modules` | The available modules. Append your `Feriae\Modules\Module` instance to add one. See [Modules](/Feriae/docs/developers/modules/). |
| `feriae/modules_booted` | action | `string[] $booted` | Fires after enabled modules have booted, with their IDs. |
| `feriae/uninstall` | action | none | Fires during opt-in data removal so extensions can drop their own tables and options. |

```php
add_action( 'feriae/modules_booted', function ( array $booted ) {
	if ( in_array( 'tickets', $booted, true ) ) {
		// Hook into ticket sales.
	}
} );
```

## Content and settings

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/event_post_types` | filter | `string[] $types` | The post types that can hold event data. |
| `feriae/meta_fields` | filter | `array $fields`, `string $post_type` | Meta registered on a plugin post type: meta key => `register_post_meta()` args. Add your own fields here to get REST exposure and sanitising. Add `'feriae_private' => true` to a field's args to keep it out of REST responses for anyone who can't edit the post. A password-protected event's fields, other than its dates and status, are left out for those visitors anyway. Series use the same filter for series meta. |
| `feriae/editor/enqueue` | action | `string $editor`, `string $post_type` | Fires after Feriae's editor script loads, in the block editor (`'block'`) and the classic editor's Event details box (`'classic'`). Enqueue scripts that fill the [editor slots](/Feriae/docs/developers/abilities-and-bindings/#editor-slotfills) here. |

```php
add_filter( 'feriae/meta_fields', function ( array $fields, string $post_type ) {
	$fields['_acme_stream_url'] = array(
		'type'              => 'string',
		'single'            => true,
		'show_in_rest'      => true,
		'sanitize_callback' => 'esc_url_raw',
		'feriae_private'    => true, // Only editors read it over REST.
	);
	return $fields;
}, 10, 2 );
```

## Occurrences

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/occurrences/generate` | filter | `array $rows`, `Event $event` | The occurrence rows for an event before they are saved, keyed by sequence. Build rows with `Generator::row()`. Keep sequences stable for dates that haven't changed, since attendees reference occurrence IDs. The recurrence module expands rules here. |
| `feriae/occurrences/synced` | action | `int $event_id` | Fires after an event's occurrences change. |
| `feriae/occurrences/query_args` | filter | `array $args` | Arguments of every occurrence query. A filter bar or search add-on can narrow every view at once here. |

## Recurrence and series

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/recurrence/horizon` | filter | `string $modifier` | How far ahead repeats are expanded, as a `DateTime` modifier applied to today or the series start, whichever is later. Default `'+2 years'`. |
| `feriae/recurrence/copied` | action | `int $id`, `Event $event`, `Occurrence $occurrence` | Fires after one date, or the rest of a series, is copied to a new event. Modules with per-event data can move it here. |
| `feriae/series/sections` | filter | `string[] $sections`, `int $id` | Sections shown on a series page after its content: safe HTML keyed by ID (`dates`, `tickets`). |

## Calendar and display

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/calendar/views` | filter | `array $views` | Calendar views: view ID => renderer. A renderer is a callable that receives the `CalendarView` and a state array and returns HTML. |
| `feriae/calendar/cache` | filter | `bool $cache`, `array $attributes` | Whether rendered calendar HTML is cached. Return `false` if you add per-user output. |
| `feriae/calendar/links` | filter | `array $links` | Links under the calendar, each `['label' => string, 'url' => string]`. The iCal module adds its subscribe link here. |
| `feriae/calendar_filters` | filter | `array $catalog` | The filters calendars can offer, by key. Each entry has `key`, `label`, `group`, `displays`, `display`, `place`, `show`, and `note`. A new key reads `?feriae_f_{key}` and needs `feriae/calendar_filter/query` to change results. |
| `feriae/calendar_filter/query` | filter | `array $args`, `array $chosen` | The occurrence query arguments the chosen filters produce. `$chosen` maps each filter key to its values. |
| `feriae/popup/data` | filter | `array $data`, `Occurrence $occurrence` | The data behind an event's summary popup. |
| `feriae/calendar_entry` | filter | `array $entry`, `Occurrence $occurrence` | What calendar apps and the popup receive for one date. |
| `feriae/calendar_entry/links` | filter | `array $links`, `Occurrence $occurrence`, `Event $event` | A date's sign-up links (registration, RSVP, tickets), each `['key', 'label', 'url']`. Shown in the popup and listed in calendar feeds. |
| `feriae/event_details/rows` | filter | `array $rows`, `Event $event`, `Occurrence $occurrence` | Rows of the event details panel, keyed by ID. Each row is `['label' => string, 'html' => escaped HTML]`. |
| `feriae/event_details/links` | filter | `array $links`, `Occurrence $occurrence` | "Add to calendar" style links, each `['label' => string, 'url' => string]`. |
| `feriae/event_details/sections` | filter | `string[] $sections`, `Event $event`, `Occurrence $occurrence` | Extra sections after the details panel, such as the RSVP form and tickets. Each is safe HTML. |
| `feriae/format_range` | filter | `string $out`, `Occurrence $occurrence` | The formatted date range of an occurrence. |
| `feriae/block_bindings/value` | filter | `?string $value`, `array $args`, `Event $event` | A value for the `feriae/event` binding source. `$value` is `null` for unknown keys, so add-ons can answer their own. |

```php
add_filter( 'feriae/event_details/rows', function ( array $rows, $event, $occurrence ) {
	$url = get_post_meta( $event->id(), '_acme_stream_url', true );
	if ( $url ) {
		$rows['stream'] = array(
			'label' => __( 'Watch online', 'acme' ),
			'html'  => sprintf( '<a href="%1$s">%1$s</a>', esc_url( $url ) ),
		);
	}
	return $rows;
}, 10, 3 );
```

## Templates

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/single_template_hierarchy` | filter | `string[] $out`, `WP_Post $post`, `string[] $templates` | The template hierarchy for a single event, most specific first. `$templates` is core's original list. |
| `feriae/skip_archive_query` | filter | `bool $skip` | Whether the events archive's main query is skipped. Return `false` if your theme's archive runs a classic posts loop. |
| `feriae/classic_archive` | filter | `bool $use` | Whether classic themes get the plugin's events archive template. Return `false` to build the archive in a page builder with the `[feriae_calendar]` shortcode. |

## REST, admin, and import

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/rest/occurrence` | filter | `array $data`, `Occurrence $occurrence` | One item in `GET /feriae/v1/occurrences` and the `feriae/list-events` ability. |
| `feriae/admin/screens` | filter | `array $screens` | Admin pages that load the React admin app: page slug => app screen. |
| `feriae/import/detected` | filter | `array $sources` | Other events plugins with data on the site, for the setup wizard: each `id`, `label`, `detected`, `remaining`, `imported`. Feriae counts events left by other common events plugins; an importer can replace the list. |
| `feriae/import/url` | filter | `string $url` | The import screen the setup wizard links to. Empty unless an importer plugin is active; without one, the wizard doesn't offer to import. |

## Attendance

These run for both RSVP and tickets.

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/attendees/capability` | filter | `string $capability` | Capability needed to view attendees, orders, and waitlists across all events. Default `edit_others_posts`. |
| `feriae/client_ip` | filter | `string $ip` | The visitor IP used for rate limiting. Behind a reverse proxy or CDN, return the real client address from a header only your proxy sets; otherwise every visitor shares the proxy's limit. IPv6 addresses are limited per /64, and a missing or invalid address shares one limit. |
| `feriae/form_max_age` | filter | `int $seconds` | Oldest form timestamp (`ts`) the public forms accept. Default two weeks; 0 turns the limit off. Raise it if your page cache keeps pages longer. |
| `feriae/public_mail_per_hour` | filter | `int $limit` | Emails the public forms may send per hour to addresses nobody has confirmed yet: new RSVPs, waitlist sign-ups, unpaid orders, and resent links. Default 200; 0 turns the limit off. Mail after a payment, or through a private link, doesn't count. |
| `feriae/seats_released` | action | `int $id`, `int $quantity` | Seats were given back (cancellation, refund, expired hold) on ticket type row `$id`. `$quantity` is 0 when capacity was raised. The waitlist listens here. |
| `feriae/checked_in` | action | `Attendee $attendee` | Someone was checked in at the door. |
| `feriae/attendance/deleted` | action | `int $post_id`, `array $counts` | An event's attendance data was deleted with the event. `$counts` is rows deleted per table. Paid, refunded, and still-pending orders are kept and not counted. |

## RSVP

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/rsvp/responded` | action | `Attendee[] $people`, `int $event_id` | An RSVP was created or changed. |
| `feriae/rsvp/cancelled` | action | `Attendee[] $people`, `int $event_id` | An RSVP was cancelled. |
| `feriae/rsvp/email` | filter | `array $email`, `string $type`, `int $event_id`, `Attendee[] $people` | An RSVP email (`to`, `subject`, `message`, `headers`) before sending. `$type` is `confirmation` or `manage_link`. Return an empty array to skip it. |

```php
add_filter( 'feriae/rsvp/email', function ( array $email, string $type ) {
	if ( 'confirmation' === $type ) {
		$email['headers'][] = 'Bcc: frontdesk@example.org';
	}
	return $email;
}, 10, 2 );
```

## Waitlists

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/waitlist/joined` | action | `WaitlistEntry $entry` | Someone joined a waitlist. |
| `feriae/waitlist/promoted` | action | `WaitlistEntry $entry` | A waitlisted RSVP was moved to "going". |
| `feriae/waitlist/offered` | action | `WaitlistEntry $entry` | Waitlisted ticket buyers were offered held seats. |
| `feriae/waitlist/email` | filter | `array $email`, `string $type`, `WaitlistEntry $entry` | A waitlist email. `$type` is `joined`, `manage`, `promoted`, or `offered`. Return an empty array to skip it. |

## Tickets

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/tickets/order_completed` | action | `Order $order` | Fires once when an order is paid (or free) and its tickets are valid. |
| `feriae/tickets/order_unpaid` | action | `Order $order` | A pay-at-the-door order: tickets are valid now, payment comes later. |
| `feriae/tickets/order_released` | action | `Order $order`, `string $status` | A pending order released its seats. `$status` is `expired`, `failed`, or `cancelled`. |
| `feriae/tickets/order_refunded` | action | `Order $order` | An order was refunded, from the admin or from the provider's dashboard via webhook. |
| `feriae/tickets/oversold` | action | `Order $order` | A late payment completed an order whose seats had been resold. |
| `feriae/tickets/email` | filter | `array $email`, `Order $order` | The order confirmation email. Return an empty array to skip it. |
| `feriae/tickets/gateways` | filter | `Gateway[] $gateways` | Payment gateways. Each implements `Feriae\Modules\Tickets\Gateway`. |
| `feriae/tickets/payment_start_failed` | action | `Order $order`, `string $message` | The payment provider refused to start a payment. Buyers see a general message; `$message` is the provider's own, also kept in the order's `payment_error` meta. |
| `feriae/checkout/max_held_seats` | filter | `int $limit`, `int $event_id` | Unpaid tickets (pay at the door, or mid-payment) one connection or email address can hold for an event within a day. Default 20, never below the largest per-order maximum. |

```php
add_action( 'feriae/tickets/order_completed', function ( $order ) {
	// $order->id, $order->email, $order->total_minor, $order->currency ...
} );
```

## Calendar import

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `feriae/feeds/synced` | action | `Feriae\Modules\Feeds\Feed $feed`, `array $result` | A calendar feed finished syncing. `$result` is the sync report. |
| `feriae/feeds/host_address` | filter | `string\|null $address`, `string $host` | The IP address to connect to for a feed's host, instead of looking it up in DNS. It must still be a public address. Mostly for tests, or for hosts without DNS lookups from PHP. |
