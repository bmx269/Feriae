---
title: Creating events
description: Add an event's dates, timezone, venue, organizers, cost, and calendar description, in the block editor or the classic editor.
sidebar:
  order: 1
---

Every event's details live in one set of fields called the **Event** panel. In the block editor it sits in the editor sidebar. In the classic editor the same fields appear in a box under the content. Whichever editor you use, the fields and what they do are the same.

## Adding an event

With the Events post type turned on, add a new event from the **Events** menu. Write the title and content as you would for any post, then fill in the **Event** panel:

- **All day** hides the times and the timezone.
- **Starts** and **Ends** open a date and time picker. When you move the start, the end moves with it so the event keeps its length. If the end is before the start, a warning says the event will be saved as ending when it starts.
- **Timezone** defaults to **Site timezone**, the one set in WordPress's general settings. Pick another zone for an event held elsewhere. Times are saved as you enter them, in the event's own zone.
- **Venue** picks a saved venue. Type a name that doesn't exist yet and choose **Add "…" as a new venue** to create it.
- **Organizers** takes one or more organizers. Type a new name to create an organizer.
- **Cost** and **Symbol** are shown on the event page as typed. A cost of 0 shows "Free". For selling tickets, see [Tickets and payments](/Feriae/docs/registration/tickets-and-payments/).
- **Event website** links to a page about the event elsewhere.
- **Registration link** is for sign-ups that happen somewhere else, such as Zoom, Eventbrite, or a form. It appears as a button in the calendar popup and is listed in calendar feeds. Once it's set, **Registration button label** changes the button text (it says "Register" by default).
- **Featured event** marks the event as featured.
- **Hide from event listings** keeps the event off calendars and lists. It can still be reached by its link.

The panel also has **Status**, for cancelling or postponing; see [Cancelled and postponed events](/Feriae/docs/events/status/). With the Series module on, a **Series** field appears too; see [Series](/Feriae/docs/events/series/).

Venues, organizers, and categories are covered in [Venues, organizers, and categories](/Feriae/docs/getting-started/venues-organizers-categories/).

![The Event panel in the block editor sidebar, with dates, timezone, venue, organizers, and cost](~/assets/screenshots/screenshot-4.png)

## Description for calendar apps

When someone adds your event to Google Calendar, Outlook, or Apple Calendar, or subscribes to your feed, their calendar app shows plain text, not your page layout. The **Description** field is that text. The calendar popup on your site shows it too. If you leave it empty, the excerpt is used.

**Calendar description** chooses which text calendar apps and the popup get:

- **The Description above** (the default)
- **The full event content**

## Block editor or classic editor

Under **Events → Settings**, on the **Event content** tab, **Edit events with** offers two choices for the Events post type:

- **The block editor** puts the event details in the editor sidebar, and you build the content from blocks.
- **The classic editor** gives a plain text editor with the event details in an **Event details** box below it. This suits events moved from The Events Calendar, whose content was written this way.

In the classic editor, changes in the **Event details** box are saved with the event when you click **Publish** or **Update**. The box has the same sections as the block editor sidebar: Event, Repeat, RSVP, and Tickets, depending on which modules are on.

![An event in the classic editor, with the event fields in a box under the content](~/assets/screenshots/screenshot-16.png)

## Events on post types you already have

You can add event dates to existing post types, such as Posts, Pages, or a custom "Programs" type. Turn them on under **Events → Settings → Event content**, in **Add events to existing post types**. The setup wizard asks the same question.

Turning a post type on doesn't change any existing posts. A post only becomes an event when you give it a date. In the editor for those types, the **Event** panel starts with a **This is an event** switch. Turn it on and the post gets a start one hour from now and an end an hour later, which you can then change. Turn it off to remove the dates and take the post off the calendar.

Posts in these types keep their usual template. To show them with the Single Event template instead, turn on **Use the event template for events in existing post types**. It's off by default so existing posts keep their look.
