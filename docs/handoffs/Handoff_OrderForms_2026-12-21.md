# Handoff: paid order forms (2026-12-21)

## Summary
The Cut My Utility Bills report order form: the person gives name, email and mobile, picks their business from public-record matches ("Is this your business?"), chooses the report (£29.99) and optional Contract Check (£19.99, up to 5 contracts) and Specialist help (£29.99), and pays inside the form with Stripe. An invitation code makes everything free. If no records are found, nothing is charged and Martin checks by hand. Finished orders go to Martin's Leads, which makes the report automatically.

## Technical details
See ARCHITECTURE "Paid orders" and CHANGELOG Update 19. Leads side: Martins-Leads-V2 update #121 (live 2026-12-21): `GET /api/v1/premises`, `POST /api/v1/reports`, `POST /api/v1/reports/{id}/documents`.

## Done
Question types, invitation codes and admin page, Stripe embedded checkout with return page and signed webhook, check-by-hand path, job sending orders and documents to Leads, the order form file, 11 tests.

## Pending
- Leads must store `phone` and `order` from the report request (follow-up update in Leads).
- The home page on cutmyutilitybills.com must embed `https://formsandpages.com/f/cut-my-utility-bills-report/embed.js` instead of the test form.
- Apple Pay inside an embedded iframe may need the domain registered with Stripe; cards and Google Pay work.

## Decisions
See DECISIONS 2026-12-21 "Paid order forms".

## Martin must do
See ROADMAP "Needs Martin", Order form (Update 19). Also in Leads: create a report type with slug `costs-check`, kind "Costs check", brand Cut My Utility Bills, allow requests, and copy its key.
