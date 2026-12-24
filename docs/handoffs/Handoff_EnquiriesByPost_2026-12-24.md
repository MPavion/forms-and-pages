# Handoff: which post brought an enquiry (2026-12-24)

Martin wants to see which social post brought each enquiry. YEUK Marketing's posts carry tagged links (`utm_content=post-<id>`), and entries here already keep those tags.

- `GET /api/v1/planner/enquiries?site=` (`PlannerController::enquiries`) lists finished entries that came through a tagged link: entry number, form, kind, time and the four tags. YEUK reads it every 30 minutes and counts each number once.
- Never a name, an email or an answer. Tags come from the visitor's address bar, so anything that is not a plain short word is blanked. Private forms are left out.
- A finished quiz is not an enquiry. It is listed as a sign-up when the person ticked the newsletter box.
- The two Cut My Utility Bills forms are still in Martin's Leads, which reports to YEUK itself.
- No change to the database, the admin or anything people see. YEUK works without this update but then counts nothing from Forms and Pages.
- One new test in `LandingPageTest`.
