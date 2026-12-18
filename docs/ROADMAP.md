# Roadmap

## Done

- **Phase 1, update 1:** the app itself. Workspaces, websites, forms with draft and published versions, entries with email captured as soon as typed, abandoned-form reminders through Resend (8am to 8pm UK time), unsubscribe and do-not-email list, document uploads and upload reminders, signed webhooks, the API for Leads, embed script with allowed sites, redirect of old links to Leads, admin with two-step login, CSV export, and the import from Leads.

- **Update 2:** the full entry from the API. Leads' receiver (Leads update #115) checks each webhook by fetching the entry. Installed on the VPS with its background jobs (2026-12-02).
- **Update 3:** quizzes and self-assessments (points per answer, several totals, score bands, results page on the private link, results email), and new question types: drop-down, slider, rating scale, grid, signature, phone in any country. Show-only-if rules can combine several answers. Forms can have up to 40 steps. Templates for the ADHD self-assessment and the "#1 subconscious block" quiz from martinpavion.com.

- **Update 4:** the drag-and-drop form builder (three panels, drag and drop, right-click menu, compact view, undo and redo, autosave, copy and paste between forms, preview at three sizes, publish), every form assigned to a website, and the hand-drawn admin look.
- **Update 5:** one form on several websites, each in its own look, embedded or on its own page; entries remember the website used and filter by it.

## Next

1. **Builder update 2, logic and quizzes:** point-and-click show-only-if rules (all or any), scoring totals and result bands edited in the builder with rich text, a "try it" panel showing which result appears, warnings before publish.
2. **Builder update 3, style, templates and reuse:** style panel with presets per website, rich text intros, two or three fields per row, saved fields and answer scales, template library, save as template, duplicate form, tags.
3. **Builder update 4, entries and reports:** favourite and notes on entries, per-question charts, drop-off by step, print an entry.

4. **Switch-over on the server** (see [SERVER.md](SERVER.md)): run the import, point formsandpages.com `/f/` at the app, keep `/u/` on Leads.
5. **martinpavion.com and spiritualjourneywork.com forms**, written by Claude as steps, in this order (the two quizzes are done as templates in Update 3): the guided hypnosis intake form, then the contact, podcast, book and group coaching sign-ups. Payment and donation forms stay on WordPress (WP Simple Pay).

## Later

- Drop-off report per step (the events are already recorded), charts with Chart.js.
- Mautic lists, personality tests with AI-written reports, PDF results with Browsershot.
- Full address finder by postcode (needs paid Royal Mail data, so only if Martin asks).
- Selling accounts to others (workspaces are already separate).

## Needs Martin

- Add spiritualjourneywork.com under Admin > Sites (name, web address, sender, privacy details), and give each website its logo, colour and font under Sites > Look.
- Before switch-over: enter the Resend key and sender under Admin > Settings, press "New API key for Leads" and enter it in Leads.
- Say yes to the switch-over steps in [SERVER.md](SERVER.md).
