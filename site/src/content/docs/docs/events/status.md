---
title: Cancelled and postponed events
description: Mark an event, or one date of a repeating event, as cancelled or postponed, and what changes on your site when you do.
sidebar:
  order: 3
---

When an event is called off, mark it instead of deleting it. It stays on the calendar with a label, so people who look for it find out what happened, and bookings close.

## Cancelling or postponing an event

In the **Event** panel, change **Status** from **Scheduled** to **Cancelled** or **Postponed**. A **Note for visitors** field appears. It's optional and shown with the status, for example the reason or what happens next. Notes can be up to 500 characters.

To put the event back on, set **Status** to **Scheduled**.

## One date of a repeating event

For a [repeating event](/Feriae/docs/events/recurring/), open the **Repeat** panel. In the list of next dates, open the menu beside a date and choose **Cancel this date** or **Postpone this date**. The date gets a label in the list.

Those dates are listed under **Cancelled and postponed dates**, each with its own note field and a **Mark as scheduled** link to reinstate it.

If the whole event is cancelled or postponed, that status applies to every date, whatever single dates say.

## What visitors see

- The event page shows a **Status** row first in the event details, with the label and your note.
- Calendar views, lists, and the event popup show a "Cancelled" or "Postponed" label on the event.
- Calendar feeds and .ics downloads mark the date as cancelled (or tentative, for postponed), and put the label before the title, for calendar apps that don't show status.
- Registration links aren't offered for a cancelled or postponed date.
- Search engines get the status in the event's structured data.

## What happens to bookings

On a cancelled or postponed date:

- The RSVP form closes with "This event has been cancelled." or "This event has been postponed. RSVPs will open again when there's a new date."
- Ticket types show **Event cancelled** or **Event postponed** and stop selling.
- Nobody new can join a waitlist.
- People who already booked can still cancel their RSVP.
- Passes show the status and your note.
- The check-in screen warns "This date is cancelled." or "This date is postponed." when a pass is scanned.

Existing RSVPs and orders are kept. Changing the status doesn't email anyone, so let attendees know yourself. **Events → Attendees** lists them, and **Download CSV** gives you their email addresses; see [Attendees and orders](/Feriae/docs/registration/attendees-and-orders/). Paid orders are refunded from **Events → Orders**.

A series pass covers many dates, so cancelling one date doesn't stop series passes from selling.
