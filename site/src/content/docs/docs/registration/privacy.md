---
title: Privacy and personal data
description: How attendee data appears in WordPress's personal data export and erase tools, and what Feriae keeps.
sidebar:
  order: 8
---

People who RSVP, buy tickets, or join a waitlist give you their name, email, and answers to any questions the event asks. Feriae connects that data to WordPress's own privacy tools, so you can answer a request for a copy of someone's data, or a request to erase it.

This works whenever there's attendance data, whichever modules are on.

## Exporting someone's data

Go to **Tools → Export Personal Data** and add a request for the person's email address, as for any WordPress data. Feriae adds an **Event attendance (Feriae)** section to the export, with:

- **Event attendees**: each RSVP or ticket, with the event, ticket, name, email, status, check-in code, check-in time, when it was made, and their answers under each question.
- **Event orders**: each order, with the event, name, email, status, total, payment method, and when it was made.
- **Event waitlists**: each waitlist entry, with the number of people, status, and when they joined, plus the guests' details and answers.

A guest named on someone else's waitlist entry is found by their own email too. Their export includes only their own part of the entry.

## Erasing someone's data

Go to **Tools → Erase Personal Data** and add a request for the person's email address. Feriae's eraser:

- **anonymises** their attendee records and orders: the name, email, answers, and connection details are removed.
- **deletes** their waitlist entries.

Attendee records and orders are anonymised rather than deleted, so seat counts and order totals stay correct. The erase report says so.

If the person is a guest on someone else's waitlist entry, only their part is blanked, and the entry keeps its place in line.

## Privacy policy text

Feriae adds suggested text to WordPress's privacy policy guide, under **Settings → Privacy**. It says what's collected when people RSVP, buy tickets, or join a waitlist, that the information is kept with the event and deleted with it, and that people can ask for a copy or for it to be erased. Copy what fits into your own policy.

## What Feriae keeps, and for how long

- Attendance data stays with its event. Permanently deleting an event deletes its attendees, waitlist entries, and unpaid orders. Paid and refunded orders are kept as financial records; erase them by email like other personal data. Trashing an event keeps everything.
- Card and PayPal details never reach your site. Buyers pay on Stripe's or PayPal's own pages.
- Connection addresses used for spam limits are stored only as one-way hashes.
- [Calendar import](/Feriae/docs/events/calendar-import/) skips private events and doesn't import attendee lists from other calendars.

## Uninstalling

Under **Events → Settings → Advanced**, **Delete all event data when the plugin is deleted** removes events, venues, organizers, series, categories, attribute lists, attendees, orders, and settings when you delete the plugin. It's off by default. On a multisite network each site's own setting decides for that site.
