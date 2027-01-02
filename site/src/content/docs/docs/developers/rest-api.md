---
title: REST API
description: Feriae's feriae/v1 routes, their parameters, and who can call them.
sidebar:
  order: 6
---

Feriae registers its own routes under the `feriae/v1` namespace (so `/wp-json/feriae/v1/...`) and exposes its content types and meta through core's `/wp/v2/` routes. Authentication is WordPress's own: cookie auth with a `wp_rest` nonce from the admin and editor, or application passwords from outside. Some routes are listed under the module that registers them, and they exist only while that module is on.

Every route publishes a JSON Schema of what it returns. Send an `OPTIONS` request and read `schema` in the reply. Where a route returns a list, the schema describes one item. Where its methods return different things, the shapes are listed under `anyOf`. Add-ons can add fields to occurrences and popups, so ignore fields you don't know.

```bash
curl -X OPTIONS 'https://example.org/wp-json/feriae/v1/occurrences'
```

For creating and cancelling events from a script or an assistant, the [abilities](/Feriae/docs/developers/automation/) are simpler.

## Core content routes

Events, venues, organizers, and categories are ordinary post types and a taxonomy with `show_in_rest`, so they use core's routes and permissions:

| Route | Content |
| --- | --- |
| `/wp/v2/events` | The `feriae_event` post type |
| `/wp/v2/venues` | Venues |
| `/wp/v2/organizers` | Organizers |
| `/wp/v2/event-categories` | Event categories |
| `/wp/v2/feriae-series` | Series (series module) |

Event fields such as `_feriae_start`, `_feriae_end`, `_feriae_timezone`, and `_feriae_venue_id` are registered meta, read and written through the `meta` property. Events on other enabled post types (posts, pages) carry the same meta on those types' routes. RSVP and ticket settings (`_feriae_rsvp`, `_feriae_tickets`) are included only for users who can edit the event: they hold capacities, which would give away a hidden "going" count. Visitors get the public numbers from the RSVP summary route.

## Occurrences

### GET /feriae/v1/occurrences

Public. Returns published dates only. Without `start`, it returns upcoming dates, soonest first.

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `start` | date (`Y-m-d`) | | Dates overlapping `start` to `end` |
| `end` | date (`Y-m-d`) | `start` | Inclusive |
| `past` | boolean | `false` | Past dates, newest first |
| `categories` | integer[] | `[]` | Category IDs |
| `venue` | integer | `0` | Venue ID |
| `series` | integer | `0` | Series ID (series module) |
| `event` | integer | `0` | One event |
| `search` | string | `''` | Keyword search |
| `post_type` | string[] | `[]` | Limited to event-enabled types |
| `per_page` | integer | `20` | 1 to 100 |
| `page` | integer | `1` | |

The response sets `X-WP-Total` and `X-WP-TotalPages`. Each item has `id`, `event_id`, `post_type`, `title`, `link`, `excerpt`, `start`, `end` (ISO 8601 in the event's timezone), `start_utc`, `end_utc`, `timezone`, `all_day`, `status`, `status_reason`, `cost`, `image`, `venue` (`id`, `title`, `address`, `link`, or `null`), and `categories`. Filter an item with `feriae/rest/occurrence`.

```bash
curl 'https://example.org/wp-json/feriae/v1/occurrences?start=2026-12-01&end=2026-12-31&categories[]=12'
```

### GET /feriae/v1/popup/{event}/{sequence}

The data behind one date's summary popup. Allowed when the event is publicly viewable or the user can read it. Public responses are cached for 300 seconds.

## Recurrence module

| Route | Who | Purpose |
| --- | --- | --- |
| `POST /feriae/v1/recurrence/preview` | `edit_posts` | Expands a rule without saving: `start` (required, `Y-m-d H:i:s`), `end`, `timezone`, `all_day`, `rrule`, `rdates`, `exdates`, `limit` (default 10). Returns `rrule`, `description`, `finite`, `dates`, and `more`. An unsupported rule returns 400. |
| `POST /feriae/v1/events/{id}/occurrences/{occurrence}/skip` | `edit_post` on the event | Skips one date. |
| `POST /feriae/v1/events/{id}/occurrences/{occurrence}/detach` | `edit_post` on the event, and the event type's `create_posts` | Makes one date its own event. |
| `POST /feriae/v1/events/{id}/occurrences/{occurrence}/split` | `edit_post` on the event, and the event type's `create_posts` | Starts a new event that carries the rule from that date on. |

`{occurrence}` is an occurrence ID. Detach and split return the new event's `id`, `link`, and `edit_link`.

## RSVP module

| Route | Who | Purpose |
| --- | --- | --- |
| `GET /feriae/v1/events/{id}/rsvp` | public | RSVP summary for a date (`sequence`). |
| `POST /feriae/v1/events/{id}/rsvp` | public | Responds: `name`, `email`, `status` (`going`, `not_going`, `waitlist`), `quantity`, `sequence`, `attendees`, and `token` with `cancel` to change or cancel. |
| `GET /feriae/v1/attendees` | see below | Attendees: `event`, `status`, `search`, `checked_in`, `sequence` (needs `event`), `page`, `per_page` (up to 200, default 50), `orderby`, `order`. Includes each person's `answers` and `pass_url`. |
| `GET /feriae/v1/attendees/dates` | see below | The dates of `event` that have attendees. |
| `POST`, `PUT`, `PATCH /feriae/v1/attendees/{id}` | `edit_post` on the attendee's event | Sets `checked_in` or `status` (`going`, `cancelled`), under the booking rules: only `going` people can be checked in (a second check-in keeps the first time); someone checked in is cancelled only with `checked_in: false` in the same request; only RSVPs can be set back to `going` (if there's room); tickets waiting for payment or refunded don't change here. A refused change answers `409` (`feriae_invalid_transition`, `feriae_checked_in`, `feriae_not_going`, `feriae_full`, or `feriae_changed`). Cancelling someone ends their response's private change link. |

`sequence` picks one date of a repeating event; 0 is the event's own date. An RSVP that can't be taken returns 409 when full, 403 when closed, 422 when invalid, and 429 when rate-limited.

## Tickets module

| Route | Who | Purpose |
| --- | --- | --- |
| `POST /feriae/v1/events/{id}/orders` | public | Places an order: `name`, `email`, `sequence`, `tickets` (ticket type ID => quantity), `attendees` (per ticket type ID, a list of people with `name`, `email`, and `fields`), `gateway`, and `waitlist_token` to claim held seats. |
| `GET /feriae/v1/orders/return` | public | Where payment providers send the buyer back. A cancel releases the held tickets only for the browser that placed the order. |
| `POST /feriae/v1/gateways/{gateway}/webhook` | public | Provider webhooks. Each gateway verifies its provider's signature. PayPal webhooks without PayPal's signature headers or over 128 KB are refused, other event types are acknowledged without action, and signature checks are rate-limited per IP. A payment that can't be recorded returns an error so the provider retries. |
| `GET /feriae/v1/orders` | see below | Orders: `event`, `status`, `search`, `page`, `per_page` (up to 200). |
| `POST /feriae/v1/orders/{id}` | `edit_post` on the order's event | `action`: `mark_paid`, `refund`, or `cancel`. |
| `GET`, `POST /feriae/v1/gateways` | `manage_options` | Reads or saves gateway settings. Secrets are masked. |

## Waitlists, questions, and check-in

These belong to core and serve both RSVP and tickets.

| Route | Who | Purpose |
| --- | --- | --- |
| `POST /feriae/v1/events/{id}/waitlist` | public | Joins a waitlist: `ticket_type_id` (required), `name`, `email`, `quantity`. An address already on the list gets the same reply as a new join (the place in line is only emailed). Refused with `403` (`closed`) once booking has closed. |
| `POST /feriae/v1/waitlist/leave` | public | Leaves with the private `token`. |
| `GET /feriae/v1/waitlist` | see below | Waitlist entries: `event`, `status`, `search`, `page`, `per_page`, with `answers`. |
| `POST /feriae/v1/waitlist/{id}` | `edit_post` on the entry's event | `action`: `remove`. |
| `GET`, `POST /feriae/v1/field-sets` | `edit_posts` | Saved question sets. `POST` takes `name` and `fields`. |
| `DELETE /feriae/v1/field-sets/{index}` | `edit_posts` | Deletes a saved set. |
| `GET /feriae/v1/check-in` | `edit_posts` | Looks someone up by `code` (the code or a scanned check-in link). |
| `POST /feriae/v1/check-in` | `edit_posts` | Checks someone in by `code`, or undoes it with `undo`. |

Check-in also needs `edit_post` on the attendee's event; otherwise the answer is the same 404 as a wrong code.

## Calendar import module

All need `manage_options`.

| Route | Purpose |
| --- | --- |
| `GET /feriae/v1/feeds` | Lists feeds. Addresses are masked. |
| `POST /feriae/v1/feeds` | Adds a feed: `url` (required), `name`, `category`, `post_status`, `frequency`, `post_type`, `sync` (default `true`). |
| `POST`, `PUT`, `PATCH /feriae/v1/feeds/{id}` | Updates a feed. Leave `url` out to keep the address. |
| `DELETE /feriae/v1/feeds/{id}` | Removes a feed. `events`: `keep` (default) or `trash`. |
| `POST /feriae/v1/feeds/{id}/sync` | Syncs a feed now. |
| `POST /feriae/v1/feeds/import` | Imports `ics` text once (up to 5 MB), with `category`, `post_status`, and `post_type`. |

## Admin routes

| Route | Who | Purpose |
| --- | --- | --- |
| `POST /feriae/v1/appearance/preview` | `manage_options` | Renders the calendar with unsaved `appearance` and `settings` for the live preview. |

## Permissions on list routes

`GET /attendees`, `/attendees/dates`, `/orders`, and `/waitlist` need `edit_post` on the event when `event` is given. Without `event`, they need the capability from the `feriae/attendees/capability` filter (`edit_others_posts` by default), and also the right to edit others', published, and private events of every event post type.

## Public form routes

The public RSVP, order, and waitlist REST routes don't need a nonce, so they work on cached pages. (The no-JavaScript versions of the forms, which post to `admin-post.php`, carry one in a `feriae_nonce` field and send the visitor back to submit again when it has expired.) The REST routes are protected by a honeypot field (`website`, which must be empty), a signed timestamp (`ts`, which rejects submissions made in under 2 seconds or more than two weeks after the form was rendered), and a per-IP rate limit on hashed IPs. Send `website` and `ts` from the rendered form when you post to them from your own front end. An order posted with a timestamp that is too old gets a 422 with `code` `stale` and a fresh `ts` to resubmit with.

The rate limit counts IPv4 addresses one by one and IPv6 addresses per /64 network. A request with no usable address shares one limit with all others like it. Behind a reverse proxy or CDN every visitor arrives from the proxy's address and shares its limit, so use the [`feriae/client_ip`](/Feriae/docs/developers/hooks/) filter to return the real client address. Site Health warns when a site looks like it needs this.

Two more limits also answer `429`. Forms that email an unconfirmed address share an hourly mail budget (`feriae/public_mail_per_hour`, default 200); past it, the `code` is `mail_busy`. One connection or email address can hold a limited number of unpaid tickets per event a day (`feriae/checkout/max_held_seats`, default 20); past it, an order's `code` is `held_limit`.
