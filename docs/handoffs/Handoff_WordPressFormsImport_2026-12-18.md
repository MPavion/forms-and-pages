# Handoff: Fluent Forms and Gravity Forms copied in, with a gap list (2026-12-18)

## Summary

Martin: "The best way to test the functionality of this app is to import my existing Fluent Forms and Gravity Forms into it and migrate them with the same layout and features. This will help us identify if any features are missing." Later the same day: forms are built as real forms, not templates; templates can be made from finished forms later.

Nothing on martinpavion.com or Cut My Utility Bills was changed, and nothing on the server was run. The forms are files in the repo plus a command that loads them as unpublished drafts.

## Where the forms came from

First read from the public pages. Later, with Martin signed in to WordPress, every Fluent Form's settings were read from the admin (see "What the WordPress admin showed").

| File (`database/imports/wordpress/`) | Original | Page |
|---|---|---|
| `contact.json` | Fluent Forms #6 "Contact Me Form" | /contact/ |
| `book-and-podcast-updates.json` | Fluent Forms #2 "My Book Subscription" | /my-book/, /my-podcast/ |
| `group-coaching-updates.json` | Fluent Forms #8 "Group Coaching Subscription" | /group-coaching/ |
| `guided-hypnosis-intake.json` | Fluent Forms #7 "Client Intake Form" (6 steps, 74 questions) | /guided-hypnosis-intake-form/ |
| `blocks-to-success-quiz.json` | Fluent Forms #17 "[SA] Blocks to Success" | home page |
| `adhd-self-assessment.json` | Fluent Forms #33 "ADHD Self-Assessment" | /adhd-quiz/ |
| `donate.json` | Fluent Forms #34 "Donation Form" (payment part not copied) | /donate/ |
| `client-payment.json` | Fluent Forms #36 "Client Payment Form" (payment part not copied) | /payment/ |
| `cmub-business-quote.json` | Gravity Forms #11 (4 pages) | cutmyutilitybills.com home page |
| `grounded-happiness-survey.json` | Fluent Forms #35 "Grounded Happiness — Community Survey" (57 entries) | no public page found |
| `stress-illness-assessment.json` | Fluent Forms #32 "Are You Likely to Experience a Stress-Related Illness?" (Holmes-Rahe scale, 0 entries) | no public page |

Fluent Forms #23 appears on every page only as styling (no form shown). Gravity Forms #10 on /forms/business-utility-quotes/ is a placeholder ("Title / Body text here"), so it was not copied. The two quizzes are full forms in their files (steps and scoring), copied from the versions rebuilt in Update 3.

Changes made so the drafts work here (each is also a gap below):
- Intake form: its sections were switched by a hidden `service_id` filled by the booking plugin (11 guided hypnosis, 5 and 6 spiritual hypnosis, 2 and 12 coaching). The drafts use the form's own visible "Service booked" question instead, moved to the top. Country and year of birth were first a text box and a number (drop-downs then held 40 choices); since Update 14 they are a Country question and a full year list.
- Pre-ticked consent and mailing-list boxes are not pre-ticked here (pre-ticked boxes are not valid consent under UK GDPR). The CMUB "Full service" choice stays pre-ticked.
- Agreement tick boxes use the key `consent`, so the wording is kept on each entry.

## Loading them

```bash
php artisan forms:import-files --dry-run   # report only
php artisan forms:import-files             # every file in database/imports/wordpress
```

Each file becomes an unpublished draft under the website it names (`martinpavion.com`, `Cut My Utility Bills`, matched by name or domain). An address already in use is left alone, so it is safe to run again. It warns about any question or show-only-if rule our format had to drop (none for these nine). Running it on the server needs Martin's OK.

## Gap list

Checked by loading every draft locally, publishing it on a local copy and putting our page next to a screenshot of the original.

**Layout (what makes the copies look different)**
1. Questions side by side: **now matched.** Update 7 added question widths, and the copies use them (first and last name, address lines, email and phone in halves; day, month and year of birth in thirds).
2. Compact look. Every question sits in its own white card, so the intake form's first step is about 4,100 pixels tall here against about 1,300 on martinpavion.com. A plain, compact look without cards is needed.
3. Placeholder text inside boxes ("e.g., Jane", "Email Address"): **now matched** (Update 12). The copies carry the original wording.
4. Rich text blocks: headings, bold, lists, links, pictures, coloured section bands and boxed agreements. Our text block is plain, with a 300-character label and 500-character help. Long intros and the intake form's agreements are squeezed into it. (Planned: Builder update 3.)
5. Tick boxes always show in two columns. Fluent shows one per line; Gravity used three columns on desktop and two on phones. A per-question choice of 1, 2 or 3 columns is needed.
6. Button wording: **now matched** (Update 12). The copies use the originals' wording ("Subscribe", "Get My Results", "Get my reflection →", "Pay Now").
7. A one-step form still shows a step dot at the top.

**Features**
8. Hidden fields filled from the link: **now matched** (Update 10). The intake form records `service_id` and `booking_id` from its link, and the survey records `src`. The intake form still uses its visible "Service booked" question to open sections, so it works without the booking system.
9. Long drop-downs: **now matched** (Updates 10 and 12). The intake form uses the Country question and a year-of-birth list from 1920 to 2026.
10. Show-only-if rules can only be one level deep (all of, or any of). Fluent combined a section rule with a question rule; that was simplified here.
11. "Save & Resume" button that emails the link on request. We save as people type and email a reminder after they leave, but there is no button.
12. Phone number with a country flag picker. Ours accepts any country but has no picker.
13. Payments (donation and client payment). Not built here yet (payments are parked for now). The drafts keep only the name, email, note and amount.
14. Things not visible from the public pages, so not checked: notification emails to Martin, the message or page shown after sending (the ADHD quiz may send people to /adhd-result/), connections to Mautic, the booking system and payments, and old entries. Checking these needs either an export of each plugin's forms (Fluent Forms > Tools > Export; Gravity Forms > Import/Export > Export Forms) or Martin's OK for a read-only database query on the server.

15. Send people to another page after they finish: **now matched** (Update 14). The contact and survey copies set their old pages; the ADHD quiz keeps our own results page instead of /adhd-result/.
16. An email to Martin for each new entry: **now matched** (Update 14). Martin types his address under each form's settings (not stored in the files).
17. Passing entries on to other tools. In Fluent, WP Fusion tags people in Mautic (contact form, sign-ups, the Blocks quiz) and makes them WordPress subscribers. The intake form posts to n8n (`fluent-onboarding-submitted`) and emails a PDF of the answers to Pabbly. The survey adds rows to a Google Sheet (now matched by Update 14's Google Sheet setting). n8n works through our webhook, but its flows need changing to read our format; Pabbly is no longer used and Notifuse replaces Mautic. We can't make a PDF of an entry yet.
18. Choices shown as a row of buttons (Fluent's "button" style, used by the survey). Our 1-to-5 ratings show as buttons, but pick-one questions are always a list.
19. Per-form extra code (six Fluent forms have their own CSS or script). Not copied: the look now comes from the website.

**Already matched**
Multi-step forms, required questions, drop-downs, tick boxes, pick-one, long text, email, phone, sliders, file uploads shown only for certain answers, picture tick boxes, the Companies House business search, quiz totals and results (the ADHD scores that Fluent worked out with formulas), and spam protection with a hidden box.

## What the WordPress admin showed

Martin has 17 Fluent Forms. Read on 2026-12-18 from the admin (question lists, emails, thank-you messages and connections). Gravity Forms was not checked this way.

| # | Form | Entries | Here? |
|---|---|---|---|
| 36 | Client Payment Form | 2 | yes (payment part parked) |
| 35 | Grounded Happiness — Community Survey | 57 | **yes, new** |
| 34 | Donation Form | 3,272 | yes (payment part parked) |
| 33 | ADHD Self-Assessment | 1 | yes |
| 32 | Are You Likely to Experience a Stress-Related Illness? | 0 | **yes, new** |
| 27 | Payment Link Builder | 0 | no: payments parked |
| 23 | Payments V2 | 4 | no: payments parked |
| 20 | Payments V1 | 1 | no: payments parked |
| 18 | Client Call Follow-Up | 25 | no: Martin's own tool for sending a booking link after a call, through Pabbly. Could be rebuilt later. |
| 17 | [SA] Blocks to Success | 28 | yes, with Martin's real result wording now |
| 16 | Test Quiz | 0 | no: a test |
| 15 | User Dashboard | 0 | no: changes a WordPress account and password |
| 8 | Group Coaching Subscription | 0 | yes |
| 7 | Client Intake Form | 15 | yes |
| 6 | Contact Me Form | 475 | yes |
| 5 | Podcast Notification | 0 | no: #2 does the same job |
| 2 | My Book Subscription | 7 | yes |

Notes:
- Only the contact form, the intake form and client payments send Martin an email. The others have their emails switched off.
- The Blocks quiz shows a different message per block. The stress quiz shows one per risk band (0 to 149, 150 to 299, 300 or more). Both say "check your email", but nothing in Fluent sends the stress quiz results. Here, the results email does.
- Both copies keep their scoring: the stress quiz's 43 life events carry the Holmes-Rahe points (1,429 in all).
- The survey's "How did you hear" question was pre-filled from `?src=` in the link. The copy records `src` as a hidden value and keeps the question.
- Webhook addresses were seen but are not written here, because they work like passwords.

## Refreshing the drafts

`php artisan forms:import-files --refresh` brings a draft up to date with its file, but only if it came from that same file, was never published and was not edited since it was loaded. Anything Martin has changed is left alone. New files are added as usual.

## Forms list by website and type

Martin then asked for the copies to be tagged with their business, for buttons across the top of the forms list that select each website's forms in one click, and for a filter for administrative forms (contact us and the like), self-assessments and other. Done: `ListForms::getTabs()` (All websites plus one per website, with a count), `forms.category` (migration `2026_12_18_000400_form_category`, `Form::CATEGORIES`), a "Type of form" field under Settings and on New form, and a filter above the table. Each copy names its website and type in its file.

## Technical details

- `App\Console\Commands\ImportFormFiles` (`forms:import-files {paths?*} {--dry-run}`), file format in its docblock. Sets `imported_from` to `fluentforms:7`, `gravityforms:11` and so on.
- Tests: `tests/Feature/ImportFormFilesTest.php` (5), including one that every file in `database/imports/wordpress` loads with no questions, choices or show-only-if rules lost. 75 tests pass.
- The conversion was done once with a throwaway script from each form's page HTML and Fluent's settings script (for show-only-if rules), then tidied by hand. It is not kept: future forms are built in the builder.

## Next

- Martin's OK to run `php artisan forms:import-files` on the server, then he checks each draft in the builder.
- Gaps 2, 7 and 9 are small and could go into the next builder update; 3, 4, 5 and 6 fit Builder update 3; 8 and 11 are new.
- An export from each plugin to check gap 14.
