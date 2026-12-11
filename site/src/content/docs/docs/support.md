---
title: Support and contributing
description: Where to get help, how to report a bug or a security issue, and how to contribute code, docs, or translations.
---

## Get help

Ask questions and report problems in the [GitHub issue tracker](https://github.com/bmx269/Feriae/issues). Search it first, in case someone has already asked the same thing. These docs cover setup, the calendar, RSVP, tickets, and the developer API, so the answer may already be here.

Feriae Migrate is a paid add-on sold separately. Questions about it, and problems with an import, go to its vendor, not to the Feriae issue tracker.

## Report a bug

[Open a new issue](https://github.com/bmx269/Feriae/issues/new) on GitHub. A report is much quicker to fix when it includes:

- **Versions:** WordPress, PHP, and Feriae. They are on **Dashboard → Updates** and **Plugins**, or under **Tools → Site Health → Info**.
- **Theme**, and whether it's a block theme or a classic theme
- **Modules** you have on under **Events → Settings → Modules**, such as RSVP, Tickets, or Recurring events
- **Where events live:** the Events post type, your existing post types, or both
- **Steps to reproduce**, starting from a new event if you can
- **What you expected** and **what happened instead**, with a screenshot of the editor or the page
- **Errors** from the browser console (**F12 → Console**) if the editor or the calendar misbehaves

If you can reproduce it in the [live demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/Feriae/main/.wordpress-org/blueprints/blueprint.json), say so: it rules out the rest of your site.

## Report a security issue

Don't open a public issue for a security problem. Report it privately through GitHub: open the repository's **Security** tab, choose **Report a vulnerability**, and fill in the form. Only the maintainers can see the report, so it can be fixed before it is disclosed.

[SECURITY.md](https://github.com/bmx269/Feriae/blob/main/SECURITY.md) says what to include, which versions get fixes, and what is in scope. The [security page](/Feriae/security/) describes how Feriae protects bookings, payments, and private links.

## Suggest a feature

Open a [GitHub issue](https://github.com/bmx269/Feriae/issues/new) describing what you want to do and why. A screenshot or sketch of the event page or calendar you're trying to build helps.

## Contribute code

Pull requests are welcome against `main`. For anything larger than a small fix, open an issue first so we can agree on the approach.

[Contributing](/Feriae/docs/developers/contributing/) covers local setup, the PHPUnit and Playwright suites, the query budget, and what CI checks before a pull request is merged.

## Improve the docs

Every docs page has an **Edit page** link at the bottom that opens its source on GitHub. The site lives in the repository's `site/` folder.

## Translate

Feriae's text uses the `feriae` text domain, and `npm run make-pot` builds the translation template. Translations will be managed on translate.wordpress.org once Feriae is listed on WordPress.org. Until then, open an issue if you'd like to translate it into your language.

## Leave a review

If Feriae is useful to you, a review on WordPress.org will help other people find it once the plugin is listed there. Until then, a star on [GitHub](https://github.com/bmx269/Feriae) does the same job.
