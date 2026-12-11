---
title: Passes and check-in
description: Staff check people in from each date's guest list, like a reservation book. Every confirmed person also gets a pass with a QR code that a phone, camera, or handheld scanner can read.
sidebar:
  order: 6
---

At the door, staff open **Events → Check-in**, pick the date, and tap people in from its guest list, the way a restaurant works from its reservation book. Everyone with a confirmed RSVP or ticket also gets their own pass, and scanning it is a faster way to find them on the list.

![The guest list for one date: a progress bar, Find a guest, filter tabs, and people checked in with the time and an Undo link](~/assets/screenshots/screenshot-18.png)

Passes come with the **RSVP** and **Tickets** modules. Turn them on under **Events → Settings → Modules**.

## Passes

A pass is a private page for one person. It shows the event, the date, the ticket (or "RSVP"), the person's name and venue, their check-in code, and a QR code. It's plain and high-contrast, so it reads well on a phone and prints cleanly.

People find their passes:

- in RSVP confirmation emails,
- in ticket order emails,
- in the email sent when they move up from a waitlist,
- on the event page after ordering, and when they open their RSVP change link.

Each person in a group gets their own pass, guests included. Organisers can open anyone's pass from **Events → Attendees** with **Open pass**.

If the booking is cancelled or not confirmed, the pass says "This pass is no longer valid" and shows no QR code. If the date is cancelled or postponed, the pass shows the status and your note.

The QR code is made on your own site. No outside service sees your attendees.

## The check-in screen

**Events → Check-in** is built for the door. Open it on a phone, tablet, or laptop. Staff need to be able to edit the event.

### Pick a date

The screen opens on the dates that have bookings, today first, then what's coming up. Each shows its time, venue, and how many are checked in, such as "18 of 40 checked in". **Earlier** lists past dates.

To jump straight to someone's list, type or scan their pass code into **Find a pass**.

An event's RSVP panel in the editor links to its list too, next to **Attendees**.

### Check people in

The guest list shows everyone booked for that date, in name order, with each party together.

- Tap **Check in** beside a name as they arrive. The row turns green and shows the time.
- **Check in all** checks in the rest of a party at once.
- **Undo** beside the time reverses a mistake.
- **Find a guest** narrows the list by name or email as you type.
- **Everyone**, **Not checked in**, and **Checked in** filter the list.
- People who can't be checked in, because they cancelled, said they can't make it, or haven't paid, are under **Not attending**, with the reason.

The count at the top, such as "18 of 40 checked in", covers the whole date, with a count per ticket type when there are several. The list refreshes every 15 seconds, so several devices at one door stay in step, and no one can be checked in twice.

## Scanning passes

Scanning is optional. On a guest list:

- **Use a handheld scanner.** A USB or Bluetooth scanner types the code into **Find a guest** and presses Enter, which checks that person in.
- **Type the code** the same way, if someone reads it out from their pass.
- **Scan with camera** uses the device's camera, where the browser supports it (Chrome and Edge, including on Android). Camera access needs your site on HTTPS. **Stop camera** turns it off.

Any phone's own camera app can also read the QR code. It opens that person's date with them highlighted; staff still tap **Check in**.

A scan never checks in someone who isn't on the open list. The screen says why instead:

- "Not checked in: this pass is for", then the event and date it's for.
- "No booking with that code." Check the code, or search by name.
- "Already checked in at 7:02 pm."
- The reason the booking can't be checked in, such as "Booking cancelled."

## What else the screen tells you

- **Pay at the door**, with the order total, on pay-at-the-door orders.
- "This list is for", then the date, "not today", when you open another day's list.
- "This date is cancelled" or "postponed", with check-in turned off for it.

## Checking in from the attendee list

You can also check people in from **Events → Attendees**, one at a time or several at once; see [Attendees and orders](/Feriae/docs/registration/attendees-and-orders/). Search the list by name, email, or check-in code to find someone.
