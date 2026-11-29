---
title: Series
description: Group related events under one series page, and sell series passes that cover every event in it.
sidebar:
  order: 4
---

A series groups related events, such as a film season or a course of classes, under one page that lists all their dates. With Tickets on, you can sell a pass for the whole series.

This needs the **Series** module. Turn it on under **Events → Settings → Modules**. Series passes also need the **Tickets** module.

A series is different from a [repeating event](/Feriae/docs/events/recurring/). A repeating event is one event on many dates. A series collects separate events, each with its own title, content, and dates, which can repeat or not.

## Creating a series

Series appear under the **Events** menu. Add one like any post: a title, content describing the series, an excerpt, and a featured image if you like. Each series has its own page at `/series/{name}/`.

## Adding events to a series

In each event's **Event** panel, choose the series in the **Series** field. Type a name that doesn't exist yet and choose **Add "…" as a new series** to create one. An event belongs to at most one series.

When you use **Edit only this date** or **Edit this and following dates** on a repeating event, the new event stays in the same series.

## The series page

After the series' own content, the page shows:

- **Dates**: the upcoming events in the series. If there are none, it says "There are no upcoming dates in this series."
- Past events, collapsed under a link such as "3 past dates".
- Series passes, when Tickets is on and the series has any.

Each event in the series gets a **Series** row in its event details, linking to the series page.

## Series passes

With the Tickets module on, the series editor has a **Series passes** panel. Passes are sold on the series page and cover every event in the series.

Passes are set up like ticket types on an event: a name, price, capacity, maximum per order, sales end, waitlist, description, and questions for each ticket holder. See [Tickets and payments](/Feriae/docs/registration/tickets-and-payments/) for what each setting does.

Passes stop selling when the last event in the series starts, unless you set a **Sales end** of their own. Cancelling or postponing one event in the series doesn't stop pass sales.
