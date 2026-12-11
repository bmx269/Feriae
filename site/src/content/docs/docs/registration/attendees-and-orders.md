---
title: Attendees and orders
description: The Attendees and Orders screens, CSV export, check-in from the list, and marking paid, refunding, or cancelling orders.
sidebar:
  order: 7
---

Two screens under the **Events** menu show who is coming and what they paid:

- **Events → Attendees** lists every person with an RSVP or a ticket, one row each, guests included. It comes with the **RSVP** module.
- **Events → Orders** lists ticket orders. It comes with the **Tickets** module.

Turn the modules on under **Events → Settings → Modules**. Editors and administrators see every event's attendees and orders. Other users who can edit an event see the lists for that event, opened from its RSVP or Tickets panel.

## The Attendees screen

The list shows each person's **Name**, **Email**, **Event**, **Date**, **Status**, **Checked in**, **Details** (their answers to [attendee questions](/Feriae/docs/registration/attendee-fields/)), and when they **Responded**. You can also show the **Check-in code** column.

- **Search** by name, email, or check-in code.
- **Filter** by **Event**, **Status** (**Going**, **Not going**, or **Cancelled**), or **Checked in**. Once an event is chosen, you can filter by **Date** for a repeating event.
- Open the list for one event from the event's **RSVP** panel, which links to **Attendees**.

### Actions

Select one person or several, then:

- **Check in** marks them as arrived.
- **Undo check-in** reverses it.
- **Open pass** opens their [pass](/Feriae/docs/registration/check-in/) in a new tab.
- **Cancel RSVP** cancels their place and frees it for others, or for the [waitlist](/Feriae/docs/registration/waitlists/).

### Download CSV

**Download CSV** exports the people in the list, following the event, date, and status filters. The file has the name, email, event, date, status, check-in time, check-in code, a response group (people who booked together share one), when they responded, and one column per attendee question. It opens in Excel and other spreadsheet apps.

## The Orders screen

The list shows the **Buyer**, **Email**, **Event**, **Total**, **Status**, **Payment** method, and when it was **Ordered**. Search by buyer, email, or order number, and filter by **Event** or **Status**. The **Orders for this event** link in an event's **Tickets** panel opens the list for that event.

Order statuses:

- **Paid**: complete.
- **Unpaid (pay later)**: reserved with [pay at the door](/Feriae/docs/registration/tickets-and-payments/); payment is due.
- **Awaiting payment**: the buyer is paying on Stripe or PayPal.
- **Refunded** or **Cancelled**.
- **Expired**: the buyer didn't finish paying in time, so their tickets were released.
- **Failed**: the payment didn't go through.

An order marked **over capacity** was paid after its hold ran out and its tickets had sold in the meantime. Feriae completes it anyway; review it and decide whether to refund.

### Actions

- **Mark as paid**, for unpaid orders, when the buyer pays at the door or by invoice. Works on several orders at once.
- **Refund**, for paid and unpaid orders. It asks you to confirm, then refunds the buyer through Stripe or PayPal and cancels their tickets. This can't be undone. For an unpaid order, refunding just cancels it.
- **Cancel order**, for unpaid orders and orders awaiting payment. Paid orders are refunded instead.

## Deleting an event

Deleting an event permanently also deletes its attendees, waitlist, ticket types, and the orders that never took money: free, unpaid, expired, failed, and cancelled ones. Paid and refunded orders stay on the Orders screen as financial records, with the event's title as it was when you deleted it, and so do orders still waiting on Stripe or PayPal. Moving an event to the trash keeps everything, so you can restore the event with its bookings.
