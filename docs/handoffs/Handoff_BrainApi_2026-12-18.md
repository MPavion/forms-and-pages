# Handoff: any AI reaches Forms and Pages through the brain (part 1 of 3), 2026-12-18

## What Martin asked
No separate Claude connector. The brain (brain.pavion.net, repo MPavion/business-brain) coordinates MCP so any AI can build forms, read form details and responses. AI-made forms are unpublished drafts. Every connected AI may read full responses (Martin's choice). Plan: https://claude.ai/artifact/U3JizgJp8BJC9J3cW1ZVDv

## What this update does (Forms and Pages side)
- Brain key, separate from the Leads key: `Workspace::newBrainKey()`, Settings header action "New key for the brain".
- `BrainController` and the `/api/v1/brain/*` routes (see ARCHITECTURE "Brain API"). Uses `FormBuilder::problems()` so nothing is dropped quietly, `FormSchema::clean()`, `FormScoring::clean()`; never calls `publish()`.
- `forms.made_by_ai` (from the `X-Brain-Client` header) and a "Made by" column in the forms list.
- Reads of a full entry and draft saves go to the Laravel log with the AI's name.
- Tests: `tests/Feature/BrainApiTest.php` (7).

## Next
1. Brain repo: Connections definition `FormsAndPages` (address + key), MCP tools forms-list, form-get, form-draft-save, form-criteria, form-entries, form-entry-get (map in ToolAccess, BrainServer::TOOLS, config/mcp_coverage.php; entries readable by every token per Martin), skill forms-build-form.
2. Forms and Pages: on publish, write or update one brain item per form (create-item / update-item through `BrainClient`; needs a write-capable brain token).
3. Deploy both (ask Martin first), make the key, paste it into the brain, try with Claude and one other AI.
