# Feriae

Open-source events for WordPress, built to replace The Events Calendar and its paid add-ons. **Feriae Calendar** is the core; **RSVP**, **Tickets**, recurrence, and more are modules you switch on, all free. Moving an existing site over from The Events Calendar or Event Espresso is **Feriae Migrate**, a paid add-on that funds development.

![Feriae: a month calendar on desktop that becomes an agenda on phones](.wordpress-org/screenshot-1.png)

**[Try it in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/Feriae/main/.wordpress-org/blueprints/blueprint.json)** to test the plugin in your browser, with nothing to install. The demo loads sample events, venues, and coloured categories for the current month, and opens on the calendar. You're logged in as admin, so you can try the setup wizard (**Events → Settings → Run setup wizard**) and the editor too.

- **Website and docs:** [bmx269.github.io/Feriae](https://bmx269.github.io/Feriae/)
- **Requires:** WordPress 7.1+, PHP 8.2+ (tested up to 7.2)
- **License:** GPLv2 or later
- **Status:** in development. The demo is rebuilt from `main` on every push.

- **Events on any post type.** Use a dedicated Events post type, add event dates to post types you already have, or both. Existing posts are never changed.
- **A calendar app's popup.** Choose what the event popup shows and in what order: date, place, organizer, cost, description, and registration, RSVP, or ticket links, with text or icon labels. It shows exactly what calendar apps get from the iCal feed.
- **Theming without code.** Settings → Appearance covers colors, borders and grid lines, shapes, text sizes, the popup, the list style, and the filter bar's contents and look, with a live preview of your calendar. Anything left alone follows your theme.
- **Your choice of editor.** Edit events in the block editor (event fields in the sidebar) or the classic editor (the same fields in a box under the content).
- **Move from another plugin.** With [Feriae Migrate](https://bmx269.github.io/Feriae/migrate/) (paid add-on), The Events Calendar (with or without Pro, version 6 or older), Event Espresso, and Events Manager convert in place, keeping links, with tickets, orders, attendees, and their answers. Run, check, and undo from the admin or WP-CLI. The free plugin's setup wizard tells you what it found, and old links of imported events keep redirecting either way.
- **Fast at library scale.** Listings read one indexed table and batch-load everything they render. With 5,000 events, a month view costs 2 more queries than a plain page. On real sites, pages used 15–35% fewer queries and up to 7.9 MB less memory than with TEC Pro or Event Espresso ([measurements](#performance)).
- **Works without JavaScript.** Calendar views are server-rendered links. The Interactivity API upgrades them to in-place navigation.
- **Theme-friendly.** Blocks inherit your theme.json, the templates are editable in the Site Editor, and classic themes get fallbacks.
- **Recurring events.** Daily, weekly, monthly, or yearly rules (standard iCal RRULE), skipped and extra dates, and editing one date or the rest of a series.
- **Calendar import.** Add a Google Calendar, Outlook, or Apple Calendar by its iCal address and its events stay in sync, repeating events included. No API keys. One-off `.ics` files too.
- **Free RSVP and tickets.** Capacity limits, guests, waitlists, attendee questions (with consent boxes), pay at the door, Stripe, or PayPal, with no platform fees. See [docs/payments.md](docs/payments.md).
- **Accessible.** Automated WCAG 2.2 AA checks run on every calendar view, the open popup in each label style, the filters, and the admin screens.
- **Open APIs.** PHP functions, hooks, a module registry, REST, the Abilities API, Block Bindings, and editor SlotFills.

Requires WordPress 7.1+ and PHP 8.2+.

## About the name

Feriae is pronounced **FAIR-ee-eye** (/ˈfɛri.aɪ/).

In ancient Rome, *feriae* were the days set aside for festivals and public gatherings, when ordinary business paused and people came together. The word is the root of the English "fair" and the Spanish *feria*. A plugin for publishing the days your community gathers seemed a fitting place for it.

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

## Performance

We measured Feriae against the plugins it replaces on two real sites, each before and after moving its events to Feriae. Each site was tested with the same database, theme, and other plugins, and only one events plugin active. The numbers are medians of 15 requests after 3 warm-ups, with page caching off and no object cache, read from the `Server-Timing` header that [dev/bench/](dev/bench/) adds. After the warm-ups, each plugin's own caches are filled; Feriae's calendar pages come from its stored calendar HTML, which an edit replaces on the next request.

We report queries, database time, and peak memory because they held steady from run to run. Total PHP time didn't: on both sites the other plugins (40 and 37 of them) take most of each request, and the same page varied by up to 250 ms between runs.

### The Events Calendar Pro

Site A runs The Events Calendar 6.18 with Pro 7.8, Filter Bar, and Category Colors, and has 97 events.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/performance/tec-dark.svg">
  <img alt="Line charts of queries, database time, and peak memory on six pages. Feriae's line sits below The Events Calendar Pro's on every page: 26% fewer queries, 23% less database time, and 30% less memory in total." src="docs/performance/tec-light.svg">
</picture>

<details>
<summary>The numbers</summary>

| Page | Queries (TEC → Feriae) | DB time | Peak memory |
| --- | --- | --- | --- |
| Month view | 226 → 161 (−29%) | 32.5 → 23.1 ms | 24.6 → 16.7 MB |
| Next month | 214 → 161 (−25%) | 29.8 → 23.4 ms | 24.1 → 16.7 MB |
| List view | 228 → 161 (−29%) | 31.6 → 23.6 ms | 24.9 → 16.7 MB |
| Category filter | 242 → 161 (−33%) | 32.0 → 22.5 ms | 24.4 → 16.7 MB |
| Single event | 194 → 164 (−15%) | 24.5 → 22.9 ms | 22.2 → 16.8 MB |
| iCal feed | 66 → 53 (−20%) | 9.3 → 8.0 ms | 19.1 → 14.3 MB |

</details>

TEC also slows pages that show no events. On the home page, against the same site with no events plugin, TEC added 43 queries and 7.4 MB. Feriae added no queries and 0.6 MB.

### Event Espresso

Site B runs Event Espresso 5.0.60 and has 100 events (38 published), 13,302 registrations, and 5,114 orders. The Events Calendar stays active in both runs because the site also uses it.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/performance/ee-dark.svg">
  <img alt="Line charts of queries, database time, and peak memory on four pages. Feriae uses less database time and memory on every page, and fewer queries on all but the orders screen, which loads 50 rows to Event Espresso's 10." src="docs/performance/ee-light.svg">
</picture>

Feriae's attendee and order screens load the page, then fetch rows over REST. The chart adds the two requests together; the table shows them separately. Event Espresso's screens show 10 rows. Feriae's first REST request returns 50, which is why its orders screen runs more queries in total.

<details>
<summary>The numbers</summary>

| Page | Queries (EE → Feriae) | DB time | Peak memory |
| --- | --- | --- | --- |
| Event page with tickets | 463 → 372 (−20%) | 107.9 → 89.1 ms | 46.8 → 42.1 MB |
| Admin: events list | 512 → 331 (−35%) | 113.6 → 54.0 ms | 44.9 → 40.0 MB |
| Admin: registrations / attendees | 639 → 302 + 156 | 169.6 → 47.7 + 25.4 ms | 45.5 → 39.2 MB |
| Admin: transactions / orders | 411 → 302 + 139 | 144.2 → 48.2 + 19.4 ms | 42.9 → 39.2 MB |

</details>

On an admin screen unrelated to events (the Posts list), Event Espresso added 14 queries and 3.6 MB over no events plugin. Feriae added 3 queries and 0.5 MB.

### At scale

Two real sites only show so much. `npm run bench` starts Playground with 5,000 generated events. There a month view costs 2 more queries than a plain page, because listings read one indexed table and batch-load what they render. `PerformanceTest` fails the build if a view's query count grows with the number of events.

*The Events Calendar and Event Espresso measured on 2026-11-27, Feriae on 2026-11-28, with DDEV on an Intel Core i9-9900K, MariaDB 10.11, and WordPress 7.1.5, under PHP 8.2 (site A) and 8.4 (site B). Your numbers will differ. To compare your own site, follow [dev/bench/README.md](dev/bench/README.md) before and after an import.*

## Status

| Area | Status |
| --- | --- |
| **Phase 1: core foundation** (events on any post type, venues, organizers, category colours, month/list calendar, templates, REST, Abilities, iCal, WP-CLI) | ✅ Done |
| **RSVP**: capacity, guests, deadlines, private change/cancel links, attendee list with CSV export and check-in | ✅ Done |
| **Tickets**: several ticket types per event, pay at the door, Stripe, PayPal, refunds, order emails | ✅ Done |
| **Waitlists** for RSVPs (automatic promotion) and ticket types (time-limited offers), with an organiser screen | ✅ Done |
| **Recurring events**: daily to yearly rules (iCal RRULE), skipped and extra dates, edit one date or the rest of a series | ✅ Done |
| **Attendee fields**: questions per RSVP or ticket type (ten field types, consent boxes), each person's own name and email, saved question sets, answers in the attendee list and CSV | ✅ Done |
| **Series**: group events under a series page, with series passes | ✅ Done |
| **TEC and Event Tickets importer**, in [Feriae Migrate](https://bmx269.github.io/Feriae/migrate/) (paid add-on; Events → Import events, or `wp feriae migrate tec`): in-place conversion with verification and rollback | ✅ Done |
| **Event Espresso importer**, in Feriae Migrate (Events → Import events, or `wp feriae migrate ee`): events, venues, tickets, orders, registrations and answers, wait lists; verification and rollback | ✅ Done |
| **Events Manager importer**, in Feriae Migrate (Events → Import events, or `wp feriae migrate em`): events with recurring and repeating dates, locations, organizers, tags, tickets, bookings and wait lists; verification and rollback | ✅ Done |
| **Privacy tools**: attendee data in WordPress's personal data export and erase | ✅ Done |
| **Event popup**: choose its contents and order, text or icon labels, the same details as the iCal feed, sign-up links, details loaded on demand | ✅ Done |
| **Appearance settings**: colours, borders, shapes, text sizes, popup and list styles, filter bar contents and style, with a live preview | ✅ Done |
| **Editor choice**: block editor or classic editor for events; a plain-text Description for calendar apps | ✅ Done |
| **Multi-day bars** in the month view, and a list that pages back into past events | ✅ Done |
| **Week and day views** | ✅ Done |
| **Event attributes and calendar filters**: lists such as Audiences, filter by attribute and day of the week | ✅ Done |
| **Event status**: cancel or postpone an event, or one date of a repeating event, with a note; bookings close and listings say so | ✅ Done |
| **Per-date places** for recurring events: each date has its own RSVP and ticket capacity, waitlist, and attendee list | ✅ Done |
| Calendar filter and search, event popups, category badges, per-category and per-post-type templates | ✅ Done |
| **Calendar import**: Google Calendar, Outlook, Apple Calendar, or any iCal feed, synced on a schedule (matched by UID, local edits kept, removed events unpublished); one-off `.ics` files | ✅ Done |
| **Passes and door check-in**: a pass per person with a QR code, linked from every confirmation; a check-in screen for phones, cameras, and handheld scanners | ✅ Done |
| Pro views (photo, map) | Planned |

Details and the order of work are in [docs/ROADMAP.md](docs/ROADMAP.md).

## Development

```bash
npm install
npm run build          # or: npm start (watch)
npm run playground     # WordPress Playground with the plugin and sample events
npm run bench          # Playground with 5,000 generated events; add ?feriae_bench=1 to a page
npm run lint:js
```

### Tests

```bash
composer install && composer test:install   # one-time: WordPress + test library + SQLite drop-in in .wp-tests/
npm run test:php                            # PHPUnit integration tests, including query-count budgets
npm run test:e2e                            # Playwright against WordPress Playground
```

No Docker or MySQL is needed: PHPUnit runs WordPress on the official SQLite drop-in, and the end-to-end tests boot Playground. The same suites run in GitHub Actions on every push.

`tests/phpunit/integration/PerformanceTest.php` fails if rendering cost grows with the number of events (an N+1 query), so performance regressions are caught like any other bug.

The built `build/` directory is not committed. Run `npm run build` after cloning, or use `npm run plugin-zip` to make an installable zip.

### WP-CLI

```bash
wp feriae rebuild     # rebuild the occurrences table (after bulk imports)
wp feriae stats       # row counts and EXPLAIN plans for hot queries
wp feriae generate --count=5000   # load-test data; never on production
```

## Documentation

- [User and developer docs](https://bmx269.github.io/Feriae/docs/), built from [site/](site/) (Astro Starlight; `cd site && npm install && npm run dev`)
- [Architecture](docs/ARCHITECTURE.md): data model, performance contract, extension APIs
- [Roadmap](docs/ROADMAP.md)
- Research: [TEC support forum pain points](docs/research/tec-support-forum.md), [TEC data model](docs/research/tec-data-model.md), [Event Tickets data model](docs/research/event-tickets-data-model.md)

## Extending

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

The full list of hooks and APIs is in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md#extension-apis).

## License

GPL-2.0-or-later
