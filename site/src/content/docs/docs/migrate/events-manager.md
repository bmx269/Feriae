---
title: Events Manager
description: Move a site from Events Manager 6 or 7 to Feriae, then check the result or undo it.
sidebar:
  order: 3
---

:::note[Feriae Migrate]
Moving a site needs **Feriae Migrate**, a paid add-on that funds Feriae's development. Feriae itself, with every events feature, stays free. [About Feriae Migrate](/Feriae/migrate/).
:::

Feriae converts an Events Manager (EM) site in place, the same way it converts [The Events Calendar](/Feriae/docs/migrate/the-events-calendar/). It reads EM's own tables, so it works whether or not EM is still active.

Back up the database before you start. The import can be undone, but a backup is the only full guarantee.

## What converts

Events and locations change post type in place. They keep their post IDs, slugs, content, and featured images. EM's categories move to Feriae's category taxonomy with their colors, and its tags become WordPress tags, which Feriae events use. EM 7's organizers become Feriae organizers with their email, phone, and website.

Each event gets its start and end, timezone, and all-day setting from EM's events table, its venue, and its cancelled status. An event whose location is a plain link keeps the link as its website. EM's other online locations (meeting rooms, links shown only to people who booked) are not copied, so the link doesn't become public.

Locations get their address, city, state or region, postal code, country, and map position.

### Repeating events

EM has two kinds:

- **Recurring events** (EM 7) are one post, with their dates in EM's table. The dates that share the first date's time and length stay on the event. When Feriae's repeat rule gives exactly EM's dates, the event gets that rule, with the dates EM skipped as skipped dates; otherwise each date becomes an extra date. In Feriae every date of an event has the same time and length, so dates at another time become an event of their own: one for each time, or, for a single date, a changed date of the event, as **Edit this date only** makes one.
- **Repeating events** (EM 6, or EM 7 with repeating events turned on) have a post for every date. The template becomes a Feriae [series](/Feriae/docs/events/series/), and each date one of its events, so their addresses and bookings stay as they are.

### Tickets and bookings

- Tickets become ticket types with their name, description, price, capacity, maximum per order, and sale window. A turned-off ticket that has bookings becomes an archived ticket type, so its attendees are kept.
- Bookings become orders with their status and total, and one line per ticket at the price paid. Each seat becomes an attendee with the name and email of the person who booked. Approved bookings are "going", pending and awaiting-payment ones are "pending", and rejected and cancelled ones are "cancelled".
- A booking for one date of a recurring event uses that date's seats.
- Wait-listed bookings become [waitlist](/Feriae/docs/registration/waitlists/) entries.
- A booking's phone number and comment are kept on its order.

The import turns on the iCal and recurrence modules, plus series, RSVP, and tickets when the site has them, copies EM's currency into Feriae's settings, and updates menu items that point at events, locations, or categories.

## Links

Post IDs and slugs stay the same, and Feriae records each event's and location's old address. A visit to an old address such as `/events/storytime/` that would otherwise be a 404 is redirected to the new one with a 301. If a slug is already taken by another Feriae post, the event gets a unique slug, and its old address still redirects.

EM's own events and locations pages are WordPress pages, and the import leaves them alone. After the import, replace their content with Feriae's calendar block or remove them.

## Run the import

When the site has EM events, an admin notice links to **Events → Import events**, and the setup wizard finds them too. The screen needs the `manage_options` capability. It shows a preview, then runs the import, and by default turns off Events Manager and its add-ons afterwards.

From WP-CLI:

```bash
wp feriae migrate em --preview      # show what would be imported, change nothing
wp feriae migrate em --deactivate   # import, then turn off Events Manager and its add-ons
```

Add `--yes` to skip the confirmation. The preview counts events, locations, recurring events and their dates, repeating events, categories, tags, organizers, tickets, and bookings by what they will become. Every step can run again: posts are matched by ID and table rows through an import map.

## Check the result

Each import ends with a check. Run it again with **Check the import** on the screen or:

```bash
wp feriae migrate em --verify
```

It reports converted and remaining posts for each type, compares EM's seats, bookings, and wait-listed bookings with what was imported, and checks that every EM date of a published event exists in Feriae with the same start and end, listing up to 10 that don't.

## Undo

**Undo import** on the screen, or:

```bash
wp feriae migrate em --rollback
```

This switches events, locations, templates, and categories back to EM's types and removes everything the import added:

- Feriae's fields on those posts and categories;
- the events made for dates at another time, and the organizers;
- the tags it added, and the ones it created;
- the tickets, orders, attendees, and waitlist entries.

It points menu items back and restores Feriae's settings from before the first import. It turns the plugins it turned off back on, if you can activate plugins. The import never changes EM's own tables, so EM works again afterwards.

## What is not carried over

The import report lists these:

- booking forms and their custom fields. Names and emails come with each attendee.
- taxes and coupons. Orders keep their totals.
- payment records and gateway details.
- tickets for members only, required tickets, and minimum quantities. The report counts members-only tickets, which Feriae sells to everyone.
- time slots within a day. The event keeps its overall time, and the preview counts these events.
- bookings for events that were deleted.

EM has no check-ins, so imported attendees start as not checked in.
