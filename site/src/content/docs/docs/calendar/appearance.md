---
title: Appearance
description: The colour, border, text size, event, popup, form, and filter bar options, set for the whole site under Events → Settings → Appearance or for one block in its Styles tab.
sidebar:
  order: 3
---

You set how Feriae looks in two places, without writing CSS:

- **Events → Settings → Appearance** sets the look for the whole site, with a live preview.
- A block's **Styles** tab sets it for that block only. See [Styling one block](#styling-one-block).

Every option starts on **Theme default**, which means it follows your theme. Colours picked from your theme's palette stay linked to it, so if the theme changes a palette colour, Feriae follows. Only the options you change are applied.

**Reset all styles** clears every style option back to the theme defaults. Popup contents and filter bar choices aren't reset by it.

![Appearance settings beside a live preview of the calendar](~/assets/screenshots/screenshot-14.png)

## The live preview

Beside the options is a preview of your calendar page. It shows your changes before you save them; visitors see them only after you select **Save changes**.

Use the **Month** and **List** buttons to preview either view. When events open in a popup (see [Event popup](/Feriae/docs/calendar/popup/)), a **Show a popup** button opens one so you can check its contents and style. Style changes apply in place; changes to what the calendar shows reload the preview, reopening the popup if one was open.

## Calendar colors

Colour pickers offer your theme's palette, or any custom colour.

- **Accent**: buttons, the current view, and focus outlines
- **Text on accent**
- **Text** and **Background**
- **Secondary text**: other months' dates, venues, and notes
- **Shaded days**: days outside the current month
- **Today marker** and **Today marker text**
- **Focus ring**: the outline on whatever has keyboard focus. It's the accent unless you choose another colour.

## Borders and shape

- **Borders**: buttons, panels, list dividers, and event details
- **Grid lines**: between days in the month and week views
- **Border width**, in pixels (up to 8)
- **Corner radius**, in pixels (up to 48)
- **Day height (month)**, in rem (up to 20)
- **Day height (week)**, in rem (up to 30)
- **Today marker**: **Circle**, **Rounded square**, or **Square**
- **Category badges and pills**: **Pill**, **Rounded** (the corner radius above), or **Square**

## Forms

For the RSVP, ticket, and waitlist forms, and the filter bar's fields.

- **Field borders**: the text colour unless you choose another
- **Errors**: the border on a field that needs fixing

## Text sizes

In pixels. Empty follows your theme. **Calendar title**, **Events in the grid**, **Popup title**, and **Popup text**.

## Events

Events take their category's colour, set under **Events → Event Categories**.

- **Default event color**: for events without a coloured category
- **Event shape**: **Square**, **Rounded**, or **Pill**
- **Events with a time**: **Colored stripe**, or **Filled, like all-day events**
- **List view**: how events in the list and day views, and the Upcoming Events block, show their colour. **Colored date tile** (the default), **Stripe on the date**, or **Whole card filled**

![A themed month calendar with square, filled events and filters shown as buttons](~/assets/screenshots/screenshot-12.png)

![The list view with each event card filled in its category colour](~/assets/screenshots/screenshot-13.png)

## Popup contents and popup style

**Popup contents** chooses what the event popup shows and in what order. See [Event popup](/Feriae/docs/calendar/popup/).

**Popup style** sets the popup's **Background**, **Text**, **Border**, **Width** (in rem, 16 to 60), **Corner radius**, **Shadow** (**None**, **Soft**, or **Strong**), and **Page dimming**, the percentage the page behind darkens (up to 90).

A calendar block with its own text or background colour passes them to its popup, unless the block sets popup colours of its own.

## Filters

These options apply to calendars that have filters turned on in their block settings. **What the filter bar offers**, **Day and attribute filters**, **Toggle label**, and **Choices look like** are covered in [Filters and search](/Feriae/docs/calendar/filters-and-search/).

The filter bar's colours are set here too: **Filter bar background**, **Filter bar border**, and the "More filters" toggle's background, border, and corner radius. These three take the toggle's label as their name, so if you rename the toggle, the labels follow.

## Styling one block

The Calendar, Upcoming Events, and Event Details blocks each have the same options in their **Styles** tab, for that block only. A block's choice beats the site's; anything it leaves alone follows **Events → Settings → Appearance**, then the theme. Two calendars on one site can look different.

![A calendar block in the editor with its own accent and today marker colours, set in the block's Styles tab](~/assets/screenshots/screenshot-17.png)

- **Color**: the block's own **Text**, **Background**, and **Link** colours, then Feriae's colours (**Accent**, **Borders**, **Focus ring**, the popup's and the filter bar's colours, and so on). Each colour shows once you add it from the panel's **⋮** menu.
- **Typography**, **Dimensions**, and **Borders**: WordPress's own controls for the block, including font family, weight, and line height.
- **Calendar**, **Popup**, and **Filters** (Calendar block), **Event list** (Upcoming Events), and **Details and forms** (Event Details): shapes, sizes, and styles. Add each from the panel's **⋮** menu; **Reset all** in that menu clears them.

What the popup and filter bar contain, and the default event colour, are set for the whole site only.

