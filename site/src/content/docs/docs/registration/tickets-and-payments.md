---
title: Tickets and payments
description: Sell or give away tickets with several ticket types per event, and take payment at the door, through Stripe, or through PayPal.
sidebar:
  order: 2
---

Tickets let you offer several ticket types per event, each with its own price and capacity. Buyers pay at the door, by card through Stripe, or through PayPal. Feriae adds no fees; you pay only what Stripe or PayPal charge.

This needs the **Tickets** module. Turn it on under **Events → Settings → Modules**. Payment methods and the currency are then under **Events → Settings → Tickets**.

## Ticket types

Open the event and find the **Tickets** panel in the editor sidebar (or the **Tickets** section of the classic editor's **Event details** box). Click **Add ticket type** and fill in:

- **Name**, such as "Adult" or "Child".
- **Price**, in the site currency. 0 is free.
- **Capacity**: how many of this type can be sold. 0 is unlimited. For a repeating event this is per date.
- **Maximum per order**: 1 to 50. The default is 10.
- **Sales end**: when this type stops selling. Left empty, sales end **When the event starts**.
- **Waitlist when sold out**: see [Waitlists](/Feriae/docs/registration/waitlists/).
- **Description**: shown with the ticket type.
- **Questions for each ticket holder**: see [Attendee questions](/Feriae/docs/registration/attendee-fields/).

Add as many types as you need. **Remove** takes a type off sale; tickets already sold are kept. Once the event has ticket types, **Orders for this event** links to its orders.

![Ticket types on an event page, each with a price and quantity](~/assets/screenshots/screenshot-8.png)

On the event page, each type shows its price and a quantity picker, or a reason it can't be bought: **Sold out**, **Sales have ended**, **Not on sale yet**, **Event cancelled**, or **Event postponed**. The buyer enters a name and email, picks a payment method, and clicks **Get tickets**. Free orders don't need a payment method.

## Currency

Choose the **Currency** under **Events → Settings → Tickets**. It's used for all ticket prices.

## Payment methods

Each method has a card under **Payment methods** with an **Enabled** switch and a **Ready** or **Not set up** badge. Click **Save payment settings** after changing them.

### Pay at the door

This method takes no payment online. Tickets are reserved at once and the order is marked **Unpaid (pay later)** until you choose **Mark as paid** in **Events → Orders**. Use it for cash, invoices, or bank transfers.

- **Name shown at checkout**: "Pay at the door" by default. "Pay by invoice" is another example.
- **Instructions**: shown at checkout and in the confirmation email.

The check-in screen reminds staff when a pass belongs to an order with payment due at the door.

### Card (Stripe)

Buyers pay by card, Apple Pay, or Google Pay on Stripe's own checkout page, so card details never reach your site. You need a **Secret key** and a **Webhook signing secret** from your Stripe account.

### PayPal

Buyers pay with their PayPal account, Venmo, or a card on PayPal. Choose the **Mode** (**Sandbox (testing)** or **Live**) and enter the **Client ID**, **Secret**, and **Webhook ID** from a PayPal Business account.

The setup steps for both are in the plugin's [payments guide](https://github.com/bmx269/Feriae/blob/main/docs/payments.md). Each card shows the webhook address to give Stripe or PayPal. Keys can also be set in `wp-config.php`, and the field then shows "Set in wp-config.php."

## How an order works

1. The buyer picks tickets. Their tickets are held for 20 minutes so nobody else can take them while they pay.
2. They pay on Stripe or PayPal and come back to the event page, which shows **Your order**.
3. The order completes when they return or when Stripe or PayPal confirm the payment, whichever comes first.
4. If they don't finish paying, the held tickets are released when the 20 minutes run out.

If a payment arrives after the hold ran out and the tickets have since sold, the order is still completed, so you never keep money without issuing tickets. It's flagged **over capacity** in **Events → Orders**, and a notice asks you to review it.

## Order emails

When an order completes, the buyer gets an email with what they bought, the total, the event's date and venue, the order number, and a [pass](/Feriae/docs/registration/check-in/) for each ticket. For pay at the door, the email says the tickets are reserved and payment is due before the event.

## Refunds

Refund an order from **Events → Orders**. The refund goes through Stripe or PayPal, and the tickets are cancelled and their places freed. Refunds you make in the Stripe or PayPal dashboard are picked up too, once the whole amount is refunded; a partial refund leaves the tickets valid. For a pay-at-the-door order, refunding just cancels it, since nothing was charged online. See [Attendees and orders](/Feriae/docs/registration/attendees-and-orders/).
