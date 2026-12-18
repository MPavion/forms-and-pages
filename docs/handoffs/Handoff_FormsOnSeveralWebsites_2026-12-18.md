# Handoff: one form on several websites (2026-12-18)

## Summary

Martin: "I may create a single form, but host it on two different websites, each website having its own separate style. The forms could also be hosted on the forms and pages of the website and or embedded into my astro sites." He then chose that emails follow the website the person used, not always the main one.

## What Martin gets

- **Forms > Settings:** "Website" is the main one; "Also on these websites" adds others. Private links made by Martin's Leads use the main website.
- **Sites > Look:** logo, brand colour and font for each website, and a short name for links (made from the name, e.g. `spiritualjourneywork-com`). A form's own Look is now only a fallback.
- **Show on a website** (form settings): one embed code for every website, with the Astro version (`is:inline`), and the form's own page link for each website.
- Embedded, the form works out its website from the page address; `data-site="short-name"` on the script tag (or `?site=` on its address) forces one.
- Each entry remembers the website used. Its page, privacy notice, thank-you, reminder and results emails use that website's look, name, sender and privacy contact.
- Entries list: Website column and filter. Form list filter includes forms shared with the website. Sites list counts both.

## Technical details

- Migration `2026_12_18_000100_forms_on_several_sites`: `sites.slug` (unique per workspace, filled for existing sites), `sites.logo_url`, `brand_colour`, `font`; table `form_site`; `entries.site_id` (nullable, older entries use the main website). Runs automatically on deploy.
- `Form::forSite()`, `brandSite()`, `allSites()`, `siteBySlug()`, `siteByUrl()`, `logo()`, `fontStack()`, `privacyUrl()`, `publicUrl(?Site)`. `Entry::site()`, `brandedForm()`. `Site::hosts()`, `FONTS` (CSS font stacks, nothing downloaded).
- `FormController::siteUsed()` picks the website on start; `FormDesk::start()` takes `site:`. `FormMailer` and `FormDesk::email()` use `$entry->brandedForm()`.
- Builder preview accepts `?site=` to see another website's look.
- Tests: `tests/Feature/FormsOnSeveralSitesTest.php` (10). 54 tests pass. Checked in a browser: the settings section and the same form in each website's colours and font.

## Next

- Martin adds spiritualjourneywork.com under Sites (with its domains, sender and look) and ticks it on the ADHD form.
- Builder update 3 can add a website switch to the builder's preview.
