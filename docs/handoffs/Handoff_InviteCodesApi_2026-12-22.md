# Handoff: invitation codes for Martin's Leads (2026-12-22)

## Summary
Martin asked (2026-12-21) for Martin's Leads to create invitation codes itself: after someone says yes to a report, the next email carries their own code. Forms and Pages now makes the codes on request through its API, one per business.

## Technical details
- `POST /api/v1/forms/{slug}/invite-codes` in `Api\LinkController::inviteCode`, with the workspace API key (Bearer).
- Body: `external_ref` (required, e.g. `lead:123`), `label`, `max_uses` (default 1), `expires_at` or `expires_in_days`. Without either, 3 working days (Martin, 2026-12-21), via `App\Support\WorkingDays` (bank holidays to 2029; add more each year). An expired, unused code asked for again gets the new end date.
- Only for forms whose published version has an `invite_code` question (else 422).
- Asking again with the same `external_ref` returns the same code (200), so retries never make a second one.
- Answer: `code`, `url` (the form with `?code=`), `usable`, `uses`, `max_uses`, `expires_at`.
- Migration `2026_12_22_000100_invite_code_external_ref` adds `invite_codes.external_ref`.
- `OrderDesk` keeps `code_ref`; `SendOrderToLeads::payload` sends it as `order.invite_ref`.

## Done
Endpoint, migration, order payload, 3 tests (168 pass), CHANGELOG update 22, ARCHITECTURE, DECISIONS.

## Pending
Nothing here. Leads needs its matching update deployed to use it.

## Anything Martin must do
Nothing in Forms and Pages. Codes Leads makes show under Invitation codes, labelled "Leads: <business>".
