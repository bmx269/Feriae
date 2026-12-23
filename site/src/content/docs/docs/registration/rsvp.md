---
title: RSVP
description: Take free RSVPs on an event, with a capacity limit, guests, a deadline, and private links to change or cancel.
sidebar:
  order: 1
---

RSVP adds a free sign-up form to an event page. People give their name and email, say how many are coming, and get a confirmation email with a private link to change or cancel.

This needs the **RSVP** module. Turn it on under **Events → Settings → Modules**.

## Turning on RSVPs for an event

Open the event and find the **RSVP** panel in the editor sidebar (or the **RSVP** section of the classic editor's **Event details** box). Turn on **Take RSVPs**, then set:

- **Capacity**: how many people can come. 0 means unlimited. For a repeating event this is per date.
- **People per response**: up to how many people one person can sign up, themselves included. Choose 1 for no guests. The default is 2.
- **RSVP deadline**: when RSVPs close. Left empty, they close **When the event starts**.
- **Offer "Not going"**: lets people say they can't make it.
- **Show how many are going**: shows a count such as "12 going · 8 spots left" on the form. Turned off, Feriae hides the spots left and the capacity too, since the count could be worked out from them.
- **Waitlist when full**: see [Waitlists](/Feriae/docs/registration/waitlists/).

**Questions for each person** lets you ask for more than a name and email; see [Attendee questions](/Feriae/docs/registration/attendee-fields/).

Once the event is published, the panel shows how many are going and how many spots are left, with a link to the event's **Attendees**. For a repeating event it says **Counted per date.**

![The RSVP form on an event page, showing places left, the number of people, and Going and Not going](~/assets/screenshots/screenshot-7.png)

## What people see

The form asks for **Name**, **Email**, **People** (when guests are allowed), and **Are you going?** with **Going** and **Not going** (when "Not going" is offered). After they submit, they see "You're going! We've emailed you a confirmation." and get an email with the event's date and venue, a private link to change or cancel, and a [pass](/Feriae/docs/registration/check-in/) for each person.

When the event is full, the form says "This event is full." and offers the waitlist if it's on. People can't ask for more places than are left.

RSVPs close at the deadline, or when the event starts if there's no deadline. A cancelled or postponed event also closes them; see [Cancelled and postponed events](/Feriae/docs/events/status/).

## Changing or cancelling an RSVP

The link in the confirmation email opens the event page with the person's response filled in. They can change the number of people, switch to "Not going", or click **Cancel my RSVP**. Freed places go back to the event, and to the waitlist if there is one.

If someone tries to RSVP again with an email that already has a response, the first response isn't changed. Instead, that address is emailed a fresh private link to change or cancel. This stops anyone from changing someone else's RSVP by typing their email.

Organisers can also cancel an RSVP from **Events → Attendees**; see [Attendees and orders](/Feriae/docs/registration/attendees-and-orders/).

## Cached pages and no JavaScript

The form works on pages served from a page cache. If a cached page's security token has expired by the time someone submits it without JavaScript, they're sent back to a fresh copy of the form to submit again. Spam is kept out by a hidden field that bots fill in, a check that rejects forms submitted within two seconds, and a limit of 10 responses per connection every 10 minutes. Pages opened from a private change link are never cached.

The form also works without JavaScript: it's a normal form that submits and reloads the page. With JavaScript, it submits in place and shows the result without reloading.
