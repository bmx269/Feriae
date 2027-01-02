# Changelog

## Unreleased

### Added

- Every `feriae/v1` REST route describes what it returns. Send it an `OPTIONS` request to read the JSON Schema.
- A guide to [automation and AI assistants](https://bmx269.github.io/Feriae/docs/developers/automation/): signing in, requests to copy, and connecting over MCP.

### Fixed

- The list-events ability runs without any input, as its documentation says. Before, core refused the call.
- The list-events ability accepts an `end` without a `start`: the range starts today. Before, the end was ignored. Dates that can't be read, and an end before the start, are refused with a 400 error.
- The create-event ability refuses an end it can't read, an end before the start, and an unknown timezone. Before, it created the event without them and reported success.
- Ability errors for unusable input answer with status 400 or 404 over REST. Some answered 500.
- The sync-calendar-feed ability is marked as destructive and not idempotent, because a sync overwrites and unpublishes events. AI assistants use this to decide when to ask first.
- When an event popup's details can't be loaded, opening it again tries again. Before, they stayed missing until the page was reloaded.

### Development

- PHPStan (level 6) checks the PHP code in CI: `composer phpstan`.
- The PHPUnit suite checks every REST reply it sees against the route's schema.

## 0.2.2

Fixes from the second WordPress.org plugin review, and the first version in the plugin directory.

### Hardening

- Making one date its own event, or splitting a series, needs the right to create events of that type as well as to edit the event. The editor hides both actions from people who can't.
- PayPal access tokens are sanitized and checked before they're cached. One in the wrong format is refused.
- Payment IDs and error messages from payment providers, including gateways from add-ons, are sanitized before they're saved with the order.
- A calendar feed's ETag, Last-Modified date, event UIDs, and error messages are sanitized before they're stored. A UID that isn't plain text is stored as a hash, and events already imported are still recognised.
- Checkout with JavaScript now makes the same check as checkout without it: buyers are sent only to the payment provider's own pages. A payment gateway from an add-on must list its hosts in `redirect_hosts()`.
- The guest list shows a date's venue only when it's a published venue, so it can't show the title of another post.
- Data printed in script tags on admin and editor screens has its angle brackets encoded.
- The RSVP and ticket forms treat every field name as plain data. An answer to a question named `__proto__` was dropped before.
- The plugin includes the licence texts of the libraries compiled into its JavaScript, in `build/third-party-licenses.txt`.

### Fixed

- Backslashes are kept when a date becomes its own event or a series is split. Before, block settings that contain them could be damaged in the copy. The same goes for events made with the create-event ability, reasons for cancelling or postponing, and names of imported calendars.
- The first page load after RSVPs or tickets are switched on no longer logs a notice about translations loading too early.
- "Remove all data on uninstall" also deletes trashed events, venues, organizers, series, and feeds, and unsaved drafts. Before, those were left in the database.
- The setup wizard stays on its step and shows the error when something can't be saved, and trying again doesn't create a second calendar page. Before, it moved on.
- Saving a set of attendee questions shows an error when it fails.

## 0.2.1

Security release. It answers the WordPress.org plugin review and the security review that followed, with 23 new security tests. Public forms can now reply that they're busy (`mail_busy`) or that too many tickets are on hold (`held_limit`), both with HTTP status 429.

### Hardening

- The RSVP, ticket, and waitlist forms check a nonce when they post without JavaScript. When a cached page's nonce has expired, the visitor is sent back to a fresh copy of the form to submit again.
- With "Show how many are going" off, the public RSVP summary also hides seats left and capacity.
- Attendee, order, and waitlist lists across all events also need the right to edit published and private events.
- With "Show how many are going" off, the count can't be worked out some other way: RSVP settings are no longer in the public REST API, and full-event and waitlist replies no longer say how many places are left.
- Sending a private RSVP or waitlist link again keeps the link already sent working, so someone who knows a guest's email can't break the link in the guest's inbox. Only the newest two links work.
- Public forms send at most 200 emails an hour to addresses nobody has confirmed (filter: feriae/public_mail_per_hour). Past that, visitors are asked to try again in a few minutes.
- One connection or email address can hold up to 20 unpaid tickets per event a day, or one order's maximum if that's higher (filter: feriae/checkout/max_held_seats).
- A Stripe payment completed after its hold expired is recorded when the buyer returns, even without a webhook.
- Payment provider errors are no longer shown to buyers. They're kept on the order, and the feriae/tickets/payment_start_failed action receives them.
- PayPal notifications are verified with the body exactly as PayPal sent it, so genuine notifications no longer fail verification after being re-encoded.
- Private links in the address bar are moved into the browser tab's history state as the page loads, so they don't reach analytics or Referer headers. Reloading the page still shows the order or response.
- Calendar feeds connect only to the public address that was checked, and each redirect is checked before it's followed (at most 3). This closes DNS rebinding to internal addresses. Repeats that ended long ago are skipped without expanding their dates.
- Site Health warns when the site seems to be behind a proxy or CDN that hides visitor addresses, since that makes every visitor share one rate limit.

## 0.2.0

Security release. It hardens bookings, payments, and calendar import, with 67 new security tests, and changes how some forms reply. It also brings a new filter bar, check-in from each date's guest list, and design options for every block.

### Added

- Calendar filters update the calendar as soon as a visitor chooses, on a computer. Filters in use show as chips with a count of matching events, and each chip removes one filter. On a phone the filters open in a sheet with a Show events button.
- New filters: date shortcuts (Today, Tomorrow, This weekend, This week, Next 30 days), venue, free events only, and ACF choice fields.
- Settings → Filters: choose which filters calendars offer, in what order, with what label, and as a dropdown, radio buttons, checkboxes, or buttons, in the bar or under More filters. Each Calendar block can have its own list.
- Check-in works from each date's guest list: today and upcoming dates with how many are checked in, parties kept together, Check in all, Undo, and search. Scanning a pass is still there, and refuses passes for another date, or for a cancelled or postponed one.
- Every Feriae block has design options in its Styles tab, so two calendars on a site can look different. New options for the focus ring, form fields, error colour, today marker, badge shapes, popup width, and week view day height.
- Add-ons can add fields to the event panels in the block editor and the classic editor. A sample add-on in the source repository shows how.

### Fixed

- Password-protected events no longer leak their excerpt, description, sign-up links, venue, or organizers through the cached calendar, the popup, the REST API, iCal feeds, Google Calendar links, or block bindings.
- Two changes made at once through one RSVP link can no longer hold extra seats.
- An RSVP change link can no longer rebuild a response that has been checked in, or reopen one that staff cancelled.
- RSVP and waitlist replies no longer reveal whether an email address has already responded, and those attempts count toward the rate limit.
- A ticket type's per-order maximum can't be bypassed with repeated ticket IDs.
- Arbitrary query strings no longer create new calendar cache entries.
- Calendar feeds: a rule that can never match, a huge repeat count, or a very long line no longer stalls or aborts the import. One broken feed no longer stops the others.
- iCal output strips line breaks from organizer names.
- Multi-day bars stay inside their last day on themes that don't set border-box sizing, like WordPress 7.2's default.
- Calendar text keeps enough contrast on WordPress 7.2's default theme, and month view events meet the 24px target size.
- The popup's View event link keeps its colour on hover and focus.

### Hardening

- Cancelling an order from the payment provider's return page needs the buyer's own order cookie.
- A payment that arrives as its hold expires is always recorded. Webhooks get an error if a payment couldn't be recorded, so Stripe or PayPal retry.
- PayPal refunds made in the PayPal dashboard now match their order. Partial refunds no longer cancel tickets.
- PayPal notifications are checked and rate-limited before the plugin calls PayPal to verify them.
- Responses that carry a private order link are never cached.
- Forms older than 14 days are refused and given a fresh timestamp (filter: feriae/form_max_age). Rate limits group IPv6 addresses by /64 and no longer skip requests without an address.
- Permanently deleting an event keeps its paid, refunded, and in-progress orders as financial records.
- Staff edits to attendees follow the same status and check-in rules as everyone else.
- Waitlists stop taking sign-ups and making offers once sales or RSVPs close. Erasing a person's data releases seats held for their waitlist offer.
- Copying a date out of a series gives the copy the editor's own author and publishing rights, and no feed data.
- Imported feed descriptions can't run shortcodes or add blocks. Feed syncs re-check that the feed's owner may still add events, and limit how many venues one sync creates.
- Event dates must fall between 1900 and 2200. Saved question sets have size limits. The Abilities API checks venue IDs.
- Calendar search terms are encoded properly in links.

## 0.1.0

- Initial development release.
