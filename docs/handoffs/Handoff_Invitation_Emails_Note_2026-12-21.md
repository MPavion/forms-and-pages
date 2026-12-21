# Order form: emails note and ended invitations (2026-12-21)

Part of the lead email journey (see the Martin's Leads handoff of the same date). Builds on Update 22.

- **Personal invitation used** (from the link or typed): the "Emails about your report" tick box becomes a note saying the emails follow. Leads starts them because the order carries `invite_ref`; `opt_in` is not sent.
- **Invitation ended**: `dropDeadInvite()` removes the code from the entry when the page opens and sets `meta.invite_ended`, and the page says so. `complete()` refuses an order whose link code died while the page was open.
- **Button text**: the invited state is now set before the form is drawn, so the button reads "Send my order".
- Tests: `tests/Feature/OrderFormTest.php`. Also checked in a browser with a personal, a general, an ended and a typed code.

No setting to change and nothing for Martin to do.
