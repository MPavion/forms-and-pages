# Handoff: any AI reaches Forms and Pages through the brain (part 1 of 3), 2026-12-18

## What Martin asked
No separate Claude connector. The brain (brain.pavion.net, repo MPavion/business-brain) coordinates MCP so any AI can build forms, read form details and responses. AI-made forms are unpublished drafts. Every connected AI may read full responses (Martin's choice). Plan: https://claude.ai/artifact/U3JizgJp8BJC9J3cW1ZVDv

## What this update does (Forms and Pages side)
- Brain key, separate from the Leads key: `Workspace::newBrainKey()`, Settings header action "New key for the brain".
- `BrainController` and the `/api/v1/brain/*` routes (see ARCHITECTURE "Brain API"). Uses `FormBuilder::problems()` so nothing is dropped quietly, `FormSchema::clean()`, `FormScoring::clean()`; never calls `publish()`.
- `forms.made_by_ai` (from the `X-Brain-Client` header) and a "Made by" column in the forms list.
- Reads of a full entry and draft saves go to the Laravel log with the AI's name.
- Tests: `tests/Feature/BrainApiTest.php` (7).

## Also in this update: form details in the brain
- `FormBrainItem` + `SyncFormToBrain`: on publish (and when criteria change through the brain), one brain item per form, no answers. Columns `forms.brain_item_id`, `brain_synced_at`, `brain_error`. Needs the brain token under Settings to be able to write (create-item/update-item). Tests: `FormBrainItemTest` (4).

## Brain side
MPavion/business-brain update 239 (built 2026-12-18): Connections card `FormsAndPages` (address + key), MCP tools forms-list, form-get, form-draft-save, form-criteria, form-entries, form-entry-get (read tools for every token, per Martin), skill webdesign-build-form.

## Next
1. Deploy both (ask Martin first), make the key, paste it into the brain, try with Claude and one other AI.
