# Decisions

Dated decisions Martin made. Don't reverse them without asking him.

- **2026-12-02 — A separate form service.** Forms move out of Martin's Leads into their own app on formsandpages.com, with their own admin and login, embeddable on every site Martin runs. Leads becomes a customer of it.
- **2026-12-02 — Zero budget.** Only free tools and MIT/Apache/BSD code. No SurveyJS Creator or other paid builders. Forms are shown with the free SurveyJS form library; charts later with Chart.js, PDFs with Browsershot.
- **2026-12-02 — Our own build, OpnForm as a reference only.** OpnForm is AGPL, so none of its code is used. Its behaviour (abandoned-form capture, versions, embed) is a reference.
- **2026-12-02 — Phase 1 first.** New repo and app, Leads' form code lifted across, the two Cut My Utility Bills forms running from the new app with no change on the CMUB site, and Leads receiving their entries.
- **2026-12-02 — No drag-and-drop builder.** Martin: "We don't need a drag and drop form builder as we can use Claude to build everything we need." Claude writes forms as steps; Martin checks the preview and publishes.
- **2026-12-11 — martinpavion.com forms move, payments stay.** Martin said yes to adding quizzes, results and the missing question types so the martinpavion.com forms can move. Donation and payment forms stay on WordPress (WP Simple Pay). Results are reached by the person's private link, not a login (the service has no visitor accounts).
- **2026-12-18 — AI-written reports.** Each form gets a report guide; the AI writes the words, code works out the scores. Marking criteria live in Martin's brain and are read from there. Claude is the default AI; Gemini is used for testing until there is Anthropic credit (about two weeks), with made-up answers only on Gemini's free tier, as Google may use free-tier data. Reports wait for Martin's approval for now. Monthly spending limit £10, changeable under Settings. Order: engine and web report, then the email series, then a Browsershot PDF (server install needs Martin's OK).
- **2026-12-18 — The energy report stays in Martin's Leads.** It is too specific to energy bills to move. Its AI patterns are copied instead (facts used as written, no thin reports, review before sending, cost per model).
- **2026-12-18 — No Myers-Briggs name or questions.** Myers-Briggs and MBTI are trademarks and the questions are copyrighted, so a personality test uses its own name and questions.

