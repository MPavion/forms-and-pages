# Changelog

## Update 1 — the form service (2026-12-02)

New Laravel 12 + Filament 5 app. Data model (workspaces, websites, forms, published versions, entries, files, events, do-not-email list, encrypted settings). Leads' form code lifted across: FormSchema, FormTemplates (with email first), FormDesk, the form page and embed script, SurveyJS files and icons. Abandoned-form reminders and document reminders by email, unsubscribe, signed webhooks with retries, API for private pre-filled links, admin (websites, forms, entries, settings) with two-step login, CSV export, `forms:import-leads`. 24 feature tests.

## Update 2 — full entry from the API (2026-12-02)

`GET /api/v1/entries/{id}` now returns the same fields as the webhook, so Martin's Leads can check each webhook by fetching the entry with its key instead of keeping a secret per form.
