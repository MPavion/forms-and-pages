# Handoff: builder field bar and layout items (2026-12-18)

Martin's notes on the builder screenshot: the left menu was too wide; tick boxes with pictures should be a switch; layout items were missing (headline, text, separator, page break, image); fields should be icons across the top, staying in view while scrolling.

- `AdminPanelProvider`: `sidebarWidth('14rem')`, `sidebarCollapsibleOnDesktop()`.
- `build.blade.php`: `.fb-bar` replaces the left palette (icons only, `data-tip` hover labels, Paste at the end). `.fb-body` is two columns.
- `form-builder.js`: `DISPLAY`, `isDisplay()`, `pageBreak(step, index)`, `addPageBreak()`; dragging `pagebreak` into the list splits the step there.
- `FormSchema`: types `heading`, `divider`, `image`; `DISPLAY_TYPES`, `isDisplay()`; image `src` kept only when https. FormDesk, EntryExport, FormWebhook, EntryResource and ReportDesk skip display items.
- Tests: `LayoutItemsTest` (4). 97 pass.

Next: hidden and live-data fields (date, page address, source, link parameters such as service_id), then the rest of the gap list.
