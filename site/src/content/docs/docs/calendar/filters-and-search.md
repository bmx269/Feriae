---
title: Filters and search
description: The filter bar above the calendar, which filters it offers and how each looks, how filters combine, and how visitors use them on a computer and a phone.
sidebar:
  order: 5
---

The filter bar sits above the calendar and lets visitors narrow it down. You choose which filters it offers, in what order, what each is called, and how each one looks. It's on for every Calendar block unless you turn off **Show filter and search** in the block's settings (or use `filters="no"` in the shortcode).

![A month calendar's filter bar with search, category, date shortcuts and a Free events only switch, and below it "6 events match" with Community and Free events only chips and Clear all](~/assets/screenshots/screenshot-19.png)

## Choosing the filters

Go to **Events → Settings → Filters**. Each filter has a switch to show it, and when it's on:

![The Filters tab: each filter with a switch, a label, how it's shown, its placement, and up and down arrows](~/assets/screenshots/screenshot-21.png)


- **Label**: what visitors see. Leave it empty to keep the default name.
- **Shown as**: how visitors choose. See [How each filter looks](#how-each-filter-looks).
- **Placement**: in the **Filter bar**, or under **More filters**.
- **Move up** and **Move down** put the filters in order.

The filters you can offer:

| Filter | What it does |
| --- | --- |
| **Search events** | Matches words in event titles, excerpts, and content, up to 100 characters. |
| **Category** | Every category that has events. Subcategories are indented under their parents, and choosing a category includes its subcategories' events. |
| **When** | Today, Tomorrow, This weekend, This week, and Next 30 days. Choosing one shows those dates as a list, so it appears only on calendars with a list view. |
| **Venue** | Your venues, by name. |
| **Free events only** | Events with a cost of 0 or "Free", or with only free tickets or RSVP. An event with any paid ticket type is never free. Events with no cost and no tickets don't count as free. |
| **Day of the week** | Each day, starting on your site's first day of the week. |
| One per [event attribute](/Feriae/docs/getting-started/venues-organizers-categories/#event-attributes) | Such as Audiences. Each lists its choices that are in use. |
| One per ACF field | See [Custom fields (ACF)](#custom-fields-acf). |

Search, Category, Day of the week, and event attributes are on to start with. The rest are off until you turn them on. A filter with only one choice to offer (one venue, say) doesn't appear, because one choice isn't a choice. If every filter is off, the filter bar doesn't appear.

When a Calendar block is limited to some categories, its Category filter only offers those categories and their subcategories.

### One calendar, its own filters

Each Calendar block can offer a different set. In the block's settings sidebar, open **Filters** and turn off **Use the site's filters**. The block then starts from the site's list, and you can change it in the same way. Turn the switch back on to follow **Settings → Filters** again.

## How each filter looks

| Shown as | Visitors choose | Good for |
| --- | --- | --- |
| **Dropdown** | One value from a menu | Long lists, like categories or venues |
| **Radio buttons** | One value, all in view | Short lists |
| **Checkboxes** | Any number of values | Days, audiences, anything people combine |
| **Buttons** | Any number, as pills that switch on and off (one, for When) | Short lists in the bar |

Search is always a search box, and Free events only is always an on/off switch.

## More filters

Filters placed under **More filters** sit behind a toggle. The **More filters** section of the Filters tab chooses how it behaves:

- **Behind a toggle, open while in use** (the default): closed until one of its filters is applied
- **Behind a toggle, closed**
- **Behind a toggle, open**
- **Always shown, no toggle**

**Toggle label** renames it. The toggle has an arrow that turns when it opens, and its label counts the filters in use under it, for example "More filters (2)".

## Using the filters

On a computer or tablet, each choice applies as soon as it's made, and search applies when the visitor stops typing. Keyboard focus stays on the control they were using. Screen readers hear how many events match after each change.

Above the calendar, each filter in use shows as a chip, with the number of events that match. Selecting a chip removes that filter. **Clear all** removes every one.

Within one filter, any chosen value matches: choosing Saturday and Sunday shows events on either day. Different filters must all match: Saturday plus the Kids audience shows only Saturday events for kids.

Filters stay applied as visitors move between months, weeks, and views. Filtering starts the list view again at its first page.

When the calendar shows its colour legend, each category in the legend links to the calendar filtered to that category.

## On phones

On narrow screens the filter bar folds into one **Filters** button, which shows how many filters are in use, for example "Filters (2)". It opens the filters in a sheet from the bottom of the screen. Visitors make their choices and select **Show events**. **×** or the Escape key closes the sheet without applying.

## Custom fields (ACF)

With [Advanced Custom Fields](https://wordpress.org/plugins/advanced-custom-fields/) active, each ACF field on your event post types that holds a fixed list of choices can be a filter: Select, Radio Button, Checkbox, and Button Group fields, plus True / False fields as an on/off switch. They appear at the end of the list under **Settings → Filters**, off to start with.

The filter offers the field's choices, by their labels. A field's name becomes part of the calendar's address (`?feriae_acf_room=a`), so ACF fields whose names have capital letters or spaces aren't offered.

## How choices look

**Events → Settings → Appearance → Filters** sets the filter bar's look: its background and border, the More filters toggle's background, border, and corner radius, and **Choices look like**, which can show every checkbox group as buttons. See [Appearance](/Feriae/docs/calendar/appearance/).

## Without JavaScript

The filter bar is an ordinary form with a **Show events** button, so filtering works without JavaScript, and a filtered calendar has its own address that visitors can bookmark or share. Search engines are asked not to index filtered pages.
