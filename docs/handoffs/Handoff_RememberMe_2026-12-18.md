# Handoff: "Remember me" for returning visitors (2026-12-18)

## What Martin asked
With many self-assessments on spiritualjourneywork.com used as lead magnets, people shouldn't have to give their email every time. He said yes to: an opt-in "Remember me" tick box, the email step skipped next time with "Welcome back, Jane. Not you?", new results linked to the same contact (Notifuse too), working in a page, in pop-ups and on hosted pages.

## What was built
- Migration `2026_12_18_001100_remember_me`: `forms.remember_me` (off by default) and table `remembered_people`.
- `App\Models\RememberedPerson` (only the key's sha256 is stored; 12 months from last use).
- Routes `POST /f/{slug}/{token}/recall` and `/forget` (20 a minute); `complete` takes `remember` and returns a key.
- Page (`forms/page.blade.php`): tick box under the email question, welcome strip with "Not you?", hidden remembered questions, steps left empty are skipped.
- Admin: form setting "Offer 'Remember me'" next to the spam check.
- Privacy notice paragraph when it is on.
- `forms:tidy-remembered` daily at 03:20.

## How it behaves
- Remembered per website: browsers keep the frame's storage separately for each site, so all forms on spiritualjourneywork.com share it, and formsandpages.com pages have their own. A new device or browser asks once more.
- Server never trusts the browser for remembered answers: `complete` fills them from the record.
- Agreement (consent) questions are still asked on every form; only name and email are skipped.
- Not offered when the link already carries an email (Leads).

## Tests
`tests/Feature/RememberMeTest.php` (10). Full suite 151 passed. Browser: ticked on one form, next form greeted "Welcome back, Jane" with the details step skipped (on its own page and embedded), "Not you?" brought the questions back empty and cleared the stored key.

## For Martin
Turn on "Offer 'Remember me'" on each self-assessment (Forms > edit). Forms need an Email question; first and last name questions are filled too when set to prefill first_name / last_name (the templates already are).

## Not done
- No admin list of remembered people (they can be found through entries' `meta.remembered_id`).
