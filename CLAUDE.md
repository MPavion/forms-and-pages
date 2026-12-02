# Forms and Pages — Project Context

**Start here if you are a new Claude instance.** Read this file, then:

1. [docs/ROADMAP.md](docs/ROADMAP.md) — what is done and what comes next.
2. [docs/CHANGELOG.md](docs/CHANGELOG.md) — every update and what it did.
3. [docs/DECISIONS.md](docs/DECISIONS.md) — dated decisions Martin made. Don't reverse them without asking.
4. [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — models, services, routes, scheduler, gotchas.
5. [docs/SERVER.md](docs/SERVER.md) — how it runs on the VPS and how to switch forms over from Martin's Leads.
6. `docs/handoffs/Handoff_*.md` — full detail for each piece of work.

An independent form service on **formsandpages.com**, with its own database, admin and login. Its forms are embedded on all of Martin's websites (Cut My Utility Bills, Martin's Leads, martinpavion.com). It replaces Gravity Forms and Fluent Forms, and Martin's Leads (repo `MPavion/Martins-Leads-V2`) becomes one of its customers: Leads asks for private pre-filled links through the API and receives finished entries through a signed webhook.

Stack: Laravel 12, Filament 5, PHP 8.3, SQLite, database queue. The forms are shown with the free MIT SurveyJS form library (`public/vendor/surveyjs`).

## Communication

Martin is not a programmer. Plain English, minimal jargon (say "update", not "PR"), concise. Always make a clear recommendation. Ask before changing the agreed approach. Keep the build moving and only stop for things that truly need him.

## Rules

- **Zero budget:** only free tools and services. Never recommend paid libraries or SaaS (no SurveyJS Creator, no paid form builders).
- **No drag-and-drop builder (Martin, 2026-12-02):** Claude writes forms directly as steps (the `FormSchema` format, see ARCHITECTURE). Martin checks them in the admin preview and presses Publish.
- **Licences:** only adopt MIT, Apache-2.0 or BSD code. No AGPL/GPL. OpnForm (AGPL) is a behaviour reference only: never copy, translate or paste its code.
- **Web addresses:** fetch anything a user or the open web supplied (webhook addresses included) through `App\Support\PublicUrl`, never `Http::get` directly.
- **Secrets:** never commit `.env`, `.mcp.json`, `database.sqlite` or files matching `*secret*` / `*credentials*`. Never print secrets or write them to docs or memory. Keys (Resend, Companies House) live encrypted in the `settings` table and are entered by Martin under Admin > Settings.
- **Consent:** the agreement a person ticked is kept on the entry (`meta.consent_text`) and read with `Entry::consentText()`, never from the form's current wording. Completing a form is not consent to be passed to anyone.
- **Reminder emails:** only to people who typed their email into the form, only 8am to 8pm UK time, always with an unsubscribe link (GET shows a button, POST unsubscribes). Unsubscribed and suppressed addresses are never emailed.
- **Published versions:** people always answer the published copy (`form_versions`), never the draft. Entries remember the version they answered.
- **Old links:** unknown slugs and tokens redirect to `FORMS_LEGACY_URL`. Imported entries keep their Leads tokens. Never change a token.
- **Production:** don't touch app.martinsleads.com, view.martinsleads.com, the Martin's Leads app or anything on martinpavion.com from this repo. No destructive server commands without Martin's explicit OK. Merging into `main` is a production change once deploys are set up.
- **Tests:** every feature gets tests in `tests/Feature`. Run `php artisan test` before committing.
- **Handoff docs:** at the end of every task, write `docs/handoffs/Handoff_<TaskName>_<YYYY-MM-DD>.md`, add a CHANGELOG entry, move ROADMAP items, add DECISIONS, and update ARCHITECTURE for new models, services, routes or scheduled commands.

## Run locally

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan forms:make-admin you@example.com --name="You"
php artisan serve          # http://localhost:8000/admin, forms at /f/{slug}
php artisan queue:work     # webhooks
php artisan schedule:work  # reminders, file tidy
php artisan test
```

Set `ADMIN_TWO_STEP=false` in `.env` to skip the authenticator app locally.

## Git workflow

- Repo: `MPavion/forms-and-pages` (private). One branch and one update per feature, merged into `main` when tests pass.
- Commit messages end with the attribution lines the session gives you. No model names in commits, updates or code.
