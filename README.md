# Feriae

Open-source events for WordPress, built to replace calendar plugins that lock features behind paid add-ons. The calendar is the core; RSVP, tickets, recurring events, calendar import, and series are modules you switch on, all free.

![Feriae: a month calendar on desktop that becomes an agenda on phones](.wordpress-org/screenshot-1.png)

**[Try it in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/Feriae/main/.wordpress-org/blueprints/blueprint.json)** to test the plugin in your browser, with nothing to install. The demo loads sample events, venues, and coloured categories for the current month, and you're logged in as an administrator, so you can try the editor and the setup wizard too.

- **Website and docs:** [bmx269.github.io/Feriae](https://bmx269.github.io/Feriae/)
- **Requires:** WordPress 7.1+, PHP 8.2+ (tested up to 7.2)
- **License:** GPLv2 or later
- **Author:** [Trent Stromkins](https://github.com/bmx269), with support from [Affinity Bridge](https://affinitybridge.com/)
- **Security:** [how Feriae protects bookings and payments](https://bmx269.github.io/Feriae/security/), and [how to report an issue](SECURITY.md)

## Getting started

1. **Install and activate.** Upload the zip under **Plugins → Add New Plugin → Upload Plugin**, or build it from source (see **Development**).
2. **Run the setup wizard.** It opens after activation. Choose where events live: a dedicated Events post type, post types you already have, or both. Existing posts are never changed.
3. **Switch on modules.** Under **Events → Settings → Modules**, turn on RSVP, Tickets, Series, or Calendar import. Modules that are off don't load.
4. **Add an event.** Set its dates, venue, and organizers in the editor sidebar, then add the Calendar block to a page, or use the events archive.

![Ticket types on an event page, each with a price and places left](.wordpress-org/screenshot-8.png)

## Features

- **Events on any post type:** a dedicated Events post type, dates on post types you already have, or both
- **Calendar views:** month, week, day, and list, with multi-day bars and a filter bar you set up under **Settings → Filters**: search, category, date shortcuts, venue, free events, day of the week, event attributes, and ACF fields, each as a dropdown, radio buttons, checkboxes, or buttons. Filters apply as they're chosen, and fold into a sheet on phones. Views are server-rendered links that work without JavaScript; the Interactivity API upgrades them to in-place navigation
- **Event popup:** choose what it shows and in what order, with text or icon labels. It shows exactly what calendar apps get from the iCal feed
- **Theming without code:** **Settings → Appearance** covers colours, borders, grid lines, shapes, text sizes, forms, the popup, the list style, and the filter bar, with a live preview. Each block's **Styles** tab has the same options for that block alone. Anything left alone follows your theme
- **Recurring events:** daily to yearly rules (iCal RRULE), skipped and extra dates, and editing one date or the rest of a series. Cancel or postpone one date or the whole event
- **Calendar import:** Google Calendar, Outlook, Apple Calendar, or any iCal feed, kept in sync with no API keys. One-off `.ics` files too
- **RSVP and tickets:** capacity, guests, waitlists, attendee questions with consent boxes, per-date places, passes with QR codes, and a guest list per date for check-in at the door. Pay at the door, with Stripe, or with PayPal, and no platform fees. See [docs/payments.md](docs/payments.md)
- **Your choice of editor:** the block editor (fields in the sidebar) or the classic editor (the same fields in a box)
- **Fast at library scale:** with 5,000 events a month view costs 2 more queries than a plain page. See **Performance**
- **Accessible:** automated WCAG 2.2 AA checks on every calendar view, the popup in each label style, the filters, and the admin screens
- **Open APIs:** PHP functions, hooks, a module registry, REST with a schema for every route, the Abilities API, Block Bindings, and editor SlotFills
- **Automation:** scripts, automation tools, and AI assistants can list, create, and cancel events through WordPress's Abilities API, limited to what their WordPress user can do. See [Automation and AI assistants](https://bmx269.github.io/Feriae/docs/developers/automation/)

## Screenshots

| | |
| --- | --- |
| ![Event page with date, venue, organizer, cost, and calendar links](.wordpress-org/screenshot-2.png) | ![List view of past events, grouped by month](.wordpress-org/screenshot-3.png) |
| Event details: date, venue with map link, organizer, cost, and Add to Google Calendar / .ics | List view, grouped by month, with past and upcoming events |
| ![Event panel in the block editor sidebar](.wordpress-org/screenshot-4.png) | ![Setup wizard asking where events should live](.wordpress-org/screenshot-5.png) |
| Event panel in the editor: dates, timezone, venue and organizers (type a name to create one), cost | Setup wizard: a dedicated Events post type, existing post types, or both |
| ![Module settings](.wordpress-org/screenshot-6.png) | ![RSVP form on an event page](.wordpress-org/screenshot-7.png) |
| Settings, built on the WordPress Design System; modules switch features on and off | RSVP: places left, guests, and a "not going" option. Works without JavaScript and on cached pages |
| ![Ticket types on an event page](.wordpress-org/screenshot-8.png) | ![A full event offering its waitlist](.wordpress-org/screenshot-9.png) |
| Tickets: several types per event with price, capacity, and sale window; pay at the door, Stripe, or PayPal | Waitlist: a full event takes names and confirms them automatically when a place frees up |

### Popup, theming, and editing

The same calendar with and without these options, all set under **Events → Settings**.

| | |
| --- | --- |
| ![Event popup with text labels](.wordpress-org/screenshot-10.png) | ![Event popup with icon labels and a Get tickets button](.wordpress-org/screenshot-11.png) |
| Popup with **text labels**, like a calendar app's event view: date, place, organizer, cost, description, a registration button, and calendar links | Popup with **icon labels**. With the Tickets module on, events with tickets get a Get tickets button (RSVP events get RSVP) |
| ![The month calendar with theme defaults](.wordpress-org/screenshot-1.png) | ![The month calendar themed under Settings → Appearance](.wordpress-org/screenshot-12.png) |
| **Theme defaults**: the calendar follows your theme's colours and fonts; multi-day events are one bar | **Themed** under Appearance: accent, grid, shaded days, square events filled in their colour, filters shown inline as buttons |
| ![List view with filled cards](.wordpress-org/screenshot-13.png) | ![Appearance settings beside a live preview](.wordpress-org/screenshot-14.png) |
| List view with each event **filled in its category colour** (or a coloured date tile, or a stripe) | **Appearance settings** beside a live preview of your calendar; changes show before you save |
| ![Choosing what the popup shows](.wordpress-org/screenshot-15.png) | ![Events in the classic editor](.wordpress-org/screenshot-16.png) |
| **Popup contents**: turn each detail on or off and put them in order | **Block editor off**: events in the classic editor, with the same fields in a box (compare the block editor sidebar above) |
| ![A calendar block's Styles tab with its own accent and today colours](.wordpress-org/screenshot-17.png) | ![The check-in guest list for one date](.wordpress-org/screenshot-18.png) |
| **One block, its own look**: each Calendar, Upcoming Events, and Event Details block has the Appearance options in its **Styles** tab | **Check-in**: pick a date, then tap people in from its guest list, parties together. A pass scan finds them faster |

### Filters

Visitors narrow the calendar down by search, category, date, venue, free events, audience, or your own ACF fields. You choose which, and how each looks.

| | |
| --- | --- |
| ![The filter bar with two filters in use](.wordpress-org/screenshot-19.png) | ![The filters in a sheet on a phone](.wordpress-org/screenshot-20.png) |
| On a computer each choice updates the calendar at once. Filters in use show as **chips** you can remove one at a time | On a phone the bar folds into a **Filters** button that opens a sheet, with **Show events** at the bottom |
| ![Settings → Filters](.wordpress-org/screenshot-21.png) | ![A calendar block with its own colours in the Styles tab](.wordpress-org/screenshot-17.png) |
| **Settings → Filters**: turn each filter on or off, order them, and choose a dropdown, radio buttons, checkboxes, or buttons | Each Calendar block can also have its **own filters and colours**, set in the block's sidebar |

## Performance

We measured Feriae against the events plugins two real sites used before, each before and after moving its events to Feriae. Each site was tested with the same database, theme, and other plugins, and only one events plugin active. The numbers are medians of 15 requests after 3 warm-ups, with page caching off and no object cache, read from the `Server-Timing` header that [dev/bench/](dev/bench/) adds. After the warm-ups, each plugin's own caches are filled; Feriae's calendar pages come from its stored calendar HTML, which an edit replaces on the next request.

We report queries, database time, and peak memory because they held steady from run to run. Total PHP time didn't: on both sites the other plugins (40 and 37 of them) take most of each request, and the same page varied by up to 250 ms between runs.

### Site A: a calendar plugin with Pro add-ons

Site A ran a popular calendar plugin with its Pro, filter bar, and category colour add-ons, and has 97 events.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/performance/site-a-dark.svg">
  <img alt="Line charts of queries, database time, and peak memory on six pages. Feriae's line sits below the previous plugin's on every page: 26% fewer queries, 23% less database time, and 30% less memory in total." src="docs/performance/site-a-light.svg">
</picture>

<details>
<summary>The numbers</summary>

| Page | Queries (before → Feriae) | DB time | Peak memory |
| --- | --- | --- | --- |
| Month view | 226 → 161 (−29%) | 32.5 → 23.1 ms | 24.6 → 16.7 MB |
| Next month | 214 → 161 (−25%) | 29.8 → 23.4 ms | 24.1 → 16.7 MB |
| List view | 228 → 161 (−29%) | 31.6 → 23.6 ms | 24.9 → 16.7 MB |
| Category filter | 242 → 161 (−33%) | 32.0 → 22.5 ms | 24.4 → 16.7 MB |
| Single event | 194 → 164 (−15%) | 24.5 → 22.9 ms | 22.2 → 16.8 MB |
| iCal feed | 66 → 53 (−20%) | 9.3 → 8.0 ms | 19.1 → 14.3 MB |

</details>

The previous plugin also slowed pages that show no events. On the home page, against the same site with no events plugin, it added 43 queries and 7.4 MB. Feriae added no queries and 0.6 MB.

### Site B: a registration plugin

Site B ran an event registration and ticketing plugin, and has 100 events (38 published), 13,302 registrations, and 5,114 orders. A separate calendar plugin stays active in both runs because the site also uses it.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/performance/site-b-dark.svg">
  <img alt="Line charts of queries, database time, and peak memory on four pages. Feriae uses less database time and memory on every page, and fewer queries on all but the orders screen, which loads 50 rows to the previous plugin's 10." src="docs/performance/site-b-light.svg">
</picture>

Feriae's attendee and order screens load the page, then fetch rows over REST. The chart adds the two requests together; the table shows them separately. The previous plugin's screens show 10 rows. Feriae's first REST request returns 50, which is why its orders screen runs more queries in total.

<details>
<summary>The numbers</summary>

| Page | Queries (before → Feriae) | DB time | Peak memory |
| --- | --- | --- | --- |
| Event page with tickets | 463 → 372 (−20%) | 107.9 → 89.1 ms | 46.8 → 42.1 MB |
| Admin: events list | 512 → 331 (−35%) | 113.6 → 54.0 ms | 44.9 → 40.0 MB |
| Admin: registrations / attendees | 639 → 302 + 156 | 169.6 → 47.7 + 25.4 ms | 45.5 → 39.2 MB |
| Admin: transactions / orders | 411 → 302 + 139 | 144.2 → 48.2 + 19.4 ms | 42.9 → 39.2 MB |

</details>

On an admin screen unrelated to events (the Posts list), the previous plugin added 14 queries and 3.6 MB over no events plugin. Feriae added 3 queries and 0.5 MB.

### At scale

Two real sites only show so much. `npm run bench` starts Playground with 5,000 generated events. There a month view costs 2 more queries than a plain page, because listings read one indexed table and batch-load what they render. `PerformanceTest` fails the build if a view's query count grows with the number of events.

*The previous plugins measured on 2026-11-27, Feriae on 2026-11-28, with DDEV on an Intel Core i9-9900K, MariaDB 10.11, and WordPress 7.1.5, under PHP 8.2 (site A) and 8.4 (site B). Your numbers will differ. To compare your own site, follow [dev/bench/README.md](dev/bench/README.md) before and after an import.*

## How it works

- **One table for dates.** Post meta describes an event; the `feriae_occurrences` table says when it happens, one row per date. Every listing reads that table through indexed columns and never uses `meta_query`, then batch-loads what it renders.
- **Derived, never canonical.** The table is rebuilt from posts and meta at any time (`wp feriae rebuild`), so a failed import or upgrade never loses data. Recurrence is a generator that returns one row per date, so views, REST, iCal, and attendees don't need to know about it.
- **Server-rendered.** The Calendar, Upcoming events, and Event details blocks render in PHP. Navigation is plain links marked `noindex,follow`, months are clamped to five years either way, and the popup is a native `<dialog>` filled from data on the link.
- **Theme-friendly.** No global typography or colours. Every visual option is a `--feriae-*` custom property that defaults to theme.json presets, set site-wide from Settings → Appearance or per block from its design attribute. Block themes get Site Editor templates; classic themes get a PHP archive template that can be overridden at `your-theme/feriae/archive.php`.
- **Modules.** Each feature is a module registered through `feriae/modules`. A module that's off adds no menus, panels, or front-end output, and third-party plugins register their own the same way.

[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) documents the data model, hooks, and performance contract in full.

## Development

```bash
npm install
npm run build          # or: npm start (watch)
npm run playground     # WordPress Playground with the plugin and sample events
npm run bench          # Playground with 5,000 generated events; add ?feriae_bench=1 to a page
npm run lint:js
composer phpstan       # static analysis, after composer install
```

### Tests

```bash
composer install && composer test:install   # one-time: WordPress + test library + SQLite drop-in in .wp-tests/
npm run test:php                            # PHPUnit integration tests, including query-count budgets
npm run test:e2e                            # Playwright against WordPress Playground
```

No Docker or MySQL is needed: PHPUnit runs WordPress on the official SQLite drop-in, and the end-to-end tests boot Playground. The same suites and PHPStan run in GitHub Actions on every pull request.

`tests/phpunit/integration/PerformanceTest.php` fails if rendering cost grows with the number of events (an N+1 query), so performance regressions are caught like any other bug.

The built `build/` directory is not committed. Run `npm run build` after cloning, or use `npm run plugin-zip` to make an installable zip.

### WP-CLI

```bash
wp feriae rebuild     # rebuild the occurrences table (after bulk imports)
wp feriae stats       # row counts and EXPLAIN plans for hot queries
wp feriae generate --count=5000   # load-test data; never on production
```

### Documentation

- [User and developer docs](https://bmx269.github.io/Feriae/docs/), built from [`site/`](site/) (Astro and Starlight; `cd site && npm install && npm run dev`). [`site.yml`](.github/workflows/site.yml) publishes it to GitHub Pages.
- [Architecture](docs/ARCHITECTURE.md) and [roadmap](docs/ROADMAP.md). Photo and map views are planned next.

### Extending

```php
// Add a module that site owners can toggle in Events → Settings → Modules.
add_filter( 'feriae/modules', function ( array $modules ) {
	$modules[] = new My_Zoom_Module(); // extends Feriae\Modules\AbstractModule
	return $modules;
} );

// Query events anywhere.
foreach ( feriae_get_upcoming( 5, array( 'categories' => array( 12 ) ) ) as $occurrence ) {
	echo esc_html( get_the_title( $occurrence->event_id ) . ': ' . feriae_format_range( $occurrence ) );
}
```

The full list of hooks and APIs is in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md#extension-apis). For a complete add-on to copy, see [examples/feriae-online-events](examples/feriae-online-events/).

From outside WordPress, the same calendar is open over HTTP. With no input this returns the next 20 events:

```bash
curl 'https://example.org/wp-json/wp-abilities/v1/abilities/feriae/list-events/run'
```

Each `feriae/v1` REST route describes its replies: send it an `OPTIONS` request to read the JSON Schema. The schemas are in [inc/Rest/Schemas.php](inc/Rest/Schemas.php), and the PHPUnit suite checks replies against them.

## Releasing

Bump the version in `package.json`, the plugin header, the `VERSION` constant, and the readme's Stable tag, and add a changelog entry to `readme.txt`. `bash bin/build-zip.sh` builds `dist/feriae.zip`, the package for WordPress.org. [docs/wordpress-org.md](docs/wordpress-org.md) lists the checks to run first (PHPUnit, Playwright, PHPStan, Plugin Check) and the SVN steps.

## Support and contributing

- **Questions and bugs:** [GitHub issues](https://github.com/bmx269/Feriae/issues)
- **Security issues:** report them privately from the **Security** tab. See [SECURITY.md](SECURITY.md).
- **Contribute:** pull requests are welcome against `main`. For anything larger than a small fix, open an issue first. See [Contributing](https://bmx269.github.io/Feriae/docs/developers/contributing/).

## About the name

Feriae is pronounced **FAIR-ee-eye** (/ˈfɛri.aɪ/).

In ancient Rome, *feriae* were the days set aside for festivals and public gatherings, when ordinary business paused and people came together. The word is the root of the English "fair" and the Spanish *feria*. A plugin for publishing the days your community gathers seemed a fitting place for it.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for the full notes, including what's coming in the next version.
