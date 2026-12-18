# Handoff: AI-written reports, part 1 — Update 5 (2026-12-18)

## What Martin asked for

A detailed guide per form so AI writes a detailed report for each person who finishes it: a PDF, a series of personalised emails, or both, using Anthropic, Gemini and OpenAI. Proposal: https://claude.ai/artifact/9RzmjK71VTa3SJPdpe3NYo

Martin's answers (2026-12-18): yes to the shape; marking criteria live in his brain; Claude by default but test with Gemini (no Anthropic credit for about two weeks); hold reports for review; £10 a month limit as an admin setting; first form probably a personality test (our own, not Myers-Briggs).

## What this update does

- **Report guide per form** (Admin > AI reports > Report guides): instructions, brain item ids, closing note, AI and backup, hold for review, fewest answers.
- **Writing:** after `FormDesk::complete()`, `ReportDesk::queue()` starts `WriteEntryReport`. The prompt is house rules + guide + brain criteria (inside `<criteria>`) + their answers and results (inside `<answers>`). Private fields never go to the AI. The AI must answer in a fixed JSON shape (title, summary, sections).
- **Checks:** too few answers → skipped. Monthly limit reached → over_cap, written later by `reports:catch-up`. AI failure → tries the backup, then failed with an admin email.
- **Review:** held reports show under Admin > AI reports > Reports (Approve, Edit, Write again, Their page). Martin is emailed for each.
- **The person:** sees the report on their private link (print or save as PDF from the browser) and gets one email with the link, following the reminder rules (typed email only, 8am to 8pm UK, never unsubscribed or suppressed).
- **Costs:** every call is logged in `ai_usage`; Settings shows spend this month against the limit.

## Patterns copied from Martin's Leads (energy report stays there)

AI writes the words, code does the sums; results passed "as worked out"; no thin reports; review before sending with an admin notice; cost per model from a price table.

## Setup Martin needs to do

1. Admin > Settings > AI reports: choose Gemini as default for now, enter the Gemini key, the brain address (`https://brain.pavion.net/mcp`) and a brain token.
2. Write a guide for a form, add the brain item numbers holding the marking criteria, press "Check brain items", then "Test on an entry".
3. On Gemini's free tier, test only with made-up answers.
4. Later, add the Anthropic key and switch the default back to Claude.

Deploy: `composer install`, `php artisan migrate`, restart the queue worker. Production change, so ask Martin first.

## Not done yet

- Part 2: email series (several emails per report, consent tick box, Humaniser check from Leads).
- Part 3: proper PDF with Browsershot (needs Chrome on the server: ask Martin).
- The pilot form (own 16-type personality test) and its criteria in the brain.
- An "AI report" tab on the form screen once the visual builder update lands (kept separate to avoid clashes).

## Tests

`tests/Feature/AiReportsTest.php` (11 tests): hold and approve, privacy of the prompt, thin and inactive guides, monthly limit and catch-up, backup AI, emails and quiet hours, unsubscribed people, brain over SSE, Gemini and OpenAI parsing and cost, Claude through the library (Guzzle mock), admin pages. Full suite: 47 pass.
