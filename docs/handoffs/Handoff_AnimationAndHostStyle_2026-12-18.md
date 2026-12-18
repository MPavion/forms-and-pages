# Handoff: animation and host-page styling (2026-12-18)

## What Martin asked
"Can we add a feature to enable animations and transitions between pages or hover and on clicking etc.?" Then, on styling: keep the layout in Forms and Pages, take the look from the website, and let the embedding page restyle it ("yes" to that approach).

## What was built
- `forms.motion` (default `site`) and `sites.motion` (blank = subtle), migration `2026_12_18_000800_form_motion`. Admin: Sites > Look > Animation. Not offered per form in the admin, by the styling decision; Claude or the API can still set it.
- CSS and `window.fapMotion()` in `forms/_device.blade.php`; the form page and preview call it on each step change. SurveyJS 3 buttons are `.sd-action` with `.sd-navigation__*-btn`, so the rules target those classes as well as `.sd-btn`.
- embed.js reads five CSS variables from the host page and posts them to the frame; the form page validates and applies them.

## Checked
130 tests pass. In a browser: the step animation runs (`fap-in-lively`), the hover lift and choice nudge apply, reduced motion gives no transitions, and an embed on a test page with `--fap-colour: #0f766e; --fap-font: Georgia` took the page's colour, font, radius and background.

## Not done
Host variables reach only the embedded form, not the form's own page on Forms and Pages (that uses the website's look).
