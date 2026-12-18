# Handoff: when a form is finished (2026-12-18)

## What Martin asked
He chose "Yes, build all three" for the last gaps against Fluent Forms: a page to go to when finished, an email to him per entry, and integrations. Pabbly is no longer used; Notifuse replaces Mautic; n8n uses the webhook. So the new integration is Google Sheets.

## What was built
- Migration `2026_12_18_000900_form_after_finish`: `forms.redirect_url`, `forms.notify_emails`, `forms.sheet_url`, `entries.sheet_sent_at`, `entries.sheet_error`.
- Form settings section "When it is finished" with the Apps Script code to paste into the Sheet.
- `Form::redirectTo()`, `Form::notifyEmails()`, `FormDesk::notifyOwner()`, `App\Jobs\SendEntryToSheet`, `FormMailer::send(..., $replyTo)`.
- Page and embed.js follow the redirect.

## Setting up a Sheet (for Martin)
Open the Sheet, Extensions > Apps Script, paste the code shown in the form's settings, Deploy > New deployment > Web app (Execute as: Me; Who has access: Anyone), and paste the /exec link into the form.

## Tests
`tests/Feature/AfterFinishTest.php` (4). Full suite 134 passed. Browser: finishing a test form went to the chosen page.

## Not done
Rows are only added when an entry is finished, not when documents arrive later.
