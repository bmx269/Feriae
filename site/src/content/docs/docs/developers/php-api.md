---
title: PHP API
description: The public PHP functions in inc/functions.php, their signatures, and short examples.
sidebar:
  order: 2
---

The functions in `inc/functions.php` are Feriae's stable PHP contract: their signatures won't change in minor releases. Use them in themes and add-ons instead of instantiating internal classes. They are loaded with the plugin, so check `function_exists( 'feriae_get_upcoming' )` if your code can run without Feriae.

## Querying dates

### feriae_get_upcoming()

```php
function feriae_get_upcoming( int $limit = 10, array $args = array() ): array
```

Returns upcoming occurrences (`Feriae\Occurrences\Occurrence[]`), soonest first. An occurrence counts as upcoming until it ends. `$args` takes the same keys as `feriae_get_occurrences()` and overrides the defaults.

```php
foreach ( feriae_get_upcoming( 5, array( 'categories' => array( 12 ) ) ) as $occurrence ) {
	printf(
		'<a href="%s">%s</a>: %s',
		esc_url( feriae_occurrence_url( $occurrence ) ),
		esc_html( get_the_title( $occurrence->event_id ) ),
		esc_html( feriae_format_range( $occurrence ) )
	);
}
```

### feriae_get_occurrences()

```php
function feriae_get_occurrences( array $args = array() ): array
```

Queries the occurrences table. Returns `array{items: Occurrence[], total: int, pages: int}`. The arguments and their defaults (from `Repository::defaults()`):

| Argument | Default | Meaning |
| --- | --- | --- |
| `ends_after` | `null` | Still running at or after this UTC instant ("upcoming") |
| `ends_before` | `null` | Finished before this UTC instant ("past") |
| `starts_before` | `null` | Starting before this UTC instant |
| `local_from`, `local_to` | `null` | Overlaps this wall-clock range (`Y-m-d H:i:s`) |
| `categories` | `[]` | Term IDs; child categories are included |
| `venue` | `0` | Venue post ID |
| `series` | `0` | Series post ID (series module) |
| `weekdays` | `[]` | Local start weekdays, 0 (Sunday) to 6 |
| `terms` | `[]` | Taxonomy => term IDs. Any term within a taxonomy, every taxonomy |
| `event_ids` | `[]` | Limit to these events |
| `post_types` | `[]` | Defaults to every event-enabled post type |
| `search` | `''` | Keyword search |
| `include_protected` | `false` | Let `search`, `venue`, `venues`, and `free` match password-protected events (trusted callers only) |
| `include_hidden` | `false` | Include events flagged "hide from listings" |
| `order` | `'ASC'` | By start |
| `per_page` | `10` | `-1` for no limit |
| `page` | `1` | |
| `count` | `true` | Compute `total` and `pages`. Turn off when not paginating |
| `prime` | `true` | Batch-load posts, meta, terms, venues, and organizers |
| `prime_images` | `false` | Also batch-load featured images |

UTC instants use `Y-m-d H:i:s`. `Feriae\Occurrences\Repository::now()` returns the current one.

```php
use Feriae\Occurrences\Repository;

$past = feriae_get_occurrences(
	array(
		'ends_before' => Repository::now(),
		'order'       => 'DESC',
		'venue'       => 42,
		'per_page'    => 20,
		'page'        => 2,
	)
);
// $past['items'], $past['total'], $past['pages']
```

Every query passes through the `feriae/occurrences/query_args` filter.

## Formatting and links

### feriae_format_range()

```php
function feriae_format_range( Occurrence $occurrence ): string
```

A readable date range for one occurrence, such as `November 3, 2026, 7:00 pm – 9:00 pm`, in the site's date and time formats. Filter the result with `feriae/format_range`.

### feriae_occurrence_url()

```php
function feriae_occurrence_url( Occurrence $occurrence ): string
```

The link to one date. The first date of an event (sequence 0) uses the plain permalink, which stays canonical. Later dates of a repeating event add the date: `/event/{slug}/{Y-m-d}/` with pretty permalinks on the dedicated post type and the recurrence module on, otherwise `?feriae_occurrence={Y-m-d}`.

### feriae_calendar_url()

```php
function feriae_calendar_url(): string
```

The main calendar: the events archive when the `feriae_event` post type is registered, otherwise the calendar page chosen in setup, otherwise the home page.

## Events

### feriae_get_event() and feriae_is_event()

```php
function feriae_get_event( int|WP_Post|null $post = null ): ?Feriae\Content\Event
function feriae_is_event( int|WP_Post|null $post = null ): bool
```

`feriae_get_event()` returns an `Event` wrapper, or `null` when the post's type is not event-enabled or the post has no start date. With no argument it uses the current post.

```php
$event = feriae_get_event();
if ( $event ) {
	$venue = $event->venue();       // ?WP_Post
	$cost  = $event->cost();        // string
	$tz    = $event->timezone();    // DateTimeZone
	$next  = feriae()->occurrences()->requested( $event->id() ); // the date being viewed
}
```

## Attendees

### feriae_attendee_occurrence()

```php
function feriae_attendee_occurrence( Feriae\Attendance\Attendee $attendee ): ?Occurrence
```

The date an attendee (an RSVP or a ticket holder) is booked for. Each date of a repeating event has its own RSVP and ticket types, so this returns that date. For a series pass, or a booking whose date has left the schedule, it returns the event's next date, else its most recent one. It returns `null` when the event has no dates.

Attendees reach add-ons through hooks such as `feriae/rsvp/email`, whose `$people` argument lists them, the respondent first. The [sample add-on](/Feriae/docs/developers/sample-plugin/) uses it to send a meeting link only while that date is still ahead:

```php
$date = feriae_attendee_occurrence( $people[0] );
if ( $date && ! $date->has_ended() && ! $date->is_called_off() ) {
	// Add the link to the email.
}
```

## Occurrence objects

`Feriae\Occurrences\Occurrence` is a read-only value object for one row of the occurrences table:

| Property or method | Type |
| --- | --- |
| `id`, `event_id`, `sequence` | `int` |
| `start`, `end` | `DateTimeImmutable` in the event's timezone |
| `all_day` | `bool` |
| `event_status` | `scheduled`, `cancelled`, or `postponed` |
| `event()` | `?Event` |
| `is_multi_day()`, `is_called_off()`, `has_ended()` | `bool` |
| `start_utc()`, `end_utc()` | `DateTimeImmutable` in UTC |

## Site configuration

```php
function feriae(): Feriae\Plugin
function feriae_event_post_types(): array
function feriae_ticketed_post_types(): array
function feriae_is_module_enabled( string $id ): bool
```

- `feriae()` returns the plugin instance, with `settings()`, `occurrences()` (the repository), and `modules()` (the module registry).
- `feriae_event_post_types()` lists the post types that can hold events. Filter it with `feriae/event_post_types`.
- `feriae_ticketed_post_types()` lists the post types that can take RSVPs or sell tickets: the event types, plus `feriae_series` when the series module is on.
- `feriae_is_module_enabled()` takes a module ID such as `recurrence`, `series`, `rsvp`, `tickets`, `ical`, or `feeds`. Modules boot on `plugins_loaded` at priority 20, so call it after that.

```php
if ( feriae_is_module_enabled( 'tickets' ) ) {
	// Show a "Buy tickets" link.
}
```

## Bulk writes

When you insert many events at once, suspend occurrence syncing and rebuild afterwards:

```php
use Feriae\Occurrences\Sync;

Sync::instance()->suspend();
// wp_insert_post() calls with _feriae_start and _feriae_end in meta_input...
Sync::instance()->resume();
Sync::instance()->rebuild_all(); // batches of 500 by default
```
