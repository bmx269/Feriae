---
title: Per-date places
description: How RSVP and ticket capacity, waitlists, and attendee lists work on each date of a repeating event.
sidebar:
  order: 5
---

On a [repeating event](/Feriae/docs/events/recurring/), every date has its own places. A weekly storytime with a capacity of 12 takes 12 people every week, not 12 in total.

This applies when the **Recurring events** module is on together with **RSVP** or **Tickets**. Turn them on under **Events → Settings → Modules**.

## Setting capacity

You set capacity once, in the **RSVP** or **Tickets** panel, and it applies to each date. On a repeating event the help text under **Capacity** says "For each date." When you change the capacity, a ticket price, or any other setting, the change reaches every date. Places already taken stay counted on their own date.

The RSVP panel shows **Counted per date.** instead of a single total, with a link to the event's **Attendees**.

## Which date people book

The RSVP form and ticket section book the date being viewed. Each date of a repeating event has its own link. Opened from the plain event link, the form books the next date. The form and emails show which date it's for.

Private links keep their own date. Changing an RSVP, leaving a waitlist, or claiming held tickets always acts on the date of that booking, wherever the link opens.

## Per date as well

- **Waitlists:** each date has its own queue.
- **Sales end and RSVP deadline:** without a set date, sales and RSVPs for each date close when that date starts.
- **Cancelled or postponed dates:** closing one date doesn't affect the others; see [Cancelled and postponed events](/Feriae/docs/events/status/).
- **Check-in:** the check-in screen shows how many are checked in for the scanned person's date, and warns when a pass is for another date.

## Attendees for one date

In **Events → Attendees** and **Events → Waitlist**, each person's date is shown in the **Date** column. On the attendee list, filter by an event first; a **Date** filter then lists the dates that have bookings. **Download CSV** follows the same filters, so you can export one date's list.

## Series passes

A [series pass](/Feriae/docs/events/series/) covers every event in the series, so it has one capacity, not one per date.

## Removing a date with bookings

If you skip or remove a date that already has bookings, Feriae doesn't move or cancel them. They stay on the attendee list, and the **Date** filter lists them as "A date no longer on the schedule", so you can find them and contact or cancel them. To call off a date that has bookings, consider cancelling it instead of skipping it, so the people booked see the status.
