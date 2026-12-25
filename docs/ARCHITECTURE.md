# Architecture

## Models (`app/Models`)

| Model | What it is |
|---|---|
| `Workspace` | An account. Holds the API key hash other systems use (`newApiKey()`, `forApiKey()`), and the do-not-email list (`suppresses()`). `Workspace::main()` is Martin's. Room to sell accounts later. |
| `User` | Admin login. `is_admin` + `workspace_id`. Two-step login with an authenticator app (Filament AppAuthentication, with recovery codes). |
| `Site` | A website forms appear on: its domains (one per line, allowed to embed), `slug` (short name for links, made from the name, unique per workspace), look (`logo_url`, `brand_colour`, `font` from `Site::FONTS`, `look` standard/sketch), `brain_item_id` and `brain_brand` (colour, logo, heading_font, body_font, style read from the brain by `SiteBranding`; `colour()`, `logo()`, `look()`, `bodyFont()`, `headingFont()` prefer typed values), sender name and address for emails, reply-to, and who is responsible for the data (controller name, details, privacy email). |
| `Form` | One form. `steps` (and `scoring`) are the **draft**; `publish()` copies them to a new `FormVersion` and points `published_version_id` at it. `site_id` is its main website; `sites()` (table `form_site`) the other websites it is also on; `allSites()` both. `look` is `site` (follow the website), `standard` or `sketch`; `style()` gives the result. `Form::readable()` darkens a colour until white text on it reaches 4.5:1. `forSite($site)` sets the website it is shown for, and `colour()`, `logo()`, `fontStack()`, `brandName()`, `controller()`, `privacyContact()`, `privacyUrl()` follow it (website look first, then the form's own). Also look (logo, colour, `look`, `font`, used where the website has none), extra embed sites, webhook, reminder timing, how long files are kept. |
| | `Form::CATEGORIES` (`forms.category`: administrative, self_assessment, other) is the type used by the forms list filter; `Form::scopeOnSite($id)` = forms whose main website is that one or that are also on it. |
| `FormVersion` | A published copy of the steps and scoring, numbered per form. |
| `Entry` | One person's copy of a form, with a private 40-character `token` in its link. Status: sent, opened, started, awaiting_documents, completed. `site_id` is the website the person used (null on older entries: the main website); `brandedForm()` returns the form set to that website, used by the page, emails and unsubscribe. Keeps `prefill` (what another system knew), `answers`, `scores` (quiz totals and results, fixed when they finish), `meta` (tracking details and the agreement ticked), `email` (captured as soon as typed), reminder and webhook state. `external_ref` is the other system's id (for example `lead:42`). |
| `EntryDeletion` | A record that a private entry was deleted, or could not be: ids, form name, file count, reason (schedule, empty, admin), who. Never contents. No foreign keys, so it outlives the entry. |
| `EntryFile` | An uploaded document, on the local disk under `entries/{id}/`. |
| `FormEvent` | view, start, step, abandon, complete, reminder, unsubscribe, remembered, recalled. For drop-off reports. |
| `RememberedPerson` | "Remember me" (table `remembered_people`): per workspace, `key_hash` (sha256 of the 48-character key kept in the browser's `localStorage['fap-remember']`), `email`, `first_name`, `last_name`, `expires_at` (12 months from last use), `forgotten_at`. `fieldsFor($fields)` maps the first email question and text questions with prefill/key `first_name`/`last_name`. Only for forms with `remember_me`. |
| `Page` | A page from the page builder: `content` is the draft, `published` the live copy, `slug` its address (unique across the app). Its website is `site_id`; `sites.booking_url` is the website's booking link. Not to be confused with `LandingPage`, the fixed intro page of one form. |
| `Suppression` | Do-not-email list per workspace. |
| `Setting` | Encrypted key/value settings entered in the admin (`resend_api_key`, `mail_from_email`, `mail_from_name`, `companies_house_key`, `public_domain`, `operator_details`; for AI reports `anthropic_api_key`, `gemini_api_key`, `openai_api_key`, `brain_token`, `brain_url`, `ai_default_provider`, `ai_monthly_cap_gbp`, `pdf_enabled`; for Notifuse `notifuse_url`, `notifuse_workspace_id`, `notifuse_api_key`, `notifuse_field`). |
| `ReportGuide` | One per form: `guide` (instructions), `brain_items` (ids of brain items with the marking criteria), `disclaimer`, `provider`/`model`/`backup_provider`, `hold_for_review`, `min_answers`, `active`. `providerChain()` gives the main AI then the backup. |
| `EntryReport` | One per entry: status (queued, writing, held, ready, skipped, failed, over_cap), title, summary, `sections` [{heading, body}], `inputs` (what was sent, including brain item titles), tokens, `cost_micro_usd`, approval, `edited`, `emailed_at`. Visible to the person only when ready. |
| `EntryReportEmail` | A follow-up email written with a report: position, subject, body, spam and AI-sounding scores and notes, status (waiting, sent, stopped). `dueAt()` = approval (or writing) time + gap × position. |
| `AiUsage` | Calls, tokens and cost per day, provider and model. `spentThisMonthGbp()`, `capGbp()`, `underCap()`. |

## The form format (`App\Services\Forms\FormSchema`)

Hidden fields (`type: hidden`, `value_from`, `param`, `value`) are not on the page: `FormController::start` fills them into the entry's `prefill` with `FormSchema::hiddenValues()` (the link's query, or embed.js's `hq` for the host page), `startingAnswers()` puts them in the survey data so rules work, and `FormDesk::onlyFormFields()` always takes them from the entry, never the browser. `country` validates against `App\Support\Countries`; `address` gets suggestions from `AddressLookup` (postcodes.io, Photon) via `GET /f/{slug}/address`. Layout items (`heading`, `divider`, `image` with an https `src`, and `info`) are `FormSchema::DISPLAY_TYPES`: shown as SurveyJS html, never answered, left out of exports, webhooks and reports. A field may have `width`: `half` or `third` (`FormSchema::WIDTHS`). `toSurvey()` packs them into rows with SurveyJS `width`, `minWidth: 220px` and `startWithNewLine: false`. With a desktop width it may also have `width_tablet` and `width_phone` (`full`, `half`, `third`); `FormSchema::widthOn()` gives the defaults (thirds become halves on tablets, full on phones). `forms/_device.blade.php` (included by the form page and preview) sets `html[data-device]` to phone (<600px), tablet (<1024px) or desktop, from `?vw=` or a `{fap:1,type:'screen',width}` message from the parent window (embed.js sends both, the builder's preview too), else the window width, and prints `FormSchema::layoutCss()`, which finds each question's box by `data-name` with `:has()`. Rows can only be rearranged within a desktop row.

Forms are stored as a list of steps (up to 40), each `{title, fields: [...]}` (up to 60). A field has `key`, `type`, `label`, optional `required`, `help`, `options` (`[{value, label, icon?, score?, scores?}]`), `rows` (grid), `min`, `max`, `step`, `min_label`, `max_label` (slider, rating), `scored` and `score_group` (quizzes), `prefill` (one of `FormSchema::PREFILL`), and `visible_if`: `{field, equals|not_equals|contains|at_least|at_most}`, or `{all: [...]}` / `{any: [...]}` of those. Types are in `FormSchema::TYPES`: choice_images, checkbox, radio, dropdown, yes_no, text, textarea, email, uk_mobile, phone (any country, kept as digits with +), uk_postcode, company_search, number, date, slider, rating (up to 10), grid (a SurveyJS matrix; answer `{row: column}`), signature (a PNG data address, at most 300 KB), file, info.

Quizzes and self-assessments (`App\Services\Forms\FormScoring`): `forms.scoring` is `{totals?: [{key, label}], results: [{section?, total?, min?, max?, when?, highest?, always?, title, text, hide_score?}], show_score, email}`. A result shows when its own range holds, every range in `when` holds, its `highest` total beat the others (ties go to the total named first) or it is `always`; results share a `section` (by default their total) and only the first match in each section is shown, so the order of results matters. Result text keeps line breaks and turns https addresses into links (`FormScoring::html`). A field's points go to its `score_group` (else `total`); an option's `scores` adds to other totals at the same time (for example a count of "often" answers). Hidden questions never count. On completion `FormDesk::complete()` stores the totals and matching results on the entry (with `{score}`, `{max}`, `{score:key}`, `{max:key}` filled in); the private link then shows them instead of the form, and with `email` on, the thank-you email carries them and the link. Webhook and API payloads have `results`.

`FormSchema::clean()` tidies anything saved; `toSurvey()` turns steps into SurveyJS JSON for the browser; `visible()` evaluates `visible_if`; `startingAnswers()` and `skippedSteps()` use the prefill so people are not asked twice. The server re-checks every answer against the steps (`FormDesk::check()`), so the browser is never trusted.

Text-like questions and drop-downs (`FormSchema::PLACEHOLDER_TYPES`) may have `placeholder` (example text, 120 characters). Drop-downs allow `FormSchema::MAX_DROPDOWN_OPTIONS` (300) options, other choices `MAX_OPTIONS` (40). `info` text goes through `FormSchema::richText()` (Markdown, HTML escaped, unsafe links refused). Forms have `button_texts` (`submit`, `next`, `back`), applied by `Form::withButtons()` on the page and preview. Looks (`Form::LOOKS`, `Site::LOOKS`) include `plain`: `body.look-plain` in `forms/_device.blade.php` removes the boxes around questions.

Animation: `Form::motion()` (the form's `motion`, else its website's, else subtle) puts `motion-none|subtle|lively` on the body; the CSS and `window.fapMotion()` are in `forms/_device.blade.php`, all inside `prefers-reduced-motion: no-preference`. Host styling: embed.js reads `--fap-colour|font|radius|background|text` from the host page and posts `{fap:1,type:'style',vars}` to the frame on load; `forms/page.blade.php` accepts it only from its parent, checks each value against a strict pattern and applies it with `survey.applyTheme()` and `--brand` / `--fap-host-font`.

After finishing (`FormDesk::complete()`): bell notice, `notifyOwner()` (emails to `Form::notifyEmails()`, reply-to the person), webhook, `SendEntryToSheet` (only for an Apps Script `/exec` link, `SendEntryToSheet::URL_PATTERN`, fetched after `PublicUrl::assert()`, a redirect counts as success), AI report. `cfg.redirect` (`Form::redirectTo()`) sends the page, or the host page through embed.js, to the form's chosen page unless it shows results or waits for documents.

Answer checks: `FormSchema::cleanChecks()` keeps `min_length`, `max_length` (`LENGTH_TYPES`), `min`, `max`, `whole` (number), `min_date`, `max_date` (Y-m-d or `today`, `checkDate()`), `min_choices`, `max_choices` (`TICK_TYPES`), `same_as` (an earlier key, `SAME_AS_TYPES`) and `error`; `surveyChecks()` turns them into SurveyJS validators and attributes; `FormDesk::checkRules()` enforces them. Spam: honeypot `website_hp`, route throttles, and Turnstile (`App\Support\Turnstile`, `forms.captcha`, `cfg.captcha` = the site key) checked in `FormController::complete()` for entries not yet finished.

A field with key `consent` and one option is the agreement: its wording is copied into `meta.consent_text` when ticked.

The admin's drag-and-drop builder (below) and Claude both edit these steps; the edit page keeps a code view of them.

`Form::duplicate()` copies a form as a draft (sites and a switched-off report guide included). New forms start blank or as a copy; `FormTemplates` is no longer offered in the admin but still holds ready-made forms (utility bills comparison, simple enquiry, self-assessment with scored results).

### Paid orders (`app/Services/Orders`)

- `premises`, `order` and `invite_code` question types: one of each per form. `order` has `base` {label, price_pence}, `options` with `price_pence` and `report_type` (the Leads report type's slug). `premises` names its `name_field` and `postcode_field`.
- `OrderDesk` prices the order from the published form, re-checks the chosen business with Leads, checks the code, and picks the way: `pay`, `free` (code) or `manual` (no records). Kept on the entry as `meta.order`.
- `FormController::dropDeadInvite()` forgets a link's code once it cannot be used (`meta.invite_ended`).
- `StripeCheckout` (embedded checkout sessions, session lookup, webhook signature), `LeadsClient` (premises lookup, report request, documents), `InviteCode` model, `SendOrderToLeads` job (remembers `meta.leads_report_id` and `meta.leads_files_sent`).
- `Forms\Bookings` (Easy!Appointments API: free times for 21 days, `isFree`, `book`, `check`) for the `appointment` question type. `GET f/{slug}/{token}/times` answers only once every required file is there; `complete()` checks the time again, books it once under a lock and keeps `meta.appointment` {id, starts_at, ends_at}, which goes out in the webhook's `source`. Settings: `bookings_url`, `bookings_token` (encrypted), `bookings_service_id`, `bookings_provider_id`.
- Routes: `GET f/{slug}/premises`, `POST f/{slug}/{token}/code`, `GET f/{slug}/{token}/paid`, `POST f/stripe/webhook` (outside the slug group). The builder does not edit order questions: use the code view.
- formsandpages.com's nginx file serves only `/`, `/f/`, `/u/` and `/vendor/surveyjs/`, so the webhook under `/f/` needs no change.

## The builder

`Filament/Resources/Forms/Pages/BuildForm` (`/admin/forms/{id}/build`, view `filament/forms/build.blade.php`) is a full-width page whose work happens in the browser: `resources/builder/form-builder.js` (an Alpine component, `window.fapFormBuilder`) with SortableJS 1.15 (MIT, `public/vendor/sortablejs`) for drag and drop, styled by `resources/builder/form-builder.css`. Fields are added from `.fb-bar`, a sticky icon bar across the top (groups from `FormBuilder::GROUPS`; `pagebreak` is builder-only and splits a step). The page hands it `builderConfig()` (draft steps, keys already answered under, types in groups, limits) and saves with `saveDraft($json)` and `publishDraft($json)` (Livewire, renderless, steps sent as JSON text). The middle column is drawn by `render()` from the data, not by Alpine, so SortableJS can move elements freely; after each drag the data changes and the list is drawn again. It sends `{steps, scoring}` (a plain list of steps still works and leaves the scoring alone). `checkDraft($json)` saves and returns `warnings` (`FormBuilder::warnings()` and `FormScoring::warnings()`) shown before publishing; `tryOut($json, $answers)` returns totals, results and visible questions for the "Try it" panel without saving. The Results tab edits `scoring`; a result whose rules mix kinds (range and highest, say) is shown read-only, as are show-only-if rules with groups inside groups. The builder's own notes on fields (`_uid`, `_autoKey`, `_auto`, `_kind`, `_multi`) start with `_` and are never saved. Undo keeps up to 100 copies of the steps; the clipboard is in the browser's localStorage so questions can be pasted into another form.

`FormBuilder::save()` refuses to save when `FormBuilder::problems()` finds something `FormSchema::clean()` would otherwise drop quietly (same key twice, a choice with no options, two options with the same value, a grid with no rows, a show-only-if rule about a missing or later question), and the builder runs the same checks as you type. `FormBuilder::lockedKeys()` lists keys in the published version; the builder warns before they are renamed or deleted.

`FormBuilderController`: `GET /admin/form-preview/{form}` (admins of the form's workspace) shows the saved draft with SurveyJS in `forms/preview.blade.php`, inside the builder's Preview window at phone, tablet or desktop width; nothing typed there is saved. `GET /admin/builder-assets/{name}` serves a fixed list of files (builder script and styles, SortableJS, SurveyJS, the admin look and its font). They live under `/admin` because on formsandpages.com only `/admin` and a few Filament paths reach this app.

The admin look: `resources/builder/admin-theme.css`, added to every admin page by a render hook in `AdminPanelProvider` (primary colour #c8423b, Stone greys, dark mode off). Handwriting font Patrick Hand (SIL Open Font License, `resources/builder/fonts/OFL.txt`).

## The page builder (`app/Services/Pages`, `App\Filament\Resources\Pages`)

- **Format:** `{sections: [{id, type, layout?, background, ...words}], seo: {title, description, image, hidden}}`. `PageSchema::SECTIONS` lists every section and the kind of each value; the settings panel is drawn from it. `PageSchema::clean()` runs on every save and keeps only what the format allows (rich text through symfony/html-sanitizer). `PageSchema::problems()` is what stops a page going live.
- **One drawing:** `PageRenderer` with `resources/views/pages/section.blade.php` draws the canvas (`edit`), the preview (`preview`) and the public page (`live`), so what is edited is what is shown. `resources/pages/page.css` measures widths from `.pg` (container queries), so the canvas at phone width matches a phone.
- **Builder:** `resources/builder/page-builder.js` (Alpine). It reuses the form builder's stylesheet and SortableJS. Short text is `contenteditable`; longer text opens Tiptap (`public/vendor/tiptap`, rebuilt as its README says). Sections fold to strips while one is dragged.
- **To add a section:** an entry in `PageSchema::SECTIONS` and `starter()`, a case in `section.blade.php`, an icon in `page-builder.js`, and styles in `page.css`.
- `PagePictures` stores uploads as WebP in `storage/app/private/page-pictures`. `PageTemplates` holds the starting points.

## Services (`app/Services/Forms`)

- `FormDesk` — the life of an entry: `start()`, `linkFor()` (one private link per external_ref), `opened()`, `progress()` (saves answers, captures the email, clears `abandoned_at` when they come back), `upload()`, `complete()` (checks, keeps the agreement, emails thanks and an upload link if documents are missing, tells admins, sends the webhook), `remind()`, `deleteOldFiles()`, `pack()` (zip of answers and files).
- `FormScoring` — quiz points, totals and results (see above).
- `MartinPavionQuizzes` — the ADHD self-assessment and "Blocks to Success" quiz from martinpavion.com, offered as templates.
- `EmailPreviews` — every email a form sends, from an unsaved sample entry, for `GET /admin/form-emails/{form}` (admins of the workspace). The wording comes from `FormDesk::thanksText()`, `uploadText()`, `remindText()`, `laterText()`, `ownerText()` and `wrap()`, which the real emails use too: change it there.
- `FormMailer` — plain emails through Resend in the site's name, with List-Unsubscribe headers on reminders.
- `FormWebhook` + `App\Jobs\SendFormWebhook` — signed webhooks, 4 tries (backoff 1, 5, 30 minutes). Header `X-Forms-Signature: sha256=` + HMAC-SHA256 of the body with the form's `webhook_secret`; `X-Forms-Event` names the event: `form.completed`, `form.awaiting_documents`, `form.documents_received`, `form.abandoned` (only when `webhook_on_abandon`). Payload: event, form, submission (id, status, external_ref, email, link, dates), answers, labels, files, missing_documents, results, consent, source.
- `FormLinks` — builds public links on the public domain.
- `CompaniesHouse` — business name lookup for `company_search` fields.
- `EntryRetention` — deletes private forms' entries when due: `dueOn()`, `run()` (notice, then deletion 7 days later), `delete()`, `setLastSession()`, `hold()`, `release()`. See "Private forms".
- `EntryExport` — CSV download, protected against spreadsheet formula injection.

## AI reports (`app/Services/Ai`, `app/Services/Reports`, `config/reports.php`)

- `AiClient::json(provider, model, system, prompt, schema)` → `AiReply` (data, tokens, cost). Claude through `anthropic-ai/sdk` (beta messages, `fallbacks: 'default'` with the server-side fallback beta, JSON schema output, effort medium); Gemini `generateContent` with `responseJsonSchema`; OpenAI chat completions with a strict `json_schema`. Records `AiUsage`. Tests use `AiClient::$fake` or `AiClient::$anthropicTransport`.
- `BrainClient` — reads brain items over MCP (initialize, then `tools/call get-item`), JSON or SSE replies, cached 10 minutes, through `PublicUrl`. Tests use `BrainClient::$fake`. `save(?id, arguments)` writes an item (`update-item`, or `create-item` when new or gone) and returns its id; `canWrite()` says whether writing is on (token saved, or `BrainClient::$fakeSave` in tests).
- `FormBrainItem` (`App\Services\Forms`) — one brain item per published form (title "Form: name (website)", type reference, area webdesign, tags form/forms-and-pages/category/site): purpose, websites, live version, slug, links, every question with its type and options, results, marking criteria. Never answers. `Form::publish()` and a criteria change through the brain API queue `App\Jobs\SyncFormToBrain` (3 tries); it keeps `forms.brain_item_id`, `brain_synced_at`, `brain_error`.
- `ReportDesk` — `queue()` (called from `FormDesk::complete()`), `write()` (thin check, monthly limit, compose, hold or ready, admin notice on hold or failure), `compose()` (house rules + guide + criteria + answers, tries the main AI then the backup), `approve()`, `emailReady()`, `catchUp()`. Contact details, uploads, signatures and the first name field are never sent to the AI (the first name is used only to greet).
- `ReportDesk::composeEmails()` writes the follow-ups after the report (`EMAIL_RULES`, `EMAIL_SCHEMA`) and runs each through `Humaniser` (copied from Leads, no AI call); `sendDueEmails()` (from `catchUp()`) sends one due email per report per run. Tick boxes: `ReportGuide::ticked()`, `tickFields()`, `tickWording()`; guide columns `email_count`, `email_gap_days`, `email_guide`, `email_consent_field`.
- `NotifuseClient` — `contacts.getByEmail`, `contacts.upsert`, `lists.subscribe`, `lists.list` with the Bearer API key; merges this survey into the JSON contact field `notifuse_field` (default `custom_json_1`) under `ReportGuide::notifuseKey()`. `App\Jobs\SyncEntryToNotifuse` (4 tries) is queued from `ReportDesk::queue()` when the guide's `newsletter_field` is ticked, even if reports are off; it keeps `meta.notifuse_at` / `meta.notifuse_error` (left out of the webhook). Tests use `NotifuseClient::$fake`.
- `PdfMaker` — Browsershot from `resources/views/reports/pdf.blade.php`; on when Setting `pdf_enabled` is set. Optional paths `BROWSERSHOT_NODE`, `BROWSERSHOT_NPM`, `BROWSERSHOT_CHROME`. Tests use `PdfMaker::$fake`.
- `App\Jobs\WriteEntryReport` — one try, 15-minute timeout.
- Prices per model are in `config/reports.php`. Model names contain dots, so read them with `config('reports.prices')[$model]`, not dot notation.

## Routes

Public (`routes/web.php`), all throttled, no login (the token is the key):

- `GET /f/{slug}` start a new entry from an open link (keeps utm and other tracking details) and redirect to its private link. The website used is `?site={short-name}` if it is one of the form's websites, else (embedded) the website whose domain matches the page address `src`, else the main website.
- `GET /f/p/{page}` and `GET /p/{page}` a page from the page builder, published copy only (404 otherwise). Not throttled, because the counter would write to the database on every visit. `FORMS_SHORT_PAGE_LINKS=true` makes the admin hand out the `/p/` address. `GET /f/page-pictures/{name}.webp` its uploaded pictures.
- `GET /f/{slug}/about` the form's landing page (`App\Models\LandingPage`, published copy only, 404 unless the form is live too; `?site=` picks the website's look). It makes no entry: the embed script is added only when the button is pressed, and it reads the utm tags from the page's address. Words are plain text cleaned by `App\Services\Forms\LandingContent`, which also holds the rules for what stops a page going live.
- `GET /f/{slug}/embed.js` the script another site pastes in: an iframe that sizes itself and announces `formsandpages:complete`. With `data-popup` it shows the form in a pop-up instead (triggers `click`, `delay:N`, `exit`, `scroll:N`; `data-button`; `data-popup-days`; any `[data-fap-open=slug]` opens it; `window.FormsAndPages.open/close(slug)`). The frame is only made on first opening; `localStorage['fap-popup:'+slug]` keeps `closed` (time) and `done`. The form page posts `{fap:1,type:'escape'}` to its parent when Esc is pressed outside a field.
- `GET /f/{slug}/{token}` the form (`?upload=1` shows only file fields); once finished, the thank-you or, for a scored form, their results. Sends a `frame-ancestors` header listing the domains of all the form's websites and its extra embed sites.
- `GET /f/{slug}/{token}/report.pdf` their report as a PDF (only when PDF reports are on and the report is shown; otherwise back to their page).
- `GET /f/{slug}/style/{sketch.css|patrick-hand.woff2}` the sketch style's files (next to the form so they load wherever it does).
- `POST /f/{slug}/{token}/save|upload|complete|recall|forget`, `GET|POST /f/{slug}/{token}/unsubscribe`, `GET /f/{slug}/companies|postcode|privacy`.
- `admin-files/...` document downloads for signed-in admins of that workspace.

Unknown slugs, and tokens this service has never seen, redirect to `FORMS_LEGACY_URL` with the same path.

API (`routes/api.php`), with the workspace key as a Bearer token (made under Admin > Settings > "New API key for Leads"):

- `POST /api/v1/forms/{slug}/links` `{external_ref, prefill}` → `{id, url, upload_url, status, ...}`. 201 the first time, 200 with the same link after.
- `POST /api/v1/forms/{slug}/invite-codes` `{external_ref, label?, max_uses? (1), expires_at? or expires_in_days?}` (neither: 3 working days, `App\Support\WorkingDays`; an expired unused code asked for again gets the new end date) → `{code, url, usable, uses, max_uses, expires_at}`. Only for forms with an `invite_code` question. One code per form and `external_ref` (201 first, 200 after). Orders paid with such a code send `order.invite_ref` (the `external_ref`) to Leads.
- `GET /api/v1/entries/{id}` → summary plus the same fields as the webhook payload (form, submission, answers, labels, files, missing_documents, consent, source). Receivers can check a webhook by fetching the entry.
- `GET /api/v1/entries/{id}/files/{file}` → the document.

Brain API (`App\Http\Controllers\Api\BrainController`), with the workspace's **brain key** (`Workspace::newBrainKey()` / `forBrainKey()`, hash in `workspaces.brain_key_hash`, made under Admin > Settings > "New key for the brain"). The brain sends `X-Brain-Client` (claude, grok, gemini...), kept in `forms.made_by_ai` and the log:

- `GET /api/v1/brain/format` → field types, limits, categories, websites, the step/field/scoring shapes.
- `GET /api/v1/brain/forms?site=&q=&category=` → cards (slug, name, site, state draft/live/off, made_by_ai, entries, completed, link, admin_url, preview_url).
- `GET /api/v1/brain/forms/{slug}` → card plus draft `steps`, `scoring`, intro, thank-you, `live_version`, `criteria` (report guide brain items).
- `POST /api/v1/brain/forms` `{name, steps, scoring?, headline?, intro?, thank_you?, site?, category?}` → a new unpublished draft (422 with `problems` from `FormBuilder::problems()`).
- `PATCH /api/v1/brain/forms/{slug}` → changes the draft only; `warnings` when a live question's key is missing.
- `PUT /api/v1/brain/forms/{slug}/criteria` `{brain_items: [ids]}` → sets the report guide's brain items (a new guide starts switched off).
- `GET /api/v1/brain/forms/{slug}/entries?status=done|...&since=&q=&limit=&page=` → response cards; `GET /api/v1/brain/entries/{id}` → full answers (webhook shape), logged.

Planner API (`App\Http\Controllers\Api\PlannerController`, extends BrainController), for YEUK Marketing with the workspace's **planner key** (`Workspace::newPlannerKey()` / `forPlannerKey()`, hash in `workspaces.planner_key_hash`). Drafts, totals and link tags only. Never add a route here that returns a name, an email or an answer:

- `GET /api/v1/planner/format`, `POST /forms`, `GET|PATCH /forms/{slug}` as in the brain API, plus `page` (state, live, url when live, content, problems, preview_url, admin_url) on every form. A tick box with the key `newsletter` is set as the form's newsletter box on its report guide (which stays switched off) unless one is chosen already.
- `GET /api/v1/planner/forms?site=&q=` → the same cards as the brain API plus `page`, for forms in the category `self_assessment` only.
- `PUT /api/v1/planner/forms/{slug}/page` `{headline, subhead?, for_who?, bullets?, cta?, about?, faq?, disclaimer?, image_url?, image_alt?}` → saves the landing page's draft.
- `GET /api/v1/planner/forms/{slug}/totals?campaign=` → `{totals: [{campaign, source, medium, started, finished, signups}]}` from the utm tags kept on entries.
- `GET /api/v1/planner/enquiries?site=&since=` → `{enquiries: [{id, form, kind: enquiry|signup, at, source, medium, campaign, content}]}`: finished entries on that website that came through a tagged link, 90 days at most. The one planner route with a row per entry: tags only, with anything that is not a plain short word blanked, and never a private form.

Newsletter: `NotifuseClient::account()` uses the workspace and key of the website the person used (`sites.notifuse_workspace_id`, encrypted `notifuse_api_key`), else the ones under Settings.

Forms list (`ListForms::getTabs()`): a tab per website (badge = form count) plus a Type of form filter shown above the table.

Admin: Filament at `/admin` (on `FORMS_ADMIN_DOMAIN` when set): Websites, Forms (create from a template for a website, filter by website, build, settings, code view, Publish, Open), Entries (filters, answers, files, meta, CSV), Settings (including AI reports), AI reports > Report guides (with "Test on an entry" and "Check brain items") and Reports (approve, edit, write again; badge shows how many wait). Builder routes: `/admin/forms/{id}/build`, `/admin/form-preview/{form}`, `/admin/builder-assets/{name}`.

## Commands and scheduler (`routes/console.php`)
- `sites:sync-branding` daily 03:40: reads each linked website's branding from its brain item (`App\Services\Forms\SiteBranding`, via the reports `BrainClient`, read-only).

- `forms:remind` every 15 minutes — abandoned-form reminders and document reminders.
- `forms:tidy-files` daily 03:10 UK time — deletes documents past the form's keep-for days.
- `forms:delete-old-entries` daily 03:30 UK time — gives notice of, then deletes, private forms' entries whose time is up.
- `forms:tidy-remembered` daily 03:20 UK time — deletes "Remember me" details that ran out or were forgotten.
- `reports:catch-up` every 15 minutes — emails ready reports held overnight, sends due follow-up emails, then writes reports paused by the monthly limit once there is room.
- `forms:make-admin {email} {--name}` — makes or resets an admin.
- `forms:import-files {paths?*} {--dry-run} {--refresh}` — loads forms written as JSON files (default `database/imports/wordpress/*.json`: the copies of the Fluent Forms and Gravity Forms) as unpublished drafts under the website each names, with their `button_texts` (older files: `submit_text`); skips addresses in use; warns about questions or rules `FormSchema::clean()` drops. `--refresh` updates a draft from its file only if it has the same `imported_from`, was never published and `updated_at` is within 5 seconds of `created_at` (a refresh resets `created_at` so it can be refreshed again).
- `forms:import-leads --database= --files= --slug=* --site= --webhook=` — copies forms and entries from Martin's Leads, read-only. Keeps tokens, sets `external_ref` to `lead:{id}`, marks webhooks as already sent, copies documents. Safe to run twice.

## Gotchas

- **Every `throttle` in `routes/web.php` needs its third part** (`throttle:10,1,complete`). Without it Laravel counts all routes together per visitor, and saving while answering uses up the tries for finishing.
- `POST /f/{slug}/{token}/later` ("Save and finish later", `forms.save_later`) saves the answers and emails the link through `FormDesk::finishLater()`: three per entry (`meta.later_emails`), never to suppressed addresses, address not kept.
- On phones SurveyJS puts choices straight into `.sd-selectbase--mobile` with no column boxes, so `columns_phone` is a CSS grid from `FormSchema::layoutCss()`.
- A form on a page takes the page's website look only if the form is also on that website; otherwise it keeps its own.
- `p` is taken under `/f/`, so no form may use the address `p`.
- **Filament closures:** Filament fills closure arguments by name. A query closure must name its argument `$query` (`fn (Builder $query) => ...`); `$q` gets an empty builder and fails with "Call to a member function ... on null".
- Form posts are exempt from CSRF (`f/*`), because they run inside other sites' frames where cookies are blocked. The private token protects them, and a hidden `website_hp` box catches bots.
- Reminder emails use `Mail::mailer('resend')` in production and the default mailer in tests.
- `PublicUrl::$resolver` lets tests fake DNS.
- The builder sits inside `wire:ignore`, so Livewire never redraws it; anything it needs from the server comes back from `saveDraft`/`publishDraft`. Alpine bindings inside hidden (`x-show`) panes still run, so guard them with `x-if` when the field may lack that property.
- `tests/Unit` is kept with a `.gitkeep` so `php artisan test` finds both test folders.
- The Anthropic library sends the key as `Authorization: Bearer`, not `x-api-key`. It also reads `ANTHROPIC_BASE_URL` from the environment if set.
- `Form::forSite()` changes the model in memory only. Entries loaded together can share one Form instance, so anything that shows or emails a form for an entry must call `$entry->brandedForm()` first rather than reuse `$entry->form` as it was left.

## Private forms

`forms.private_answers` and `forms.delete_entries_after_months`. `Entry::PRIVATE_COLUMNS` (prefill, answers, scores, meta, email) use the `App\Casts\PrivateValue` cast, which reads plain values and `enc:` + ciphertext; `Entry` encrypts them in its `saving` event when its form is private. So:

- Never search or sort those columns in SQL, and never write them with a query-builder `update()`: it would skip the encryption.
- They are encrypted with `APP_KEY`. Lose the key and the answers are gone; keep a copy of it apart from the database backup.
- Anything new that sends answers out of the app must check `$form->private_answers` first. Today: `FormDesk` (owner email, webhook, sheet), `FormWebhook`, `SendFormWebhook`, `SendEntryToSheet`, `SendOrderToLeads`, `NotifuseClient::why()`, `ReportDesk`, `LinkController`, `BrainController`.
- Uploaded documents are not encrypted. CSV and zip downloads by an admin are plain copies that the schedule can't delete.

## Remember me

A form with `remember_me` adds a tick box (`_fap_remember`, never saved as an answer) under its email question. Finishing with it ticked returns `remember` (a key) from `complete`, which the page keeps in `localStorage`. The frame's storage is partitioned by the top-level site in current browsers, so a key works on every form embedded on the same website (in a page or a pop-up), and separately on formsandpages.com pages. On the next form the page posts the key to `POST /f/{slug}/{token}/recall`, which fills the entry's email and prefill, stores `meta.remembered_id`, and returns the values and first name; the page hides those questions and shows "Welcome back, … Not you?". `complete` takes those answers from the remembered record, never the browser. `POST /f/{slug}/{token}/forget` (Not you?) marks the record forgotten and removes the details from the entry. Links that already carry an email (Leads) don't offer it. Results go to the same email, so Notifuse keeps one contact per person.

Quiz look: `Form::isQuiz()` (the live version has scoring; the draft's while unpublished) puts `look-quiz` on the body (CSS in `forms/_device.blade.php`) and makes `motion()` default to lively. `Form::coverPicture()` is the first `image` field, shown above the results. `GET /f/pictures/{name}.webp` serves `public/forms/pictures` (under `/f/` because only `/f/` and `/admin` reach this app on formsandpages.com); quizzes use the full https address in an `image` field's `src`.
