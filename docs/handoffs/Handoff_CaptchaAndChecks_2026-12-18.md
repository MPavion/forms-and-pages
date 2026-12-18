# Handoff: spam check and answer checks (2026-12-18)

## What Martin asked
"Can we add some captcha security as well? Do we also have comprehensive form validations?"

## Before this update
The server already re-checked required answers, email, UK mobile, UK postcode (with postcodes.io), phone, drop-down and pick-one choices, country, slider and rating ranges, grids and signatures, plus a hidden trap field and rate limits. Missing: CAPTCHA, length limits, number and date ranges, limits on ticks, confirm-email, custom messages; tick-box, yes/no, number and date answers were not format-checked.

## What was built
- `App\Support\Turnstile`, settings keys, `forms.captcha` (migration `2026_12_18_001000_form_captcha`), widget on the form page, check in `FormController::complete()`.
- Answer checks in `FormSchema` (clean, survey) and `FormDesk::checkRules()`, builder UI under Basics > Answer checks.

## For Martin to do
Cloudflare dashboard > Turnstile > Add widget, hostname formsandpages.com (plus any site domains that host the form page), mode Managed. Paste the site key and secret under Admin > Settings > Spam protection.

## Tests
`tests/Feature/CaptchaAndChecksTest.php` (4). Full suite 141 passed. Browser: confirm-email mismatch and number range errors show as people go to the next step; builder panel works. The Turnstile widget itself could not be loaded here (this session cannot reach Cloudflare).
