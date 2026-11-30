=== Feriae – Events Calendar, RSVP & Tickets ===
Contributors: affinitybridge
Tags: events, calendar, event calendar, venues, ical
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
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

== External services ==

The Calendar import module (off until you switch it on) downloads the iCal addresses you add under Events → Calendar import, such as a Google Calendar, Outlook, or Apple Calendar address, on the schedule you choose. Each request goes only to the address you entered and sends nothing about your site or visitors beyond a standard user agent (plugin version and site address). What those services do with requests is covered by their own terms, for example Google's (https://policies.google.com/terms, https://policies.google.com/privacy) and Microsoft's (https://www.microsoft.com/servicesagreement, https://privacy.microsoft.com/privacystatement).

== Installation ==

1. Install and activate the plugin.
2. Follow the setup wizard to choose where events live and where the calendar appears.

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

= 0.1.0 =
* Initial development release.
