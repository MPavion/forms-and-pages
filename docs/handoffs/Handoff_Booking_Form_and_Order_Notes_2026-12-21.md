# Booking form, and order form notes (2026-12-21)

Part of the lead email journey (see the Martin's Leads handoff of the same date). Builds on Update 22.

## Booking form

- Martin: requesting an appointment goes through a booking link, because we need recent utility bills before we can introduce someone.
- `database/imports/orders/cut-my-utility-bills-appointment.json`: about you, recent bills (required), choose a time.
- `appointment` question type and `App\Services\Forms\Bookings`. Free times are fetched from Easy!Appointments (its API, version 1.6.1) and only given out once the bills are uploaded. The chosen time is checked again when they press the button. Easy!Appointments sends its own confirmation emails and fills in Google Calendar.
- If the time has gone, or the calendar does not answer, the form stays open with its answers and says why.
- The finished entry goes to Martin's Leads by the normal webhook, with `source.appointment`. Leads then sets the Notifuse stage "Requested Appointment".
- The ordinary booking page on bookings.pavion.net still works without bills. Make the new service private there and give people only the form's link.
- Cancelling or moving an appointment is done in Easy!Appointments. It does not change anything here or in Leads.

## Order form

- The "Emails about your report" tick box is shown as a note for everyone who orders. No change to the published form is needed.
- **Invitation ended**: `dropDeadInvite()` removes the code from the entry when the page opens and sets `meta.invite_ended`, and the page says so. `complete()` refuses an order whose link code died while the page was open.
- **Button text**: the invited state is now set before the form is drawn, so the button reads "Send my order".

## Tests

`tests/Feature/BookingFormTest.php`, `tests/Feature/OrderFormTest.php`. Also checked in a browser with a stand-in calendar. No booking was made in the real calendar.

## Martin must do

See "Booking form" under "Needs Martin" in the roadmap.
