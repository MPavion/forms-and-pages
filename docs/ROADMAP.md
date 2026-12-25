# Roadmap

## Done

- **Phase 1, update 1:** the app itself. Workspaces, websites, forms with draft and published versions, entries with email captured as soon as typed, abandoned-form reminders through Resend (8am to 8pm UK time), unsubscribe and do-not-email list, document uploads and upload reminders, signed webhooks, the API for Leads, embed script with allowed sites, redirect of old links to Leads, admin with two-step login, CSV export, and the import from Leads.

- **Update 2:** the full entry from the API. Leads' receiver (Leads update #115) checks each webhook by fetching the entry. Installed on the VPS with its background jobs (2026-12-02).
- **Update 3:** quizzes and self-assessments (points per answer, several totals, score bands, results page on the private link, results email), and new question types: drop-down, slider, rating scale, grid, signature, phone in any country. Show-only-if rules can combine several answers. Forms can have up to 40 steps. Templates for the ADHD self-assessment and the "#1 subconscious block" quiz from martinpavion.com.

- **Update 4:** the drag-and-drop form builder (three panels, drag and drop, right-click menu, compact view, undo and redo, autosave, copy and paste between forms, preview at three sizes, publish), every form assigned to a website, and the hand-drawn admin look.
- **Update 5:** AI-written reports, part 1. Report guides per form, marking criteria from the brain, Claude/Gemini/OpenAI with a backup, hold for review, monthly spending limit, report on the private link with print to PDF, report-ready email.
- **Update 5 (continued):** AI reports, parts 2 and 3. Follow-up emails written with each report (only after a tick, a few days apart, Humaniser check, unsubscribe), finished surveys sent to Notifuse (one contact field for every survey, a list per survey), and a PDF of the report (Browsershot; switched on once the server has Chrome).
- **Update 7:** questions side by side (full, half or third width), admin in the brain's look, "Hand-drawn sketch" as an optional form style, website branding read from the brain. Then: new forms blank or copied, Duplicate, separate layouts for desktop, tablet and phone, and a fuller preview.
- **Update 6:** one form on several websites, each in its own look, embedded or on its own page; entries remember the website used and filter by it.
- **Update 8:** the live Fluent Forms and Gravity Forms copied in as draft forms (`forms:import-files`), with a gap list (see the handoff of 2026-12-18).
- **Update 18:** "Remember me": returning visitors skip their name and email on other forms on the same website (opt-in tick box, Welcome back, Not you?).
- **Update 17:** pop-up forms in the embed script (click, delay, exit, scroll; quiet period; loads only when opened), and Astro components for spiritualjourneywork.com.
- **Update 14:** all 17 Fluent Forms checked from the WordPress admin; the Grounded Happiness survey and the stress quiz copied in; the copies use placeholders, button wording, hidden values and long lists; `--refresh` for untouched drafts.

- Update 19: paid order forms (business match, invitation codes, Stripe embedded checkout, orders sent to Martin's Leads).
- Update 23: booking form (bills first, then a time); the order form explains the emails that follow; ended invitations say so.
- Update 24: landing pages (one per form), YEUK Marketing's draft-only key with campaign totals, and a Notifuse workspace per website.
- Update 28: YEUK Marketing's key can list the quizzes and self-assessments.
- Update 29: YEUK Marketing's key can read which tagged link brought each finished form.
- Update 32: page builder, part 1: Pages in the admin, the visual builder with twelve sections, five starting points, a booking link per website.
- Update 33: passkey sign-in for the admin (fingerprint, face or PIN on a PC or phone instead of password + authenticator code).

## Next

0. **Page builder, parts 2 and 3** (proposal of 2026-12-18): pricing, guarantee, countdown, author box, audio, comparison and "who it is for" sections; saved sections; more starting points; retire-and-redirect; then showing pages on the Astro sites, visits and conversions per page, and drafting pages through the brain. Also the `/p/` server change in [SERVER.md](SERVER.md).

1. **Builder update 2, logic and quizzes:** point-and-click show-only-if rules (all or any), scoring totals and result bands edited in the builder with rich text, a "try it" panel showing which result appears, warnings before publish.
2. **Builder update 3, style, templates and reuse:** style panel with presets per website, rich text intros, two or three fields per row, saved fields and answer scales, template library, save as template, duplicate form, tags.
3. **Builder update 4, entries and reports:** favourite and notes on entries, per-question charts, drop-off by step, print an entry.
4. **First AI-report form:** our own 16-type personality assessment (own name and questions, not Myers-Briggs/MBTI, which are trademarks), with its marking criteria in the brain.

5. **Switch-over on the server** (see [SERVER.md](SERVER.md)): run the import, point formsandpages.com `/f/` at the app, keep `/u/` on Leads.
6. **martinpavion.com and spiritualjourneywork.com forms**, written by Claude as steps, in this order (the two quizzes are done as templates in Update 3): the guided hypnosis intake form, then the contact, podcast, book and group coaching sign-ups. Payment and donation forms are parked for now (Martin 2026-12-18: no WordPress sites going forward).

7. **Gaps from the WordPress copies** (handoff 2026-12-18): placeholders, button wording, plain look, formatted text, long drop-downs, hidden fields and columns are done (Updates 7, 10, 12). Still to do: columns inside one tick-box question, a "Save and resume" button.

8. **Brain side of the AI connection** (repo business-brain): a Forms and Pages card under Connections and brain tools forms-list, form-get, form-draft-save, form-criteria, form-entries, form-entry-get, plus a webdesign-build-form skill (business-brain update 239). Each published form already writes its own item into the brain (Update 11).

## Later

- Proposed to Martin 2026-12-18, awaiting his order (gaps against Fluent Forms): email notifications to Martin per form, Cloudflare Turnstile spam check, open/close dates and entry limits, ranking questions, images or video between questions, calculations, repeating groups. Another thread is importing his Fluent and Gravity forms and will list more.

- Drop-off report per step (the events are already recorded), charts with Chart.js.
- Full address finder by postcode (needs paid Royal Mail data, so only if Martin asks).
- Selling accounts to others (workspaces are already separate).

## Needs Martin

- **Client forms (once Update 27 is live):** the client questionnaire (form 46, 24 months) and client agreement (form 45, 36 months) need Private switched on before they are published.
- **Backups:** check that the server's backups of this app are deleted after 35 days (his records policy) and that `APP_KEY` is kept somewhere apart from them.

- **YEUK Marketing (once Update 24 is live):** press Settings > "New key for YEUK Marketing" and paste the key into YEUK's Settings.
- **Newsletters:** once Notifuse is set up, enter each website's workspace id and key under Websites > Newsletter (Notifuse), save, and press "Check Notifuse".
- Once Update 33 is live: sign in as usual, open Profile (top right), type a name such as "Office PC" and press Add, then do the same on the phone. Next time press "Sign in with a passkey".

- **Booking form (once Update 23 is live):** in Easy!Appointments (bookings.pavion.net) make a service for these appointments and copy the API token (Settings > Integrations > API). Enter the address and token here under Settings > "Booking calendar", save, press "Check booking calendar" and enter the service and person numbers it shows. Claude loads the form with `php artisan forms:import-files database/imports/orders/cut-my-utility-bills-appointment.json`; Martin checks it, sets its webhook to `https://martinsleads.com/forms-service/webhook`, and publishes it.
- After Update 11 is live: make a key under Settings > "New key for the brain" and paste it into the brain's Connections > Forms and Pages.

- Say yes to running `php artisan forms:import-files --refresh` on the server, which adds the survey and stress quiz and updates the untouched copies. Then check each in the builder.
- Decide what replaces the old forms' links to Mautic, the Google Sheet, Pabbly and n8n (gap list items 15 to 17 in the WordPress import handoff).

- Under Sites, link each website to its brand item in the brain (martinpavion.com: #99). spiritualjourneywork.com has no brand kit in the brain yet.
- Add spiritualjourneywork.com under Admin > Sites (name, web address, sender, privacy details), and give each website its logo, colour and font under Sites > Look.
- Before switch-over: enter the Resend key and sender under Admin > Settings, press "New API key for Leads" and enter it in Leads.
- Say yes to the switch-over steps in [SERVER.md](SERVER.md).
- AI reports: enter the Gemini key (for testing) and the brain token and address under Admin > Settings > AI reports; later the Anthropic key once there is credit. Test only with made-up answers while on Gemini's free tier.
- Deploying Update 5 (AI reports) needs `composer install` and `php artisan migrate` on the server.
- PDF reports: say yes to installing Node, Puppeteer and Chrome on the server (see SERVER.md, "PDF reports"), then switch "PDF reports" on under Settings.
- Notifuse: run its setup wizard, add a sending domain, make an API key, and create a list per survey; enter the address, workspace id and key under Settings > Newsletter, press "Check Notifuse". Each form needs a newsletter tick box, chosen on its report guide.
- Order form (Update 19): under Settings > "Order forms", enter Martin's Leads' address (https://martinsleads.com) and its report key, the Stripe publishable and secret keys, and the webhook signing secret (Stripe > Developers > Webhooks: add https://formsandpages.com/f/stripe/webhook for checkout.session.completed). Import `database/imports/orders/cut-my-utility-bills-report.json` with `forms:import-files`, check it in the preview and publish. Make invitation codes under Admin > Invitation codes.
- Forms with follow-up emails need a tick box such as "Send me a few emails to help me use my report", chosen on the report guide.
