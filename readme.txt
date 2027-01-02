=== Feriae ===
Contributors: bmx269
Tags: events, calendar, event calendar, venues, ical
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source events for WordPress. The calendar is the core; RSVP, tickets, recurring events, and calendar import are free modules you switch on.

== Description ==

Open-source events for WordPress. The calendar is the core; RSVP, tickets, recurring events, calendar import, and series are modules you switch on, all free.

**[Try it in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/Feriae/main/.wordpress-org/blueprints/blueprint.json)** in your browser, with sample events for the current month. You're logged in as an administrator, so you can try the editor and the setup wizard too.

* **Website and docs:** [bmx269.github.io/Feriae](https://bmx269.github.io/Feriae/)
* **Source code:** [github.com/bmx269/Feriae](https://github.com/bmx269/Feriae)

= Getting started =

1. **Install and activate.** See Installation.
2. **Run the setup wizard.** It opens after activation. Choose where events live: a dedicated Events post type, post types you already have, or both. Existing posts are never changed.
3. **Switch on modules.** Under **Events → Settings → Modules**, turn on RSVP, Tickets, Series, or Calendar import. Modules that are off don't load.
4. **Add an event.** Set its dates, venue, and organizers in the editor sidebar, then add the Calendar block to a page, or use the events archive.

= Features =

* **Events on any post type:** a dedicated Events post type, dates on post types you already have, or both
* **Calendar views:** month, week, day, and list, with multi-day bars. Views are links rendered on the server, so they work without JavaScript; with it, they change in place
* **Filters:** search, category, date shortcuts, venue, free events, day of the week, event attributes, and ACF fields, set up under **Settings → Filters**. They fold into a sheet on phones
* **Event popup:** choose what it shows and in what order, with text or icon labels. It shows exactly what calendar apps get from the iCal feed
* **Theming without code:** **Settings → Appearance** sets colours, shapes, text sizes, forms, and the popup, with a live preview. Each block's **Styles** tab does the same for one block. Anything left alone follows your theme
* **Recurring events:** daily to yearly rules (iCal RRULE), skipped and extra dates, and editing one date or the rest of a series. Cancel or postpone one date or the whole event
* **Calendar import:** Google Calendar, Outlook, Apple Calendar, or any iCal feed, kept in sync with no API keys. One-off `.ics` files too
* **RSVP and tickets:** capacity, guests, waitlists, attendee questions, per-date places, passes with QR codes, and check-in from each date's guest list. Pay at the door, with Stripe, or with PayPal, with no platform fees
* **Your choice of editor:** the block editor (fields in the sidebar) or the classic editor (the same fields in a box)
* **Accessible:** automated WCAG 2.2 AA checks on every calendar view, the popup in each label style, the filters, and the admin screens
* **Open APIs:** PHP functions, hooks, a module registry, REST with a schema for every route, the Abilities API, Block Bindings, and editor SlotFills
* **Automation:** scripts, automation tools, and AI assistants can list, create, and cancel events through WordPress's Abilities API, limited to what their WordPress user can do

= Performance =

Each event date is a row in its own table, so calendars find dates through an index instead of searching post meta. With 5,000 events, a month view costs 2 more queries than a plain page. Blocks load their scripts and styles only on pages that use them, and modules you leave off don't load at all. Measurements and method: [Performance](https://bmx269.github.io/Feriae/performance/).

= About the name =

Feriae is pronounced **FAIR-ee-eye**. In ancient Rome, *feriae* were the days set aside for festivals and public gatherings. The word is the root of the English "fair".

= Security =

Feriae takes bookings and payments from people who aren't logged in. Private links use 192-bit random tokens stored only as hashes, public forms have a honeypot, a signed timestamp, and rate limits, Stripe and PayPal notifications are verified before they change an order, and password-protected events stay protected in calendars, feeds, and the REST API. Details: https://bmx269.github.io/Feriae/security/. Report vulnerabilities privately through the GitHub repository's Security tab (https://github.com/bmx269/Feriae/security).

= Source code =

The plugin ships compiled JavaScript and CSS in its build folder. The source, build tools (@wordpress/scripts), and tests are at https://github.com/bmx269/Feriae. Run `npm install` and `npm run build` to rebuild.

== External services ==

Feriae connects to outside services only for features you switch on.

= Calendar import =

The Calendar import module (off until you switch it on) downloads the iCal addresses you add under Events → Calendar import, such as a Google Calendar or Outlook address, on the schedule you choose. Each request goes only to the address you entered and sends only a user agent with the plugin version and site address. Those services' own terms apply, for example Google's (https://policies.google.com/terms, https://policies.google.com/privacy) and Microsoft's (https://www.microsoft.com/servicesagreement, https://privacy.microsoft.com/privacystatement).

= Stripe =

If you enable the Stripe payment method in the Tickets module, the plugin connects to the Stripe API (api.stripe.com) when a buyer checks out, to confirm the payment when the buyer returns, and when staff refund an order. It sends the buyer's email address, the event and ticket type names, prices and quantities, the currency, the order's ID, and the addresses on your site to return to. Stripe also sends payment notifications to your site. Stripe's terms: https://stripe.com/legal/ssa. Privacy policy: https://stripe.com/privacy.

= PayPal =

If you enable the PayPal payment method in the Tickets module, the plugin connects to the PayPal API (api-m.paypal.com, or api-m.sandbox.paypal.com in test mode) when a buyer checks out, to capture or refund a payment, and to verify each payment notification PayPal sends your site. It sends the event and ticket type names, prices, quantities and currency, your site's name, the order's ID, and the addresses on your site to return to. PayPal's user agreement: https://www.paypal.com/legalhub/useragreement-full. Privacy statement: https://www.paypal.com/myaccount/privacy/privacyPrevNav.

= Links to Google Calendar and OpenStreetMap =

Event pages and the popup link to Google Calendar ("Add to Google Calendar") and, for a venue's address, to OpenStreetMap. The plugin sends nothing to either service. A visitor who follows one of these links sends that service the event details or address in the link. Google's terms are linked above. OpenStreetMap's: https://osmfoundation.org/wiki/Terms_of_Use and https://osmfoundation.org/wiki/Privacy_Policy.

== Installation ==

1. In **Plugins → Add New Plugin**, search for "Feriae" and install it, or upload the zip under **Plugins → Add New Plugin → Upload Plugin**.
2. Activate the plugin from the **Plugins** screen.
3. Follow **Getting started** above. You can change every wizard answer later under **Events → Settings**, and run the wizard again from there.

== Frequently Asked Questions ==

= Is everything free? =

Yes. The calendar, RSVP, tickets, waitlists, recurring events, series, and calendar import are all in this plugin, under the GPL, with no locked features.

= Does Feriae take a fee on ticket sales? =

No. Buyers pay through your own Stripe or PayPal account, or at the door. Stripe and PayPal charge their usual fees; Feriae adds none.

= Will it work with my theme? =

Yes, block and classic themes. Blocks follow your theme's colours and fonts. Block themes get templates you can edit in the Site Editor; classic themes get a template you can override at `your-theme/feriae/archive.php`.

= Can scripts or AI assistants manage my events? =

Yes, through WordPress's own Abilities API, once you give them a WordPress user and an application password. They can list, create, and cancel events, and only what that user may do. New events are drafts unless the tool asks to publish. Assistants that connect over MCP also need a bridge such as the WordPress MCP Adapter, and see only the abilities you choose. Guide: https://bmx269.github.io/Feriae/docs/developers/automation/

= What happens to my events if I delete the plugin? =

Nothing, unless you first turn on **Delete all event data when the plugin is deleted** under **Events → Settings**. With it on, events, venues, organizers, series, categories, attendees, orders, and settings are removed. On existing post types only the event fields go; the posts stay.

== Screenshots ==

1. Month calendar on desktop, and the same calendar as an agenda on a phone.
2. Event page with date, venue, organizer, cost, and calendar links.
3. List view of past events, grouped by month.
4. Event panel in the block editor sidebar.
5. Setup wizard: choose where events live.
6. Module settings.
7. RSVP form on an event page.
8. Ticket types on an event page.
9. A full event offering its waitlist.
10. The event popup with text labels, like a calendar app's event view.
11. The event popup with icon labels and a Get tickets button.
12. The month calendar themed under Settings → Appearance, with the filters shown as buttons.
13. The list view with each event in its category colour.
14. Settings → Appearance, beside a live preview of the calendar.
15. Choosing what the popup shows, and in what order.
16. Events in the classic editor: the same event fields, in a box under the content.
17. One calendar block with its own colours, set from the block's Styles tab.
18. Check-in: a date's guest list, with parties together and people tapped in as they arrive.
19. The filter bar with two filters in use, each shown as a chip you can remove.
20. The filters in a sheet on a phone.
21. Settings → Filters: which filters the calendar offers, and how each looks.

== Changelog ==

= Unreleased =
* Listing and creating events through the Abilities API refuses dates it can't use, instead of ignoring them.
* Every REST route describes its response.
* The event popup tries again after its details fail to load.

= 0.2.2 =
* First release in the plugin directory.
* Plugin review fixes: a REST capability check and sanitizing of remote data.

= 0.2.1 =
* Plugin review fixes: form nonces and tighter REST permissions.

= 0.2.0 =
* New filter bar, set up under Settings → Filters.
* Check-in from each date's guest list, and design options in every block's Styles tab.
* Security hardening across bookings, payments, and calendar import.

Full notes for every version: https://github.com/bmx269/Feriae/blob/main/CHANGELOG.md
