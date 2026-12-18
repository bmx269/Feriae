---
title: Sample add-on
description: A small, complete add-on module to copy when you build your own.
sidebar:
  order: 5
---

The Feriae repository includes a sample add-on, [Feriae Online Events](https://github.com/bmx269/Feriae/tree/main/examples/feriae-online-events). It adds an **Online meeting link** to events and shows it on the event page, in the event popup, and in calendar apps until the event ends. People who RSVP "going" also get it in their confirmation email, and an event can keep the link private so it goes only there. It is about 400 lines, most of them comments, needs no build step, and runs against Feriae's test suite, so it stays correct as Feriae changes.

## Try it

1. Copy `examples/feriae-online-events/` to `wp-content/plugins/` on a site with Feriae active.
2. Activate **Feriae Online Events (example)** under **Plugins**.
3. Switch on **Online events** under **Events → Settings → Modules**.
4. Edit an event. The Event panel has an **Online meeting link** field, in the block editor and in the classic editor.

## How it's built

```text
feriae-online-events/
├── feriae-online-events.php   Registers the module with the feriae/modules filter
├── includes/class-module.php  The module: id, label, description, and boot()
├── assets/editor.js           The editor field, as a fill in FeriaeEventPanel
├── uninstall.php              Deletes the add-on's meta when it is deleted
└── readme.txt                 The WordPress.org readme
```

The main file only registers the module. It loads the module class inside the `feriae/modules` callback, because `Feriae\Modules\AbstractModule` only exists while Feriae is active. The `Requires Plugins: feriae` header stops WordPress activating it without Feriae.

The module's `boot()` adds five hooks, and runs only while a site owner has the module switched on:

| Hook | What the sample does with it |
| --- | --- |
| `feriae/meta_fields` | Registers `_feriae_online_events_url` and `_feriae_online_events_private` on every event post type, saved over REST. The link's sanitizer keeps only full `http(s)://` addresses, so "TBD" is dropped instead of becoming `http://tbd`. `'feriae_private' => true` keeps the link out of REST responses for anyone who can't edit the event. |
| `feriae/editor/enqueue` | Loads `editor.js` on event screens, in either editor. |
| `feriae/event_details/rows` | Adds an **Online** row with a **Join the meeting** link to the event page. |
| `feriae/calendar_entry/links` | Adds **Join online** to the popup's buttons and to the description calendar apps receive. |
| `feriae/rsvp/email` | Adds the link to the confirmation email of people who RSVP "going". |

Its `remove_data()` deletes the meta when the site owner deletes Feriae with its data. Deleting the add-on on its own runs `uninstall.php`, which does the same.

The link is hidden for dates that are over, cancelled, or postponed, using the occurrence's `has_ended()` and `is_called_off()`.

Anything on the event page, in the popup, or in a calendar feed is public. With **Only for people who RSVP** switched on, the sample leaves the link out of all three and sends it only in the confirmation email. Visitors RSVP without an account, so a page can't tell who has RSVP'd; the email is the one place only they see. People who RSVP'd before the link was added get it the next time they change their RSVP. If your add-on handles anything private, follow the same rule: keep it out of the page, the popup, and the feeds, and mark its field `'feriae_private'` so the REST API doesn't hand it out either.

To find the date an RSVP is for, the sample calls `feriae_attendee_occurrence()` from Feriae's [PHP API](/Feriae/docs/developers/php-api/#attendees) rather than Feriae's internal classes, whose signatures can change.

`editor.js` registers a plugin with `scope: 'feriae'` and renders a `Fill` named `FeriaeEventPanel`. The fill receives the event's `meta` and `setMeta`, and whatever `setMeta` changes is saved with the post. The field checks the link as it's typed and shows an error if it isn't a full address, using the same test as the server's sanitizer. The help text says who can see the link. It uses the `wp.*` globals, so it runs as written; with `@wordpress/scripts` you can write the same component in JSX.

## Make it yours

1. Rename the folder, the main file, the `FeriaeOnlineEvents` namespace, and the `feriae-online-events` text domain.
2. Give the module a new `id()`, prefixed like the plugin (`feriae-online-events` here). Sites store it when the module is switched on, so don't change it after release.
3. Rename the meta keys in `class-module.php`, `editor.js`, and `uninstall.php` with your own prefix.
4. Replace the hooks in `boot()` with the ones you need from the [hooks reference](/Feriae/docs/developers/hooks/).

If your module needs its own tables or options, create them in `install()` and bump `version()` when they change; see [Writing a module](/Feriae/docs/developers/modules/#how-modules-boot).
