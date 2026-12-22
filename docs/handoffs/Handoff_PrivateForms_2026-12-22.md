# Handoff: private forms for health answers, 2026-12-22

## What Martin asked
Clients' intake and waiver forms are moving off WordPress. He chose to keep the answers in Forms and Pages, "tightened first": encrypted, deleted on his 2 and 3 year schedule, not readable by AI tools.

## What this update does
See Update 27 in the CHANGELOG and "Private forms" in ARCHITECTURE. Code: `PrivateValue` cast, `Entry::encryptIfPrivate()`, `EntryRetention`, `forms:delete-old-entries`, `EntryDeletion`, actions on `ViewEntry`, "Private answers" on the form settings. Migration `2026_12_22_000500_private_forms` only adds columns and a table. Tests: `PrivateFormTest`.

## How it was checked
Full test suite; the migration run over a database with an existing entry, which was then encrypted by switching Private on; the entry and form settings pages opened in a browser. Made-up answers only.

## Limits
- The clock starts from the last session date an admin enters. Without one it starts when the form was finished, and the notice says so.
- Uploaded documents, and copies an admin downloads, are not encrypted.
- Server backups were not checked.

## Next
1. Martin's yes, then merge (this deploys by itself and runs the migration).
2. Switch Private on for forms 45 (36 months) and 46 (24 months). Check their email, webhook and sheet settings are empty.
3. Martin publishes them. Send one made-up entry through each, check the brain can't read it, delete it.
4. Set `PUBLIC_CLIENT_FORMS=on` for the new martinpavion.com site.
