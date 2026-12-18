---
title: Feeds and add to calendar
description: iCal feeds visitors can subscribe to, the Add to Google Calendar and .ics links on event pages, and the plain-text Description that calendar apps receive.
sidebar:
  order: 6
---

Visitors can add one event to their own calendar, or subscribe to all your upcoming events so new ones appear in Google Calendar, Outlook, or Apple Calendar by themselves. These features come from the **iCal export** module, which is on by default under **Events → Settings → Modules**.

To bring events from someone else's calendar into your site, see [Calendar import](/Feriae/docs/events/calendar-import/) instead.

## Subscribing to your calendar

Every calendar shows a **Subscribe (iCal)** link underneath it. It points to your calendar page (or events archive) with `?feriae_ical=1` added, for example `yoursite.com/events/?feriae_ical=1`. Addresses ending in `?ical=1` work too, so older subscriptions keep updating. Visitors paste that address into their calendar app's "subscribe" or "add by URL" option, and the app checks it for changes.

The feed holds your next 100 upcoming events. A category page's feed, such as `yoursite.com/events/category/music/?feriae_ical=1`, holds only that category's events.

## Adding one event

The event details on each event page end with two links:

- **Google Calendar** opens Google Calendar with the event filled in, ready to save.
- **Download .ics** downloads a file that Outlook, Apple Calendar, and most other calendar apps open.

For a repeating event, the Google Calendar link adds the date being viewed. The event popup can show the same links. Turn on **Download .ics link** and **Add to Google Calendar link** under **Events → Settings → Appearance → Popup contents**.

![An event page with its date, venue, organizer, cost, and the Google Calendar and Download .ics links](~/assets/screenshots/screenshot-2.png)

## What calendar apps receive

The feed, the .ics file, the Google Calendar link, and the [event popup](/Feriae/docs/calendar/popup/) are all built from the same event details, so they say the same thing. The feed and .ics file include:

- the title (with "Cancelled" or "Postponed" in front when the date is called off)
- the start and end, or the dates for an all-day event
- the location: the venue name and address, plus its map coordinates if the venue has them
- the description
- a link to the event page for that date
- the first organizer with an email address
- the event's categories

The Google Calendar link carries the title, dates, location, and description.

Sign-up links have no place of their own in calendar files, so the registration, RSVP, and ticket links are listed under the description, where calendar apps make them clickable.

## The Description field

Calendar apps show plain text, not your formatted event content. Each event has a **Description** field in the Event panel of the editor for this: plain text that calendar apps (Google, Outlook, Apple) show when people add or subscribe to the event, and that the calendar popup shows. If you leave it empty, the event's excerpt is used.

Under it, **Calendar description** chooses which text calendar apps and the popup get:

- **The Description above** (the default)
- **The full event content**, converted to plain text. Paragraphs and list items keep their line breaks, and each link keeps its address in brackets after the link text. Very long content is cut at about 6,000 characters.

A password-protected event sends no description and no sign-up links, whatever this is set to, and calendar lists and the popup leave out its excerpt. Feeds, the popup, and rendered calendars are shared between visitors, so this holds even for visitors who have entered the password.

Google Calendar links have a length limit, so a long description is shortened in that link and ends with a link back to the event page.
