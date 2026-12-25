# Changelog

## Update 1 — the form service (2026-12-02)

New Laravel 12 + Filament 5 app. Data model (workspaces, websites, forms, published versions, entries, files, events, do-not-email list, encrypted settings). Leads' form code lifted across: FormSchema, FormTemplates (with email first), FormDesk, the form page and embed script, SurveyJS files and icons. Abandoned-form reminders and document reminders by email, unsubscribe, signed webhooks with retries, API for private pre-filled links, admin (websites, forms, entries, settings) with two-step login, CSV export, `forms:import-leads`. 24 feature tests.

## Update 2 — full entry from the API (2026-12-02)

`GET /api/v1/entries/{id}` now returns the same fields as the webhook, so Martin's Leads can check each webhook by fetching the entry with its key instead of keeping a secret per form.

## Update 3 — quizzes, results and more question types (2026-12-11)

Self-assessments and quizzes: options carry points (`score`, or `scores` for several totals), ratings and sliders can count their own number, hidden questions never count. Score bands per total give a title and text with `{score}` and `{max}` filled in. The result is kept on the entry, shown on the person's private link straight after they finish, optionally emailed with that link, and sent in the webhook and API as `results`. New question types: drop-down, slider, rating scale, grid, signature (kept as a PNG), phone in any country. Show-only-if rules can combine answers (`all`, `any`, `not_equals`, `at_least`, `at_most`). Up to 40 steps of 60 questions. New template "Self-assessment with scored results". Admin: scoring box on each form, results on each entry, signatures shown as pictures. Results can also depend on several totals at once (`when`), pick the highest total (`highest`), always show (`always`) and be grouped in sections, one result per section. Two new templates copy martinpavion.com's quizzes: the ADHD self-assessment (18 questions, two scores, a reflection by type, when it started and where it shows up) and "What's your #1 subconscious block?" (seven questions, the block chosen most wins). 13 new tests.

## Update 4 — the drag-and-drop form builder and the hand-drawn admin (2026-12-18)

A Fluent Forms-style builder for each form (Forms > Build): field list on the left (searchable, in groups), the form in the middle drawn like the real thing, settings on the right (Basics, Options or Scale, Logic, Advanced). Drag fields in and around, drop a question on a step tab to move it there, hover for duplicate and delete, right-click for everything, Ctrl/Shift-click to select several, compact view for long assessments, undo and redo, copy and paste between forms, keyboard shortcuts, options as an editable list with points. Saves the draft by itself; refuses to save (and lists why) rather than drop a question, option or rule. Preview at phone, tablet and desktop size with test answers. Publish from the builder. Every form now has to belong to a website, the form list filters by website, and new forms open in the builder. The admin has a new look: cream paper, charcoal ink, red highlights and handwritten headings (Patrick Hand, open font licence). The code view stays for Claude. 8 new tests.

## Update 5 — AI-written reports, part 1: the engine and the web report (2026-12-18)

Each form can have a **report guide** (Admin > AI reports > Report guides): plain-English instructions for the AI, the brain items that hold the marking criteria (read live from Martin's brain through its MCP connection), the closing note, which AI to use and a backup, whether reports wait for Martin's OK, and the fewest answers worth a report. When someone finishes a form with an active guide, a background job writes their report: house rules (British English, never invent, never diagnose, use the results as worked out) plus the guide, the criteria and their answers (contact details, uploads and signatures are never sent). The report has a title, summary and sections. Held reports appear under Admin > AI reports > Reports to approve, edit or write again; Martin is emailed. Once approved (or straight away when review is off) the person sees it on their private link, with a print or save-as-PDF button, and gets an email with the link (only if they typed their email, 8am to 8pm UK time, never if unsubscribed). Providers: Claude (Anthropic's own PHP library, Apache-2.0, with its automatic backup model), Gemini and OpenAI, all asked for the same JSON shape. Cost of every call is kept per day and model; a monthly limit in pounds (default £10, Admin > Settings) pauses reports until next month, and `reports:catch-up` (every 15 minutes) writes paused ones once there is room and sends emails held overnight. "Test on an entry" on a guide writes a sample report without saving it. 11 new tests.

## Update 5 (continued) — AI reports, parts 2 and 3: follow-up emails, Notifuse and PDF (2026-12-18)

**Follow-up emails.** A report guide can ask for up to ten personal emails, written by the AI from the finished report in a second, smaller call (its own rules: one idea each, 80 to 250 words, no selling unless the guide asks, no links). Each is put through the Humaniser copied from Martin's Leads (no dashes or exclamation marks, British spelling, contractions) and given a spam and an "AI-sounding" score, shown to Martin with the report. They are written only for people who ticked the tick box chosen on the guide, wait with the report for approval, can be edited with it, and go out one per run, a set number of days apart after the report reached them, 8am to 8pm UK time, each with the report link and an unsubscribe link. Unsubscribing or a blocked address stops the rest.

**Notifuse.** For people who tick the newsletter box chosen on the guide, the finished survey goes to Notifuse (mail.pavion.net): the contact is added or updated, this survey is merged into one JSON contact field holding all their surveys (form, date finished, main result, all results, scores and maximums, the link to their report, the wording they agreed to; every answer unless the guide turns it off (Martin, 2026-12-18), never contact details), and they are put on the survey's list. Settings: address, workspace, API key, which contact field, and a "Check Notifuse" button. Sent by a background job with retries; the outcome is kept on the entry.

**PDF.** With "PDF reports" on under Settings and on the guide, the "report ready" email carries the report as a PDF and their page offers "Download as PDF" (`/f/{slug}/{token}/report.pdf`). Made with Browsershot (MIT), which needs Node, Puppeteer and Chrome on the server, so it stays off until those are installed. Until then their page has a Print link. 5 new tests (60 in all).

## Update 6 — one form on several websites (2026-12-18)

A form keeps its main website and can also be on others ("Also on these websites"). Each website has its own look (logo, colour, font) and a short name for links (for example `spiritualjourneywork-com`). The same embed code works on every website, WordPress or Astro: it works out which website it sits on from the page address (or `data-site`). Each website also gets its own link to the form's page on Forms and Pages (`/f/{slug}?site={short-name}`). Every entry remembers the website the person used, and the page, privacy notice, thank-you and reminder emails all use that website's look, name and sender. The form list and the entries list filter by website (including forms shared with it). The form's own look is now only used where the website has none. 10 new tests.

## Update 7 — the brain's look for the admin, sketch as a form style, branding from the brain (2026-12-18)

The admin drops the hand-drawn look and now looks like Martin's brain: indigo, with the brain's periwinkle page, sidebar and top bar. The builder matches: plain font, hairline borders, indigo for the selection and the main button, red only for problems. The hand-drawn look becomes an optional **style** for forms ("Hand-drawn sketch": cream paper, ink outlines, handwritten headings and buttons, questions in a plain font), chosen per website or per form (forms follow their website by default). Each website can point at its **brand item in the brain** (for example #99 for martinpavion.com): its colour, headline and text fonts, logo and style are read from it when linked and every night, and anything typed under the website's Look wins. Brand colours too light for white button text are darkened just enough to be readable (4.5:1). Corrected the 11 Dec note about payments. 12 new tests.

## Update 7 (continued) — questions side by side (2026-12-18)

Each question has a width: full, half or a third (builder: Basics > Width). Questions sit side by side while the row has room, and one under another on phones. The builder shows the rows as they will look. 3 new tests.

## Update 7 (continued) — forms first, duplicate, phone/tablet/desktop layouts, better preview (2026-12-18)

- **New form** starts blank or as a copy of any form (`CreateForm`); the built-in templates left the picker (`FormTemplates` stays in code).
- **Duplicate** on the forms list, the builder and Settings (`Form::duplicate()`): a draft copy with questions, scoring, websites, look and settings; no entries, versions or webhook secret; the report guide comes across switched off.
- **Responsive layout:** each question has a width per screen (`width`, `width_tablet`, `width_phone`). By default thirds become halves on tablets and everything is full on phones. The builder has a Desktop/Tablet/Phone switch; the form page marks `html[data-device]` from the screen (the host page's screen when embedded, sent by embed.js) and `FormSchema::layoutCss()` applies the widths.
- **Preview:** opens on the layout being edited, picks the website, jumps to any step or the thank-you page, opens full screen; Preview on the forms list.

## Update 8 — Fluent Forms and Gravity Forms copied in (2026-12-18)

Copies of the nine live forms on martinpavion.com (Fluent Forms) and Cut My Utility Bills (Gravity Forms) as files in `database/imports/wordpress`, and `forms:import-files`, which loads them as unpublished drafts under their website and warns about anything our format cannot hold. A gap list of what the copies cannot yet match is in [the handoff](handoffs/Handoff_WordPressFormsImport_2026-12-18.md). 5 new tests.

Forms list: a button per website across the top (one click shows every form on that website, including forms shared with it), and a "Type of form" filter (Administrative, Self-assessments and quizzes, Other), set under Settings and when making a form. The copied forms come in with their type.

## Update 10 — builder tidy-up and layout items (2026-12-18)

- The admin menu is narrower (14rem) and folds away to icons.
- Fields are now an icon bar across the top of the builder (grouped, a label on hover, drag or click), which stays in view while scrolling. The builder has two columns: the form and its settings.
- New layout items: Headline (`heading`), Separator (`divider`), Image (`image`, https `src` only, label is the alt text, help is the caption) and Page break (splits the step at that point). `FormSchema::DISPLAY_TYPES` / `isDisplay()` mark items that are never answered.
- "Tick boxes with pictures" is no longer a separate field: Tick boxes has a "Show pictures with the choices" switch.
- **Hidden or live values** (`hidden`): filled when the form opens, never shown, saved with the entry, and usable in show-only-if rules on later questions. `value_from`: `url` (with `param`), `page_url`, `referrer`, `date`, `datetime`, `utm_*`, `website`, `fixed` (with `value`). Embedded forms read the host page's link (`hq` from embed.js). The browser can't change them.
- **Country** (`country`): every country, United Kingdom, Ireland and United States first, with type-to-search; checked against `App\Support\Countries`.
- **Address (with lookup)** (`address`): a multi-line box with suggestions as people type, from postcodes.io for a UK postcode and Photon (OpenStreetMap, free) otherwise (`AddressLookup`, `GET /f/{slug}/address`). People can always type it themselves.

## Update 11 — any AI reaches Forms and Pages through the brain (2026-12-18)

A separate **brain key** (Admin > Settings > "New key for the brain"), apart from the Leads key. With it, Martin's brain can read forms and every response, and make or change drafts, for any AI connected to the brain: `GET /api/v1/brain/format|forms|forms/{slug}|forms/{slug}/entries|entries/{id}`, `POST /api/v1/brain/forms`, `PATCH /api/v1/brain/forms/{slug}`, `PUT /api/v1/brain/forms/{slug}/criteria`. Drafts are checked like the builder's (nothing is dropped quietly) and are never published; changing a live form changes only its draft and warns when a live question would disappear. Forms made this way record which AI made them (`forms.made_by_ai`, "Made by" column in the forms list). Each read of a full response is logged with the AI that asked. 7 new tests.

## Update 11 (continued) — each form described in the brain (2026-12-18)

Publishing a form now writes (or updates) one item about it in Martin's brain: what it is for, its websites, live version, link and admin link, every question with its options and points, the results, and the marking criteria. Linking criteria through the brain refreshes it too. Answers never go to the brain. `BrainClient::save()` uses the brain's create-item and update-item tools with the brain token under Settings (it needs a token that can write). 4 new tests.

## Update 12 — placeholders, button wording, plain look, formatted text, long drop-downs (2026-12-18)

From the gap list found while copying the WordPress forms:
- **Example text** (`placeholder`, up to 120 characters) on text, email, phone, postcode, number, company, address, drop-down and country questions. Builder: Basics > Example text.
- **Button wording** per form (`forms.button_texts`: `submit`, `next`, `back`), under Settings; blank keeps Submit / Next / Back. `Form::withButtons()` applies it on the live page and the preview.
- **Plain look** (`look: plain`): no boxes around questions, tighter spacing, for forms that sit inside a page. Chosen per website or per form like the other looks.
- **Formatted text blocks:** text blocks (`info`) take simple formatting (**bold**, *italic*, lists, links, line breaks) through `FormSchema::richText()` (Markdown with any HTML shown as text and unsafe links refused; links open in a new tab).
- **Long drop-downs:** up to 300 choices (`FormSchema::MAX_DROPDOWN_OPTIONS`); other choice questions keep 40.
6 new tests.

## Update 13 — animation, and forms that take the host page's style (2026-12-18)

- **Animation** (`motion`: none, subtle, lively) under Sites > Look; forms follow their website (`Form::motion()`, default subtle; `forms.motion` stays `site` unless Claude or the API sets one form). Subtle: steps fade in, buttons brighten and press in. Lively: steps slide in with their questions one after another, buttons lift on hover, choices nudge and selections pop. Only inside `@media (prefers-reduced-motion: no-preference)`, so people whose device asks for less motion see none. `window.fapMotion()` (in `forms/_device.blade.php`) replays the step animation on each step change, on the live page and the preview.
- **Style from the host page:** the embed reads `--fap-colour`, `--fap-font`, `--fap-radius`, `--fap-background` and `--fap-text` from the host page's CSS (on `.fap-form` or a parent) and passes them to the form, which checks each value and applies it over the website's look. The form's settings page shows the snippet.
4 new tests.

## Update 14 — when a form is finished: a page to go to, an email to the owner, a Google Sheet (2026-12-18)

The last Fluent Forms gaps from the WordPress copies (Martin chose all three). Form settings, new section "When it is finished":
- **Go to a page** (`forms.redirect_url`, https only, `Form::redirectTo()`): the form page goes there after finishing; embedded, the host page goes there (embed.js, an embed's own `data-redirect` wins). Not used for quiz results or when documents are still to come.
- **Email each new entry to** (`forms.notify_emails`, up to 5, `Form::notifyEmails()`): `FormDesk::notifyOwner()` sends the answers (`answersText()`) and the admin link, with reply-to set to the person who filled it in (`FormMailer::send()` gained `$replyTo`).
- **Google Sheet** (`forms.sheet_url`, must be a `https://script.google.com/macros/s/…/exec` web app): `SendEntryToSheet` posts one row (Submitted, Entry, Status, Email, Website, then each question's label and answer, then Results) to a small Apps Script shown in the settings, which adds missing columns and appends the row. Free, no Google sign-in on our side. `entries.sheet_sent_at` / `sheet_error`; retries like the webhook.
n8n already works through the webhook; Pabbly is no longer used; Notifuse replaces Mautic. 4 new tests.

## Update 15 — every Fluent Form checked, two more copied in (2026-12-18)

With Martin signed in to WordPress, all 17 Fluent Forms were read from the admin: questions, emails, thank-you messages and connections. Two forms that are on no public page are now copied as drafts: the Grounded Happiness community survey (#35, 57 entries) and the stress-related illness self-assessment (#32, Holmes-Rahe points and three risk bands). The Blocks quiz results now use Martin's own wording from Fluent. The earlier copies now have their placeholders, button wording, a Country question, a full year-of-birth list, and hidden `service_id` and `booking_id` on the intake form. `forms:import-files` sets button wording and the page to go to when finished (contact and survey use their old pages), and has `--refresh`, which updates drafts nobody has edited or published. 3 new tests.

## Update 16 — spam check (Cloudflare Turnstile) and answer checks (2026-12-18)

- **Turnstile** (free): keys under Settings > Spam protection (`turnstile_site_key`, encrypted `turnstile_secret`); each form has "Spam check" (`forms.captcha`, on by default). The widget loads only when keys are set, is usually invisible (`appearance: interaction-only`), and the token is checked with Cloudflare (`App\Support\Turnstile`) before a new entry is finished; a failed check returns `{captcha: message}` and resets the widget. If Cloudflare cannot be reached, people are let through (the hidden trap and rate limits still apply).
- **Answer checks** per question (`FormSchema::cleanChecks()`, builder Basics > Answer checks): `min_length`/`max_length` (short and long text, address), `min`/`max`/`whole` (number), `min_date`/`max_date` (a date or `today`), `min_choices`/`max_choices` (tick boxes), `same_as` (an earlier answer, e.g. Confirm email; case and spaces ignored), and `error` (own message). The browser shows them as people type (`surveyChecks()`), and the server enforces them (`FormDesk::checkRules()`).
- The server now also refuses tick-box values that are not options, yes/no answers other than yes or no, non-numbers in number questions and invalid dates.
4 new tests.

## Update 17 — pop-up forms (2026-12-18)

The embed script can now show a form in a pop-up as well as inside the page. Add `data-popup` to the script tag. It opens from any element with `data-fap-open="{slug}"`, a button made by `data-button="..."`, `window.FormsAndPages.open(slug)`, or by itself: `delay:20` seconds, `exit` (mouse heads for the top of the window, computers only), `scroll:50` per cent. Automatic openings stay quiet for `data-popup-days` days after it is closed (7 by default) and never return once the form is finished in that browser. The form only loads when the pop-up opens, so no empty entries. Esc (also from inside the form), the close button or a click outside closes it; the rest of the page is made inert while open; phones get a full-screen pop-up. First used on spiritualjourneywork.com through two Astro components (`Form` and `FormPopup`). 3 new tests.

## Update 18 — "Remember me" for returning visitors (2026-12-18)

Forms can offer a "Remember me" tick box (form setting, off by default). After someone ticks it and finishes, other forms on the same website fill in and hide their name and email, show "Welcome back, Jane" and a "Not you?" link. Works on forms in a page, in pop-ups and on their own page (each website remembers separately). The browser keeps only a random key; the server keeps its hash with the email and names for 12 months from last use, deleted daily once expired or forgotten. Finished entries are linked to the remembered person, and results reach the same Notifuse contact. Privacy notice explains it. 10 new tests.

## Update 19 — paid order forms: business match, invitation codes, Stripe (2026-12-21)

For the Cut My Utility Bills report order (Martin, 2026-12-21). Three new question types: **premises** ("Is this your business?", matches from Martin's Leads for the name and postcode typed, plus "None of these"), **order** (the report at a fixed price plus optional extras, priced on the server from the published form, never the browser) and **invite_code** (a discreet "Have a coupon code?" box). File questions can take up to 5 files (`max_files`).
- **Invitation codes** (Admin > Invitation codes): a valid code makes the whole order free. Stored encrypted with a hash for lookup, matched without dashes, spaces or case, with uses, expiry and an optional single form. A code in the link (`?code=`, or the host page's link when embedded) is applied on the server and never put on the page; they see "Your invitation has been applied."
- **Stripe embedded checkout** inside the form (no Stripe library: plain HTTPS). The form finishes only when Stripe confirms this entry's session, paid in full, in pounds: on the return page or through the signed webhook `POST /f/stripe/webhook` (checkout.session.completed), whichever comes first.
- **No public records found** (or "None of these"): nothing is charged; the order is taken for Martin to check by hand. The form asks for email and mobile so he can ask them.
- Finished orders go to Martin's Leads' report API by a background job (`SendOrderToLeads`), once, then any contracts uploaded for the Contract Check.
- Settings: new section "Order forms (Martin's Leads and Stripe)". The order form itself is `database/imports/orders/cut-my-utility-bills-report.json`.
- 11 new tests (165 in all).

## Update 21 — fix: read Martin's Leads' business matches (2026-12-21)

Leads answers the business search with `candidates`, not `matches`, so the live form found no businesses. Forms and Pages now reads `candidates`. The test now uses Leads' real answer.

## Update 22 — invitation codes for Martin's Leads (2026-12-22)

Martin's Leads can ask for a personal invitation code for each business it emails: `POST /api/v1/forms/{slug}/invite-codes` with the workspace key. One code per business (`external_ref`, e.g. `lead:123`), single use, with an optional expiry; asking again returns the same code. The answer includes the form link with the code applied. When an order uses one of these codes, the order sent to Leads carries `order.invite_ref`, so Leads knows which business it emailed. New column `invite_codes.external_ref`. Codes last 3 working days by default (Martin, 2026-12-21), skipping weekends and England and Wales bank holidays (`App\Support\WorkingDays`); Leads can send its own `expires_at`, and an expired, unused code asked for again gets the new end date. New codes made in the admin also default to 3 working days.


## Update 23 — booking form, order form emails note and ended invitations (2026-12-21)

- New question type "Appointment time (your booking calendar)" and a ready-made form, "Cut My Utility Bills: book an appointment". People upload their recent utility bills first; only then does the form show free times from bookings.pavion.net. The booking goes into the calendar, and Martin's Leads is told.
- New settings section "Booking calendar (Easy!Appointments)" with a "Check booking calendar" button.
- Everyone who orders a report now reads that a few short emails explaining it will follow, in place of the tick box.
- An invitation link that has run out or been used says so, instead of "Your invitation has been applied". If it runs out while the page is open, the order is refused with the reason and nothing is charged.
- Fixed: the button said "Pay £29.99" for people whose invitation covered the order. Notes on the order form now wrap and line up.

## Update 24 — landing pages, a key for YEUK Marketing, and a newsletter per website (2026-12-22)

- **Landing pages.** Each form can have one page that introduces it: headline, who it is for, what people get, questions, disclaimer and an optional picture, in the website's own look. It opens at `/f/{form}/about`, and the form appears in place when someone presses the button. Edit, preview, publish and take offline under Admin > Landing pages. A page cannot go live without a live form, with a note such as "MARTIN:" still in the page or the form, or (for a self-assessment) without a disclaimer.
- **YEUK Marketing's own key** (Settings > "New key for YEUK Marketing"). With it YEUK drafts forms and landing pages and reads totals per campaign: started, finished and newsletter sign-ups. It cannot publish, and it never sees names, emails or answers.
- **A Notifuse workspace per website** (Websites > a website > Newsletter). People join the newsletter of the website they used. Blank keeps the workspace under Settings.
- **Forms on other websites fit better.** The frame around a form now gets shorter as well as taller, and results come into view after Submit instead of sitting above the screen on a phone.
- 13 new tests (190 in all).

## Update 25 — quizzes look fun, with pictures (2026-12-22)

Martin wants every quiz and self-assessment to look fun and include pictures. Any form with results (`Form::isQuiz()`) now shows its answers as big rounded cards, uses the Lively animation unless the form or its website chose another, and repeats its first picture above the results. This also changes the quizzes that are already live. Martin found emoji pictures too childish, so the 93 pictures are our own drawn scenes (`tools/quiz-pictures.cjs`) in each website's colours, served at `/f/pictures/{name}.webp`. A migration puts them into the 30 new sign-up quizzes, drafts only. 5 new tests.

## Update 26 — fix: notes and answers no longer vanish when a quiz is saved (2026-12-22)

Results shown to everyone (health notes, quiz answers, "what next") were dropped without warning when a form's settings page was saved, because the saved copy no longer said they were for everyone. They are now kept, including on quizzes saved before this fix. 1 new test.

## Update 27 — private forms for health answers (2026-12-22)

A form can be marked **Private** (form settings > Private answers), for the client agreement and questionnaire. Its answers, email address and source details are encrypted in the database, including entries it already had. They never go to an AI (the brain sees only how many entries there are), Martin's Leads, a webhook, a Google Sheet, Notifuse or an AI report, "Remember me" is off, and the email about a new entry holds only a link. Once finished, the person's link no longer shows or changes the answers. Entries are deleted a set number of months after the **last session date** (set on the entry, and on the same person's other private entries at once), or after the form was finished if no date is set; unfinished ones go within a year. Admins get 7 days' notice by the bell, can put an entry on hold with a reason and review date, or delete it by hand. Deletions and failures are recorded without contents. The privacy notice says how long answers are kept. Off for every existing form. 21 new tests.

## Update 28 — YEUK Marketing can list the quizzes (2026-12-22)

YEUK Marketing's Promotions page shows every quiz and self-assessment with whether it is live and whether it is being promoted. `GET /api/v1/planner/forms` gives it that list: quizzes and self-assessments only, never other forms, and counts of answers rather than anyone's details. 1 new test.

## Update 29 — YEUK Marketing can see which post brought an enquiry (2026-12-24)

`GET /api/v1/planner/enquiries?site=` tells YEUK which tagged link brought each finished form, so its Links page shows enquiries for each post. It passes on an entry number, the form, the time and the link's tags, never a name, an email or an answer. Private forms are left out, and a finished quiz counts only when the person joined the newsletter. 1 new test.

## Update 31 — a fix for finishing quickly, and builder update 2 (2026-12-24)

(Update 30 is the passkey sign-in, still waiting to be merged.) Made after checking every thread's requests against the code.

**Fixes.** People who answered quickly could be refused with "too many attempts" when they pressed the last button: every address shared one counter per visitor, so the saves made while answering used up the ten tries allowed for finishing. Each address now has its own counter, and the messages for too many tries and for no connection say what to do. In the builder, a drop-down with more than 40 choices can be saved again (the client intake form was stuck), and clearing a number check removes it instead of setting it to 0. "Started" on the forms list counted every time a form was shown; "Opened" and "Started" are now separate, and the brain gets `started` too. A single tick box uses the full width. A form is no longer "not live yet" when only the order of its saved settings changed.

**Builder update 2.** Logic tab: show a question only if one, all or any of up to ten rules about earlier answers hold; rules follow a question or choice when it is renamed. Results tab: totals, results with bold, italic, links and lists, who gets each one (score range, highest total, several scores, everyone), and points to several totals from one choice. "Try it" beside it gives the score and result for test answers using the same code as the real form. Before publishing, a list of things worth a look: notes to Martin left in the wording, scores with no result or two, results nobody can reach, rules about removed choices, pictures without an address, removed questions people have answered. It never blocks publishing.

**Also:** a preview of every email a form sends ("Emails"), choices in one to four columns inside a question (one or two on phones), and "Save and finish later" (off by default, per form): emails people their private link, at most three times, and keeps no address. 12 new tests (231 in all).

## Update 32 — page builder, part 1: build landing pages by dragging and typing (2026-12-24)

Admin > **Pages**: standalone landing pages made in a builder that looks and works like the form builder. Twelve sections (opening, text, picture and text, benefits, how it works, testimonials, questions, button, your form, booking, video, footer note) are dragged in, moved, duplicated and deleted. Words are clicked and typed on the page itself, with bold, italic, links and lists. Undo and redo, autosave, desktop, tablet and phone widths, preview, a list of what is left to finish, and Publish. Visitors see only the published copy.

Five starting points: quiz or self-assessment, results page, free download, thank-you page and free clarity call. Anything only Martin can write is marked `[ADD: ...]`, and a page with one left cannot go live. Colours, font, logo and small print come from the website. A page also has its own web address, search title and description, sharing picture and "hide from Google". Pictures can be uploaded (made smaller, location details removed) or picked from the drawn scenes. Each website has a new **booking link** (Sites > Booking), used by every booking button on its pages.

Pages open at `formsandpages.com/f/p/{address}`; the shorter `/p/{address}` needs a small server change (SERVER.md). The older one-per-form pages are now called "Form intro pages" in the menu and still work as before. 16 new tests.
