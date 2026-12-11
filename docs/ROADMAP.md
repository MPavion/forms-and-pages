# Roadmap

## Done

- **Phase 1, update 1:** the app itself. Workspaces, websites, forms with draft and published versions, entries with email captured as soon as typed, abandoned-form reminders through Resend (8am to 8pm UK time), unsubscribe and do-not-email list, document uploads and upload reminders, signed webhooks, the API for Leads, embed script with allowed sites, redirect of old links to Leads, admin with two-step login, CSV export, and the import from Leads.

- **Update 2:** the full entry from the API. Leads' receiver (Leads update #115) checks each webhook by fetching the entry. Installed on the VPS with its background jobs (2026-12-02).
- **Update 3:** quizzes and self-assessments (points per answer, several totals, score bands, results page on the private link, results email), and new question types: drop-down, slider, rating scale, grid, signature, phone in any country. Show-only-if rules can combine several answers. Forms can have up to 40 steps. Templates for the ADHD self-assessment and the "#1 subconscious block" quiz from martinpavion.com.

## Next

1. **Switch-over on the server** (see [SERVER.md](SERVER.md)): run the import, point formsandpages.com `/f/` at the app, keep `/u/` on Leads.
2. **martinpavion.com forms**, written by Claude as steps, in this order (the two quizzes are done as templates in Update 3): the guided hypnosis intake form, then the contact, podcast, book and group coaching sign-ups. Payment and donation forms stay on WordPress (WP Simple Pay).

## Later

- Drop-off report per step (the events are already recorded), charts with Chart.js.
- Mautic lists, personality tests with AI-written reports, PDF results with Browsershot.
- Full address finder by postcode (needs paid Royal Mail data, so only if Martin asks).
- Selling accounts to others (workspaces are already separate).

## Needs Martin

- Before switch-over: enter the Resend key and sender under Admin > Settings, press "New API key for Leads" and enter it in Leads.
- Say yes to the switch-over steps in [SERVER.md](SERVER.md).
