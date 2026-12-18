# Roadmap

## Done

- **Phase 1, update 1:** the app itself. Workspaces, websites, forms with draft and published versions, entries with email captured as soon as typed, abandoned-form reminders through Resend (8am to 8pm UK time), unsubscribe and do-not-email list, document uploads and upload reminders, signed webhooks, the API for Leads, embed script with allowed sites, redirect of old links to Leads, admin with two-step login, CSV export, and the import from Leads.

- **Update 2:** the full entry from the API. Leads' receiver (Leads update #115) checks each webhook by fetching the entry. Installed on the VPS with its background jobs (2026-12-02).
- **Update 3:** quizzes and self-assessments (points per answer, several totals, score bands, results page on the private link, results email), and new question types: drop-down, slider, rating scale, grid, signature, phone in any country. Show-only-if rules can combine several answers. Forms can have up to 40 steps. Templates for the ADHD self-assessment and the "#1 subconscious block" quiz from martinpavion.com.
- **Update 4:** AI-written reports, part 1. Report guides per form, marking criteria from the brain, Claude/Gemini/OpenAI with a backup, hold for review, monthly spending limit, report on the private link with print to PDF, report-ready email.

## Next

1. **Switch-over on the server** (see [SERVER.md](SERVER.md)): run the import, point formsandpages.com `/f/` at the app, keep `/u/` on Leads.
2. **AI reports, part 2:** a series of personalised emails per report (with a tick box to agree, and the Humaniser check copied from Leads). **Part 3:** a proper PDF with Browsershot (needs Chrome on the server, so ask Martin first).
3. **First AI-report form:** our own 16-type personality assessment (own name and questions, not Myers-Briggs/MBTI, which are trademarks), with its marking criteria in the brain.
4. **martinpavion.com forms**, written by Claude as steps, in this order (the two quizzes are done as templates in Update 3): the guided hypnosis intake form, then the contact, podcast, book and group coaching sign-ups. Payment and donation forms stay on WordPress (WP Simple Pay).

## Later

- Drop-off report per step (the events are already recorded), charts with Chart.js.
- Mautic lists.
- Full address finder by postcode (needs paid Royal Mail data, so only if Martin asks).
- Selling accounts to others (workspaces are already separate).

## Needs Martin

- Before switch-over: enter the Resend key and sender under Admin > Settings, press "New API key for Leads" and enter it in Leads.
- Say yes to the switch-over steps in [SERVER.md](SERVER.md).
- AI reports: enter the Gemini key (for testing) and the brain token and address under Admin > Settings > AI reports; later the Anthropic key once there is credit. Test only with made-up answers while on Gemini's free tier.
- Deploying Update 4 needs `php artisan migrate` on the server.
