---
title: Installation
description: What Feriae needs to run, how to install and activate it, and how to try it first in WordPress Playground.
sidebar:
  order: 1
---

Feriae is a single WordPress plugin. The calendar is the core, and features such as RSVP, tickets, and recurring events are modules you switch on later, all free. The one paid product is [Feriae Migrate](/Feriae/migrate/), an add-on that moves existing sites from The Events Calendar, Event Espresso, or Events Manager.

## Requirements

- WordPress 7.1 or later (tested up to 7.2)
- PHP 8.2 or later

Feriae works with block themes and classic themes. It doesn't need any other plugin.

## Try it before you install

You can test Feriae in your browser without installing anything. [Open the demo in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/Feriae/main/.wordpress-org/blueprints/blueprint.json).

The demo loads sample events, venues, and coloured categories for the current month and opens on the calendar. You're logged in as an administrator, so you can open the editor, change settings, and run the setup wizard from **Events → Settings → Run setup wizard**. Nothing you do there touches a real site.

![A month calendar on a desktop screen, and the same calendar as an agenda list on a phone](~/assets/screenshots/screenshot-1.png)

## Install the plugin

Feriae is in development and isn't listed in the WordPress.org plugin directory yet. The source code is on [GitHub](https://github.com/bmx269/Feriae). The repository doesn't include the built files, so an installable zip has to be built from it with `npm install` and then `npm run plugin-zip`.

Once you have the zip file:

1. In WordPress, go to **Plugins → Add New Plugin** and choose **Upload Plugin**.
2. Choose the zip file and select **Install Now**.
3. Select **Activate**.

## What happens on activation

When you activate Feriae on its own, WordPress takes you straight to the setup wizard. If you activate it together with other plugins (bulk activation), there's no redirect. Instead, a notice at the top of the admin says "Feriae is active. Answer a few questions to set it up for your site." with a **Run setup** button. The notice stays until setup is finished or skipped.

Activation doesn't change any of your existing posts or pages. See [Setup wizard](/Feriae/docs/getting-started/setup-wizard/) for what the wizard asks.

If you skip the wizard, Feriae uses its defaults: a dedicated Events post type at `/events/`, the month view as the default, and the **iCal export** and **Recurring events** modules switched on. You can change all of this later under **Events → Settings**.

## Moving from another events plugin

If your site already has events in The Events Calendar, Event Espresso, or Events Manager, the setup wizard notices them and offers to import them. See [Moving from The Events Calendar](/Feriae/docs/migrate/the-events-calendar/) and [Moving from Event Espresso](/Feriae/docs/migrate/event-espresso/).

## Removing the plugin

By default, deleting Feriae keeps your event data. To remove it, turn on **Delete all event data when the plugin is deleted** under **Events → Settings → Advanced** before you delete the plugin. That removes events, venues, organizers, categories, and settings. On existing post types (such as Posts) only the event fields are removed; the posts themselves are kept.
