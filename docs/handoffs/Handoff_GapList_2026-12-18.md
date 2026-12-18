# Handoff: gap list from the WordPress copies (2026-12-18)

## What Martin asked
"Have you filled in the gaps?" The import of his Fluent Forms and Gravity Forms found things the builder could not do yet. This update covers the rest of that list after Updates 7 and 10 (columns, hidden fields).

## What was built
- `placeholder` on text-like questions and drop-downs (`FormSchema::PLACEHOLDER_TYPES`), cleaned to 120 characters, shown in the builder mock and the live form.
- `forms.button_texts` (migration `2026_12_18_000700_form_button_texts`), edited under the form's Settings, applied with `Form::withButtons()` in `FormController` and `FormBuilderController::preview`.
- `plain` look on `Form::LOOKS` and `Site::LOOKS` (and accepted from a brain brand item by `SiteBranding`). CSS in `forms/_device.blade.php`.
- `FormSchema::richText()` for `info` blocks: Markdown, `html_input: escape`, `allow_unsafe_links: false`, links open in a new tab.
- Drop-downs up to 300 options (`MAX_DROPDOWN_OPTIONS`); the builder's add-option button and bulk paste use the same limit.

## Tests
`tests/Feature/GapListTest.php` (6 tests). Full suite: 126 passed.

## For the import thread
The importer can now map Fluent's submit text to `button_texts.submit`, field placeholders to `placeholder`, and long country or year lists to a drop-down.

## Not done
Columns inside one tick-box question, "Save and resume".
