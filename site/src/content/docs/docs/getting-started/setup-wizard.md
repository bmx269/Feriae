---
title: Setup wizard
description: The four steps of the Feriae setup wizard and what each choice does.
sidebar:
  order: 2
---

The setup wizard runs after you activate Feriae. It asks where events should live, where the calendar should appear, and which features you want. Every answer can be changed later under **Events → Settings**, and you can run the wizard again from **Events → Settings → Run setup wizard**.

The wizard has four steps: **Event content**, **Calendar**, **Features**, and **Done**. You can go **Back** at any point, or choose **Skip setup and use the defaults** to leave the wizard and go to the settings screen.

![The setup wizard asking where events should live](~/assets/screenshots/screenshot-5.png)

## Step 1: Where should events live?

You can create a dedicated Events post type, add event dates to post types you already use, or both.

**Create an Events post type** adds an Events menu to the admin with its own archive page. It's on by default. Turning it off later hides existing events but doesn't delete them. With it on, you also choose:

- **Edit events with**: **The block editor** (event details in the editor sidebar) or **The classic editor** (a plain text editor with the event details in a box below it). The classic editor suits events moved from The Events Calendar, whose content was written that way.
- **Events URL slug**: the address of the events archive. The default is `events`, so the calendar lives at `yoursite.com/events/`.

**Add events to existing post types** lists your site's public post types, such as Posts and Pages, with the number of published items in each. Tick any you want. An Event panel then appears in the editor for those types. Existing posts aren't changed: an item only becomes an event once you give it a date.

If you tick any existing types, one more switch appears: **Use the event template for events in existing post types**. When on, dated posts in those types use the Single Event template instead of their usual one. It's off by default so existing posts keep their look.

### Importing from another plugin

If the wizard finds events from The Events Calendar, Event Espresso, or Events Manager on your site, this step starts with a notice such as "Moving from Event Espresso?". It says how many events it found. With the [Feriae Migrate](/Feriae/migrate/) add-on active, an **Import from …** link opens its importer; without it, the notice links to **About Feriae Migrate**, and you can set Feriae up now and move the events later. See [Moving from The Events Calendar](/Feriae/docs/migrate/the-events-calendar/) and [Moving from Event Espresso](/Feriae/docs/migrate/event-espresso/).

## Step 2: Where should the calendar appear?

Choose a **Calendar location**:

- **The Events archive at** your events address. This option only shows when the Events post type is on.
- **Create a "Calendar" page with the calendar block**. The wizard publishes a new page titled Calendar that holds the Calendar block with its colour legend.
- **An existing page**. Pick the page from **Calendar page**. It should contain the Calendar block.

You also choose the **Default view**: **Month grid**, **Week**, **Day**, or **List**. When you pick an existing page, this step also asks what happens **When someone selects an event**: **Go to the event page** or **Show a summary popup**. See [Event popup](/Feriae/docs/calendar/popup/).

The calendar page is also used for "View all events" links and the iCal feed.

## Step 3: Which features do you want?

This step lists the modules, each with a switch and a short description. Modules that others depend on are switched on automatically. See [Modules](/Feriae/docs/getting-started/modules/) for what each one adds.

## Step 4: You're all set

The last step links to what to do next:

- **Add your first event** (when the Events post type is on)
- a link for each existing post type you chose, such as **Open any item in Posts and set a date in the Event panel**
- **Add a venue**
- **View your calendar**

**Review all settings** takes you to **Events → Settings**.
