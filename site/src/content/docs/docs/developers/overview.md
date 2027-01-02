---
title: Developer overview
description: How Feriae is put together, in brief, and where to start when extending it.
sidebar:
  order: 1
---

Feriae is one plugin: a core calendar plus optional modules. Everything it does is built on public hooks and APIs that add-ons can use too. This page is the short version. The full design, with the data model, schema versions, and module internals, is in [docs/ARCHITECTURE.md](https://github.com/bmx269/Feriae/blob/main/docs/ARCHITECTURE.md) on GitHub.

| Item | Value |
| --- | --- |
| PHP namespace | `Feriae\` (PSR-4, in `inc/`) |
| Hook prefix | `feriae/` |
| Option prefix | `feriae_` |
| Post type, taxonomy, meta prefixes | `feriae_`, `feriae_`, `_feriae_` |
| Occurrences table | `{$wpdb->prefix}feriae_occurrences` |
| Minimum versions | WordPress 7.1, PHP 8.2 |

## Events on any post type

A site can keep events in the dedicated `feriae_event` post type, in any existing public, REST-enabled post types, or both. A post in an enabled type is an event only once it has a start date (`_feriae_start`). Enabling a type changes nothing about existing posts. `Settings::event_post_types()`, filtered by `feriae/event_post_types` and exposed as `feriae_event_post_types()`, is the single source of truth.

Venues (`feriae_venue`), organizers (`feriae_organizer`), and event categories (`feriae_event_category`) are shared by every event type. Event fields are registered with `register_post_meta()` and `show_in_rest`, so the editor, REST clients, and your code all read and write the same meta.

## The occurrences table

Post meta describes an event. The `feriae_occurrences` table describes when it happens: one row per date, with local and UTC start and end, the timezone, and copies of the post type, status, and display flags. Every listing reads this table through an index and never runs a `meta_query` or joins `wp_posts` (except for keyword search).

The table is derived, never canonical. `Occurrences\Sync` regenerates an event's rows after it is saved, deferred and de-duplicated per request, and `wp feriae rebuild` rebuilds the whole table from posts and meta. Rows are matched by `sequence`, so a moved date keeps its occurrence ID. Repeating events are a generator: the recurrence module hooks `feriae/occurrences/generate` and returns one row per date.

`Repository::prime()` loads posts, meta, terms, venues, and organizers for a page of results in a fixed number of queries, so rendering N events costs the same as rendering one. Rendered calendar HTML is cached under a last-changed key that any relevant edit bumps. The [performance page](/Feriae/performance/) has the measurements.

## Modules

Recurrence, series, RSVP, tickets, iCal export, and calendar import are modules. Site owners switch them on under **Events → Settings → Modules**, and a disabled module registers no hooks at all. Add-ons register their own modules through the `feriae/modules` filter. See [Modules](/Feriae/docs/developers/modules/).

## Extension points

- [PHP API](/Feriae/docs/developers/php-api/): `feriae_get_upcoming()`, `feriae_format_range()`, and the other functions in `inc/functions.php`, which are a stable contract.
- [Hooks](/Feriae/docs/developers/hooks/): every `feriae/` action and filter.
- [REST API](/Feriae/docs/developers/rest-api/): the `feriae/v1` routes, each with a schema of its replies, plus core `/wp/v2/` routes for events, venues, organizers, and categories.
- [Abilities and bindings](/Feriae/docs/developers/abilities-and-bindings/): Abilities API abilities, the `feriae/event` Block Bindings source, and editor SlotFills.
- [Automation and AI assistants](/Feriae/docs/developers/automation/): connect scripts, tools, and assistants, with examples to run.
- [WP-CLI](/Feriae/docs/developers/wp-cli/): `wp feriae` commands.
- [Contributing](/Feriae/docs/developers/contributing/): local setup, tests, and CI.

## Directory layout

```
feriae.php     Bootstrap: constants, autoloader, activation hooks
inc/
  functions.php  Public PHP API
  Plugin.php     Wires services on plugins_loaded
  Content/       Post types, taxonomies, registered meta, Event model
  Occurrences/   Generator, Sync, Repository, Occurrence
  Rest/          /feriae/v1/occurrences, response schemas for every route
  Integrations/  Abilities API, Block Bindings
  Attendance/    Attendees, orders, waitlists, check-in, privacy
  Import/        Redirects for imported events' old URLs; other plugins' events, for the wizard
  Modules/       Module contract, registry, bundled modules
  Cli/           wp feriae commands
src/             Admin app, editor panels, blocks
templates/       Block templates and classic-theme fallbacks
```
