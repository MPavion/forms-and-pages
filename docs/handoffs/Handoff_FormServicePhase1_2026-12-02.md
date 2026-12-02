# Handoff: form service, phase 1 (2026-12-02)

## Summary

The new form service is built and tested in `MPavion/forms-and-pages`. It is not on the server yet. The two Cut My Utility Bills forms will move over with `forms:import-leads` once Martin says yes to installing it (see [SERVER.md](../SERVER.md)).

## Technical details

See [ARCHITECTURE.md](../ARCHITECTURE.md). Code lifted from Martin's Leads (our own MIT-compatible code): `FormSchema` (now takes a plain `prefill` array instead of a Lead), `FormTemplates` (with update 109's email-first changes), `FormDesk` (reworked around `Entry`), the form page, embed script, SurveyJS files and icons, `PublicUrl`.

Bugs found and fixed while testing: the API rejected every link request (a validation rule that does not exist), the Websites, Forms and Entries lists failed (Filament closure argument names), non-admins got an error instead of "forbidden", and signed-out document downloads errored instead of going to the login page.

## Done

- App, data model, admin with two-step login, public forms, reminders, unsubscribe, uploads, webhooks, API, import command.
- 24 feature tests (`php artisan test`).
- Docs: CLAUDE.md, ARCHITECTURE, DECISIONS, ROADMAP, CHANGELOG, SERVER.

## Pending

- Leads update: receive the webhook (verify `X-Forms-Signature`), make leads from CMUB entries, and ask this service for private links through `/api/v1`.
- Server install and switch-over (SERVER.md), each step with Martin's OK.

## Decisions

- No drag-and-drop builder: Claude writes forms as steps (Martin, 2026-12-02).
- `/u/` stays on Leads after the switch: it is the cold email opt-out link.

## Martin must do

- Look at the update and say yes to merging it.
- Say yes to installing the app on the VPS, then enter the Resend key and sender under Admin > Settings.
