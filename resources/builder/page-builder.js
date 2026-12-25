/*
 * Forms and Pages: the drag-and-drop page builder (an Alpine component used by the Filament "Pages > Build" screen).
 * It edits the page format in App\Services\Pages\PageSchema. Changes save as a draft by themselves; Publish makes them live.
 *
 * Sections are drawn by the server with the same code as the live page (BuildPage::drawSections), so the canvas is what
 * people see. Words are typed straight onto it: single lines in place, longer text with Tiptap (MIT). Drag and drop uses
 * SortableJS (MIT).
 */
window.fapPageBuilder = function () {
    const cfg = JSON.parse(document.getElementById('fap-page-config').textContent);
    const CLIP = 'fap-page-clipboard';
    const newId = () => { let s = ''; while (s.length < 8) s += Math.random().toString(36).slice(2); return s.slice(0, 8); };
    const copyOf = v => JSON.parse(JSON.stringify(v));
    const isTyping = el => el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
    const S = p => '<svg viewBox="0 0 24 24" aria-hidden="true">' + p + '</svg>';
    const ICONS = {
        hero: S('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M6 9h7M6 12h5"/><rect x="6" y="14.5" width="5" height="2.5" rx="1"/>'),
        text: S('<path d="M4 6h16M4 10h16M4 14h16M4 18h10"/>'),
        picture_text: S('<rect x="3" y="6" width="8" height="12" rx="1.5"/><path d="M14 8h7M14 12h7M14 16h5"/>'),
        benefits: S('<path d="m3 6 1.5 1.5L7 5M3 12l1.5 1.5L7 11M3 18l1.5 1.5L7 17M11 6h10M11 12h10M11 18h10"/>'),
        steps: S('<circle cx="5" cy="6" r="2.5"/><circle cx="5" cy="18" r="2.5"/><path d="M5 9v6M11 6h10M11 18h10"/>'),
        testimonials: S('<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12h5"/>'),
        faq: S('<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .8-1 1.7M12 16.5v.5"/>'),
        cta: S('<rect x="3" y="8" width="18" height="8" rx="3"/><path d="M8 12h8"/>'),
        form: S('<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8"/><rect x="8" y="15" width="5" height="2.5" rx="1"/>'),
        booking: S('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4m-7 8 2 2 4-4"/>'),
        video: S('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3z"/>'),
        note: S('<path d="M4 17h16M4 20h10"/><path d="M4 4h16v9H4z" opacity=".35"/>'),
        grip: S('<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>'),
        up: S('<path d="m6 15 6-6 6 6"/>'), down: S('<path d="m6 9 6 6 6-6"/>'),
        copy: S('<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/>'),
        trash: S('<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>'),
    };

    // Kept out of Alpine's data: page elements and the text editor must not be wrapped by it.
    const nodes = new Map();  // section id => its element on the canvas
    const drawn = new Map();  // section id => { json, around } as last drawn
    let writing = null;       // { editor, el, id, path } while longer text is being edited
    let pointer = false, drawTimer = null, drawNo = 0;

    return {
        cfg,
        page: { sections: [], seo: {}, meta: {} },
        sel: null,
        layout: 'desktop',
        problems: cfg.problems,
        showProblems: false,
        slugError: null,
        published: cfg.published,
        unpublished: cfg.unpublished,
        menu: { open: false, x: 0, y: 0 },
        tools: { open: false, x: 0, y: 0, linking: false, link: '', on: {} },
        picker: { open: false, busy: false, error: '', address: '', path: '' },
        preview: { open: false, device: 'desktop' },
        confirm: { open: false, title: '', text: '', button: 'OK', danger: false, yes: () => {} },
        toast: { text: '', t: null },
        status: 'saved',
        savedAt: null,
        clipTick: 0,
        history: [], future: [], last: '', pendingPrev: null, histTimer: null, saveTimer: null, saving: false, saveAgain: false,

        boot() {
            this.page = copyOf(cfg.page);
            this.last = JSON.stringify(this.page);
            this.$watch('page', () => this.changed());
            this.$watch('sel', () => this.markSelected());
            this.$nextTick(() => { this.draw(); this.makeSortable(); });
            document.addEventListener('scroll', () => this.placeTools(), true);
        },

        // ---- The canvas ---------------------------------------------------------------------------------

        icon(type) { return ICONS[type] || ICONS.text; },
        byId(id) { return this.page.sections.find(s => s.id === id) || null; },
        s() { return this.sel ? this.byId(this.sel) : null; },
        def() { return this.s() ? cfg.types[this.s().type] : null; },
        site() { return cfg.sites.find(x => x.id === +this.page.meta.site_id) || {}; },
        has(kind) { return this.def() ? Object.entries(this.def().fields).filter(([, k]) => k === kind).map(([f]) => f) : []; },

        // What a section's look depends on besides its own words: whether it holds the page's main headline, the line above it, the website.
        around() {
            const out = {}; let titled = false, before = null;
            this.page.sections.forEach(s => {
                const first = !titled && !!s.title;
                titled = titled || first;
                out[s.id] = [first, before === 'plain' && s.background === 'plain', +this.page.meta.site_id].join('|');
                before = s.background;
            });
            return out;
        },
        draw() {
            const list = this.$refs.list;
            if (!list) return;
            const ids = this.page.sections.map(s => s.id), around = this.around();
            nodes.forEach((el, id) => { if (!ids.includes(id)) { el.remove(); nodes.delete(id); drawn.delete(id); } });
            this.page.sections.forEach((s, i) => {
                let el = nodes.get(s.id);
                if (!el) { el = this.makeNode(s); nodes.set(s.id, el); }
                if (list.children[i] !== el) list.insertBefore(el, list.children[i] || null);
            });
            const stale = this.page.sections.filter(s => {
                const d = drawn.get(s.id);
                return !d || (!this.isWritingIn(s.id) && (d.json !== JSON.stringify(s) || d.around !== around[s.id]));
            }).map(s => s.id);
            this.markSelected();
            clearTimeout(drawTimer);
            if (stale.length || !drawNo) drawTimer = setTimeout(() => this.fetchSections(stale), drawNo ? 80 : 0);
        },
        async fetchSections(ids) {
            const no = ++drawNo, sent = JSON.stringify(this.page), around = this.around();
            const json = {}; this.page.sections.forEach(s => { json[s.id] = JSON.stringify(s); });
            let r;
            try { r = await this.$wire.drawSections(sent, ids); } catch (e) { r = null; }
            if (!r) { this.status = 'offline'; return; }
            ids.forEach(id => {
                const el = nodes.get(id), now = this.byId(id);
                if (!el || !now || r.html[id] === undefined || JSON.stringify(now) !== json[id] || this.isWritingIn(id)) return;
                el.querySelector('.pb-body').innerHTML = r.html[id];
                this.makeEditable(el);
                drawn.set(id, { json: json[id], around: around[id] });
            });
            if (no === drawNo) {
                this.$refs.sheet.style.cssText = r.vars;
                this.$refs.top.innerHTML = r.top;
                this.$refs.end.innerHTML = r.end;
                // The privacy link and look are the website's; clicking them here should not leave the builder.
                [this.$refs.top, this.$refs.end].forEach(x => x.querySelectorAll('a').forEach(a => a.setAttribute('tabindex', '-1')));
            }
        },
        makeNode(s) {
            const el = document.createElement('div'), name = cfg.types[s.type].label;
            el.className = 'pb-sec';
            el.dataset.id = s.id;
            const btn = (act, title) => '<button type="button" data-act="' + act + '" title="' + title + '" aria-label="' + title.replace(/ \(.*/, '') + ': ' + name + '">' + ICONS[{ dup: 'copy', del: 'trash' }[act] || act] + '</button>';
            el.innerHTML = '<div class="pb-chrome"><span class="pb-handle" title="Drag to move">' + ICONS.grip + '<span>' + name + '</span></span>'
                + btn('up', 'Move up (Alt+↑)') + btn('down', 'Move down (Alt+↓)') + btn('dup', 'Duplicate (Ctrl+D)') + btn('del', 'Delete (Del)') + '</div><div class="pb-body"><div class="pb-wait">' + name + '…</div></div>';
            return el;
        },
        makeEditable(el) {
            el.querySelectorAll('[data-edit]').forEach(x => {
                x.setAttribute('spellcheck', 'true');
                x.setAttribute('aria-label', x.dataset.hint);
                if (x.dataset.kind === 'line') {
                    x.contentEditable = 'plaintext-only';
                    if (x.contentEditable !== 'plaintext-only') x.contentEditable = 'true';
                    x.setAttribute('role', 'textbox');
                } else x.tabIndex = 0;
            });
        },
        markSelected() { nodes.forEach((el, id) => el.classList.toggle('is-sel', id === this.sel)); },
        isWritingIn(id) {
            if (writing && writing.id === id) return true;
            const a = document.activeElement, sec = a && a.dataset && a.dataset.edit && a.closest('.pb-sec');
            return !!sec && sec.dataset.id === id;
        },
        setLayout(d) { this.layout = d; this.stopWriting(); },

        // Sections are often taller than the screen, so they fold down to a strip each while one is being moved.
        shrink(item, on, at) {
            this.$refs.list.classList.toggle('pb-moving', on);
            const box = item.getBoundingClientRect(); // keep the moved section under the pointer, and in view afterwards
            window.scrollBy({ top: on ? box.top + box.height / 2 - at : box.top - 200, behavior: 'instant' });
        },
        makeSortable() {
            const self = this;
            Sortable.create(this.$refs.list, {
                group: { name: 'fap-sections', pull: false, put: true }, handle: '.pb-handle', animation: 150, ghostClass: 'fb-ghost', scrollSensitivity: 90, scrollSpeed: 14,
                onStart(e) { self.stopWriting(); self.sel = e.item.dataset.id; self.shrink(e.item, true, e.originalEvent ? e.originalEvent.clientY : 300); },
                onEnd(e) { self.shrink(e.item, false); if (e.oldIndex !== e.newIndex) self.moveTo(e.item.dataset.id, e.newIndex); },
                onAdd(e) {
                    // A new section from the bar: put the bar's icon back and add the section to the data.
                    const type = e.item.dataset.type, at = e.newIndex;
                    if (e.clone && e.clone.parentNode) e.clone.parentNode.replaceChild(e.item, e.clone); else e.item.remove();
                    self.insert(type, at);
                },
            });
            Sortable.create(this.$refs.bar, { group: { name: 'fap-sections', pull: 'clone', put: false }, sort: false, animation: 150, ghostClass: 'fb-ghost' });
        },

        // ---- Clicking and typing on the page --------------------------------------------------------------

        canvasClick(e) {
            if (e.target.closest('a')) e.preventDefault();
            const el = e.target.closest('.pb-sec');
            if (!el) { this.stopWriting(); this.sel = null; return; }
            const id = el.dataset.id, act = e.target.closest('[data-act]');
            this.sel = id;
            if (act) {
                ({ up: () => this.move(id, -1), down: () => this.move(id, 1), dup: () => this.duplicate(id), del: () => this.remove(id) })[act.dataset.act]();
                return;
            }
            const pick = e.target.closest('[data-pick]');
            if (pick) { this.openPicker('image'); return; }
            const rich = e.target.closest('[data-kind=rich]');
            if (rich) this.startWriting(rich, { left: e.clientX, top: e.clientY });
        },
        canvasDown() { pointer = true; setTimeout(() => { pointer = false; }, 400); },
        canvasFocus(e) {
            const el = e.target.closest('.pb-sec');
            if (el && this.sel !== el.dataset.id && e.target.dataset.edit) this.sel = el.dataset.id;
            if (e.target.dataset.kind === 'rich' && !pointer) this.startWriting(e.target); // reached with the Tab key
        },
        canvasInput(e) {
            const el = e.target.closest('[data-kind=line]');
            if (!el) return;
            const words = el.textContent.replace(/\s+/g, ' ');
            if (!words.trim()) el.textContent = ''; // so the hint shows again
            this.setWords(el, words.trim());
        },
        canvasKey(e) {
            const el = e.target.closest('[data-kind=line]');
            if (el && e.key === 'Enter') { e.preventDefault(); el.blur(); }
            if (el && e.key === 'Escape') { e.stopPropagation(); el.blur(); }
        },
        canvasBlur(e) { if (e.target.dataset && e.target.dataset.kind === 'line') setTimeout(() => this.draw()); },
        canvasMenu(e) {
            const el = e.target.closest('.pb-sec');
            if (!el || this.isWritingIn(el.dataset.id)) return; // while typing, the browser's own menu has the spelling suggestions
            e.preventDefault();
            this.sel = el.dataset.id;
            Object.assign(this.menu, { open: true, x: Math.max(8, Math.min(e.clientX, innerWidth - 250)), y: Math.max(8, Math.min(e.clientY, innerHeight - 260)) });
        },
        closeMenu() { this.menu.open = false; },
        // Typed words go into the data, and the section counts as drawn because the page already shows them.
        setWords(el, value) {
            const id = el.closest('.pb-sec').dataset.id, s = this.byId(id);
            if (!s) return;
            this.setPath(s, el.dataset.edit, value);
            const d = drawn.get(id);
            if (d) d.json = JSON.stringify(s);
        },
        setPath(obj, path, value) {
            const parts = path.split('.'), end = parts.pop();
            const at = parts.reduce((o, k) => (o ? o[k] : undefined), obj);
            if (at) at[end] = value;
        },

        startWriting(el, at) {
            if (writing && writing.el === el) return;
            this.stopWriting();
            const self = this, html = el.innerHTML, id = el.closest('.pb-sec').dataset.id;
            el.innerHTML = '';
            el.removeAttribute('tabindex');
            const editor = new FapTiptap.Editor({
                element: el, content: html,
                extensions: [FapTiptap.StarterKit.configure({
                    heading: false, blockquote: false, code: false, codeBlock: false, horizontalRule: false, strike: false, underline: false,
                    link: { openOnClick: false, autolink: false, protocols: ['mailto', 'tel'], HTMLAttributes: { target: null, rel: null } },
                })],
                editorProps: { attributes: { 'aria-label': el.dataset.hint, spellcheck: 'true' } },
                onUpdate({ editor }) { self.setWords(el, editor.isEmpty ? '' : editor.getHTML()); },
                onSelectionUpdate() { self.readTools(); },
                onTransaction() { self.readTools(); },
                onBlur({ event }) { if (!(event.relatedTarget && event.relatedTarget.closest('.pb-tools'))) self.stopWriting(); },
            });
            writing = { editor, el, id };
            const pos = at && editor.view.posAtCoords(at);
            editor.commands.focus(pos ? pos.pos : 'end');
            Object.assign(this.tools, { open: true, linking: false });
            this.readTools();
            this.placeTools();
        },
        stopWriting() {
            if (!writing) return;
            const { editor, el } = writing;
            const html = editor.isEmpty ? '' : editor.getHTML();
            writing = null; // first, because removing the editor also blurs it
            this.tools.open = false;
            editor.destroy();
            el.innerHTML = html;
            el.tabIndex = 0;
            setTimeout(() => this.draw());
        },
        readTools() {
            if (!writing) return;
            const e = writing.editor;
            this.tools.on = { bold: e.isActive('bold'), italic: e.isActive('italic'), link: e.isActive('link'), bulletList: e.isActive('bulletList'), orderedList: e.isActive('orderedList') };
        },
        placeTools() {
            if (!writing) return;
            const r = writing.el.getBoundingClientRect();
            this.tools.x = Math.max(8, Math.min(r.left, innerWidth - 330));
            this.tools.y = Math.max(8, r.top - 46);
        },
        format(what) {
            if (!writing) return;
            const c = writing.editor.chain().focus();
            ({ bold: () => c.toggleBold(), italic: () => c.toggleItalic(), bulletList: () => c.toggleBulletList(), orderedList: () => c.toggleOrderedList() })[what]().run();
        },
        startLink() {
            if (!writing) return;
            if (writing.editor.state.selection.empty && !this.tools.on.link) { this.say('Select the words to turn into a link first.'); return; }
            this.tools.link = writing.editor.getAttributes('link').href || '';
            this.tools.linking = true;
        },
        setLink() {
            if (!writing) return;
            const to = this.address(this.tools.link), c = writing.editor.chain().focus().extendMarkRange('link');
            if (to) c.setLink({ href: to }).run(); else c.unsetLink().run();
            this.tools.linking = false;
        },
        // "example.com" and "me@example.com" are what people type; make them full addresses.
        address(v) {
            v = (v || '').trim();
            if (!v) return '';
            if (/^(https?:\/\/|mailto:|tel:)/i.test(v)) return v.replace(/^http:/i, 'https:');
            if (/^[^\s@/]+@[^\s@/]+\.[^\s@/]+$/.test(v)) return 'mailto:' + v;
            return 'https://' + v;
        },

        // ---- Sections -----------------------------------------------------------------------------------

        insert(type, at) {
            if (!cfg.types[type]) return;
            if (this.page.sections.length >= cfg.limits.sections) { this.say('A page can have ' + cfg.limits.sections + ' sections.'); return; }
            const s = { ...copyOf(cfg.starters[type]), id: newId() };
            this.page.sections.splice(at, 0, s);
            this.sel = s.id;
            this.show(s.id);
        },
        add(type) { this.stopWriting(); const i = this.page.sections.findIndex(s => s.id === this.sel); this.insert(type, i < 0 ? this.page.sections.length : i + 1); },
        show(id) { setTimeout(() => { const el = nodes.get(id); if (el) el.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); }, 250); },
        moveTo(id, to) {
            const from = this.page.sections.findIndex(s => s.id === id);
            if (from >= 0) this.page.sections.splice(to, 0, this.page.sections.splice(from, 1)[0]);
        },
        move(id, d) {
            const i = this.page.sections.findIndex(s => s.id === id), j = i + d;
            if (i < 0 || j < 0 || j >= this.page.sections.length) return;
            this.stopWriting();
            this.moveTo(id, j);
            this.show(id);
        },
        duplicate(id) { this.stopWriting(); this.place(copyOf(this.byId(id)), id); },
        place(s, after) {
            if (this.page.sections.length >= cfg.limits.sections) { this.say('A page can have ' + cfg.limits.sections + ' sections.'); return; }
            s.id = newId();
            const i = this.page.sections.findIndex(x => x.id === after);
            this.page.sections.splice(i < 0 ? this.page.sections.length : i + 1, 0, s);
            this.sel = s.id;
            this.show(s.id);
        },
        remove(id) {
            this.stopWriting();
            this.page.sections = this.page.sections.filter(s => s.id !== id);
            this.sel = null;
            this.say('Section deleted. Ctrl+Z brings it back.');
        },
        copy(id) { localStorage.setItem(CLIP, JSON.stringify(this.byId(id))); this.clipTick++; this.say('Copied. You can paste it into another page too.'); },
        hasClip() { this.clipTick; return !!localStorage.getItem(CLIP); },
        paste() {
            let s; try { s = JSON.parse(localStorage.getItem(CLIP)); } catch (e) { s = null; }
            // Laid over a fresh section, so one copied before an update still has every part.
            if (s && cfg.types[s.type]) this.place({ ...copyOf(cfg.starters[s.type]), ...s }, this.sel);
        },

        // Benefits, steps, testimonials and questions.
        itemName(item, n) { return item.title || item.question || item.name || cfg.types[this.s().type].item_label.replace(/^./, c => c.toUpperCase()) + ' ' + (n + 1); },
        addItem() {
            const s = this.s();
            if (s.items.length >= cfg.limits.items) return;
            s.items.push(Object.fromEntries(Object.keys(this.def().item).map(k => [k, ''])));
        },
        moveItem(n, d) { const l = this.s().items, m = n + d; if (m >= 0 && m < l.length) l.splice(m, 0, l.splice(n, 1)[0]); },
        removeItem(n) { this.s().items.splice(n, 1); },

        // Where a button goes.
        linkKind(v) { return v === 'form' || v === 'booking' ? v : /^mailto:/.test(v) ? 'mailto' : /^tel:/.test(v) ? 'tel' : v ? 'url' : ''; },
        setLinkKind(b, kind) { b.link = { form: 'form', booking: 'booking', url: 'https://', mailto: 'mailto:', tel: 'tel:' }[kind] || ''; },
        linkText(b) { return b.link.replace(/^(mailto|tel):/, ''); },
        setLinkText(b, v) { const k = this.linkKind(b.link); b.link = k === 'url' ? (this.address(v) || 'https://') : k + ':' + v.trim(); },

        // ---- Pictures -------------------------------------------------------------------------------------

        openPicker(path) { this.stopWriting(); Object.assign(this.picker, { open: true, path, error: '', address: '' }); },
        pick(url) {
            if (this.picker.path === 'seo') this.page.seo.image = url; else if (this.s()) this.s().image.src = url;
            this.picker.open = false;
        },
        pickAddress() {
            const url = this.address(this.picker.address);
            if (!/^https:\/\/[^\s<>"'\\]+$/.test(url)) { this.picker.error = 'Enter the picture\'s web address.'; return; }
            this.pick(url);
        },
        async upload(e) {
            const file = e.target.files[0]; e.target.value = '';
            if (!file) return;
            this.picker.busy = true; this.picker.error = '';
            const body = new FormData(); body.append('picture', file);
            try {
                const r = await fetch(cfg.uploadUrl, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' } });
                const j = await r.json().catch(() => ({}));
                if (r.ok && j.url) { cfg.pictures.unshift(j.url); this.pick(j.url); } else this.picker.error = j.message || 'The picture could not be uploaded.';
            } catch (err) { this.picker.error = 'The picture could not be uploaded. Check your connection.'; }
            this.picker.busy = false;
        },

        // ---- History and saving -----------------------------------------------------------------------------

        changed() {
            const now = JSON.stringify(this.page);
            if (now === this.last) return;
            if (this.pendingPrev === null) { this.pendingPrev = this.last; this.future = []; }
            clearTimeout(this.histTimer);
            this.histTimer = setTimeout(() => this.flushHistory(), 600);
            this.last = now;
            this.afterChange();
        },
        afterChange() {
            if (this.sel && !this.byId(this.sel)) this.sel = null;
            this.draw();
            this.status = 'waiting';
            clearTimeout(this.saveTimer);
            this.saveTimer = setTimeout(() => this.save(), 1200);
        },
        flushHistory() {
            clearTimeout(this.histTimer);
            if (this.pendingPrev !== null) { this.history.push(this.pendingPrev); if (this.history.length > 100) this.history.shift(); this.pendingPrev = null; }
        },
        canUndo() { return this.history.length > 0 || this.pendingPrev !== null; },
        canRedo() { return this.future.length > 0; },
        undo() { this.step(this.history, this.future); },
        redo() { this.step(this.future, this.history); },
        step(from, to) {
            this.stopWriting();
            this.flushHistory();
            if (!from.length) return;
            to.push(this.last);
            this.last = from.pop();
            this.page = JSON.parse(this.last);
            this.afterChange();
        },
        async save() {
            clearTimeout(this.saveTimer);
            if (this.saving) { this.saveAgain = true; return false; }
            this.saving = true; this.status = 'saving';
            const sent = this.last;
            let ok = false;
            try { const r = await this.$wire.saveDraft(sent); ok = this.saved(r, sent); } catch (e) { this.status = 'offline'; }
            this.saving = false;
            if (!ok) this.saveTimer = setTimeout(() => this.save(), 10000);
            else if (this.saveAgain || this.last !== sent) { this.saveAgain = false; this.saveTimer = setTimeout(() => this.save(), 400); }
            return ok;
        },
        saved(r, sent) {
            if (!r || !r.ok) { this.status = 'offline'; return false; }
            Object.assign(this, { problems: r.problems, unpublished: r.unpublished, slugError: r.slugError, savedAt: new Date(), status: this.last === sent ? 'saved' : 'waiting' });
            if (!r.problems.length) this.showProblems = false;
            return true;
        },
        // Waits for a save already on its way, so what follows (Preview, Publish) uses the latest words.
        async saveNow() {
            this.stopWriting();
            for (let n = 0; this.saving && n < 100; n++) await new Promise(r => setTimeout(r, 100));
            return this.status === 'saved' || this.save();
        },
        statusText() {
            const t = this.savedAt ? this.savedAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
            return { saved: this.savedAt ? 'Draft saved ' + t : (this.unpublished ? 'Draft saved, not live yet' : 'Up to date'), waiting: 'Changes waiting…', saving: 'Saving…',
                offline: 'Could not save. It will try again.' }[this.status];
        },
        leaving(e) { if (this.status !== 'saved') { e.preventDefault(); e.returnValue = ''; } },

        async openPreview() {
            if (!await this.saveNow()) { this.say('The latest changes could not be saved, so this may show an older version.'); }
            this.preview.device = this.layout;
            this.preview.open = true;
            this.$refs.frame.src = cfg.previewUrl + '?t=' + Date.now();
        },
        goProblem(p) { if (p.id && this.byId(p.id)) { this.sel = p.id; this.show(p.id); } },
        async askPublish() {
            if (!await this.saveNow()) return;
            if (this.slugError) { this.sel = null; this.say(this.slugError); return; }
            if (this.problems.length) { this.showProblems = true; window.scrollTo({ top: 0 }); return; }
            this.ask('Publish this page?', 'It goes live straight away at ' + cfg.addressStart.replace(/^https?:\/\//, '') + this.page.meta.slug, 'Publish', false, () => this.publish());
        },
        async publish() {
            const sent = this.last;
            this.status = 'saving';
            try {
                const r = await this.$wire.publishDraft(sent);
                if (!this.saved(r, sent)) return;
                if (r.live) { this.published = true; this.say('Your page is live.'); } else this.showProblems = r.problems.length > 0;
            } catch (e) { this.status = 'offline'; }
        },

        // ---- Small helpers ----------------------------------------------------------------------------------

        say(text) { clearTimeout(this.toast.t); this.toast.text = text; this.toast.t = setTimeout(() => { this.toast.text = ''; }, 3600); },
        ask(title, text, button, danger, yes) { Object.assign(this.confirm, { open: true, title, text, button, danger, yes }); },
        copyAddress() { navigator.clipboard.writeText(cfg.addressStart + this.page.meta.slug).then(() => this.say('Address copied.'), () => {}); },
        key(e) {
            const mod = e.ctrlKey || e.metaKey, k = e.key.toLowerCase();
            if (mod && k === 's') { e.preventDefault(); this.save(); return; }
            if (e.key === 'Escape') {
                if (this.menu.open) this.closeMenu(); else if (this.picker.open) this.picker.open = false; else if (this.preview.open) this.preview.open = false;
                else if (this.confirm.open) this.confirm.open = false; else if (writing) this.stopWriting(); else if (!isTyping(e.target)) this.sel = null;
                return;
            }
            if (isTyping(e.target) || this.preview.open || this.confirm.open || this.picker.open) return;
            const on = this.sel;
            if (mod && k === 'z' && !e.shiftKey) { e.preventDefault(); this.undo(); }
            else if (mod && (k === 'y' || (k === 'z' && e.shiftKey))) { e.preventDefault(); this.redo(); }
            else if (mod && k === 'c' && on && !String(getSelection())) { e.preventDefault(); this.copy(on); }
            else if (mod && k === 'v' && this.hasClip()) { e.preventDefault(); this.paste(); }
            else if (mod && k === 'd' && on) { e.preventDefault(); this.duplicate(on); }
            else if ((e.key === 'Delete' || e.key === 'Backspace') && on) { e.preventDefault(); this.remove(on); }
            else if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown') && on) { e.preventDefault(); this.move(on, e.key === 'ArrowUp' ? -1 : 1); }
        },
    };
};
