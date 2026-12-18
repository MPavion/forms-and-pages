# Decisions

Dated decisions Martin made. Don't reverse them without asking him.

- **2026-12-02 — A separate form service.** Forms move out of Martin's Leads into their own app on formsandpages.com, with their own admin and login, embeddable on every site Martin runs. Leads becomes a customer of it.
- **2026-12-02 — Zero budget.** Only free tools and MIT/Apache/BSD code. No SurveyJS Creator or other paid builders. Forms are shown with the free SurveyJS form library; charts later with Chart.js, PDFs with Browsershot.
- **2026-12-02 — Our own build, OpnForm as a reference only.** OpnForm is AGPL, so none of its code is used. Its behaviour (abandoned-form capture, versions, embed) is a reference.
- **2026-12-02 — Phase 1 first.** New repo and app, Leads' form code lifted across, the two Cut My Utility Bills forms running from the new app with no change on the CMUB site, and Leads receiving their entries.
- **2026-12-02 — No drag-and-drop builder.** Martin: "We don't need a drag and drop form builder as we can use Claude to build everything we need." Claude writes forms as steps; Martin checks the preview and publishes. *Reversed on 2026-12-18, see below.*
- **2026-12-11 — martinpavion.com forms move, payments stay.** Martin said yes to adding quizzes, results and the missing question types so the martinpavion.com forms can move. Donation and payment forms stay on WordPress (WP Simple Pay). Results are reached by the person's private link, not a login (the service has no visitor accounts).
- **2026-12-18 — A drag-and-drop builder after all.** Martin found editing as data too crude for 50 to 60 assessments, surveys and quizzes and wants Fluent Forms' ease of use. He approved the proposal (https://claude.ai/artifact/5jcr537obxf9TPVvCuCdeT): our own builder on free MIT parts (Filament, SortableJS, the SurveyJS form library), editing the same steps format so Claude can still write forms, built in four updates (builder; logic and quizzes; style, templates and reuse; entries and reports). Not SurveyJS Creator (paid) or Form.io (another format).
- **2026-12-18 — Every form belongs to a website.** For now martinpavion.com and spiritualjourneywork.com (Cut My Utility Bills stays). The website is required when making a form.
- **2026-12-18 — Hand-drawn admin look.** Cream paper, charcoal ink, red highlights and handwritten headings, from a poster Martin liked. Questions, tables and form boxes keep a plain, readable font. Dark mode is off.
