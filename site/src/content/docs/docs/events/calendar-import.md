---
title: Calendar import
description: Bring in events from Google Calendar, Outlook, Apple Calendar, or any iCal feed and keep them in sync, or import an .ics file once.
sidebar:
  order: 5
---

Calendar import copies events from another calendar into your site and keeps them up to date. It works with Google Calendar, Outlook, Apple Calendar, and any other calendar that publishes an iCal address, including event sites, other Feriae sites, and most other WordPress events plugins. There are no API keys or accounts to connect.

This needs the **Calendar import** module, which is off by default. Turn it on under **Events → Settings → Modules**. It also turns on **Recurring events**, so repeating events come in as repeating events. The screen is at **Events → Calendar import**, for administrators.

## Finding a calendar's iCal address

- **Google Calendar:** Settings → your calendar → Integrate calendar → "Public address in iCal format". For a private calendar, use the secret address in iCal format instead.
- **Outlook:** Publish a calendar → ICS link.
- **Apple Calendar:** Share → Public Calendar. `webcal://` links work.

A secret address lets anyone who has it read the whole calendar, so Feriae stores addresses encrypted and only ever shows a shortened form, such as `calendar.google.com/…/basic.ics`.

## Adding a calendar

Under **Add a calendar**, fill in:

- **iCal address**: the address from above.
- **Name**: shown on this screen only.
- **Sync**: **Every hour**, **Every day** (the default), **Every week**, or **Only when I sync**.
- **Category**: an event category for every event from this calendar, or **None**.
- **New events**: **Publish them**, or **Save as drafts** to review each one first.
- **Create as**: which post type the events become. This only appears when events can live in more than one post type.

Click **Add and import**. The first import runs straight away.

The calendar list shows each calendar's address, event count, sync frequency, and **Last sync**. **Sync now** imports straight away. **Edit** changes the options; leave the address blank to keep the current one.

## How syncing works

- Events are matched by the unique ID each calendar gives them, so a sync updates the same events rather than adding copies.
- Events that haven't changed since the last sync are skipped.
- Repeating events keep their repeat rule. A date cancelled in the source calendar is skipped; a date that was moved or changed becomes its own event.
- An event's location becomes a venue, reused when the name and address match (ignoring case and punctuation). A sync creates at most 100 new venues; events past that get their venue on the next sync.
- Descriptions are imported as text: shortcodes and block markup in them are shown, not run.
- Events are created as the person who added the calendar. If that person can no longer add events, or their account is gone, syncing stops with an error until someone edits and saves the calendar, which makes them its owner. If they can add events but not publish them, new events wait for review as **Pending** (venues too).
- Events cancelled in the source calendar are marked **Cancelled**.
- Past events aren't imported.

## What's left alone

- **Events you edit here stop updating** from the calendar, so your changes are never overwritten. The same goes for events you trash.
- **Events removed from the calendar** are moved to draft, if they're upcoming. If they come back, they're published again. Past events stay as they are.
- **Private events are never imported.** Events marked private or confidential in the source calendar are skipped. Attendee lists and reminders from the source are ignored too, so no one's personal details come across.

## Removing a calendar

**Remove** stops importing from a calendar. You choose what happens to its events: **Remove, keep events** leaves them as ordinary events, and **Remove and trash events** moves them to the trash.

## Importing a file once

Under **Import a file once**, choose an **iCal file (.ics)** and click **Import file**. The same category, new event status, and post type options apply. The file is imported once and isn't synced. Files can be up to 5 MB; for a bigger calendar, export a shorter date range.

## Limits and errors

- **Private-network addresses are refused.** Your site downloads the calendar itself, so only public addresses can be used.
- **Calendars larger than 10 MB** aren't imported. Use a calendar with fewer past events, or split it.
- A single calendar or file can hold up to 5,000 events.
- A very large calendar may import in parts. The screen says the rest will follow, and the next part runs a minute later.
- If the address stops working, the calendar list shows the error from the last sync, such as an access error for a private Google calendar or a reset secret address.
- If your site's security keys change, the calendar shows **Needs its address again**. Edit it and enter the address.
