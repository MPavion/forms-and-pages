# Handoff: landing pages and YEUK Marketing (2026-12-22)

## Summary
Martin wants YEUK Marketing to plan self-assessments, have them built here with a landing page and email capture, and then promote them. This update is the Forms and Pages side. He chose landing pages inside Forms and Pages over a page on each website.

## Technical details
- Table `landing_pages`: one row per form, `content` (draft) and `published` (what people see). Model `LandingPage`, rules in `LandingContent`, view `forms/landing.blade.php`, admin `LandingPageResource`.
- Public address `/f/{slug}/about`, under `/f/` so the existing nginx rules already send it here.
- The form loads only when the button is pressed, so entries count real starts. Without JavaScript the button links to the form's own page, with the utm tags kept.
- `PlannerController` reuses the brain API's drafting code with a separate key. Totals are worked out from entries on request; nothing about a person is returned.
- `NotifuseClient` picks the workspace by the website the person used.
- Pages are marked noindex, like the forms.

## Done
Migrations, model, page, admin screens, planner API, Notifuse per website, 13 tests (190 pass), docs.

## Pending
- YEUK Marketing's side (repo yeuk-marketing).

## Anything Martin must do
See ROADMAP, "Needs Martin".
