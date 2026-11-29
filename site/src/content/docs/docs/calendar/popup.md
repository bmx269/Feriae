---
title: Event popup
description: How to open events in a summary popup, choose what it shows and in what order, and label its details with text or icons.
sidebar:
  order: 4
---

By default, selecting an event on the calendar goes to the event's page. You can show a summary popup instead, like the event view in a calendar app, with a button through to the full event.

## Turn the popup on

Go to **Events → Settings → Display** and set **When someone selects an event** to **Show a summary popup**. A Calendar block can override this with its own **Selecting an event** setting.

The popup works in the month, week, day, and list views. Without JavaScript, or when a visitor opens the event in a new tab with a modifier key, the link goes to the event page as usual.

![An event popup with text labels: date, place, organizer, cost, description, a registration button, and calendar links](~/assets/screenshots/screenshot-10.png)

## Choose what it shows

The popup's contents are set under **Events → Settings → Appearance → Popup contents**. Each item has a checkbox to show or hide it and up and down arrows to move it. The popup shows them top to bottom in that order.

| Item | Shown by default |
| --- | --- |
| Featured image | No |
| Categories | No |
| Cancelled or postponed notice | Yes |
| Date and time | Yes |
| Location: venue | Yes |
| Location: address | No |
| Organizers | No |
| Cost | No |
| Description | Yes |
| Registration, RSVP, and ticket links | Yes |
| Event website link | No |
| Download .ics link | No |
| Add to Google Calendar link | No |
| "View event" button | Yes |

When an event has no value for an item, such as no venue, that row is left out.

![Choosing what the popup shows, with a checkbox and up and down arrows for each item](~/assets/screenshots/screenshot-15.png)

### The details match calendar apps

The popup shows the same details that calendar apps get from the iCal feed and Add to Google Calendar. The **Description** is the event's plain-text **Description** field, or its full content if the event's **Calendar description** is set to **The full event content**. See [Feeds and add to calendar](/Feriae/docs/calendar/feeds-and-add-to-calendar/#the-description-field).

### Sign-up links

**Registration, RSVP, and ticket links** shows a button for each way to sign up:

- the event's **Registration link**, labelled with its **Registration button label** (or "Register")
- an RSVP button when the RSVP module is on and the event takes RSVPs
- a Get tickets button when the Tickets module is on and the event has tickets

A cancelled or postponed date shows no sign-up links.

### Calendar links

The **Event website link**, **Download .ics link**, and **Add to Google Calendar link** share one row when they sit next to each other in the order. The .ics and Google links need the **iCal export** module.

## Labels

**Labels** puts a label beside each detail, as calendar apps do:

- **None**: no labels (the default)
- **Text (When, Where, …)**: the words When, Where, Address, Organizer, Cost, Description, Categories, and Calendar
- **Icons**: a small icon for each. Screen readers still hear the word.

**Button label** changes the text of the "View event" button.

![An event popup with icon labels and a Get tickets button](~/assets/screenshots/screenshot-11.png)

The popup's colours, corner radius, shadow, and page dimming are under **Popup style** on the same tab. See [Appearance](/Feriae/docs/calendar/appearance/).

## How it behaves

The popup opens at once with the title and date. The other details load when it opens, or earlier when the visitor hovers over or focuses the event, so a busy month doesn't carry every event's text in the page. "Loading details…" shows while they arrive.

The popup is a modal dialog. Keyboard focus stays inside it. **Escape**, the close button, or a click outside the popup closes it, and focus returns to the event that opened it.
