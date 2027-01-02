---
title: Contributing
description: Set up Feriae locally, run the PHPUnit and Playwright suites, and see what CI checks.
sidebar:
  order: 10
---

Feriae's source is on [GitHub](https://github.com/bmx269/Feriae). You need Node.js (CI uses 22), PHP 8.2 or later, and Composer. You don't need Docker or MySQL: the PHP tests run WordPress on SQLite, and the browser tests run in WordPress Playground.

## Local development

```bash
npm install
npm run build          # or: npm start, to rebuild on change
npm run playground     # WordPress Playground with the plugin and sample events
```

The `build/` directory is not committed, so run `npm run build` after cloning. `npm run playground` mounts the checkout as the plugin, applies `blueprint.json` (pretty permalinks, a Vancouver timezone, and sample events from `dev/sample-data.php`), and logs you in as admin.

Other scripts:

| Script | What it does |
| --- | --- |
| `npm run lint:js` | Lints `src/` with `@wordpress/scripts` |
| `npm run lint:css` | Lints styles in `src/` |
| `npm run lint:php` | Runs `php -l` over the PHP files (`composer lint`) |
| `composer phpstan` | Checks the PHP code with PHPStan, level 6 (run `composer install` first) |
| `npm run format` | Formats with `@wordpress/scripts` |
| `npm run plugin-zip` | Builds an installable zip |
| `npm run make-pot` | Regenerates `languages/feriae.pot` |

## Benchmarks

```bash
npm run bench
```

This starts Playground with `dev/bench-blueprint.json`, which generates 5,000 events over four years, and the `dev/bench-mu.php` must-use plugin. Add `?feriae_bench=1` to a page URL to get an HTML comment with its query count and timings.

To compare a real site before and after a change or a migration, use `dev/bench/`: a `Server-Timing` must-use plugin for local sites, a runner that takes medians over repeated requests, and the script that draws the charts. `dev/bench/README.md` explains the steps. Published results are on the [performance page](/Feriae/performance/).

## PHP tests

```bash
composer install && composer test:install   # one time
npm run test:php
```

`composer test:install` runs `bin/install-wp-tests.sh`, which puts a WordPress release, the matching PHPUnit test library from wordpress-develop, and the official SQLite database drop-in in `.wp-tests/`. It is safe to run again and skips finished steps. Set `WP_VERSION` to test another release (default `7.1.3`) and `WP_TESTS_ROOT` to install somewhere else.

The bootstrap loads Feriae as a must-use plugin with every bundled module enabled, so their tables exist before the tests start. It stops with a message if the test library is missing or the plugin hasn't been built, so run `npm run build` first. Tests live in `tests/phpunit/integration/` (most of them) and `tests/phpunit/unit/`.

Every `feriae/v1` reply a test sees is checked against its route's schema in `inc/Rest/Schemas.php`. When you add a field to a reply, add it there too, or the test fails with the field's name.

## The query budget

`tests/phpunit/integration/PerformanceTest.php` guards the performance contract. It turns off the calendar HTML cache so it measures the real query path, seeds events with a venue, organizer, category, and image, and fails if:

- the month or list view runs a different number of queries for 5 events than for 60, or more than 15 queries
- the occurrences REST route costs more for 60 items than for 5
- the admin event-date column takes more than one query per screen
- the month query scans an unbounded range or joins `wp_posts`
- a cached calendar runs any query, or an edit doesn't invalidate the cache
- the import notice runs more than 4 queries on an admin screen
- showing past events changes the cost of the upcoming list
- the category filter and legend run more than one category query

When one fails, something has added a per-event query (an N+1).

## Browser tests

```bash
npx playwright install chromium   # one time
npm run test:e2e
```

Playwright starts Playground on port 9400 with `blueprint.json` and the checkout mounted as the plugin. Set `WP_VERSION` to run against another WordPress release, such as a release candidate (default `latest`). Tests run one at a time because they share one WordPress instance and some change settings. Set `PLAYWRIGHT_CHROMIUM_PATH` to reuse a browser you already have.

`tests/e2e/accessibility.spec.js` runs axe-core against WCAG 2.0, 2.1, and 2.2 A and AA on the calendar views (desktop and phone), the popup, event details, the RSVP form, and the admin screens. Any violation fails the run.

`npm test` runs the PHP tests, then the browser tests.

## CI

GitHub Actions runs `.github/workflows/ci.yml` on every push to `main` and on every pull request:

| Job | What it runs |
| --- | --- |
| Lint and build | `npm ci`, `npm run build`, `npm run lint:js`, and `php -l` on every PHP file, on PHP 8.4 |
| PHPStan | `composer phpstan`, on PHP 8.4 |
| PHPUnit | The PHP suite on PHP 8.2, 8.3, and 8.4 against WordPress 7.1.3 |
| End-to-end | The Playwright suite in Chromium against Playground. On failure, the report and traces are uploaded as an artifact |

A second workflow, `playground.yml`, rebuilds the demo zip from `main` on each push and publishes it to the `playground` branch for the "Try it in WordPress Playground" link.

## Before you open a pull request

Run `npm run build`, `npm run lint:js`, `composer phpstan`, and `npm test`. Public PHP functions in `inc/functions.php` are a stable contract, and new features go through hooks that add-ons can use too; [docs/ARCHITECTURE.md](https://github.com/bmx269/Feriae/blob/main/docs/ARCHITECTURE.md) describes the conventions.
