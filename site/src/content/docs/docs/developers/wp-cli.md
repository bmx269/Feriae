---
title: WP-CLI
description: Every wp feriae command and its options.
sidebar:
  order: 7
---

Feriae registers one WP-CLI command, `wp feriae`, with these subcommands. Run `wp help feriae <subcommand>` for the same reference on the command line.

| Subcommand | Purpose |
| --- | --- |
| `rebuild` | Rebuild the occurrences table |
| `stats` | Show table size and query plans |
| `generate` | Create sample events for load testing |
| `import-tec` | Import from The Events Calendar and Event Tickets (Feriae Migrate) |
| `import-ee` | Import from Event Espresso (Feriae Migrate) |
| `import-ics` | Import an iCal file once |
| `sync-feeds` | Sync calendar feeds now |

## wp feriae rebuild

Rebuilds the occurrences table from event posts and meta, in batches. Run it after a bulk import done with syncing suspended, or to repair the table. The table is derived from post meta, so rebuilding never loses data.

| Option | Default | Meaning |
| --- | --- | --- |
| `--batch=<size>` | `500` | Events per batch |

```bash
wp feriae rebuild --batch=1000
```

It prints progress as `done / total` and finishes with the number of events and the time taken.

## wp feriae stats

Prints the number of occurrence rows, how many are published, and the longest occurrence in days. Then it prints `EXPLAIN` plans for the two hot listing queries, upcoming and month, so you can confirm they use the table's indexes on your database.

```bash
wp feriae stats
```

## wp feriae generate

Creates sample events for load testing. Don't run it on a production site.

| Option | Default | Meaning |
| --- | --- | --- |
| `--count=<n>` | `5000` | Number of events |
| `--days=<n>` | `1460` | Spread events over this many days, centred on today |

```bash
wp feriae generate --count=5000
```

Events go into the `feriae_event` post type with a random existing category. Syncing is suspended while they are inserted, and the occurrences table is rebuilt at the end.

## wp feriae import-tec

Added by [Feriae Migrate](/Feriae/migrate/), the paid migration add-on. Imports The Events Calendar (and Pro) and Event Tickets (and Plus). Events, venues, organizers, series, and event categories are converted in place, keeping their IDs and URLs. Tickets, orders, and attendees are copied with their check-in codes and answers. TEC's own data is left in place. Back up the database first. See [The Events Calendar](/Feriae/docs/migrate/the-events-calendar/) for what converts.

| Option | Meaning |
| --- | --- |
| `--preview` | Show what would be imported and change nothing |
| `--verify` | Compare TEC's data with what Feriae has now |
| `--rollback` | Undo the conversion, remove imported rows, and turn back on the plugins an import turned off |
| `--deactivate` | After importing, turn off The Events Calendar, Event Tickets, and their add-ons |
| `--yes` | Don't ask for confirmation |

```bash
wp feriae import-tec --preview
wp feriae import-tec --deactivate
wp feriae import-tec --verify
wp feriae import-tec --rollback
```

The import prints each step as it runs, then the report as YAML. `--preview` and `--verify` also print YAML.

## wp feriae import-ee

Added by Feriae Migrate. Imports Event Espresso. Events, venues, and event categories are converted in place, keeping their IDs and URLs, with dates moved from UTC to local time. Tickets, transactions (as orders), registrations (as attendees) with their answers, and wait-listed registrations are copied. Event Espresso's own data is left in place. Back up the database first. See [Event Espresso](/Feriae/docs/migrate/event-espresso/).

| Option | Meaning |
| --- | --- |
| `--preview` | Show what would be imported and change nothing |
| `--verify` | Compare Event Espresso's data with what Feriae has now |
| `--rollback` | Undo the conversion, remove imported rows, and turn back on the plugins an import turned off |
| `--deactivate` | After importing, turn off Event Espresso and its add-ons |
| `--yes` | Don't ask for confirmation |

```bash
wp feriae import-ee --preview
wp feriae import-ee --deactivate
```

Both import commands run the same preview, import, check, and undo as **Events → Import events**.

## wp feriae import-ics

Imports an iCal (`.ics`) file once. Events are matched by `UID`, so importing the same file again updates them rather than adding copies. Past and private events are skipped. Needs the calendar import module (`feeds`) on. The file must be 5 MB or smaller.

| Argument or option | Default | Meaning |
| --- | --- | --- |
| `<file>` | | Path to the `.ics` file |
| `--category=<id>` | | Event category ID to put every event in |
| `--status=<status>` | `publish` | Status of new events: `publish` or `draft` |
| `--post-type=<type>` | | Event post type for new events |
| `--author=<id>` | the `--user` WP-CLI runs as | Author of new events |

```bash
wp feriae import-ics calendar.ics --category=12 --status=draft
```

## wp feriae sync-feeds

Syncs calendar feeds now: all of them, or the ones whose IDs you give. Needs the calendar import module on.

| Argument | Meaning |
| --- | --- |
| `[<id>...]` | Feed IDs. Default: every feed |

```bash
wp feriae sync-feeds
wp feriae sync-feeds 42
```

It prints one line per feed with its result, and exits with an error if any feed failed.
