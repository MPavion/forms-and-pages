# Changelog

## Update 1 — the form service (2026-12-02)

New Laravel 12 + Filament 5 app. Data model (workspaces, websites, forms, published versions, entries, files, events, do-not-email list, encrypted settings). Leads' form code lifted across: FormSchema, FormTemplates (with email first), FormDesk, the form page and embed script, SurveyJS files and icons. Abandoned-form reminders and document reminders by email, unsubscribe, signed webhooks with retries, API for private pre-filled links, admin (websites, forms, entries, settings) with two-step login, CSV export, `forms:import-leads`. 24 feature tests.

## Update 2 — full entry from the API (2026-12-02)

`GET /api/v1/entries/{id}` now returns the same fields as the webhook, so Martin's Leads can check each webhook by fetching the entry with its key instead of keeping a secret per form.

## Update 3 — quizzes, results and more question types (2026-12-11)

Self-assessments and quizzes: options carry points (`score`, or `scores` for several totals), ratings and sliders can count their own number, hidden questions never count. Score bands per total give a title and text with `{score}` and `{max}` filled in. The result is kept on the entry, shown on the person's private link straight after they finish, optionally emailed with that link, and sent in the webhook and API as `results`. New question types: drop-down, slider, rating scale, grid, signature (kept as a PNG), phone in any country. Show-only-if rules can combine answers (`all`, `any`, `not_equals`, `at_least`, `at_most`). Up to 40 steps of 60 questions. New template "Self-assessment with scored results". Admin: scoring box on each form, results on each entry, signatures shown as pictures. Results can also depend on several totals at once (`when`), pick the highest total (`highest`), always show (`always`) and be grouped in sections, one result per section. Two new templates copy martinpavion.com's quizzes: the ADHD self-assessment (18 questions, two scores, a reflection by type, when it started and where it shows up) and "What's your #1 subconscious block?" (seven questions, the block chosen most wins). 13 new tests.
