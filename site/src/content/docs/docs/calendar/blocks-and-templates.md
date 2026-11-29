---
title: Blocks and templates
description: The Calendar, Upcoming Events, and Event Details blocks, the Site Editor templates, classic theme fallbacks, and the calendar shortcode.
sidebar:
  order: 2
---

Feriae adds three blocks, found in the block inserter under **Feriae**. All three take colour, spacing, and font size settings from the block editor and follow your theme's styles.

## Calendar

The **Calendar** block shows your events in month, week, day, and list views, with navigation that works with or without JavaScript. Its settings:

- **Views**: tick which of **Month**, **Week**, **Day**, and **List** the block offers. Month and list are ticked by default.
- **Default view**: the view it opens on. **Site default** uses the setting under **Events → Settings → Display**.
- **Filter**: under **Event categories**, pick categories to show only their events (and their subcategories' events). Leave empty to show everything.
- **Selecting an event**: **Site default**, **Go to the event page**, or **Show a summary popup**. See [Event popup](/Feriae/docs/calendar/popup/).
- **Show filter and search**: the filter bar above the calendar. On by default. See [Filters and search](/Feriae/docs/calendar/filters-and-search/).
- **Show category colour legend**: a list of coloured categories under the calendar. Off by default.
- **Events per page (list view)**: 0 uses the site setting.
- **Heading level**: H1 to H6 for the calendar's title. H2 by default.

The block can be wide or full width.

## Upcoming Events

The **Upcoming Events** block is a short list of the next events, for sidebars and landing pages. Its settings:

- **Number of events**: 5 by default.
- **Event categories**: limit the list to some categories.
- **Show featured image**, **Show excerpt**, and **Show venue**. Only the venue is on by default.
- **Show "View all events" link**: a link to your calendar page. On by default.

Events take their category colour the same way as in the list view.

## Event Details

The **Event Details** block shows the current event's date, venue, organizers, cost, categories, and calendar links. Under **Show** you can turn off **Venue**, **Organizers**, **Cost**, **Categories**, or **Calendar links**. It also shows your event attributes, the event website, and, when those modules are on, the RSVP or ticket form.

Feriae also adds the event details above the content of each event automatically. That's the **Show event details above the content automatically** switch under **Events → Settings → Display**, on by default. It's skipped when the Event Details block is already on the page.

## Site Editor templates

With a block theme, Feriae registers templates you can edit in **Appearance → Editor → Templates**:

- **Single Event (all event types)**: for any event, whichever post type it's in
- **Single Event**: for events in the Events post type
- **Events Calendar**: the events archive, with the Calendar block offering all four views and its legend
- **Event Category**: each category's page, with the category title, description, and calendar

The single event templates show the title, featured image, Event Details block, and content.

Under **Add template**, the Site Editor also offers **Single Event** and **Single Event: [category]** for each event category. A category template applies to events in that category and its subcategories.

For events in existing post types such as Posts, the Single Event template only applies when **Use the event template for events in existing post types** is on under **Events → Settings → Event content**. Otherwise those posts keep their usual template and only gain the event details.

## Classic themes

Classic themes don't use Site Editor templates. Instead:

- The events archive and category pages use a template from Feriae that shows the page title and the Calendar block with all four views and the legend. A theme can replace it with its own file at `your-theme/feriae/archive.php`.
- Single events use the theme's usual single post template, with the event details added above the content.

## The calendar shortcode

Where blocks aren't available, such as some page builders and widgets, use the `[feriae_calendar]` shortcode. It accepts:

| Attribute | Default | What it does |
| --- | --- | --- |
| `views` | `month,week,day,list` | Which views to offer, comma-separated |
| `view` | (site default) | The view to open on |
| `categories` | (all) | Category IDs or slugs, comma-separated |
| `legend` | `yes` | `no` hides the colour legend |
| `filters` | `yes` | `no` hides the filter bar |
| `per_page` | `0` | Events per page in the list view; 0 uses the site setting |

For example: `[feriae_calendar views="month,list" categories="music" legend="no"]`.
