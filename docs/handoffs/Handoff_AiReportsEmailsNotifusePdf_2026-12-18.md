# Handoff: AI reports, parts 2 and 3 — follow-up emails, Notifuse, PDF (2026-12-18)

Martin asked (16:01): "proceed with update 2 & 3 if possible without interruption, take initiative and ask me any questions afterwards". Built on the same branch and update as part 1.

## Follow-up emails
- Guide settings: how many (0 to 10), days between, what they should do, and the tick box that allows them (`email_consent_field`, a tick box or yes/no question).
- Written only when ticked, in a second AI call after the report (`ReportDesk::composeEmails`, `EMAIL_RULES`). Each goes through `Humaniser` (copied from Leads, no AI) and gets spam and AI-sounding scores, shown under Reports.
- They wait with the report for approval and can be edited in the report's Edit window. After approval: email 1 is due gap days later, email 2 gap days after that, and so on; one per report per 15-minute run, 8am to 8pm UK time, each with the report link and an unsubscribe link (List-Unsubscribe headers). Unsubscribed, blocked or un-ticked: the rest are stopped.
- "Write again" replaces the emails not yet sent.

## Notifuse
- Settings > Newsletter (Notifuse): address (https://mail.pavion.net), workspace id, API key, the contact field (default custom_json_1), "Check Notifuse" (lists the workspace's lists).
- Guide: newsletter tick box, Notifuse list id, the survey's name in the field (defaults to the form's web name), "Also send their answers" (on by default: Martin wants every answer).
- On finishing, if ticked: get contact, merge `{survey: {form, finished, result, results, scores, max, link, agreed[, answers]}}` into the field, upsert (with first name), subscribe to the list. Runs even when AI reports are off for that form.
- In Notifuse emails: `{{ contact.custom_json_1.personality.result }}`, segments can filter on keys inside the JSON field.

## PDF
- Browsershot (MIT, added with spatie/temporary-directory, MIT). `PdfMaker` renders `reports/pdf.blade.php`.
- Off until the server has Node, Puppeteer and Chrome (SERVER.md, "PDF reports") and "PDF reports" is on under Settings. Then guides with "Attach a PDF" attach it to the "report ready" email, and the page shows "Download as PDF".

## Martin must
1. Say yes (or no) to installing Node, Puppeteer and Chrome on the VPS for PDFs.
2. Run Notifuse's setup wizard, add a sending domain, make an API key and a list per survey, then fill in Settings > Newsletter.
3. Add the tick boxes to forms that use follow-ups or the newsletter, and choose them on the report guide.

## Tests
5 new in `tests/Feature/AiReportsTest.php` (follow-ups timing and Humaniser, no tick and unsubscribe, Notifuse merge and privacy, PDF email and download, admin screens). 60 pass in all.
