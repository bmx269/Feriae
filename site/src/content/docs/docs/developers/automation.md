---
title: Automation and AI assistants
description: List, create, and cancel events from scripts, automation tools, and AI assistants with Feriae's abilities and REST API.
sidebar:
  order: 8
---

Scripts, automation tools, and AI assistants can list, create, and cancel events through WordPress's own APIs. There's no separate service and nothing to switch on. This guide shows how to connect, with examples you can run.

Feriae offers two ways in:

| Use | When |
| --- | --- |
| [Abilities](/Feriae/docs/developers/abilities-and-bindings/#abilities-api) at `/wp-json/wp-abilities/v1` | You want a small set of actions that describe themselves: what they take, what they return, and whether they change anything. Made for assistants and no-code tools. |
| [REST routes](/Feriae/docs/developers/rest-api/) at `/wp-json/feriae/v1` | You're writing an app or integration that needs attendees, orders, check-in, or filtered lists of dates. |

The input checks and response schemas on this page are newer than version 0.2.2. The [changelog](https://github.com/bmx269/Feriae/blob/main/CHANGELOG.md) says which release has them.

## Sign in

Anyone can list published events. Everything else needs a WordPress user:

1. Make a user for the tool, with the lowest role that does the job. An Author can create events and change their own. An Editor can change everyone's.
2. On that user's profile, under **Application Passwords**, add one named after the tool.
3. Send the user name and that password with each request, over HTTPS.

To cut the tool off, revoke the password on the same screen.

## What a tool can do

| Ability | Changes | Who |
| --- | --- | --- |
| `feriae/list-events` | Nothing | Anyone |
| `feriae/create-event` | Adds an event, as a draft unless you ask for `publish` | Users who can create events |
| `feriae/set-event-status` | Cancels, postpones, or reinstates an event or one of its dates. Bookings close while it's off. | Users who can edit the event |
| `feriae/list-calendar-feeds` | Nothing | Administrators, with the Calendar import module on |
| `feriae/sync-calendar-feed` | Updates imported events, and unpublishes ones the calendar no longer has | Administrators, with the Calendar import module on |

Each ability is labelled as read-only or not, and as destructive or not, so a careful assistant knows when to ask you first. Feed syncs are labelled destructive.

## List events

With no input you get the next 20 events. Add `end` on its own to list from today to that day:

```bash
curl -g 'https://example.org/wp-json/wp-abilities/v1/abilities/feriae/list-events/run?input[end]=2030-12-31&input[limit]=5'
```

## Create an event

Times are local to the event's timezone. This saves a draft for someone to check:

```bash
curl -u 'calendar-bot:APPLICATION PASSWORD' \
  -H 'Content-Type: application/json' \
  -d '{"input":{"title":"Board meeting","start":"2030-11-03 19:00","end":"2030-11-03 21:00","timezone":"America/Vancouver"}}' \
  'https://example.org/wp-json/wp-abilities/v1/abilities/feriae/create-event/run'
```

The reply has the event's `id`, `edit_url`, and `link`.

## Cancel an event

```bash
curl -u 'calendar-bot:APPLICATION PASSWORD' \
  -H 'Content-Type: application/json' \
  -d '{"input":{"event_id":57,"status":"cancelled","reason":"Snow day."}}' \
  'https://example.org/wp-json/wp-abilities/v1/abilities/feriae/set-event-status/run'
```

Add `"date":"2030-11-03"` to cancel one date of a repeating event.

## When the input is wrong

Assistants sometimes guess at dates. Feriae refuses input it can't use, and creates nothing, so a tool never reports success for an event with the wrong end time:

| Code | Status | Meaning |
| --- | --- | --- |
| `feriae_invalid_date` | 400 | A listing date isn't a real day in the form `2030-11-03` |
| `feriae_invalid_start` | 400 | The start can't be read |
| `feriae_invalid_end` | 400 | The end can't be read, or is before the start |
| `feriae_invalid_timezone` | 400 | The timezone isn't an IANA name such as `America/Vancouver` |
| `feriae_not_event` | 404 | The ID isn't an event |

## Read the schemas

Each ability publishes the schema of its input and output. Signed in, list them:

```bash
curl -u 'calendar-bot:APPLICATION PASSWORD' \
  'https://example.org/wp-json/wp-abilities/v1/abilities?category=feriae'
```

Every `feriae/v1` REST route describes its replies too. Send `OPTIONS` to read the schema, for example to generate types for a client:

```bash
curl -X OPTIONS 'https://example.org/wp-json/feriae/v1/occurrences'
```

## Connect an assistant over MCP

Assistants that use the Model Context Protocol (MCP) need a bridge. WordPress's [MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin is one. It isn't part of Feriae, and it shows an assistant only the abilities you choose. This opts in listing and creating events:

```php
add_filter( 'wp_register_ability_args', function ( array $args, string $name ): array {
	if ( in_array( $name, array( 'feriae/list-events', 'feriae/create-event' ), true ) ) {
		$args['meta']['mcp']['public'] = true;
	}
	return $args;
}, 10, 2 );
```

Put it in a small plugin or a must-use plugin, then follow the adapter's guide to connect your assistant. It acts as the user you sign it in with, and that user's permissions apply.
