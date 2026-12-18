# Handoff: the drag-and-drop form builder, update 1 (2026-12-18)

## Summary

Martin built his first ADHD self-assessment in the admin and found editing questions as data "incredibly crude". He uses Fluent Forms and likes it, and plans 50 to 60 assessments, surveys and quizzes. Claude researched Fluent Forms and Gravity Forms and proposed our own builder on free MIT parts, in four updates (proposal: https://claude.ai/artifact/5jcr537obxf9TPVvCuCdeT). Martin approved and asked for two more things on the way: every form belongs to a website (martinpavion.com and spiritualjourneywork.com for now), and the admin gets the hand-drawn look of a poster he liked (cream paper, charcoal and red ink, handwritten headings).

This is update 1 of the builder. It reverses the 2026-12-02 "no drag-and-drop builder" decision (see DECISIONS).

## What Martin gets

- **Forms > Build** (also the default when clicking a form, and where a new form opens): field list on the left, the form in the middle as it will look, settings on the right.
- Drag a field in, or click it to add under the selected question. Drag questions to reorder, or onto a step tab to move them to that step. Steps as tabs: add, rename, move, delete (right-click a tab).
- Hover a question for duplicate, delete and more; right-click for edit, duplicate, copy, paste, move up or down, move to a step or a new step, required or optional, delete. Ctrl-click and Shift-click select several, with bulk actions in the right panel.
- Settings: question text, help, required, change type within its family (for example pick one to drop-down), options with points and pictures, "edit as a list" (`Often | 2`), grid rows and columns, scale range and end words, key (locked with a warning once people have answered), fill in when known, points total. Logic shows the current rule and can remove it; the point-and-click rule editor is update 2.
- Compact view (one line a question), undo and redo, autosave, keyboard shortcuts (Ctrl+Z, Ctrl+Y, Ctrl+D, Delete, Alt+arrows, Ctrl+C, Ctrl+V, Ctrl+S), copy and paste between forms.
- A list of problems to fix appears above the form if something would otherwise be lost (same key twice, a choice with no options, a rule about a later question). Nothing saves until it is fixed, so nothing disappears quietly.
- Preview at phone, tablet and desktop width with "Fill with test answers". Publish from the builder.
- Every form must have a website. The form list filters by website. A new form picks the website automatically when there is only one.
- The whole admin has the new look. Questions, tables and boxes keep a plain font for reading.

## Technical details

- `app/Filament/Resources/Forms/Pages/BuildForm.php`, view `resources/views/filament/forms/build.blade.php`, script `resources/builder/form-builder.js`, styles `resources/builder/form-builder.css`. See ARCHITECTURE "The builder".
- `app/Services/Forms/FormBuilder.php`: `save()`, `problems()`, `ruleFields()`, `lockedKeys()`, field groups.
- `app/Http/Controllers/FormBuilderController.php`: preview and the fixed list of builder files under `/admin/builder-assets/`, because only `/admin` reaches the app on formsandpages.com (no nginx change needed).
- SortableJS 1.15.7 (MIT) copied unchanged to `public/vendor/sortablejs` with its licence.
- Admin look: `resources/builder/admin-theme.css` through a `HEAD_END` render hook; panel colours red `#c8423b` and Stone; dark mode off. Font Patrick Hand (SIL OFL 1.1, licence in `resources/builder/fonts/OFL.txt`); fonts are not code, so this does not break the MIT/Apache/BSD rule.
- `FormResource`: website required, website filter, Build action, rows open the builder, Edit renamed Settings, "Change the questions" renamed "Code view (for Claude)". `CreateForm` requires the website and redirects to the builder.
- Tests: `tests/Feature/FormBuilderTest.php` (8) and the builder page in `AdminTest`. 44 tests pass. Also checked in a real browser (Playwright): adding by click and by drag, reordering, dropping on a step tab, right-click menu, multi-select, compact view, undo, autosave to the database, preview, publish, and the restyled list, edit and sign-in pages. No browser errors.
- `tests/Unit/.gitkeep` added: `php artisan test` stopped with "Test directory tests/Unit not found" on a fresh clone.

## Needs Martin

- Try the builder on the ADHD self-assessment and say what feels clumsy compared with Fluent Forms.
- Add spiritualjourneywork.com under Admin > Sites.
- Existing forms with no website must have one chosen the next time their settings are saved.

## Not done / next

- Builder update 2: point-and-click logic, scoring totals and result bands in the builder, "try it" panel.
- Builder update 3: style panel with presets per website, rich text, two or three fields per row, saved fields and scales, template library.
- Builder update 4: entry favourites and notes, per-question charts, drop-off by step.
- The public form pages keep their current look; only the admin was restyled.
