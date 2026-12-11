=== Feriae ===
Contributors: bmx269
Tags: events, calendar, event calendar, venues, ical
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast, open-source events: Calendar, with RSVP and Tickets as modules. Add events to a dedicated post type or the ones you already use.

== Description ==

Feriae adds events, venues, organizers, and calendar views to WordPress. Calendar is the core; RSVP, Tickets, and more are modules you switch on.

* Use a dedicated Events post type, add event dates to existing post types, or both.
* Month, week, day, and list views that work without JavaScript and become an agenda list on phones. Multi-day events show as one bar across their days.
* An event popup like a calendar app's: choose what it shows and in what order (date, place, organizer, cost, description, registration, RSVP, and ticket links), with text or icon labels. It shows the same details calendar apps get from the iCal feed.
* Appearance settings with a live preview: colors, borders and grid lines, corner shapes, text sizes, the popup's look, and the filter bar's contents and style. Anything left alone follows your theme.
* Category colours with a legend, in the grid and the list.
* Recurring events: daily, weekly, monthly, or yearly, with skipped and extra dates.
* Free RSVP and tickets: capacity limits, guests, waitlists, pay at the door, Stripe, or PayPal, with no platform fees.
* Edit events in the block editor or the classic editor, with the same event fields in both.
* iCal feeds and "Add to Google Calendar" links, with each event's description, organizer, and sign-up links.
* Calendar import: keep events in sync with Google Calendar, Outlook, Apple Calendar, or any iCal feed, or import an .ics file once.
* Coming from The Events Calendar, Event Espresso, or Events Manager? The setup wizard shows what it found. Feriae Migrate, a separate paid add-on, converts those events, venues, tickets, orders, and attendees in place, keeping their links.
* Site Editor templates for block themes and fallbacks for classic themes.
* Tested for WCAG 2.2 AA (automated checks on every view, the popup, and the settings).
* REST API, Abilities API, Block Bindings, and hooks for developers.

Built for sites with thousands of events: listings run indexed queries against a dedicated table and load everything they show in a fixed number of queries.

= About the name =

Feriae (pronounced FAIR-ee-eye) is Latin for the days the Romans set aside for festivals and public gatherings. It's also the root of the English word "fair."

= Security =

Feriae takes bookings and payments from people who aren't logged in, so its public forms and private links get the most care:

* Private links for RSVP changes, orders, passes, and waitlist offers use 192-bit random tokens. Only a hash of each token is stored.
* Public forms have a honeypot, a signed timestamp, and per-address rate limits. Their replies don't reveal whether an email address has already registered.
* Seats are claimed in a single conditional database update, so two requests at once can't oversell an event or hold the same seats twice.
* Stripe and PayPal notifications are verified before they change an order. A payment that arrives after its hold expired is still recorded, and flagged for staff if the event filled up meanwhile.
* A password-protected event stays protected in the calendar, the popup, the REST API, iCal feeds, and block bindings.
* Imported calendar feeds can't run shortcodes or add blocks, can't reach private network addresses, and have a size limit.

Version 0.2.0 fixes the issues found in a security audit. Details: https://bmx269.github.io/Feriae/security/. To report a vulnerability, follow SECURITY.md in the source repository.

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
2. Activate the plugin. The setup wizard opens and asks where events live, where the calendar appears, and which modules you want.
3. Add an event under **Events → Add New**, then view the events archive or add the Calendar block to a page.

You can change every answer later under **Events → Settings**, and run the wizard again from there.

== Frequently Asked Questions ==

= Is everything free? =

Yes. The calendar, RSVP, tickets, waitlists, recurring events, series, and calendar import are all in this plugin, under the GPL, with no locked features. The only paid product is Feriae Migrate, a separate add-on that converts sites from other events plugins.

= Does Feriae take a fee on ticket sales? =

No. Buyers pay through your own Stripe or PayPal account, or at the door. Stripe and PayPal charge their usual fees; Feriae adds none.

= Will it work with my theme? =

Feriae works with block themes and classic themes. Its blocks follow your theme.json colours and fonts, block themes get templates you can edit in the Site Editor, and classic themes get a PHP template you can override at `your-theme/feriae/archive.php`.

= Can I add events to post types I already have? =

Yes. In the setup wizard or under **Events → Settings**, choose existing post types such as Posts or Pages. A post becomes an event only once you give it a start date, so existing posts are never changed.

= Does the calendar need JavaScript? =

No. Calendar views are ordinary links rendered on the server, so they work without JavaScript and on cached pages. With JavaScript, moving between months happens in place.

= I use The Events Calendar, Event Espresso, or Events Manager. Can I switch? =

The setup wizard shows what it finds from those plugins. Feriae Migrate, a separate paid add-on, converts their events, venues, tickets, orders, and attendees in place, keeping their links, and can undo the conversion. Old links of imported events keep redirecting even after the add-on is removed.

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

== Changelog ==

= 0.2.0 =
Security release. It fixes every issue found in a security audit of 0.1.0, adds further hardening, and changes how some forms reply.

Fixed:

* Password-protected events no longer leak their excerpt, description, sign-up links, venue, or organizers through the cached calendar, the popup, the REST API, iCal feeds, Google Calendar links, or block bindings.
* Two changes made at once through one RSVP link can no longer hold extra seats.
* An RSVP change link can no longer rebuild a response that has been checked in, or reopen one that staff cancelled.
* RSVP and waitlist replies no longer reveal whether an email address has already responded, and those attempts count toward the rate limit.
* A ticket type's per-order maximum can't be bypassed with repeated ticket IDs.
* Arbitrary query strings no longer create new calendar cache entries.
* Calendar feeds: a rule that can never match, a huge repeat count, or a very long line no longer stalls or aborts the import. One broken feed no longer stops the others.
* iCal output strips line breaks from organizer names.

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
Security release. Fixes leaks of password-protected event details, an RSVP seat race, and several other issues. Update as soon as you can.
