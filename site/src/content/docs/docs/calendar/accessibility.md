---
title: Accessibility
description: What Feriae tests against WCAG 2.2 AA, and how the calendar works with a keyboard and a screen reader.
sidebar:
  order: 7
---

Feriae aims for WCAG 2.2 level AA on everything it shows visitors and on its own admin screens. This page lists what's checked automatically and how the calendar behaves for keyboard and screen reader users.

## What's tested

Feriae's automated tests run axe-core against the WCAG 2.0, 2.1, and 2.2 A and AA rules. They run on every change to the code, and any violation fails the build. The scans cover only Feriae's own markup, so problems in a theme or in WordPress itself don't hide or cause failures.

On the front end, the scans cover:

- the month, week, day, and list views, and the past events list
- the month view at phone width, where it becomes an agenda
- the open event popup with each label style: none, text, and icons
- the filter bar with its choices shown inline as buttons
- event details, on an event and on an existing post used as an event
- the RSVP form, the ticket form, and both waitlist forms

In the admin, they cover the settings screen, the Appearance tab with its preview controls, the setup wizard, the event fields in the classic editor, and the Orders, Tickets settings, Waitlist, and Attendees screens.

Automated checks find many problems but not all of them. If you find a barrier, please report it on [GitHub](https://github.com/bmx269/Feriae/issues).

## Keyboard use

Every part of the calendar is a real link, button, or form field, so it all works with the Tab and Enter keys, and without JavaScript.

- The arrows that move between months, weeks, and days have names that screen readers announce, such as "Previous month" and "Next week".
- After moving to another month or view, or applying filters, keyboard focus moves to the calendar's new heading, so you carry on from the top of the new content.
- Links and buttons in the calendar show a visible focus outline in the **Focus ring** colour from **Events → Settings → Appearance**, which is the **Accent** unless you change it.

## Screen readers

- The month grid is a table. Its caption is the month and year, and each column has a heading with the full weekday name.
- The week view and lists are ordered lists, and each list view groups events under month headings.
- The view buttons are a group named "Calendar view", and the current view is marked as the current page. In the week view, today is marked as the current date.
- The calendar's heading level is set in the Calendar block (**Heading level**), so it fits the page's heading structure. Day and month headings inside it are one level lower.
- Event details on event pages are a description list: When, Where, Organizer, and so on.
- The filter bar is a search region named "Filter events". Every field has a visible label, and the day and attribute choices are grouped with their own legend. After filtering, a line such as "Showing Music events" says what's on screen.
- The venue's **Map** link tells screen reader users that it opens in a new tab.

## The event popup

The popup is a native modal dialog, named by the event's title.

- Focus stays inside the popup while it's open.
- **Escape**, the **Close** button, or a click outside the popup closes it, and focus goes back to the event you opened it from.
- While the details load, a "Loading details…" message is announced.
- With **Icons** labels, each icon has its word (When, Where, and so on) for screen readers.
- The popup's opening animation only plays if the visitor hasn't asked their device to reduce motion.

## Colour and contrast

Category colours get black or white text, whichever is readable. When white text wouldn't reach a 4.5:1 contrast ratio, the colour is darkened (keeping its hue) until it does. Secondary text uses its own colour rather than faded text, so it keeps its contrast.

The options under **Events → Settings → Appearance** let you choose any colours. If you change the text, background, or accent colours, check that they still contrast well with each other.
