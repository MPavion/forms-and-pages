/*
 * Forms and Pages: the drag-and-drop form builder (an Alpine component used by the Filament "Builder" page).
 * It edits the same steps format Claude writes (App\Services\Forms\FormSchema). Changes save as a draft by
 * themselves; Publish makes them live. Drag and drop uses SortableJS (MIT).
 *
 * The middle column (the questions) is drawn by render() from the data, not by Alpine, so SortableJS can move
 * the elements freely: after every drag the data is changed and the list drawn again.
 */
window.fapFormBuilder = function () {
    const cfg = JSON.parse(document.getElementById('fap-builder-config').textContent);
    const CLIP = 'fap-builder-clipboard';
    const PREVIEW_WIDTHS = { phone: 390, tablet: 820, desktop: 1280 };
    let uidN = 0;
    const uid = () => 'q' + (++uidN);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const snake = s => String(s ?? '').normalize('NFKD').replace(/[^A-Za-z0-9_ ]/g, '').trim()
        .replace(/([a-z\d])([A-Z])/g, '$1_$2').replace(/[\s_]+/g, '_').toLowerCase().replace(/^_+|_+$/g, '').slice(0, 40).replace(/_+$/, '');
    // Saved copies leave out the builder's own notes (anything starting with _).
    const plain = v => JSON.parse(JSON.stringify(v, (k, x) => (k.startsWith('_') ? undefined : x)));
    const isTyping = el => el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));

    const FAMILIES = [
        ['text', 'textarea', 'email', 'phone', 'uk_mobile', 'uk_postcode', 'number', 'date', 'company_search'],
        ['radio', 'checkbox', 'dropdown', 'choice_images'],
        ['rating', 'slider'],
    ];
    const LABELS = {
        text: 'New question', textarea: 'Tell us more', number: 'How many?', date: 'Date', info: 'Some information for the person filling in the form.',
        radio: 'Choose one', checkbox: 'Tick all that apply', dropdown: 'Choose from the list', yes_no: 'Yes or no?', choice_images: 'Pick the ones that apply',
        rating: 'How would you rate this?', slider: 'Choose a value', grid: 'How often do these happen?',
        email: 'Email address', phone: 'Phone number', uk_mobile: 'Mobile number', uk_postcode: 'Postcode', company_search: 'Company name',
        file: 'Upload your documents', signature: 'Signature',
        heading: 'Section headline', divider: 'Separator', image: 'Picture',
        country: 'Country', address: 'Address', hidden: 'Hidden value',
    };
    const DISPLAY = ['info', 'heading', 'divider', 'image'];
    const S = p => '<svg viewBox="0 0 24 24" aria-hidden="true">' + p + '</svg>';
    const ICONS = {
        country: S('<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>'),
        address: S('<path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>'),
        hidden: S('<path d="M3 3l18 18"/><path d="M10.6 6.1A10 10 0 0 1 12 6c6 0 10 6 10 6a17 17 0 0 1-3.2 3.7M6.6 6.6C3.8 8.4 2 12 2 12s4 6 10 6a9.8 9.8 0 0 0 4.4-1"/>'),
        heading: S('<path d="M6 4v16M18 4v16M6 12h12"/>'), divider: S('<path d="M3 12h18"/><path d="M8 7h8M8 17h8" opacity=".35"/>'),
        image: S('<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-6-6-9 9"/>'),
        pagebreak: S('<path d="M5 3v5h14V3M5 21v-5h14v5"/><path d="M3 12h3M9 12h2M13 12h2M18 12h3"/>'),
        text: S('<path d="M4 7V5h16v2M9 19h6M12 5v14"/>'), textarea: S('<path d="M4 6h16M4 10h16M4 14h16M4 18h10"/>'),
        number: S('<path d="M9 4 7 20M17 4l-2 16M4 9h16M3 15h16"/>'), date: S('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>'),
        info: S('<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>'), radio: S('<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/>'),
        checkbox: S('<rect x="3" y="3" width="18" height="18" rx="3"/><path d="m8 12 3 3 5-6"/>'), dropdown: S('<rect x="3" y="6" width="18" height="12" rx="2"/><path d="m14 11 2 2 2-2"/>'),
        yes_no: S('<path d="m4 12 4 4 8-9"/><path d="m15 15 5 5M20 15l-5 5"/>'), choice_images: S('<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-6-6-9 9"/>'),
        rating: S('<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>'), slider: S('<path d="M3 12h18"/><circle cx="9" cy="12" r="3"/>'),
        grid: S('<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18M15 3v18"/>'),
        email: S('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>'), phone: S('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>'),
        uk_mobile: S('<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>'), uk_postcode: S('<path d="M12 21s7-6 7-12a7 7 0 0 0-14 0c0 6 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/>'),
        company_search: S('<path d="M4 21V5l8-2v18M12 8h8v13M8 8h.01M8 12h.01M8 16h.01M16 12h.01M16 16h.01"/>'), file: S('<path d="M12 16V4M7 9l5-5 5 5M4 16v4h16v-4"/>'),
        signature: S('<path d="M3 17c3-6 5-6 6-3s2 3 4-1 3-4 4 0 2 3 4 2M3 21h18"/>'),
        grip: S('<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>'),
        copy: S('<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/>'),
        trash: S('<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>'), dots: S('<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>'),
    };

    return {
        cfg,
        steps: [],
        stepIx: 0,
        sel: [],
        anchor: null,
        ptab: 'basics',
        search: '',
        compact: localStorage.getItem('fap-builder-compact') === '1',
        layout: 'desktop', // which screen's layout the middle column shows and the Width buttons change
        lockedKeys: new Set(cfg.lockedKeys),
        unlocked: {},
        bulk: null,
        bulkText: '',
        dropTab: null,
        problems: [],
        menu: { open: false, x: 0, y: 0, kind: 'field', step: 0 },
        preview: { open: false, device: 'desktop', stale: false, site: '' },
        confirm: { open: false, title: '', text: '', button: 'OK', danger: false, yes: () => {} },
        toast: { text: '', t: null },
        status: 'saved',
        savedAt: null,
        unpublished: cfg.unpublished,
        clipTick: 0,
        // Undo and redo keep whole copies of the steps.
        history: [],
        future: [],
        last: '',
        pendingPrev: null,
        histTimer: null,
        saveTimer: null,
        saving: false,
        saveAgain: false,

        boot() {
            this.steps = (cfg.steps.length ? cfg.steps : [{ title: 'Step 1', fields: [] }]).map(s => ({ title: s.title || '', fields: (s.fields || []).map(f => ({ ...f, _uid: uid() })) }));
            this.last = JSON.stringify(this.steps);
            this.problems = this.findProblems();
            this.$watch('steps', () => this.changed());
            this.$watch('sel', () => this.render());
            this.$watch('preview.device', () => this.previewScreen());
            this.$nextTick(() => { this.render(); this.makeSortable(); });
        },

        // ---- Drawing the questions ----------------------------------------------------------------------

        icon(type) { return ICONS[type] || ICONS.text; },
        current() { return this.steps[this.stepIx]; },
        total() { return this.steps.reduce((n, s) => n + s.fields.length, 0); },
        all() { return this.steps.flatMap(s => s.fields); },
        byUid(u) { return this.all().find(f => f._uid === u); },
        f() { return this.sel.length === 1 ? this.byUid(this.sel[0]) || null : null; },
        where(u) {
            for (let s = 0; s < this.steps.length; s++) {
                const i = this.steps[s].fields.findIndex(f => f._uid === u);
                if (i >= 0) return [s, i];
            }
            return [-1, -1];
        },

        render() {
            const list = this.$refs.list;
            if (!list) return;
            const step = this.current();
            list.innerHTML = step ? step.fields.map(f => this.fieldHtml(f)).join('') : '';
        },

        fieldHtml(f) {
            const on = this.sel.includes(f._uid);
            const bad = this.problems.some(p => p.uid === f._uid);
            const badges = [];
            if (f.required) badges.push('<span class="fb-badge is-req">Required</span>');
            if (f.visible_if) badges.push('<span class="fb-badge" title="' + esc('Shown only if ' + this.ruleText(f.visible_if)) + '">Only if…</span>');
            if (f.prefill) badges.push('<span class="fb-badge">Filled in when known</span>');
            if (f.scored || (f.options || []).some(o => o.score !== undefined)) badges.push('<span class="fb-badge">Points</span>');
            if (this.lockedKeys.has(f.key)) badges.push('<span class="fb-badge is-live" title="People have answered this question">Live</span>');
            const label = DISPLAY.includes(f.type) ? '' : '<div class="fb-q">' + esc(f.label || 'Untitled question') + (f.required ? ' <span class="fb-star">*</span>' : '') + '</div>';
            const body = this.compact
                ? '<div class="fb-c"><span class="fb-ico">' + this.icon(f.type) + '</span><span class="fb-c-label">' + esc(f.label || 'Untitled') + (f.required ? ' <span class="fb-star">*</span>' : '')
                    + '</span><code class="fb-c-key">' + esc(f.key) + '</code></div>'
                : label + (f.help && !DISPLAY.includes(f.type) ? '<div class="fb-help">' + esc(f.help) + '</div>' : '') + this.mock(f);
            const w = this.widthOn(f, this.layout), width = !this.compact && w !== 'full' ? ' w-' + w : '';
            return '<div class="fb-field' + width + (on ? ' is-sel' : '') + (bad ? ' is-bad' : '') + '" data-uid="' + f._uid + '">'
                + '<span class="fb-handle" title="Drag to move">' + ICONS.grip + '</span>'
                + '<div class="fb-field-body">' + body + (badges.length && !this.compact ? '<div class="fb-badges">' + badges.join('') + '</div>' : '') + '</div>'
                + '<div class="fb-tools">'
                + '<button type="button" data-act="dup" title="Duplicate (Ctrl+D)">' + ICONS.copy + '</button>'
                + '<button type="button" data-act="del" title="Delete (Del)">' + ICONS.trash + '</button>'
                + '<button type="button" data-act="menu" title="More (or right-click)">' + ICONS.dots + '</button></div></div>';
        },

        // A look-alike of the question, so the middle column reads like the real form.
        mock(f) {
            const opts = f.options || [], more = opts.length > 8 ? '<div class="fb-more">+ ' + (opts.length - 8) + ' more</div>' : '';
            const box = (ph, cls = '') => '<div class="fb-input ' + cls + '">' + esc(f.placeholder || ph) + '</div>';
            switch (f.type) {
                case 'info': return '<div class="fb-info">' + esc(f.label) + (f.help ? '<br>' + esc(f.help) : '') + '</div>';
                case 'heading': return '<div class="fb-heading">' + esc(f.label) + '</div>' + (f.help ? '<div class="fb-help">' + esc(f.help) + '</div>' : '');
                case 'divider': return '<hr class="fb-divider">';
                case 'country': return box('Choose a country…', 'is-select');
                case 'address': return box('Start typing your address or postcode', 'is-tall');
                case 'hidden': return '<div class="fb-hidden">' + ICONS.hidden + ' Hidden: ' + esc((cfg.hiddenSources[f.value_from || 'url'] || '') + ((f.value_from || 'url') === 'url' ? ' ?' + (f.param || f.key) + '=' : '')) + '</div>';
                case 'image': return f.src ? '<img class="fb-image" src="' + esc(f.src) + '" alt="' + esc(f.label) + '" referrerpolicy="no-referrer">'
                    : '<div class="fb-image-empty">' + ICONS.image + ' Add the picture\'s web address on the right</div>';
                case 'textarea': return box('', 'is-tall');
                case 'email': return box('name@example.com');
                case 'phone': return box('07123 456789 or +33 6 12 34 56 78');
                case 'uk_mobile': return box('07123 456789');
                case 'uk_postcode': return box('e.g. PR8 1AB');
                case 'company_search': return box('Start typing your company name');
                case 'number': return box('0');
                case 'date': return box('dd / mm / yyyy');
                case 'dropdown': return box('Please choose… (' + opts.length + ' options)', 'is-select');
                case 'yes_no': return '<div class="fb-pills"><span>Yes</span><span>No</span></div>';
                case 'radio': case 'checkbox':
                    return '<div class="fb-choices">' + opts.slice(0, 8).map(o => '<div class="fb-choice"><span class="fb-mark ' + (f.type === 'radio' ? 'is-round' : '') + '"></span>' + esc(o.label)
                        + (o.score !== undefined ? ' <em class="fb-pts">' + esc(o.score) + '</em>' : '') + '</div>').join('') + more + '</div>';
                case 'choice_images':
                    return '<div class="fb-tiles">' + opts.slice(0, 8).map(o => '<div class="fb-tile"><span class="fb-tile-pic">' + esc(o.icon || 'other') + '</span>' + esc(o.label) + '</div>').join('') + more + '</div>';
                case 'rating': {
                    const n = []; for (let i = +f.min; i <= +f.max && n.length < 11; i += Math.max(1, +f.step || 1)) n.push('<span>' + i + '</span>');
                    return '<div class="fb-rate">' + n.join('') + '</div>' + this.ends(f);
                }
                case 'slider': return '<div class="fb-slider"><span class="fb-slider-dot"></span></div><div class="fb-ends"><span>' + esc(f.min) + (f.min_label ? ' ' + esc(f.min_label) : '') + '</span><span>' + esc(f.max) + (f.max_label ? ' ' + esc(f.max_label) : '') + '</span></div>';
                case 'grid':
                    return '<table class="fb-gridt"><tr><th></th>' + opts.slice(0, 6).map(o => '<th>' + esc(o.label) + '</th>').join('') + '</tr>'
                        + (f.rows || []).slice(0, 6).map(r => '<tr><td>' + esc(r.label) + '</td>' + opts.slice(0, 6).map(() => '<td><span class="fb-mark is-round"></span></td>').join('') + '</tr>').join('')
                        + '</table>' + ((f.rows || []).length > 6 ? '<div class="fb-more">+ ' + (f.rows.length - 6) + ' more rows</div>' : '');
                case 'signature': return box('Sign here with your finger or mouse', 'is-sign');
                case 'file': return box('Drop files here or browse (PDF, JPG, PNG, WEBP)', 'is-file');
                default: return box('');
            }
        },
        ends(f) {
            return f.min_label || f.max_label ? '<div class="fb-ends"><span>' + esc(f.min_label || '') + '</span><span>' + esc(f.max_label || '') + '</span></div>' : '';
        },

        ruleText(c) {
            if (!c) return '';
            if (c.all) return c.all.map(x => this.ruleText(x)).join(' and ');
            if (c.any) return c.any.map(x => this.ruleText(x)).join(' or ');
            const q = this.all().find(x => x.key === c.field);
            const name = q ? '"' + q.label + '"' : c.field;
            const opt = v => ((q && (q.options || []).find(o => o.value === v)) || {}).label || v;
            if ('equals' in c) return name + ' is ' + opt(c.equals);
            if ('not_equals' in c) return name + ' is not ' + opt(c.not_equals);
            if ('contains' in c) return name + ' includes ' + opt(c.contains);
            if ('at_least' in c) return name + ' is at least ' + c.at_least;
            if ('at_most' in c) return name + ' is at most ' + c.at_most;
            return name;
        },

        // ---- Drag and drop ------------------------------------------------------------------------------

        makeSortable() {
            const self = this;
            Sortable.create(this.$refs.list, {
                group: { name: 'fap-fields', pull: true, put: true },
                animation: 150, ghostClass: 'fb-ghost', chosenClass: 'fb-chosen', dragClass: 'fb-drag',
                filter: '.fb-tools, .fb-tools *', preventOnFilter: false, fallbackTolerance: 4,
                onEnd(e) {
                    const tab = self.dropTab; self.dropTab = null;
                    if (e.from !== e.to) return;
                    const u = e.item.dataset.uid;
                    if (tab !== null && tab !== self.stepIx) { self.moveToStep(self.sel.includes(u) ? self.sel : [u], tab); return; }
                    const fields = self.current().fields;
                    if (e.oldIndex !== e.newIndex && fields[e.oldIndex]) fields.splice(e.newIndex, 0, fields.splice(e.oldIndex, 1)[0]);
                    self.render();
                },
                onAdd(e) {
                    // A new field from the list on the left: put the list item back and add the field to the data.
                    const type = e.item.dataset.type;
                    if (e.clone && e.clone.parentNode) e.clone.parentNode.replaceChild(e.item, e.clone); else e.item.remove();
                    if (type === 'pagebreak') self.pageBreak(self.stepIx, e.newIndex); else self.insertField(type, self.stepIx, e.newIndex);
                },
            });
            this.$root.querySelectorAll('[data-palette]').forEach(el => Sortable.create(el, {
                group: { name: 'fap-fields', pull: 'clone', put: false }, sort: false, animation: 150, ghostClass: 'fb-ghost',
                onEnd(e) {
                    const tab = self.dropTab; self.dropTab = null;
                    if (e.from === e.to && tab !== null && e.item.dataset.type !== 'pagebreak') self.insertField(e.item.dataset.type, tab, self.steps[tab].fields.length);
                },
            }));
        },

        // ---- Clicking in the middle column ----------------------------------------------------------------

        listClick(e) {
            const el = e.target.closest('.fb-field');
            if (!el) { this.clearSel(); return; }
            const u = el.dataset.uid, act = e.target.closest('[data-act]');
            if (act) {
                e.stopPropagation();
                const set = this.sel.includes(u) ? this.sel : [u];
                if (act.dataset.act === 'dup') this.duplicate(set);
                if (act.dataset.act === 'del') this.remove(set);
                if (act.dataset.act === 'menu') { if (!this.sel.includes(u)) this.sel = [u]; const r = act.getBoundingClientRect(); this.openMenu(r.left, r.bottom + 4, 'field'); }
                return;
            }
            if (e.ctrlKey || e.metaKey) {
                this.sel = this.sel.includes(u) ? this.sel.filter(x => x !== u) : [...this.sel, u];
            } else if (e.shiftKey && this.anchor) {
                const ids = this.current().fields.map(x => x._uid), a = ids.indexOf(this.anchor), b = ids.indexOf(u);
                this.sel = a < 0 ? [u] : ids.slice(Math.min(a, b), Math.max(a, b) + 1);
            } else {
                if (!(this.sel.length === 1 && this.sel[0] === u)) this.ptab = 'basics';
                this.sel = [u];
            }
            this.anchor = u;
            this.bulk = null;
        },
        listDouble(e) { if (e.target.closest('.fb-field')) { this.ptab = 'basics'; this.focusLabel(); } },
        listMenu(e) {
            const el = e.target.closest('.fb-field');
            if (!el) return;
            e.preventDefault(); e.stopPropagation();
            if (!this.sel.includes(el.dataset.uid)) this.sel = [el.dataset.uid];
            this.openMenu(e.clientX, e.clientY, 'field');
        },
        openStepMenu(e, i) { this.menu.step = i; this.openMenu(e.clientX, e.clientY, 'step'); },
        openMenu(x, y, kind) {
            this.menu.kind = kind;
            this.menu.x = Math.max(8, Math.min(x, window.innerWidth - 250));
            this.menu.y = Math.max(8, Math.min(y, window.innerHeight - (kind === 'field' ? 420 : 220)));
            this.menu.open = true;
        },
        closeMenu() { this.menu.open = false; },
        clearSel() { this.sel = []; this.bulk = null; },
        focusLabel() { this.$nextTick(() => { const el = this.$refs.label; if (el) { el.focus(); el.select(); } }); },
        goStep(i) { if (i !== this.stepIx) { this.stepIx = i; this.clearSel(); this.render(); } },

        // ---- Changing the form --------------------------------------------------------------------------

        keysInUse(except) { return new Set(this.all().filter(f => f._uid !== except).map(f => f.key)); },
        uniqueKey(base, except) {
            base = snake(base) || 'question';
            const used = this.keysInUse(except);
            if (!used.has(base)) return base;
            for (let n = 2; ; n++) if (!used.has(base + '_' + n)) return base + '_' + n;
        },
        opt(label, list) {
            let v = snake(label) || 'option', n = 2;
            const used = new Set((list || []).map(o => o.value));
            const base = v; while (used.has(v)) v = base + '_' + n++;
            return { _auto: true, value: v, label };
        },
        newField(type) {
            const f = { _uid: uid(), _autoKey: true, type, label: LABELS[type] || 'New question', key: '' };
            if (['radio', 'checkbox', 'dropdown', 'choice_images'].includes(type)) {
                f.options = [];
                ['Option 1', 'Option 2', 'Option 3'].forEach(l => f.options.push(this.opt(l, f.options)));
                if (type === 'choice_images') f.options.forEach(o => { o.icon = 'other'; });
            }
            if (type === 'grid') {
                f.options = []; ['Never', 'Sometimes', 'Often'].forEach(l => f.options.push(this.opt(l, f.options)));
                f.rows = []; ['First statement', 'Second statement'].forEach(l => f.rows.push(this.opt(l, f.rows)));
            }
            if (type === 'slider') Object.assign(f, { min: 0, max: 10, step: 1 });
            if (type === 'hidden') f.value_from = 'url';
            if (type === 'rating') Object.assign(f, { min: 1, max: 5, step: 1 });
            f.key = this.uniqueKey(f.label);
            return f;
        },
        optLimit(f) { return f && f.type === 'dropdown' ? cfg.limits.dropdownOptions : cfg.limits.options; },
        isDisplay(f) { return !!f && DISPLAY.includes(f.type); },
        // A page break starts a new step: the questions after the chosen place move onto it.
        pageBreak(s, index) {
            if (this.steps.length >= cfg.limits.steps) { this.say('A form can have ' + cfg.limits.steps + ' steps.'); return; }
            const moved = this.steps[s].fields.splice(index);
            this.steps.splice(s + 1, 0, { title: 'Step ' + (s + 2), fields: moved });
            this.stepIx = s + 1;
            this.clearSel();
            this.render();
            this.say(moved.length ? 'New step made. The questions below the break moved onto it.' : 'New step added.');
        },
        addPageBreak() {
            const u = this.f() && this.f()._uid;
            const [s, i] = u ? this.where(u) : [-1, -1];
            this.pageBreak(this.stepIx, s === this.stepIx ? i + 1 : this.current().fields.length);
        },
        addField(type) {
            if (type === 'pagebreak') { this.addPageBreak(); return; }
            const u = this.f() && this.f()._uid;
            const [s, i] = u ? this.where(u) : [-1, -1];
            if (s === this.stepIx) this.insertField(type, s, i + 1);
            else this.insertField(type, this.stepIx, this.current().fields.length);
        },
        insertField(type, s, index) {
            if (!cfg.types[type] || !this.steps[s]) return;
            if (this.steps[s].fields.length >= cfg.limits.fields) { this.say('A step can hold ' + cfg.limits.fields + ' questions. Add another step.'); return; }
            const f = this.newField(type);
            this.steps[s].fields.splice(index, 0, f);
            this.stepIx = s;
            this.sel = [f._uid];
            this.anchor = f._uid;
            this.ptab = 'basics';
            this.focusLabel();
        },
        labelChanged(f) {
            if (f._autoKey && !this.lockedKeys.has(f.key)) f.key = this.uniqueKey(f.label, f._uid);
        },
        setKey(f, value) {
            const k = this.uniqueKey(value || f.label, f._uid);
            f.key = k;
            f._autoKey = false;
            this.render();
        },
        isLocked(f) { return !!f && this.lockedKeys.has(f.key); },
        family(type) { return FAMILIES.find(fam => fam.includes(type)) || [type]; },
        hasOptions(f) { return !!f && cfg.choiceTypes.includes(f.type); },
        isScale(f) { return !!f && (f.type === 'slider' || f.type === 'rating'); },
        // Answer checks (FormSchema::cleanChecks): which types have them, and small helpers for the inputs.
        hasChecks(f) { return !!f; }, // every answerable question can at least have its own error message
        hasAnyCheck(f) { return ['min_length', 'max_length', 'min', 'max', 'whole', 'min_date', 'max_date', 'min_choices', 'max_choices', 'same_as', 'error']
            .some(k => f[k] !== undefined && f[k] !== '' && !((k === 'min' || k === 'max') && this.isScale(f))); },
        setNum(f, k, v, decimals) { const n = decimals ? parseFloat(v) : parseInt(v, 10); f[k] = Number.isFinite(n) ? n : undefined; },
        dateMode(f, k) { return !f[k] ? '' : (f[k] === 'today' ? 'today' : 'date'); },
        setDateMode(f, k, mode) { f[k] = mode === 'today' ? 'today' : (mode === 'date' ? (f[k] && f[k] !== 'today' ? f[k] : new Date().toISOString().slice(0, 10)) : undefined); },
        earlierFields(f) {
            const out = [];
            for (const st of this.steps) { for (const x of st.fields) { if (x._uid === f._uid) return out; if (this.cfg.checks.sameAs.includes(x.type)) out.push({ key: x.key, label: x.label || x.key }); } }
            return out;
        },
        changeType(f, type) {
            if (type === f.type) return;
            if (type === 'choice_images') (f.options || []).forEach(o => { o.icon = o.icon || 'other'; });
            else (f.options || []).forEach(o => { delete o.icon; });
            if (type === 'rating') { f.min = Math.max(0, Math.min(9, +f.min || 1)); f.max = Math.max(f.min + 1, Math.min(10, +f.max || 5)); }
            f.type = type;
        },
        setNum(f, prop, value) {
            let v = Math.round(+value);
            if (!isFinite(v)) return;
            const [lo, hi] = f.type === 'rating' ? [0, 10] : [-100000, 100000];
            v = Math.max(lo, Math.min(hi, v));
            if (prop === 'step') v = Math.max(1, v);
            f[prop] = v;
            if (+f.max <= +f.min) f.max = Math.min(hi, +f.min + 1);
        },

        // Options and grid rows.
        optLabelChanged(list, o) {
            if (o._auto) { const others = list.filter(x => x !== o); o.value = this.opt(o.label, others).value; }
        },
        setScore(o, value) {
            if (value === '' || !isFinite(+value)) delete o.score; else o.score = +value;
            this.render();
        },
        addOpt(f, prop) {
            const list = f[prop], o = this.opt((prop === 'rows' ? 'Row ' : 'Option ') + (list.length + 1), list);
            if (f.type === 'choice_images' && prop === 'options') o.icon = 'other';
            list.push(o);
        },
        removeOpt(list, n) { if (list.length > 1) list.splice(n, 1); },
        moveOpt(list, n, d) { const m = n + d; if (m >= 0 && m < list.length) list.splice(m, 0, list.splice(n, 1)[0]); },
        optsToText(list) { return (list || []).map(o => o.label + (o.score !== undefined ? ' | ' + o.score : '')).join('\n'); },
        applyBulk(f, prop) {
            const old = f[prop] || [], out = [];
            this.bulkText.split('\n').map(l => l.trim()).filter(Boolean).slice(0, this.optLimit(this.f())).forEach(line => {
                const [label, pts] = line.split('|').map(x => x.trim());
                // Keep the stored value of an option whose text is unchanged, so existing answers still match.
                const same = old.find(o => o.label === label && !out.includes(o));
                const o = same ? { ...same } : this.opt(label, out);
                o.label = label;
                if (prop === 'options' && pts !== undefined && pts !== '' && isFinite(+pts)) o.score = +pts; else if (prop === 'options' && pts !== undefined) delete o.score;
                if (f.type === 'choice_images' && prop === 'options') o.icon = o.icon || 'other';
                out.push(o);
            });
            if (!out.length) { this.say('The list is empty.'); return; }
            f[prop] = out;
            this.bulk = null;
        },

        duplicate(uids) {
            const made = [];
            [...uids].reverse().forEach(u => {
                const [s, i] = this.where(u);
                if (s < 0 || this.steps[s].fields.length >= cfg.limits.fields) return;
                const copy = JSON.parse(JSON.stringify(this.steps[s].fields[i]));
                copy._uid = uid(); copy._autoKey = false;
                copy.key = this.uniqueKey(copy.key + '_copy');
                (copy.options || []).forEach(o => delete o._auto);
                this.steps[s].fields.splice(i + 1, 0, copy);
                made.unshift(copy._uid);
            });
            if (made.length) { this.sel = made; this.say(made.length === 1 ? 'Duplicated.' : made.length + ' questions duplicated.'); }
        },
        remove(uids) {
            const n = uids.length;
            const go = () => {
                const gone = new Set(uids);
                this.steps.forEach(s => { s.fields = s.fields.filter(f => !gone.has(f._uid)); });
                this.clearSel();
                this.say(n === 1 ? 'Question deleted. Ctrl+Z brings it back.' : n + ' questions deleted. Ctrl+Z brings them back.');
            };
            if (uids.some(u => this.lockedKeys.has((this.byUid(u) || {}).key))) {
                this.ask('Delete ' + (n === 1 ? 'this question' : 'these questions') + '?', 'People have already answered ' + (n === 1 ? 'it' : 'some of them')
                    + '. Their past answers are kept, but new visitors will not be asked once you publish.', 'Delete', true, go);
            } else go();
        },
        move(uids, d) {
            const fields = this.current().fields;
            const idx = uids.map(u => fields.findIndex(f => f._uid === u)).filter(i => i >= 0).sort((a, b) => a - b);
            if (!idx.length) return;
            if (d < 0 && idx[0] === 0) return;
            if (d > 0 && idx[idx.length - 1] === fields.length - 1) return;
            (d < 0 ? idx : idx.reverse()).forEach(i => fields.splice(i + d, 0, fields.splice(i, 1)[0]));
        },
        moveToStep(uids, s) {
            if (!this.steps[s]) return;
            const moving = uids.map(u => this.byUid(u)).filter(Boolean);
            if (this.steps[s].fields.length + moving.length > cfg.limits.fields) { this.say('That step is full.'); return; }
            const gone = new Set(moving.map(f => f._uid));
            this.steps.forEach(st => { st.fields = st.fields.filter(f => !gone.has(f._uid)); });
            this.steps[s].fields.push(...moving);
            this.clearSel();
            this.say((moving.length === 1 ? 'Moved' : moving.length + ' questions moved') + ' to step ' + (s + 1) + '.');
        },
        moveToNewStep(uids) {
            if (this.steps.length >= cfg.limits.steps) return;
            this.steps.splice(this.stepIx + 1, 0, { title: 'Step ' + (this.stepIx + 2), fields: [] });
            this.moveToStep(uids, this.stepIx + 1);
        },
        setRequired(uids, on) {
            uids.forEach(u => { const f = this.byUid(u); if (f && !DISPLAY.includes(f.type)) { if (on) f.required = true; else delete f.required; } });
        },
        allRequired(uids) { return uids.every(u => (this.byUid(u) || {}).required); },

        // Copy and paste, kept in the browser so questions can go from one form to another.
        copy(uids) {
            const fields = uids.map(u => this.byUid(u)).filter(Boolean);
            localStorage.setItem(CLIP, JSON.stringify(plain(fields)));
            this.clipTick++;
            this.say(fields.length === 1 ? 'Copied.' : fields.length + ' questions copied.');
        },
        hasClip() { this.clipTick; return !!localStorage.getItem(CLIP); },
        paste() {
            let fields;
            try { fields = JSON.parse(localStorage.getItem(CLIP) || '[]'); } catch (e) { fields = []; }
            if (!Array.isArray(fields) || !fields.length) return;
            const step = this.current();
            if (step.fields.length + fields.length > cfg.limits.fields) { this.say('There is not enough room on this step.'); return; }
            const u = this.sel[this.sel.length - 1];
            let at = u ? step.fields.findIndex(f => f._uid === u) + 1 : step.fields.length;
            if (at <= 0) at = step.fields.length;
            const made = fields.filter(f => f && cfg.types[f.type]).map(f => ({ ...f, _uid: uid(), _autoKey: false, key: this.uniqueKey(f.key || f.label) }));
            step.fields.splice(at, 0, ...made);
            this.sel = made.map(f => f._uid);
            this.say(made.length === 1 ? 'Pasted.' : made.length + ' questions pasted.');
        },

        // Steps.
        addStep(at) {
            if (this.steps.length >= cfg.limits.steps) return;
            at = at === undefined ? this.steps.length : at;
            this.steps.splice(at, 0, { title: 'Step ' + (this.steps.length + 1), fields: [] });
            this.stepIx = at;
            this.clearSel();
            this.render();
        },
        moveStep(i, d) {
            const j = i + d;
            if (j < 0 || j >= this.steps.length) return;
            this.steps.splice(j, 0, this.steps.splice(i, 1)[0]);
            this.stepIx = j;
            this.render();
        },
        removeStep(i) {
            if (this.steps.length < 2) return;
            const go = () => { this.steps.splice(i, 1); this.stepIx = Math.min(this.stepIx, this.steps.length - 1); this.clearSel(); this.render(); this.say('Step deleted. Ctrl+Z brings it back.'); };
            const n = this.steps[i].fields.length;
            if (n) this.ask('Delete step ' + (i + 1) + '?', 'Its ' + n + (n === 1 ? ' question goes' : ' questions go') + ' with it.', 'Delete step', true, go); else go();
        },

        // ---- Problems, history and saving ---------------------------------------------------------------

        // The same checks the server makes before saving (FormBuilder::problems), so nothing is ever dropped quietly.
        findProblems() {
            const out = [], seen = new Set();
            const name = f => '"' + ((f.label || '').trim().slice(0, 50) || 'Untitled') + '"';
            const optCheck = (f, list, word) => {
                if (!list || !list.length) return out.push({ uid: f._uid, text: name(f) + ' needs at least one ' + word + '.' });
                const vals = new Set();
                for (const o of list) {
                    if (!snake(o.value || o.label)) return out.push({ uid: f._uid, text: name(f) + ' has a ' + word + ' with no text.' });
                    if (vals.has(o.value)) return out.push({ uid: f._uid, text: name(f) + ' has two ' + word + 's with the same text.' });
                    vals.add(o.value);
                }
            };
            const refs = c => c.all ? c.all.flatMap(refs) : c.any ? c.any.flatMap(refs) : [c.field];
            this.steps.forEach((s, si) => {
                s.fields.forEach(f => {
                    if (!snake(f.key)) out.push({ uid: f._uid, text: name(f) + ' needs a key (Advanced).' });
                    else if (seen.has(f.key)) out.push({ uid: f._uid, text: name(f) + ' has the same key as another question (' + f.key + ').' });
                    if (cfg.choiceTypes.includes(f.type)) optCheck(f, f.options, f.type === 'grid' ? 'column' : 'option');
                    if (f.type === 'grid') optCheck(f, f.rows, 'row');
                    if (f.visible_if && refs(f.visible_if).some(k => !seen.has(k))) {
                        out.push({ uid: f._uid, text: name(f) + ' depends on a question that is missing or comes after it. Move it, or choose "Always show" under Logic.' });
                    }
                    seen.add(f.key);
                });
            });
            if (!this.total()) out.push({ step: this.stepIx, text: 'Add at least one question.' });
            return out;
        },
        goProblem(p) {
            if (p.uid) { const [s] = this.where(p.uid); if (s >= 0) { this.stepIx = s; this.sel = [p.uid]; this.render(); } }
            else if (p.step !== undefined) this.goStep(p.step);
        },

        changed() {
            const now = JSON.stringify(this.steps);
            if (now === this.last) { this.render(); return; }
            if (this.pendingPrev === null) { this.pendingPrev = this.last; this.future = []; }
            clearTimeout(this.histTimer);
            this.histTimer = setTimeout(() => this.flushHistory(), 600);
            this.last = now;
            this.afterChange();
        },
        afterChange() {
            this.problems = this.findProblems();
            this.sel = this.sel.filter(u => this.byUid(u));
            if (this.stepIx >= this.steps.length) this.stepIx = this.steps.length - 1;
            this.render();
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
        undo() {
            this.flushHistory();
            if (!this.history.length) return;
            this.future.push(this.last);
            this.restore(this.history.pop());
        },
        redo() {
            this.flushHistory();
            if (!this.future.length) return;
            this.history.push(this.last);
            this.restore(this.future.pop());
        },
        restore(json) {
            this.last = json;
            this.steps = JSON.parse(json);
            this.afterChange();
        },

        payload() { return JSON.stringify(plain(this.steps.filter(s => s.fields.length))); },
        async save() {
            clearTimeout(this.saveTimer);
            if (this.problems.length) { this.status = 'problems'; return false; }
            if (this.saving) { this.saveAgain = true; return false; }
            this.saving = true; this.status = 'saving';
            const sent = this.last;
            let ok = false;
            try {
                const r = await this.$wire.saveDraft(this.payload());
                ok = !!(r && r.ok);
                if (ok) { this.unpublished = r.unpublished; this.savedAt = new Date(); this.status = this.last === sent ? 'saved' : 'waiting'; }
                else { this.status = 'problems'; this.problems = (r && r.problems || ['It could not be saved.']).map(text => ({ text })); }
            } catch (e) {
                this.status = 'offline';
            }
            this.saving = false;
            if (this.saveAgain || (ok && this.last !== sent)) { this.saveAgain = false; this.saveTimer = setTimeout(() => this.save(), 400); }
            return ok;
        },
        statusText() {
            const t = this.savedAt ? this.savedAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
            return {
                saved: this.savedAt ? 'Draft saved ' + t : (this.unpublished ? 'Draft saved, not live yet' : 'Up to date'),
                waiting: 'Changes waiting…', saving: 'Saving…', problems: 'Not saved: see the list above the form',
                offline: 'Could not save. Check your connection; it will try again.',
            }[this.status] || '';
        },
        leaving(e) { if (this.status !== 'saved') { e.preventDefault(); e.returnValue = ''; } },

        async openPreview() {
            const ok = await this.save();
            this.preview.stale = !ok && this.problems.length > 0;
            this.preview.open = true;
            this.preview.device = this.layout; // open on the screen being laid out
            this.loadPreview();
        },
        loadPreview() {
            const q = new URLSearchParams({ t: Date.now(), vw: PREVIEW_WIDTHS[this.preview.device] });
            if (this.preview.site) q.set('site', this.preview.site);
            this.$refs.frame.src = cfg.previewUrl + '?' + q.toString();
        },
        // Tell the preview which screen it is on, so it uses that layout even when the window is narrower.
        previewScreen() {
            const w = this.$refs.frame && this.$refs.frame.contentWindow;
            if (w) w.postMessage({ fap: 1, type: 'screen', width: PREVIEW_WIDTHS[this.preview.device] }, location.origin);
        },
        askPublish() {
            if (this.problems.length) return;
            this.ask('Publish these questions?', 'They go live straight away. People part way through keep the questions they started with.', 'Publish', false, () => this.publish());
        },
        async publish() {
            this.flushHistory();
            this.status = 'saving';
            try {
                const r = await this.$wire.publishDraft(this.payload());
                if (!r || !r.ok) { this.status = 'problems'; this.problems = (r && r.problems || []).map(text => ({ text })); return; }
                this.lockedKeys = new Set(r.lockedKeys || []);
                this.all().forEach(f => { f._autoKey = false; (f.options || []).forEach(o => delete o._auto); (f.rows || []).forEach(o => delete o._auto); });
                this.last = JSON.stringify(this.steps);
                this.unpublished = false; this.savedAt = new Date(); this.status = 'saved';
                this.render();
                this.say('Published as version ' + r.version + '.');
            } catch (e) { this.status = 'offline'; }
        },

        // ---- Small helpers --------------------------------------------------------------------------------

        snake,
        say(text) { clearTimeout(this.toast.t); this.toast.text = text; this.toast.t = setTimeout(() => { this.toast.text = ''; }, 3200); },
        ask(title, text, button, danger, yes) { Object.assign(this.confirm, { open: true, title, text, button, danger, yes }); },
        // Widths per screen, matching FormSchema::widthOn: thirds become halves on tablets, everything is full on phones,
        // unless set. A question that is full width on desktop stays full everywhere.
        widthOn(f, device) {
            const desk = f.width === 'half' || f.width === 'third' ? f.width : 'full';
            if (device === 'desktop' || desk === 'full') return desk;
            return f['width_' + device] || (device === 'tablet' ? 'half' : 'full');
        },
        widthSet(f, device) { return device === 'desktop' ? !!f.width : !!f['width_' + device]; },
        setWidth(f, v) {
            if (this.layout === 'desktop') {
                f.width = v === 'full' ? undefined : v;
                if (v === 'full') { delete f.width_tablet; delete f.width_phone; }
            } else f['width_' + this.layout] = v;
        },
        resetWidth(f) { delete f['width_' + this.layout]; this.changed(); this.render(); },
        setLayout(d) { this.layout = d; this.render(); },
        setCompact() { localStorage.setItem('fap-builder-compact', this.compact ? '1' : '0'); this.render(); },
        typeShown(type) { const q = this.search.trim().toLowerCase(); return !q || (cfg.types[type] || '').toLowerCase().includes(q) || type.includes(q); },
        groupShown(types) { return types.some(t => this.typeShown(t)); },

        key(e) {
            const mod = e.ctrlKey || e.metaKey, k = e.key.toLowerCase();
            if (mod && k === 's') { e.preventDefault(); this.flushHistory(); this.save(); return; }
            if (e.key === 'Escape') { if (this.menu.open) this.closeMenu(); else if (!this.preview.open && !this.confirm.open && !isTyping(e.target)) this.clearSel(); return; }
            if (isTyping(e.target) || this.preview.open || this.confirm.open) return;
            if (mod && k === 'z' && !e.shiftKey) { e.preventDefault(); this.undo(); }
            else if (mod && (k === 'y' || (k === 'z' && e.shiftKey))) { e.preventDefault(); this.redo(); }
            else if (mod && k === 'c' && this.sel.length) { e.preventDefault(); this.copy(this.sel); }
            else if (mod && k === 'v') { e.preventDefault(); this.paste(); }
            else if (mod && k === 'd' && this.sel.length) { e.preventDefault(); this.duplicate(this.sel); }
            else if (mod && k === 'a') { e.preventDefault(); this.sel = this.current().fields.map(f => f._uid); }
            else if ((e.key === 'Delete' || e.key === 'Backspace') && this.sel.length) { e.preventDefault(); this.remove(this.sel); }
            else if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown') && this.sel.length) { e.preventDefault(); this.move(this.sel, e.key === 'ArrowUp' ? -1 : 1); }
            else if (!e.altKey && this.sel.length && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) {
                const ids = this.current().fields.map(f => f._uid);
                if (!ids.length) return;
                e.preventDefault();
                const i = ids.indexOf(this.sel[this.sel.length - 1]);
                const n = i < 0 ? 0 : Math.max(0, Math.min(ids.length - 1, i + (e.key === 'ArrowUp' ? -1 : 1)));
                this.sel = [ids[n]]; this.anchor = ids[n];
                const el = this.$refs.list.querySelector('[data-uid="' + ids[n] + '"]');
                if (el) el.scrollIntoView({ block: 'nearest' });
            }
        },
    };
};
