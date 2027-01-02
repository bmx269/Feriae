---
title: Abilities and bindings
description: The Abilities API abilities Feriae registers, its Block Bindings source, and the editor SlotFills add-ons can fill.
sidebar:
  order: 7
---

Feriae plugs into three WordPress extension systems: the Abilities API, for AI assistants and automation tools; Block Bindings, so core blocks can show event data; and SlotFill, so add-ons can put their own controls in Feriae's editor panels.

## Abilities API

Feriae registers an ability category, `feriae` (labelled "Events"), and these abilities. Each has a JSON Schema for its input and output, checks permissions itself, and is exposed over REST at `/wp-json/wp-abilities/v1` (`show_in_rest` is on).

| Ability | Permission | What it does |
| --- | --- | --- |
| `feriae/list-events` | anyone | Lists published events. Without dates, returns upcoming events soonest first. Read-only. |
| `feriae/create-event` | `edit_posts` on the event post type | Creates an event, as a draft unless `status` is `publish` and the user can publish. |
| `feriae/set-event-status` | `edit_post` on the event | Marks an event, or one date of a repeating event, as cancelled, postponed, or scheduled again, with an optional note. |
| `feriae/list-calendar-feeds` | `manage_options` | Lists the iCal feeds events are imported from, with each one's last sync. Calendar import module. Read-only. |
| `feriae/sync-calendar-feed` | `manage_options` | Syncs one feed now. Calendar import module. Marked as destructive, because a sync can overwrite and unpublish events. |

For how to sign in, and requests to copy, see [Automation and AI assistants](/Feriae/docs/developers/automation/).

### Inputs

`feriae/list-events` takes `start` and `end` (dates, `Y-m-d`), `past` (boolean, newest first), `search`, `categories` (term IDs), and `limit` (1 to 100, default 20). Every input is optional. `start` without `end` lists that one day, and `end` without `start` lists from today. It returns the same items as `GET /feriae/v1/occurrences`, filtered by `feriae/rest/occurrence`.

`feriae/create-event` requires `title` and `start` (local time, `Y-m-d H:i`, in the event timezone). It also takes `content`, `end`, `all_day`, `timezone` (IANA name, default the site's), `venue_id`, `post_type` (one of the event-enabled types), and `status` (`draft` or `publish`). It returns `id`, `edit_url`, and `link`. An end before the start, or a date or timezone it can't read, is an error, and no event is created.

`feriae/set-event-status` requires `event_id` and `status` (`scheduled`, `cancelled`, or `postponed`). It takes an optional `reason` of up to 500 characters and a `date` (`Y-m-d`) to change one date of a repeating event. It returns `event_id`, `status`, `date`, and `link`.

`feriae/sync-calendar-feed` requires `id` and returns `ok` and `message`.

From PHP, run an ability through core's API:

```php
$ability = wp_get_ability( 'feriae/list-events' );
$events  = $ability ? $ability->execute( array( 'start' => '2026-12-01', 'end' => '2026-12-31', 'limit' => 50 ) ) : array();
```

## Block Bindings

The `feriae/event` binding source lets core blocks show fields of the current event, so a theme can design event templates from core blocks instead of fixed plugin markup. It reads `postId` and `postType` from block context, so it works in single templates and inside a Query Loop. Pick the field with the `key` argument:

| Key | Value |
| --- | --- |
| `date` | Date and time range, formatted like `feriae_format_range()` |
| `start_date`, `start_time` | Start date; start time (empty for all-day events) |
| `end_date`, `end_time` | End date; end time (empty for all-day events) |
| `venue` | Venue name |
| `venue_address` | Venue address |
| `venue_url` | Link to the venue's page |
| `cost` | Cost |
| `website` | Event website |

```html
<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"feriae/event","args":{"key":"date"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:button {"metadata":{"bindings":{"url":{"source":"feriae/event","args":{"key":"website"}}}}} -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Event website</a></div>
<!-- /wp:button -->
```

Dates follow the date being viewed, so a dated link to one date of a repeating event shows that date. `venue_url` and `website` are returned as URLs for attributes; everything else is escaped text. A Paragraph or Heading bound to a field with no value (an event without a venue, say) renders nothing rather than an empty element.

In the editor, the source appears in the block's bindings UI with a label for each field. Values are read-only there, and outside an event (in a template) each field shows its name as a placeholder.

To add your own keys, filter `feriae/block_bindings/value`. The value is `null` for keys Feriae doesn't know:

```php
add_filter( 'feriae/block_bindings/value', function ( $value, array $args, $event ) {
	if ( 'zoom_url' === ( $args['key'] ?? '' ) ) {
		return (string) get_post_meta( $event->id(), '_acme_zoom_url', true );
	}
	return $value;
}, 10, 3 );
```

## Editor SlotFills

Feriae's editor panels each end with a slot. An add-on can fill it to add controls next to Feriae's own, in the block editor's sidebar and in the classic editor's **Event details** box:

| Slot | Panel | Fill props |
| --- | --- | --- |
| `FeriaeEventPanel` | Event | `{ meta, setMeta, postType }` |
| `FeriaeVenuePanel` | Venue | `{ meta, setMeta }` |
| `FeriaeOrganizerPanel` | Organizer | `{ meta, setMeta }` |

`meta` is the post's current meta. `setMeta( changes )` merges `changes` into it, and the post saves it through core REST with everything else.

```js
import { registerPlugin } from '@wordpress/plugins';
import { Fill, TextControl } from '@wordpress/components';

registerPlugin( 'acme-zoom', {
	scope: 'feriae', // Shows the fill in both editors.
	render: () => (
		<Fill name="FeriaeEventPanel">
			{ ( { meta, setMeta } ) => (
				<TextControl
					label="Zoom link"
					type="url"
					value={ meta._acme_zoom_url || '' }
					onChange={ ( value ) => setMeta( { _acme_zoom_url: value } ) }
				/>
			) }
		</Fill>
	),
} );
```

Two things on the PHP side make it work:

- Load the script on the `feriae/editor/enqueue` action. It fires wherever Feriae's panels load, with the editor (`'block'` or `'classic'`) and the post type, so the same script covers both editors. `enqueue_block_editor_assets` alone misses the classic editor.
- Register the meta key with the `feriae/meta_fields` filter, so REST saves it; see [Hooks](/Feriae/docs/developers/hooks/#content-and-settings).

```php
add_action( 'feriae/editor/enqueue', function ( string $editor, string $post_type ) {
	if ( in_array( $post_type, feriae_event_post_types(), true ) ) {
		wp_enqueue_script( 'acme-zoom-editor', plugins_url( 'editor.js', __FILE__ ), array( 'wp-plugins', 'wp-components', 'wp-element' ), '1.0', true );
	}
}, 10, 2 );
```

The [sample add-on](/Feriae/docs/developers/sample-plugin/) does all of this in a plugin you can copy.
