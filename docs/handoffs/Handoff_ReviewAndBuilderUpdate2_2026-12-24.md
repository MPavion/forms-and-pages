# Handoff: review of every request, and builder update 2 (2026-12-24)

Martin: "Review every conversation in these threads and make sure that everything requested has been built and tested."

## What was checked
- All threads and the project chat, matched to the code. Automatic tests: 231 pass.
- Live site: both published forms and the embed on spiritualjourneywork.com open with no page errors. Nothing was submitted live.
- On a test copy, in a real browser: 12 of the 13 copied forms filled in and sent. The appointment form was tried up to its bill upload; choosing a time needs the booking calendar.
- Not tested: real emails, Stripe, AI reports, Notifuse, Companies House and Google Sheets with live keys (automatic tests use stand-ins).

## Found
- The shared limit counter (see CHANGELOG, Update 31). It is live until this update is merged.
- No scheduled backup of this app's database (`routes/console.php`).
- Donate and Client payment drafts accept an entry and take no money.
- The live Blocks quiz still shows "MARTIN: put the link to the … MP3 here".

## Built
See CHANGELOG, Update 31. Tests: `tests/Feature/BuilderLogicAndResultsTest.php`, and `PublicFormTest` for the limit.
One migration: `forms.save_later` (default off). Nothing to do by hand on deploy.

## Still to do
Builder updates 3 and 4, and the items under "Needs Martin" in ROADMAP. The page builder has since gone live as Update 32, in its own thread.
