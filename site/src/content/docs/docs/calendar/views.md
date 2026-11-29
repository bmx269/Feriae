---
title: Calendar views
description: The month, week, day, and list views, how they behave on phones, and how visitors move between them.
sidebar:
  order: 1
---

The calendar has four views: **Month**, **Week**, **Day**, and **List**. The events archive offers all four. A Calendar block you place yourself offers month and list unless you tick more in its settings (see [Blocks and templates](/Feriae/docs/calendar/blocks-and-templates/)). When a calendar offers more than one view, buttons above it switch between them.

The view a calendar opens on is the **Default view** under **Events → Settings → Display**. A Calendar block can override it.

## Month

The month view is a grid of the month's days, starting on the day set in WordPress under **Settings → General → Week Starts On**. Today is marked. Each event shows its start time (all-day events don't) and title, in its category's colour.

Each day shows up to three events. When a day has more, a **+N more** link opens that day in the day view, or in the list from that date if the calendar doesn't offer the day view.

**Multi-day events** show as one bar across the days they cover, instead of repeating in every cell. Bars that continue into the next week pick up again on the next row.

The arrows step back and forward a month, and **Today** returns to the current month. Visitors can go up to five years either side of today.

![A month calendar with coloured events and a multi-day bar, beside the same calendar on a phone as an agenda](~/assets/screenshots/screenshot-1.png)

### On phones

On screens 600 pixels wide or narrower, the grid becomes an agenda: a list of only the days that have events, one under another. Multi-day events are listed under each day they cover instead of drawn as a bar.

## Week

The week view lists the seven days of a week with their events, all-day and multi-day events first, then the rest by start time. Each day's heading links to that day. On wide screens the days sit side by side; on phones they stack. The arrows move a week at a time.

## Day

The day view shows one day's events as cards with their time, venue, image, and excerpt. All-day events come first. The arrows move a day at a time.

## List

The list view starts with upcoming events, grouped under month headings. **Events per page** under **Events → Settings → Display** sets how many show on each page (10 by default), and a Calendar block can set its own number.

**Previous events** and **Next events** links page through the list. From the first page, **Previous events** steps back into past events, so the list works as one timeline running both ways. Past events show newest page first but in date order within each page, with the heading **Past events**. **Today** returns to the upcoming events. **Previous events** only appears when there are past events to show.

![The list view showing past events grouped by month](~/assets/screenshots/screenshot-3.png)

## Works without JavaScript

Every view is built on the server as ordinary HTML, and every arrow, view button, and filter is a normal link or form. The calendar works with JavaScript turned off and behind page caches.

When JavaScript is available, the calendar updates in place instead of loading a new page, and moves keyboard focus to the new heading so screen reader users hear the change. See [Accessibility](/Feriae/docs/calendar/accessibility/).

Search engines are asked not to index the navigation pages (other months, weeks, and filtered views), so they can't crawl through an endless chain of months.
