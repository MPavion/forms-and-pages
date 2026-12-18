# Handoff: the brain's look for the admin, sketch as a form style, branding from the brain (2026-12-18)

## Summary

Martin went off the hand-drawn admin within the hour: "let's revert to a more professional look for the back-end admin", keep the doodle style "as an optional style for any of the forms", and "use the same UX and styling as we are using for the brain". Then: a website's styling should come from its brand entry in the brain by default, with manual changes allowed. Guidance used: brain skill systems-review-app-ui 1.2.0 (craft values: quiet chrome, one accent, hairline borders, visible focus, reduced motion).

## What Martin gets

- Admin: indigo with the brain's periwinkle tints (values from business-brain `App\Support\SpaceTheme`, the "business" space). Plain Inter text throughout.
- Builder: hairline borders, 8–12px radius, indigo selection and main button, red only for problems, visible keyboard focus.
- Style choice "Hand-drawn sketch" under Sites > Look > Style and Forms > Settings > Look > Style ("Same as the website" by default). The builder's Preview shows it.
- Sites > "Branding from the brain": the brand item number (e.g. 99), a summary of what was found, "Fetch now". Fetched again nightly and whenever the number changes.

## How the brain item is read

`App\Services\Forms\SiteBranding::parse()`:
1. Lines `forms-colour: #hex`, `forms-logo: https://…`, `forms-heading-font: Name`, `forms-font: Name`, `forms-style: sketch|standard` win. Add them to a brand item to be exact.
2. Else: colour = first hex on a line mentioning a button, CTA or accent; fonts from table rows `| Headlines | **Lora** …` and `| Body | **Poppins** …`; logo = first https image address on a line mentioning a logo.
Fonts are named first in the CSS font list with a safe fallback; they show when the visitor's device has them (nothing is downloaded from Google).

## Also in this update: columns

Martin: "I don't think the current form builder provides the opportunity to have multiple columns." Each question now has Width (Full, Half, Third) under Basics. `FormSchema::clean()` keeps `width`; `toSurvey()` packs rows (a question joins the row while the shares add up to 1). The builder's middle column wraps the same way (stacked below 900px). Tests: `ColumnsTest` (3). Checked in a browser: builder, and a live form at 1280 (two halves, then three thirds) and 375 (stacked, no sideways scroll).

## Technical details

- Migration `2026_12_18_000300_form_styles`: `sites.look`, `brain_item_id`, `brain_brand`, `brain_synced_at`, `brain_error`; forms' unused `soft`/`bold` looks become `site`.
- `resources/builder/admin-theme.css` moved to `resources/forms/sketch.css` and rewritten for the form page (SurveyJS classes). Served at `/f/{slug}/style/…` and, for the preview, `/admin/builder-assets/sketch.css`.
- `SyncSiteBranding` command, scheduled 03:40. `EditSite::afterSave` fetches when the item number changes.
- Tests: `FormStylesTest` (5), `SiteBrandingTest` (7). 82 pass. Browser-checked: admin list and builder at 1440, sketch form at 1440 and 375 (no sideways scroll).
