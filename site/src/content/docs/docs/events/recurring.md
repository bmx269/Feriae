---
title: Recurring events
description: Repeat an event daily, weekly, monthly, or yearly, skip or add dates, and edit one date or the rest of a series.
sidebar:
  order: 2
---

A repeating event is one post with many dates. You set the rule once, and every date appears on the calendar, in lists, in search, and in calendar feeds.

This needs the **Recurring events** module, which is on by default. You'll find it under **Events → Settings → Modules**.

## Setting a repeat rule

Give the event a start date first. Then open the **Repeat** panel in the editor sidebar (or the **Repeat** section of the classic editor's **Event details** box) and choose from **Repeats**:

- **Does not repeat**
- **Daily**, **Weekly**, **Monthly**, or **Yearly**
- **Custom rule**

For the simple choices:

- **Every how many** days, weeks, months, or years. Enter 2 for every other week, for example.
- **On** (weekly) picks the weekdays, Monday to Sunday. It starts with the start date's weekday.
- **On** (monthly) offers choices based on the start date: **On day 7**, **On the first Tuesday**, and, when the start falls in the last week of the month, **On the last Tuesday**.
- **Ends**: **Never**, **On a date** (then pick the **Last date**), or **After a number of dates** (then set the **Number of dates**).

The event's own start is always the first date. Each date keeps the event's start time and length, including across daylight saving changes. A 7pm event stays at 7pm.

A rule with no end adds dates two years ahead, and a daily task keeps extending that window.

## Custom rules

**Custom rule** lets you type a standard iCalendar RRULE in **Rule (iCalendar RRULE)**. For example, `FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1` repeats on the last weekday of each month. Rules imported from other calendars or from The Events Calendar use the same format.

Feriae accepts FREQ (daily to yearly), INTERVAL, COUNT, UNTIL, BYDAY (including ordinals such as `2TU` or `-1FR`), BYMONTHDAY, BYMONTH, BYSETPOS, and WKST. Rules with other parts are refused rather than expanded wrongly.

## Checking the dates

Below the rule, the panel describes it in words and lists the next dates. The list comes from the same code that saves the event, so what you see is what you get. If more dates follow, it says so.

On the event page, a **Repeats** row describes the rule and lists other dates.

## Skipped and extra dates

Each date in the list has a menu (**Actions for** that date). Choose **Skip this date** to take it off the schedule. Skipped dates are listed under **Skipped dates**, each with **Restore** to bring it back. The first date can't be skipped this way; change the start instead.

To add a date the rule doesn't cover, use **Extra dates**: pick a **New date** and click **Add date**. You can add extra dates to an event with no rule at all, for an event that runs on a few set dates. **Remove** takes an extra date off.

## Editing one date or the rest of the series

The same menu has two more choices, which work once the event is published and your changes are saved:

- **Edit only this date** turns that date into its own separate event and skips it in the series. You're taken to the new event to edit it.
- **Edit this and following dates** ends the series the day before, and creates a new event that carries the rule from that date on. You're taken to the new event.

To change every date, edit the event itself.

If the event belongs to a [series](/Feriae/docs/events/series/), the new events stay in it.

The menu can also cancel or postpone one date; see [Cancelled and postponed events](/Feriae/docs/events/status/). For RSVPs and tickets, each date has its own places; see [Per-date places](/Feriae/docs/registration/per-date-places/).
