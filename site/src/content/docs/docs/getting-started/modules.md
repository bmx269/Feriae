---
title: Modules
description: The features you can switch on and off under Events → Settings → Modules, and which are on by default.
sidebar:
  order: 3
---

Feriae keeps the calendar, venues, organizers, and categories in its core. Everything else is a module you switch on or off under **Events → Settings → Modules**. The same list appears in step 3 of the [setup wizard](/Feriae/docs/getting-started/setup-wizard/).

A module that's off doesn't load, so it adds no menus, editor panels, or front-end output.

![The Modules tab in Feriae settings, with a switch for each module](~/assets/screenshots/screenshot-6.png)

## The modules

| Module | What it adds | On by default |
| --- | --- | --- |
| **iCal export** | An `.ics` download and an Add to Google Calendar link for each event, and a subscribable feed of upcoming events. | Yes |
| **Recurring events** | Repeat events daily, weekly, monthly, or yearly, skip or add dates, and edit one date or the rest of a series. | Yes |
| **Series** | Group events into a series with its own page. With Tickets on, you can also sell series passes. | No |
| **RSVP** | Free RSVPs with capacity limits, guests, confirmation emails, an attendee list with CSV export, and check-in. | No |
| **Tickets** | Several ticket types per event, capacity limits, and payment by Stripe, PayPal, or at the door, with no platform fees. | No |
| **Calendar import** | Imports events from Google Calendar, Outlook, Apple Calendar, or any iCal feed and keeps them in sync. Also imports `.ics` files once. | No |

## Dependencies

**Calendar import** needs **Recurring events**, because many calendar feeds contain repeating events. Switching on Calendar import switches on Recurring events too, and its description in the list says "Requires: Recurring events."

## What each module adds to the admin

- **iCal export**: Download .ics and Google Calendar links in the event details, and a **Subscribe (iCal)** link under each calendar. See [Feeds and add to calendar](/Feriae/docs/calendar/feeds-and-add-to-calendar/).
- **Recurring events**: a **Repeat** panel in the event editor. See [Recurring events](/Feriae/docs/events/recurring/).
- **Series**: a Series post type under the Events menu, and a **Series** field in the Event panel.
- **RSVP**: an **RSVP** panel in the event editor and **Events → Attendees**. See [RSVP](/Feriae/docs/registration/rsvp/).
- **Tickets**: a **Tickets** panel in the event editor, **Events → Orders**, and a **Tickets** tab in settings for currency and payment methods. See [Tickets and payments](/Feriae/docs/registration/tickets-and-payments/).
- **Calendar import**: **Events → Calendar import**. See [Calendar import](/Feriae/docs/events/calendar-import/).

## Saving changes

Module switches take effect when you select **Save changes** at the top of the settings screen. "Unsaved changes" shows beside the button until you do.
