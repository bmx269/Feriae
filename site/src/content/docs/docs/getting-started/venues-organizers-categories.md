---
title: Venues, organizers, and categories
description: How to add venues, organizers, coloured event categories, and your own event attributes such as Audiences.
sidebar:
  order: 4
---

Venues, organizers, and event categories are shared by every event, whichever post type it lives in. You can also add your own lists, called event attributes, to describe events in other ways.

## Venues

Venues live under **Events → Venues**. Each venue is its own post with a public page at `/venue/venue-name/`.

When you edit a venue in the block editor, the **Venue details** panel has fields for **Address**, **City**, **State / Province**, **Postal code**, **Country**, **Phone**, **Website**, **Latitude**, and **Longitude**.

You don't have to create venues ahead of time. In an event's **Venue** field, type a name that doesn't exist yet and choose **Add "…" as a new venue**.

On the event page, the venue name links to the venue's page. If the venue has an address, the address shows below it with a **Map** link that opens the address in OpenStreetMap in a new tab. The venue name and address also go to calendar apps as the event's location.

![An event page showing the date, venue with a map link, organizer, cost, and calendar links](~/assets/screenshots/screenshot-2.png)

## Organizers

Organizers live under **Events → Organizers**, each with a public page at `/organizer/organizer-name/`. The **Organizer details** panel has **Email**, **Phone**, and **Website**.

An event can have several organizers. In the event's **Organizers** field, type a new name to create an organizer. On the event page each organizer links to their page. When an organizer has an email address, the event popup shows it beside their name (when the popup is set to show organizers), and iCal feeds list the first organizer with an email address as the event's organizer.

## Event categories

Categories live under **Events → Event Categories**. They can be nested: a category can have a parent. Visitors can browse each category at `/events/category/category-name/`.

### Category colours

Each category can have a **Colour**, set when you add or edit the category. It's the background colour for that category's events on the calendar.

You can pick any colour. Feriae chooses black or white text automatically so the label stays readable. If white text wouldn't reach a 4.5:1 contrast ratio on your colour, the fill is darkened (keeping its hue) until it does.

An event with several categories takes the colour of the first category that has one. Events in no coloured category use the **Default event color** from **Events → Settings → Appearance**, if you set one.

Colours appear in the month, week, and day views, in list cards, as badges in the event details and popup, and in the colour legend that the Calendar block can show under the calendar. In the legend, each category links to a filtered calendar when the calendar's filters are on.

## Event attributes

Event attributes are your own lists for describing events beyond categories, such as Audiences (Kids, Teens, Adults) or Format (In person, Online).

To add one, go to **Events → Settings → Event content**, find **Event attributes**, and select **Add attribute**. Give it an **Attribute name** and save. To remove one, use its **Remove** button.

Each attribute then:

- gets its own menu item under **Events**, where you add and manage its choices
- shows as a checkbox list when you edit an event
- appears as a row in the event details, listing the choices ticked for that event
- becomes a filter on the calendar, under **More filters**

Attributes don't have public archive pages. Visitors browse by them through the calendar's filters. See [Filters and search](/Feriae/docs/calendar/filters-and-search/).
