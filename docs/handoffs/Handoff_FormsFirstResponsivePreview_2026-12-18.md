# Handoff: forms first, duplicate, phone/tablet/desktop layouts, better preview (2026-12-18)

Martin asked (all 2026-12-18): build things as forms and make templates from forms later; forms must be duplicatable; forms must adapt to mobile, tablet and desktop; a decent preview for everything.

## What changed
- `CreateForm`: name, website, "Start from" (blank, or a copy of one of my forms). No more template list, no "create another".
- `Form::duplicate(?name)`: replicate without slug, published version, webhook secret, imported_from; syncs extra sites; copies the report guide inactive. `FormResource::duplicateAction()` on the list (plus a Preview action), BuildForm and EditForm headers; opens the copy in the builder.
- Migration `2026_12_18_000400_quizzes_as_forms`: ADHD and Blocks quizzes (`MartinPavionQuizzes`) as unpublished drafts on the martinpavion.com site; skipped when a form whose name, headline or slug contains "adhd" / "block" exists, or when no such site exists. `down()` removes nothing.
- Responsive widths: `width_tablet`, `width_phone`; `FormSchema::widthOn()`, `layoutCss()`, `PHONE_UNDER` 600, `TABLET_UNDER` 1024; partial `forms/_device.blade.php`; embed.js sends `vw` and `screen` messages; `FormController::start` keeps `vw` on its redirect.
- Builder: Desktop/Tablet/Phone switch in the top bar; the middle column narrows to 820/390px and shows that screen's widths; Width buttons edit the selected screen ("Automatic" until set, "Back to automatic").
- Preview: opens on the chosen layout and tells the frame its screen width (390/820/1280), website picker when the form has several, "Go to" any step or the thank-you page, Full screen link.

## Tests
`DuplicateAndNewFormTest` (6), three more in `ColumnsTest`. 94 tests pass.

## Not done yet
- Email previews (reminder and report emails) and "save as template".
- A thank-you page with the quiz result in the preview (it shows the thank-you text only).
