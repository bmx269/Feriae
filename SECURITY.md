# Security policy

## Supported versions

Security fixes go into the latest release. Feriae is still before 1.0, so older releases don't get backported fixes. Update to the newest version.

| Version | Supported |
| ------- | --------- |
| 0.2.x   | Yes       |
| 0.1.x   | No        |

## Reporting a vulnerability

Please report security problems privately, not in a public issue.

Use GitHub's private reporting. Open the repository's **Security** tab, choose **Report a vulnerability**, and fill in the form. Only the maintainers can see the report.

Include:

- the Feriae version, and the WordPress and PHP versions;
- which feature is affected, for example RSVP, tickets, the calendar, iCal feeds, or calendar import;
- the steps to reproduce it on a test site, and what an attacker gains;
- the role the attacker needs, for example a visitor who isn't logged in, a contributor, or an editor.

We'll confirm we've received the report, tell you when a fix is planned, credit you in the changelog unless you'd rather we didn't, and publish an advisory once a fixed release is out.

Please test only on your own sites. Don't run scans or proofs of concept against sites you don't control.

## Scope

In scope: the Feriae plugin in this repository, including its REST routes, forms, blocks, feeds, and payment integrations.

Not in scope: other plugins that extend Feriae (report those to their authors), WordPress core, other plugins and themes, and problems that need an administrator. An administrator can already run code on a WordPress site.

## How Feriae is built to stay safe

The [security page](https://bmx269.github.io/Feriae/security/) describes how the plugin protects bookings, payments, private links, and protected events, and what changed in the 0.2.0 security release.
