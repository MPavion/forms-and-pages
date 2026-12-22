# Handoff: quiz look and pictures (2026-12-22)

**Asked for:** 30 quizzes for email sign-ups, all looking fun and with pictures. Martin rejected emoji pictures as too childish.

**In this update:** the playful look for every form with results, the picture route, 93 drawn scenes, and a migration (`2026_12_22_000400`) that puts a picture on every step of the 30 quizzes while they are unpublished drafts. See Update 25 in the changelog.

**Not in this update:** the quizzes' words. They are drafts in the live database, made through the brain's `form-draft-save`, and Martin publishes each one. The list with links is brain item #2919.

**Adding a picture:** add a scene to `tools/quiz-pictures.cjs`, or put any 1200 x 400 `.webp` in `public/forms/pictures` (lower case, digits and dashes). Use `https://formsandpages.com/f/pictures/{name}.webp` as the `src` of an `image` field at the top of a step.
