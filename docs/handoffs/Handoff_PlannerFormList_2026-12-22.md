# Handoff: YEUK Marketing can list the quizzes (2026-12-22)

Martin asked for one place in YEUK Marketing to manage promotions for quizzes, audios and courses. YEUK needs to know which quizzes exist.

- `GET /api/v1/planner/forms` (`PlannerController::forms`) reuses the brain's list and always sets `category=self_assessment`, whatever the request says. `?site=` and `?q=` still work.
- The cards hold totals of answers, never a name, an email or an answer. Other forms (intake, payments, client forms) are not listed.
- No change to the database, the admin or anything people see. YEUK works without this update but then only finds quizzes that have a page on the brand's own website.
