# Roadmap

## Done

- **Phase 1, update 1:** the app itself. Workspaces, websites, forms with draft and published versions, entries with email captured as soon as typed, abandoned-form reminders through Resend (8am to 8pm UK time), unsubscribe and do-not-email list, document uploads and upload reminders, signed webhooks, the API for Leads, embed script with allowed sites, redirect of old links to Leads, admin with two-step login, CSV export, and the import from Leads.

## Next (phase 1)

1. **Leads receiver (an update in Martin's Leads):** accept the signed webhook and turn CMUB entries into leads; ask this service for private links through the API instead of making its own.
2. **Switch-over on the server** (see [SERVER.md](SERVER.md)): install the app in its own folder, run the import, point formsandpages.com `/f/` at it, keep `/u/` on Leads.

## Later

- Martin's other forms (Fluent Forms on martinpavion.com, any Gravity Forms left on CMUB), written by Claude.
- Drop-off report per step (the events are already recorded), charts with Chart.js.
- Mautic lists, surveys, quizzes and personality tests with AI reports, payments, more question types (Gravity Forms level).
- Selling accounts to others (workspaces are already separate).

## Needs Martin

- Merge the first update once he has looked at it.
- Before switch-over: say yes to installing the app on the VPS, and enter the Resend key and sender under Admin > Settings.
