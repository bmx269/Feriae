# Feriae Online Events (example)

A small, complete Feriae add-on to copy when you write your own. It adds an **Online meeting link** to events and shows it on the event page, in the event popup, and in calendar apps until the event ends. People who RSVP "going" also get it in their confirmation email.

Those three places are public. Switch on **Only for people who RSVP** to keep the link off them and send it only by email.

It uses the same module system as Feriae's own RSVP, tickets, and recurring events, so a site owner switches it on and off under **Events → Settings → Modules**.

## Try it

1. Copy this folder to `wp-content/plugins/feriae-online-events/` on a site with Feriae active.
2. Activate **Feriae Online Events (example)** under Plugins.
3. Go to **Events → Settings → Modules** and switch on **Online events**.
4. Edit an event. The Event panel now has an **Online meeting link** field.

## What's in it

| File | What it shows |
| --- | --- |
| `feriae-online-events.php` | Registering a module with the `feriae/modules` filter, and loading its class only when Feriae is active. |
| `includes/class-module.php` | The module: its id, label, and description, and the hooks it adds in `boot()`. |
| `assets/editor.js` | A field in Feriae's Event panel, in the block editor and the classic editor, with no build step. |
| `uninstall.php` | Deleting the add-on's own data when it is deleted under Plugins. |
| `readme.txt` | The readme WordPress.org reads, with `Requires Plugins: feriae`. |

The module adds five hooks. Each is one way to extend Feriae:

| Hook | Used for |
| --- | --- |
| `feriae/meta_fields` (filter) | Registers the link and the private option as event meta, saved through the REST API like Feriae's own fields. The link keeps only full `http(s)://` addresses, and `'feriae_private' => true` keeps it out of REST responses for anyone who can't edit the event. |
| `feriae/editor/enqueue` (action) | Loads `editor.js` wherever Feriae's event panel loads. |
| `feriae/event_details/rows` (filter) | Adds an "Online" row to the details on the event page. |
| `feriae/calendar_entry/links` (filter) | Adds a "Join online" button to the popup and a line to the description calendar apps receive. |
| `feriae/rsvp/email` (filter) | Adds the link to the confirmation email of people going. |

## How a module runs

- Feriae collects modules from the `feriae/modules` filter and boots the enabled ones on `plugins_loaded`, priority 20.
- `boot()` runs on every request while the module is on, and never while it's off, so hooks inside it need no "is this enabled?" checks.
- `requires()` lists other module ids this one needs; switching it on boots them too.
- `install()` runs the first time the module boots and again whenever `version()` changes. Use it to create tables or default options.
- `remove_data()` runs when the site owner deletes Feriae with its data, whether or not the module is on, and without `boot()`. The sample deletes its meta there. Deleting the add-on on its own runs `uninstall.php`, which removes the same keys.
- Use the functions in Feriae's [PHP API](https://bmx269.github.io/Feriae/docs/developers/php-api/), such as `feriae_get_event()` and `feriae_attendee_occurrence()`, rather than Feriae's internal classes. Their signatures stay the same between minor releases.

## Make it yours

1. Rename the folder, the main file, the `FeriaeOnlineEvents` namespace, and the `feriae-online-events` text domain.
2. Give the module a new `id()`, prefixed like the plugin (`feriae-online-events` here). It's stored in the site's settings, so don't change it after release.
3. Rename the meta keys `_feriae_online_events_url` and `_feriae_online_events_private` (in PHP, `editor.js`, and `uninstall.php`) with your own prefix.
4. Replace the hooks in `boot()` with the ones you need. The full list is in the [hooks reference](https://bmx269.github.io/Feriae/docs/developers/hooks/).

More: [Writing a module](https://bmx269.github.io/Feriae/docs/developers/modules/).

This example is tested with Feriae's own suite (`tests/phpunit/integration/ExampleModuleTest.php`), so it keeps working as Feriae changes.
