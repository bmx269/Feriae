---
title: Event Espresso
description: Move a site from Event Espresso 4 or 5 to Feriae, then check the result or undo it.
sidebar:
  order: 2
---

:::note[Feriae Migrate]
Moving a site needs **Feriae Migrate**, a paid add-on that funds Feriae's development. Feriae itself, with every events feature, stays free. [About Feriae Migrate](/Feriae/migrate/).
:::

Feriae converts an Event Espresso (EE) 4 or 5 site in place, the same way it converts [The Events Calendar](/Feriae/docs/migrate/the-events-calendar/). It reads what the site has from EE's tables, so it works whether or not EE is still active.

Back up the database before you start. The import can be undone, but a backup is the only full guarantee.

## What converts

Events and venues change post type in place. They keep their post IDs, content, and featured images. EE's event categories move to Feriae's category taxonomy. A category whose slug already exists in Feriae (from an earlier import, say) is not duplicated: EE's events join the existing one.

EE's post statuses map to Feriae like this:

- Sold-out events are published. Their tickets show as sold out.
- Cancelled and postponed events are published with that [event status](/Feriae/docs/events/status/).

Dates need the most care. EE stores times in UTC; Feriae stores wall-clock times in the event's timezone. Each date is converted to local time in EE's per-event timezone, or the site's timezone when the event has none. An event's first EE date becomes its date. Further dates become extra dates of the same event, and each takes the first date's length.

Each event also gets its venue (from EE's event meta, its first date, or EE's older event-venue table) and its external registration URL when it has one. Venues get their address, city, state or province, postal code, country, phone, and website.

From EE's registration system:

- Tickets become ticket types with their name, description, price, capacity, maximum per order, and sale window. The price is EE's final pre-tax ticket price. Capacity is the smaller of the ticket quantity and the date's registration limit.
- Questions in the event's question groups become attendee questions on each ticket type. EE's built-in name, email, and address questions are not copied as questions; name and email come with each attendee. When EE asked for every registrant's personal details, each ticket asks for each person's name and email.
- Transactions become orders with their status, total, and line items at the price paid.
- Registrations become attendees, one per seat, with their name, email, registration code (as the check-in code), and answers. Approved registrations are "going", pending payment and not-yet-approved ones are "pending", and cancelled and declined ones are "cancelled".
- Wait-listed registrations become [waitlist](/Feriae/docs/registration/waitlists/) entries. Entries for an event that has already ended are marked expired.
- Deleted tickets that sold seats become archived ticket types, so their attendees are kept.

The import turns on the iCal and recurrence modules, plus RSVP and tickets when the site has tickets or registrations. It copies EE's currency code into Feriae's settings and updates menu items that point at events, venues, or categories.

## Links

Post IDs and slugs stay the same. If a slug is already taken by another Feriae post, the event or venue gets a unique slug, and its old slug is kept. Each converted post records its old address, and a visit to that address that would otherwise be a 404 is redirected to the new one with a 301. Links and search results keep working.

## Run the import

When the site has EE events, an admin notice links to **Events → Import events**. The setup wizard detects EE too. The screen needs the `manage_options` capability. It shows a preview, then runs the import, and by default turns off Event Espresso and its add-ons afterwards.

From WP-CLI:

```bash
wp feriae import-ee --preview      # show what would be imported, change nothing
wp feriae import-ee --deactivate   # import, then turn off EE and its add-ons
```

Add `--yes` to skip the confirmation. The preview counts events, venues, categories, events with several dates, tickets, transactions, registrations, wait-listed registrations, and incomplete checkouts. Every step can run again: posts are matched by ID and table rows through an import map.

## Check the result

Each import ends with a check. Run it again with **Check the import** on the screen or:

```bash
wp feriae import-ee --verify
```

It reports converted and remaining posts for events and venues, compares EE's registrations with imported attendees, counts imported orders and ticket types, and checks that every EE date of a published event exists in Feriae, listing up to 10 that don't.

## Undo

**Undo import** on the screen, or:

```bash
wp feriae import-ee --rollback
```

This switches events, venues, and categories back to EE's types, restores the post statuses and slugs the import changed, removes Feriae's fields from those posts and categories, deletes the tickets, orders, attendees, and waitlist entries it added, points menu items back, and restores Feriae's settings and saved question sets from before the first import. It turns the plugins it turned off back on, if you can activate plugins. The import never changes EE's own `esp_` tables, so EE works again afterwards.

## What is not carried over

The import report lists these:

- taxes, discounts, and surcharges. Ticket prices are EE's final pre-tax prices.
- payment records and gateway details. Orders keep their totals and status.
- EE's registration approval workflow, ticket visibility, and minimum quantities.
- incomplete checkouts, which are skipped.
- events with no dates in EE. They are converted but don't appear on the calendar, and the report lists their IDs.

Check-in times are not imported from EE; imported attendees start as not checked in.
