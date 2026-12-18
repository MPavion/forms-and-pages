# Handoff: pop-up forms and embedding on spiritualjourneywork.com (2026-12-18)

## What Martin asked
"I'd like to start embedding them in spiritualjourneywork.com. I may want them displayed within a page, or as a pop-up, or both." He chose "Build both" on the plan.

## What was built (this repo)
- `resources/views/forms/embed-js.blade.php`: pop-up mode (`data-popup`). Inline mode is unchanged. The script now gets the form's slug from `FormController::embed`.
- Triggers: `click` (default), `delay:N` seconds, `exit` (pointer devices only), `scroll:N` per cent; combine with commas. `data-button="..."` adds a plain button; any element with `data-fap-open="{slug}"` opens it; `window.FormsAndPages.open(slug)` / `.close(slug)`.
- Quiet period: `data-popup-days` (default 7, 0 = every visit) after closing; never again (for automatic triggers) once finished. Stored in `localStorage` key `fap-popup:{slug}`.
- Lazy: the iframe is only created on first opening, so no entries start for people who never open it.
- Accessibility: `role=dialog`, `aria-modal`, focus moves to the pop-up and back to the opener, the rest of the page is `inert` while open, Esc closes (the form page forwards Esc when it is not in a field or open list), reduced-motion respected. Full screen under 600px.
- Colours follow `--fap-background` / `--fap-text` / `--fap-radius` on the host page.

## The site side (repo MPavion/spiritualjourneywork)
`src/components/Form.astro` (in page) and `src/components/FormPopup.astro` (pop-up), usage in `docs/forms.md` there. The self-assessment pages now take a form slug (`assessments[].form` in `src/data/site.ts`) instead of a fixed-height iframe link.

## Tests
`tests/Feature/EmbedPopupTest.php` (3). Full suite 140 passed. Browser check (Playwright, desktop 1280 and phone 390): nothing loads before opening; delay opens it; Esc, close button and outside click close it; quiet after reload; button and link open it; Esc in a field keeps it open; finishing records `done`; inline embed still works.

## For Martin
- spiritualjourneywork.com must be one of the website's domains under Sites in the admin (www is added automatically), or browsers block the frame.
- Each self-assessment needs its form slug filled in on the site.

## Not done
- Exit intent on phones (no reliable signal; use delay or scroll there).
- The thank-you message in a pop-up keeps the frame at its last height, as the inline embed does.
