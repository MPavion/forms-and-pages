# Handoff: builder field bar and layout items (2026-12-18)

Martin's notes on the builder screenshot: the left menu was too wide; tick boxes with pictures should be a switch; layout items were missing (headline, text, separator, page break, image); fields should be icons across the top, staying in view while scrolling.

- `AdminPanelProvider`: `sidebarWidth('14rem')`, `sidebarCollapsibleOnDesktop()`.
- `build.blade.php`: `.fb-bar` replaces the left palette (icons only, `data-tip` hover labels, Paste at the end). `.fb-body` is two columns.
- `form-builder.js`: `DISPLAY`, `isDisplay()`, `pageBreak(step, index)`, `addPageBreak()`; dragging `pagebreak` into the list splits the step there.
- `FormSchema`: types `heading`, `divider`, `image`; `DISPLAY_TYPES`, `isDisplay()`; image `src` kept only when https. FormDesk, EntryExport, FormWebhook, EntryResource and ReportDesk skip display items.
- Tests: `LayoutItemsTest` (4). 97 pass.

## Then: hidden values, Country, Address
- `hidden` fields (see ARCHITECTURE). For the WordPress intake copy: `{"key":"service_id","type":"hidden","label":"Service","value_from":"url","param":"service_id"}`. Put hidden fields before the questions whose rules use them.
- `country`, `address`; `AddressLookup`; route `forms.address` (throttle 60/min); `App\Support\Countries`.
- Tests: `HiddenCountryAddressTest` (6). 103 pass.

Next: the rest of the gap list (placeholder text, button wording, compact look, rich text, long drop-downs) and the point-and-click rule editor.
