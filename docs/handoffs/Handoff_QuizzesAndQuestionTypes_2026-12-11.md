# Handoff: quizzes, results and more question types (2026-12-11)

## Summary

Martin asked whether the new service could replace everything on martinpavion.com and Cut My Utility Bills. Cut My Utility Bills was already covered. martinpavion.com needed scored self-assessments with results, and signature, drop-down, slider, rating and international phone questions. Martin said yes to adding them (payments stay on WordPress). This update adds them, using only what the free SurveyJS library (MIT, already in `public/vendor/surveyjs`) includes.

## What was checked on the live sites (2026-12-04)

- martinpavion.com (Fluent Forms): contact (#6), podcast/book sign-up (#2), group coaching (#8), home page quiz (#17, 9 steps of single choices), ADHD quiz (#33, 22 steps, hidden calculation, results page behind a login), guided hypnosis intake (#7, 6 steps, 67 fields: address, phone, drop-downs, slider, signature, conditions), donate (#34) and payment (#36) with Stripe/PayPal.
- Cut My Utility Bills (Gravity Forms #11): picture tick boxes, Companies House business search filling the postcode, contact details, "existing bills?" radio, uploads. Postcodes4u is installed but not used in the form.
- The "#1 subconscious block" card on martinpavion.com/self-assessments links to `/?p=11234`, which shows Page Not Found (the page is unpublished or deleted). Needs fixing in WordPress.

## Technical details

- `FormSchema`: new types dropdown, slider, rating, grid, signature, phone; option `score`/`scores`; field `scored`, `score_group`, `rows`, `min`, `max`, `step`, labels; combined `visible_if` rules with one evaluator on the server (`holds()`) and the matching SurveyJS expression (`expression()`). Limits raised to 40 steps × 60 questions × 40 options.
- `FormScoring`: cleaning of the scoring settings, totals (only visible questions), results with placeholders, plain-text version for email.
- `FormDesk`: server checks for the new types (option must exist, number in range, every grid row when required, a real PNG signature, phone format), phone normalised to digits with +, scores stored on completion, results email.
- Migration `2026_12_11_000100_add_scoring`: `forms.scoring`, `form_versions.scoring`, `entries.scores`.
- Page: finished scored entries show their results on the private link; the form reloads to it on completion.
- Admin: scoring JSON box and summary on each form, results and signature picture on each entry. New template "Self-assessment with scored results".
- Results rules widened: `when` (ranges on several totals), `highest`, `always`, `section` (one result per section, first match wins) and `hide_score`; https addresses in result text become links.
- `MartinPavionQuizzes`: two templates, "ADHD self-assessment (martinpavion.com)" and "Blocks to Success quiz (martinpavion.com)". ADHD questions and result texts are copied from the live quiz and /adhd-result/. Type is read from how many of the nine questions in each half were marked often or very often: 6 or more is "clear" (the DIVA threshold), 4 or 5 in either half is the middle band. This threshold is Claude's reading and needs Martin's OK. Blocks to Success: each answer points to the Perfectionist, Martyr or Imposter; the block chosen most wins, a tie goes to the Perfectionist, then the Martyr. Its result texts were not on the site, so they are drafts marked "DRAFT for Martin to rewrite".
- Tests: `tests/Feature/QuizzesAndQuestionTypesTest.php` (11) and one admin test. Also checked in a real browser: every new question type renders, a signature drawn with the mouse is saved, the combined rule shows and hides a question, and a quiz shows its result page.

## Not done / next

- Other martinpavion.com forms (contact, podcast/book, group coaching, hypnosis intake) are not yet written as steps.
- Address lookup by postcode (paid data; not planned).
- Payments: stay on WordPress.

## For Martin

- Merge the update when happy. It goes live by itself within five minutes of merging.
- Fix or re-link the "#1 subconscious block" card in WordPress.
- After merging: create the two quizzes from their templates (or ask Claude to), then before publishing replace every line starting "MARTIN:" (the audio and MP3 links), rewrite the three draft Blocks to Success results, and confirm the ADHD thresholds.
