---
title: Attendee questions
description: Ask each person questions on an RSVP or ticket, including consent boxes, and reuse saved question sets.
sidebar:
  order: 4
---

You can ask each person who RSVPs or holds a ticket a set of questions, such as a phone number, dietary needs, or agreement to a code of conduct. Questions are set per RSVP, and per ticket type, so a "Child" ticket can ask different things from an "Adult" one.

This works with the **RSVP** and **Tickets** modules. Turn them on under **Events → Settings → Modules**.

## Where to set questions

- **RSVP:** in the event's **RSVP** panel, under **Questions for each person**.
- **Tickets:** in each ticket type in the **Tickets** panel, under **Questions for each ticket holder**.

## Each person's name and email

By default only the person booking gives a name and email. The first setting asks for each guest's or ticket holder's own details:

- **Each guest's name and email** (RSVP) or **Each ticket holder's name and email** (tickets)
- Choices: **Don't ask**, **Optional**, or **Required**

## Adding a question

Click **Add question** and fill in:

- **Type**: the kind of answer (see below).
- **Question**: the text people see.
- **Options, one per line**: for Dropdown, One choice, and Checkboxes.
- **Help text**: shown under the question.
- **Required**: people must answer before they can submit.

**Up** and **Down** change the order. **Remove** deletes a question. An event can ask up to 30 questions per RSVP or ticket type.

## Question types

There are ten types:

- **Short text** and **Long text**
- **Email**, **Phone**, **Website**, **Number**, and **Date**
- **Dropdown**: pick one option from a list
- **One choice**: pick one option, shown as radio buttons
- **Checkboxes (or one "I agree" box)**: tick any of the options

## Consent boxes

For a consent or agreement, choose **Checkboxes (or one "I agree" box)** and leave **Options, one per line** empty. The question becomes a single box to tick, such as "I agree to the code of conduct". Mark it **Required** so nobody can book without ticking it.

## Saved question sets

To reuse questions on other events, type a name in **Save these questions as a set** and click **Save set**. Saving with a name that's already used replaces that set.

On any RSVP or ticket type, **Use a saved question set** copies a set's questions in. It replaces the questions already there. Because the questions are copied, editing a set later doesn't change events that already use it.

## How people answer

On the event page, the form shows one group of questions per person, labelled "Your details", "Guest 2", and so on for RSVPs, or by ticket name and number for tickets. Groups appear and disappear as the number of people changes. Without JavaScript, every group shows, and only the people actually booked need to fill theirs in.

If something is missing, the error names the person, such as "Guest 2: please enter a name and email."

## Where answers appear

- **Events → Attendees** shows each person's answers in the **Details** column.
- **Download CSV** on that screen adds one column per question.
- **Events → Waitlist** shows the answers of people waiting for an RSVP place.
- WordPress's personal data export includes them; see [Privacy](/Feriae/docs/registration/privacy/).

If you remove a question later, the answers already given are kept.
