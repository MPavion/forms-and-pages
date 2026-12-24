# Handoff: page builder, part 1 (2026-12-24)

**Asked for:** Martin, 2026-12-18: page building, WYSIWYG, in the same interface as the form builder. He chose "Our own section builder". On 2026-12-24 he asked that everything requested be built and tested. Proposal: https://claude.ai/artifact/N5FUnTam4CK87mZsSZqNRt (this is its first update of three).

**Built:** see "Page builder, part 1" in the changelog, and "The page builder" in ARCHITECTURE.

**Checked**
- 16 new tests in `tests/Feature/PageBuilderTest.php`.
- In Chromium, on a local copy: making a page from a template, typing, bold and links, undo, dragging from the bar and re-ordering, choosing and uploading a picture, form and video sections, duplicate and delete by keyboard, switching website, reload, preview, blocked publishing, publishing, and the live page.
- All five templates at 320, 768, 1440 and 1920 pixels: no sideways scrolling, one main heading.
- Not checked: Safari and Firefox, the live server, and YouTube actually playing (blocked from the test machine; the player loads only on click).

**Fixed during testing:** any page with a Button section could not be published; overlapping pictures in the picker; tall sections could not be dragged past each other; the Start button stayed after the form opened.

**For Martin**
- Set the booking link under Sites > Booking for each website. Buttons that use it stop a page going live until then.
- Results pages: put the page's address in that result's words. Thank-you pages: set it as the form's page to go to.
- The clarity call template leaves the length blank: his calendar says 20 minutes, the proposal said 30.
- `/p/` addresses and appearing in Google need the server change in SERVER.md.

**Not in this part:** parts 2 and 3 in ROADMAP. There is no brain tool for drafting pages yet.
