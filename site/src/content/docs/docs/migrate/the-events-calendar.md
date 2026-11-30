---
title: The Events Calendar
description: Move a site from The Events Calendar, Pro, and Event Tickets to Feriae, then check the result or undo it.
sidebar:
  order: 1
---

:::note[Feriae Migrate]
Moving a site needs **Feriae Migrate**, a paid add-on that funds Feriae's development. Feriae itself, with every events feature, stays free. [About Feriae Migrate](/Feriae/migrate/).
:::

Feriae converts a site running The Events Calendar (TEC) in place. It works with or without Events Calendar Pro, with TEC 6 (which keeps dates in its own tables) and with older versions (which keep them in post meta), and with Event Tickets and Event Tickets Plus. The importer reads what the site has from its data, not from which plugins are active, so it still works after you turn TEC off.

Back up the database before you start. The import can be undone, but a backup is the only full guarantee.

## What converts

Events, venues, organizers, and Pro series change post type in place. They keep their post IDs, slugs, content, featured images, and meta written by other plugins. Event categories move to Feriae's category taxonomy, with their colors taken from TEC 6's category colors or the Category Colors add-on.

For each event, the importer writes Feriae's fields next to TEC's:

- start and end, timezone, all-day flag, venue, organizers, cost and currency symbol, website, featured, and "hide from upcoming"
- event status: TEC's cancelled or postponed status and its reason. Without one, a title that starts with "Cancelled", "Canceled", or "Postponed" sets the status. Titles are left as they are.
- the series an event belongs to (Pro)
- repeat rules: a TEC 6 recurrence becomes an iCal rule with extra and skipped dates. Before TEC 6, Pro stored each date as a child post; those dates become extra dates of the parent event.
- dates with their own times: in Feriae every date of a repeating event has the event's start time and length, and none comes before its first date. Pro allows both, for example a one-off date that runs all day. Each such date becomes its own event in the series, as **Edit this date only** makes one, and the series skips that day. Its tickets and attendees stay with the series.

Pro's additional fields come over too. Checkbox, radio, and dropdown fields become event attributes (lists such as Audiences, managed under **Events → Settings → Event content**; see [Venues, organizers, and categories](/Feriae/docs/getting-started/venues-organizers-categories/#event-attributes)) with their options as terms. Text fields become labelled rows in the event details.

From Event Tickets:

- Tickets Commerce tickets and RSVP tickets become ticket types, with their capacity, price, and sale window. Tickets on a series become series passes.
- Attendee questions from Event Tickets Plus come over per ticket, and saved fieldsets become saved question sets.
- Orders keep their status, totals, and line items. A paid order whose attendees were all removed is still imported, as a record on its event.
- Attendees keep their name, email, check-in code, check-in time, and answers. An RSVP of "not going" stays "not going".
- Waitlist subscribers who are still waiting join the waitlist of their event's first ticket type.
- Tickets that were unpublished or deleted but still have attendees become archived ticket types, so those attendees are kept.

The import also turns on the modules the data needs (iCal and recurrence, plus series, RSVP, and tickets when the site uses them), copies TEC's event slugs, list page size, default view, and currency into Feriae's settings, and updates menu items that point at events, venues, organizers, series, or categories.

## Links

Because post IDs and slugs don't change and the event URL bases are copied from TEC, event, venue, and category addresses stay the same. Dated links to one date of a repeating event, such as `/event/storytime/2026-11-03/`, keep working through the recurrence module, which uses the same URL form as TEC.

On a block theme, the theme's TEC templates (including Site Editor changes) are copied to Feriae's template names with TEC's blocks swapped for Feriae's. The calendar block replaces TEC's archive, and event fields become core blocks bound to the event. A Feriae template the theme already has is never overwritten.

## Run the import

When the site has TEC events, an admin notice links to **Events → Import events**. The setup wizard detects TEC too. The screen needs the `manage_options` capability. It shows a preview of what will be imported, then runs the import. By default it turns off The Events Calendar, Event Tickets, and their add-ons afterwards.

From WP-CLI:

```bash
wp feriae import-tec --preview      # show what would be imported, change nothing
wp feriae import-tec --deactivate   # import, then turn off TEC and its add-ons
```

Add `--yes` to skip the confirmation. Without `--deactivate`, the command leaves TEC on and reminds you to turn it off. Every step can run again: posts are matched by ID and table rows through an import map, so a second run skips what is done. See [WP-CLI](/Feriae/docs/developers/wp-cli/) for all options.

## Check the result

Each import ends with a check, and you can run it again at any time with **Check the import** on the screen or:

```bash
wp feriae import-tec --verify
```

It reports, for each post type, how many posts were converted and how many are still TEC's type. It compares TEC's attendees with the imported ones, including how many have answers and how many are checked in, and compares the orders to import with those imported, listing the ones left behind and why. It counts imported ticket types. It also checks dates: every TEC date of a published event within the next two years must exist in Feriae with the same start and end, and up to 10 that don't are listed.

## Undo

**Undo import** on the screen, or:

```bash
wp feriae import-tec --rollback
```

This switches posts and categories back to TEC's types and removes everything the import added:
- Feriae's fields on those posts and categories;
- the events made for dates with their own times;
- the attribute terms the import created;
- the tickets, orders, attendees, and waitlist entries;
- the templates.

It points menu items back and restores Feriae's settings and saved question sets from before the first import. It turns the plugins the import turned off back on, if you can activate plugins. TEC's own data was never removed, so TEC works again afterwards.

## What is not carried over

- TEC's photo, map, and summary views. If one was the default view, Feriae uses the list view.
- Per-date posts left over from before TEC 6 that TEC 6 no longer shows. The preview counts them.
- Attendees whose event was deleted. The preview counts them as left behind.
- Orders whose event was deleted, as Feriae deletes an event's orders with it, and free or unpaid orders with no attendees left. The preview counts each kind.
- Template blocks with no Feriae equivalent. The report names the blocks it removed.
- Events with a fixed UTC offset (other than UTC itself) keep their wall-clock times in the site timezone, and the report lists them.

TEC's meta and tables stay in the database after the import. That is what makes the undo possible.
