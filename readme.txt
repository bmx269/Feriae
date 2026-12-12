=== Feriae ===
Contributors: bmx269
Tags: events, calendar, event calendar, venues, ical
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source events for WordPress. The calendar is the core; RSVP, tickets, recurring events, and calendar import are free modules you switch on.

== Description ==

Open-source events for WordPress, built to replace The Events Calendar and its paid add-ons. The calendar is the core; RSVP, tickets, recurring events, calendar import, and series are modules you switch on, all free.

**[Try it in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bmx269/Feriae/main/.wordpress-org/blueprints/blueprint.json)** to test the plugin in your browser, with nothing to install. The demo loads sample events, venues, and coloured categories for the current month, and you're logged in as an administrator, so you can try the editor and the setup wizard too.

* **Website and docs:** [bmx269.github.io/Feriae](https://bmx269.github.io/Feriae/)
* **Source code:** [github.com/bmx269/Feriae](https://github.com/bmx269/Feriae)
* **Security:** [how Feriae protects bookings and payments](https://bmx269.github.io/Feriae/security/)

= Getting started =

1. **Install and activate.** See Installation.
2. **Run the setup wizard.** It opens after activation. Choose where events live: a dedicated Events post type, post types you already have, or both. Existing posts are never changed.
3. **Switch on modules.** Under **Events → Settings → Modules**, turn on RSVP, Tickets, Series, or Calendar import. Modules that are off don't load.
4. **Add an event.** Set its dates, venue, and organizers in the editor sidebar, then add the Calendar block to a page, or use the events archive.

= Features =

* **Events on any post type:** a dedicated Events post type, dates on post types you already have, or both
* **Calendar views:** month, week, day, and list, with multi-day bars and a filter bar you set up under **Settings → Filters**: search, category, date shortcuts, venue, free events, day of the week, event attributes, and ACF fields, each as a dropdown, radio buttons, checkboxes, or buttons. Filters apply as they're chosen, and fold into a sheet on phones. Views are server-rendered links that work without JavaScript; the Interactivity API upgrades them to in-place navigation
* **Event popup:** choose what it shows and in what order, with text or icon labels. It shows exactly what calendar apps get from the iCal feed
* **Theming without code:** **Settings → Appearance** covers colours, borders, grid lines, shapes, text sizes, forms, the popup, the list style, and the filter bar, with a live preview. Each block's **Styles** tab has the same options for that block alone. Anything left alone follows your theme
* **Recurring events:** daily to yearly rules (iCal RRULE), skipped and extra dates, and editing one date or the rest of a series. Cancel or postpone one date or the whole event
* **Calendar import:** Google Calendar, Outlook, Apple Calendar, or any iCal feed, kept in sync with no API keys. One-off `.ics` files too
* **RSVP and tickets:** capacity, guests, waitlists, attendee questions with consent boxes, per-date places, passes with QR codes, and a guest list per date for check-in at the door. Pay at the door, with Stripe, or with PayPal, and no platform fees
* **Your choice of editor:** the block editor (fields in the sidebar) or the classic editor (the same fields in a box)
* **Fast at library scale:** with 5,000 events a month view costs 2 more queries than a plain page
* **Accessible:** automated WCAG 2.2 AA checks on every calendar view, the popup in each label style, the filters, and the admin screens
* **Open APIs:** PHP functions, hooks, a module registry, REST, the Abilities API, Block Bindings, and editor SlotFills

= Performance =

We measured Feriae against the plugins it replaces on two real sites, each before and after moving its events to Feriae, with medians of 15 requests and page caching off. Against The Events Calendar Pro, Feriae ran 26% fewer queries, used 23% less database time, and 30% less memory across six pages. On a home page with no events, The Events Calendar added 43 queries; Feriae added none. Full numbers and method: [Performance](https://bmx269.github.io/Feriae/performance/).

= About the name =

Feriae is pronounced **FAIR-ee-eye**.

In ancient Rome, *feriae* were the days set aside for festivals and public gatherings, when ordinary business paused and people came together. The word is the root of the English "fair" and the Spanish *feria*. A plugin for publishing the days your community gathers seemed a fitting place for it.

= Security =

Feriae takes bookings and payments from people who aren't logged in, so its public forms and private links get the most care:

* Private links for RSVP changes, orders, passes, and waitlist offers use 192-bit random tokens. Only a hash of each token is stored.
* Public forms have a honeypot, a signed timestamp, and per-address rate limits. Their replies don't reveal whether an email address has already registered.
* Seats are claimed in a single conditional database update, so two requests at once can't oversell an event or hold the same seats twice.
* Stripe and PayPal notifications are verified before they change an order. A payment that arrives after its hold expired is still recorded, and flagged for staff if the event filled up meanwhile.
* A password-protected event stays protected in the calendar, the popup, the REST API, iCal feeds, and block bindings.
* Imported calendar feeds can't run shortcodes or add blocks, can't reach private network addresses, and have a size limit.

Version 0.2.0 hardens the plugin, with 67 new security tests. Details: https://bmx269.github.io/Feriae/security/. To report a vulnerability, follow SECURITY.md in the source repository.

= Source code =

The plugin ships compiled JavaScript and CSS in its build folder. The source, build tools (@wordpress/scripts), and tests are at https://github.com/bmx269/Feriae. Run `npm install` and `npm run build` to rebuild.

== External services ==

Feriae connects to outside services only for features you switch on.

= Calendar import =

The Calendar import module (off until you switch it on) downloads the iCal addresses you add under Events → Calendar import, such as a Google Calendar, Outlook, or Apple Calendar address, on the schedule you choose. Each request goes only to the address you entered and sends nothing about your site or visitors beyond a standard user agent (plugin version and site address). What those services do with requests is covered by their own terms, for example Google's (https://policies.google.com/terms, https://policies.google.com/privacy) and Microsoft's (https://www.microsoft.com/servicesagreement, https://privacy.microsoft.com/privacystatement).

= Stripe =

If you enable the Stripe payment method in the Tickets module, the plugin connects to the Stripe API (api.stripe.com) when a buyer checks out, to confirm the payment when the buyer returns, and when staff refund an order. It sends the buyer's email address, the event and ticket type names, prices and quantities, the currency, the order's ID, and the addresses on your site to return to. Stripe also sends payment notifications to your site. Stripe's terms: https://stripe.com/legal/ssa. Privacy policy: https://stripe.com/privacy.

= PayPal =

If you enable the PayPal payment method in the Tickets module, the plugin connects to the PayPal API (api-m.paypal.com, or api-m.sandbox.paypal.com in test mode) when a buyer checks out, to capture or refund a payment, and to verify each payment notification PayPal sends to your site. It sends the ticket type names, prices and quantities, the currency, your site's name, the order's ID, and the addresses on your site to return to. PayPal's user agreement: https://www.paypal.com/legalhub/useragreement-full. Privacy statement: https://www.paypal.com/myaccount/privacy/privacyPrevNav.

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

Feriae works with block themes and classic themes. Its blocks follow your theme.json colours and fonts, block themes get templates you can edit in the Site Editor, and classic themes get a PHP template you can override at `your-theme/feriae/archive.php`.

= Can I add events to post types I already have? =

Yes. In the setup wizard or under **Events → Settings**, choose existing post types such as Posts or Pages. A post becomes an event only once you give it a start date, so existing posts are never changed.

= Does the calendar need JavaScript? =

No. Calendar views are ordinary links rendered on the server, so they work without JavaScript and on cached pages. With JavaScript, moving between months happens in place.

= What happens to my events if I delete the plugin? =

Nothing, unless you first turn on **Delete all event data when the plugin is deleted** under **Events → Settings**. Deleting the plugin to reinstall it never loses events. With that setting on, events, venues, organizers, categories, and settings are removed; on existing post types only the event fields go, and the posts stay.

= How do I report a security issue? =

Please report it privately through the **Security** tab of the GitHub repository (https://github.com/bmx269/Feriae/security), not in the support forum. See SECURITY.md in the repository for what to include.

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

= 0.2.0 =
Security release. It hardens bookings, payments, and calendar import, with 67 new security tests, and changes how some forms reply. It also brings a new filter bar, check-in from each date's guest list, and design options for every block.

Added:

* Calendar filters update the calendar as soon as a visitor chooses, on a computer. Filters in use show as chips with a count of matching events, and each chip removes one filter. On a phone the filters open in a sheet with a Show events button.
* New filters: date shortcuts (Today, Tomorrow, This weekend, This week, Next 30 days), venue, free events only, and ACF choice fields.
* Settings → Filters: choose which filters calendars offer, in what order, with what label, and as a dropdown, radio buttons, checkboxes, or buttons, in the bar or under More filters. Each Calendar block can have its own list.
* Check-in works from each date's guest list: today and upcoming dates with how many are checked in, parties kept together, Check in all, Undo, and search. Scanning a pass is still there, and refuses passes for another date, or for a cancelled or postponed one.
* Every Feriae block has design options in its Styles tab, so two calendars on a site can look different. New options for the focus ring, form fields, error colour, today marker, badge shapes, popup width, and week view day height.
* Add-ons can add fields to the event panels in the block editor and the classic editor. A sample add-on in the source repository shows how.

Fixed:

* Password-protected events no longer leak their excerpt, description, sign-up links, venue, or organizers through the cached calendar, the popup, the REST API, iCal feeds, Google Calendar links, or block bindings.
* Two changes made at once through one RSVP link can no longer hold extra seats.
* An RSVP change link can no longer rebuild a response that has been checked in, or reopen one that staff cancelled.
* RSVP and waitlist replies no longer reveal whether an email address has already responded, and those attempts count toward the rate limit.
* A ticket type's per-order maximum can't be bypassed with repeated ticket IDs.
* Arbitrary query strings no longer create new calendar cache entries.
* Calendar feeds: a rule that can never match, a huge repeat count, or a very long line no longer stalls or aborts the import. One broken feed no longer stops the others.
* iCal output strips line breaks from organizer names.
* Multi-day bars stay inside their last day on themes that don't set border-box sizing, like WordPress 7.2's default.
* Calendar text keeps enough contrast on WordPress 7.2's default theme, and month view events meet the 24px target size.
* The popup's View event link keeps its colour on hover and focus.

Hardening:

* Cancelling an order from the payment provider's return page needs the buyer's own order cookie.
* A payment that arrives as its hold expires is always recorded. Webhooks get an error if a payment couldn't be recorded, so Stripe or PayPal retry.
* PayPal refunds made in the PayPal dashboard now match their order. Partial refunds no longer cancel tickets.
* PayPal notifications are checked and rate-limited before the plugin calls PayPal to verify them.
* Responses that carry a private order link are never cached.
* Forms older than 14 days are refused and given a fresh timestamp (filter: feriae/form_max_age). Rate limits group IPv6 addresses by /64 and no longer skip requests without an address.
* Permanently deleting an event keeps its paid, refunded, and in-progress orders as financial records.
* Staff edits to attendees follow the same status and check-in rules as everyone else.
* Waitlists stop taking sign-ups and making offers once sales or RSVPs close. Erasing a person's data releases seats held for their waitlist offer.
* Copying a date out of a series gives the copy the editor's own author and publishing rights, and no feed data.
* Imported feed descriptions can't run shortcodes or add blocks. Feed syncs re-check that the feed's owner may still add events, and limit how many venues one sync creates.
* Event dates must fall between 1900 and 2200. Saved question sets have size limits. The Abilities API checks venue IDs.
* Calendar search terms are encoded properly in links.

= 0.1.0 =
* Initial development release.

== Upgrade Notice ==

= 0.2.0 =
Security release. Fixes leaks of password-protected event details, an RSVP seat race, and several other issues. Update as soon as you can. Also adds a new filter bar, whose settings carry over, and check-in from each date's guest list.
