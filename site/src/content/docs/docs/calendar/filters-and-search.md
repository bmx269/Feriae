---
title: Filters and search
description: The filter bar above the calendar, what it can offer, how filters combine, and how to change its look.
sidebar:
  order: 5
---

The filter bar sits above the calendar and lets visitors narrow it down by category, keyword, day of the week, and your own event attributes. It's on for every Calendar block unless you turn off **Show filter and search** in the block's settings (or use `filters="no"` in the shortcode).

![A themed month calendar with its filters shown inline as buttons](~/assets/screenshots/screenshot-12.png)

## What the filter bar offers

Choose the parts under **Events → Settings → Appearance → Filters**, in **What the filter bar offers**:

- **Category menu**: a **Category** dropdown with **All categories** and every category that has events. Subcategories are indented under their parents. Choosing a category includes its subcategories' events.
- **Search**: a **Search events** box that matches words in event titles, excerpts, and content (up to 100 characters).
- **Day of the week**: a checkbox for each day, starting on your site's first day of the week.
- One checkbox per [event attribute](/Feriae/docs/getting-started/venues-organizers-categories/#event-attributes), such as Audiences. Each attribute lists its choices that are in use.

All four are on by default. If every part is off, the filter bar doesn't appear.

When a Calendar block is limited to some categories, its Category menu only offers those categories and their subcategories.

## Using the filters

Visitors pick their filters and select **Filter**. A line above the calendar then says what's showing, for example: Showing Music events matching “jazz”. **Clear filters** removes them all.

Within one filter, any ticked choice matches: ticking Saturday and Sunday shows events on either day. Different filters must all match: Saturday plus the Kids audience shows only Saturday events for kids.

Filters stay applied as visitors move between months, weeks, and views. Filtering starts the list view again at its first page.

When the calendar shows its colour legend, each category in the legend links to the calendar filtered to that category.

## Day and attribute filters

The day-of-the-week and attribute filters can sit behind a toggle, labelled **More filters** by default. **Day and attribute filters** chooses how:

- **Behind a toggle, open while in use** (the default): closed until a visitor has one of these filters applied
- **Behind a toggle, closed**
- **Behind a toggle, open**
- **Always shown, no toggle**

**Toggle label** renames the toggle. It's hidden when the filters are always shown.

## How choices look

**Choices look like** sets the style of the day and attribute checkboxes: **Theme default**, **Checkboxes**, or **Buttons**. Buttons show each choice as a pill you can switch on and off.

The filter bar's background and border, and the toggle's background, border, and corner radius, are set in the same section. See [Appearance](/Feriae/docs/calendar/appearance/).

## Without JavaScript

The filter bar is an ordinary form, so filtering works without JavaScript and the filtered calendar has its own address that visitors can bookmark or share. With JavaScript, the calendar updates in place. Search engines are asked not to index filtered pages.
