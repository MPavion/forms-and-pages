<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $form->headline }} | {{ $form->brandName() }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/surveyjs/survey-core.min.css') }}">
    @include('forms._device')
    <style>
        :root { --brand: {{ $form->colour() }}; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: {!! $form->fontStack() !!}; background: #f5f6f8; color: #1f2933; }
        header { background: #fff; border-bottom: 3px solid var(--brand); }
        .bar { max-width: 860px; margin: 0 auto; padding: 14px 16px; display: flex; align-items: center; gap: 12px; }
        .bar img { max-height: 48px; max-width: 200px; object-fit: contain; }
        .bar .name { font-weight: 700; font-size: 1.1rem; }
        main { max-width: 860px; margin: 0 auto; padding: 24px 16px 40px; }
        h1, h2 { font-family: var(--fap-host-font, {!! $form->headingFontStack() !!}); }
        h1 { font-size: 1.6rem; margin: 0 0 6px; }
        .intro { margin: 0 0 18px; color: #52606d; }
        .done { background: #fff; border-radius: 12px; padding: 28px; border-left: 5px solid var(--brand); }
        .done h2 { margin-top: 0; }
        .result { margin-bottom: 16px; }
        .result .score { color: #3e4c59; }
        .captcha-msg { color: #b42318; margin: 8px 0 0; }
        .hp { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
        .ch-wrap { position: relative; }
        .ch-list { position: absolute; z-index: 20; left: 0; right: 0; background: #fff; border: 1px solid #d0d5dd; border-radius: 8px; margin: 4px 0 0; padding: 0; list-style: none; max-height: 280px; overflow: auto; box-shadow: 0 8px 24px rgba(0,0,0,.1); }
        .ch-list li { padding: 10px 12px; cursor: pointer; border-bottom: 1px solid #f0f2f4; }
        .ch-list li:hover, .ch-list li.active { background: #f3f6ff; }
        .ch-list small { display: block; color: #6b7785; }
        .ch-match { margin-top: 8px; color: #1a7f37; font-size: .9rem; }
        .have-files { margin-top: 8px; font-size: .9rem; color: #52606d; }
        footer { text-align: center; font-size: .8rem; color: #7b8794; padding: 0 16px 30px; line-height: 1.6; }
        footer a, .trust a { color: inherit; }
        .welcome { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; background: #fff; border: 1px solid #e3e8ee; border-left: 4px solid var(--brand); border-radius: 12px; padding: 12px 16px; margin: 0 0 16px; }
        .welcome[hidden] { display: none; }
        .welcome button { background: none; border: 0; padding: 4px 0; font: inherit; color: var(--brand); text-decoration: underline; cursor: pointer; }
        .trust { display: flex; gap: 12px; background: #fff; border-radius: 12px; padding: 14px 16px; margin-top: 18px; border: 1px solid #e3e8ee; font-size: .9rem; color: #3e4c59; }
        .trust svg { flex: none; width: 28px; height: 28px; color: var(--brand); }
        .trust ul { margin: 6px 0 0; padding-left: 18px; }
        .fap-note { margin: 8px var(--sd-base-padding, 16px) 16px; white-space: normal; font-size: .92rem; color: #3e4c59; background: #f3f6ff; border-radius: 8px; padding: 8px 12px; }
        .fap-total { margin: 8px var(--sd-base-padding, 16px) 16px; font-weight: 700; font-size: 1.05rem; }
        .fap-times { margin: 0 var(--sd-base-padding, 16px); padding: 12px 0 20px; }
        .fap-times .fap-note { margin: 0; }
        .fap-day { font: inherit; width: 100%; max-width: 340px; padding: 11px 12px; border: 1px solid #9aa5b1; border-radius: 8px; background: #fff; color: #1f2933; }
        .fap-slots { display: grid; grid-template-columns: repeat(auto-fill, minmax(84px, 1fr)); gap: 8px; margin-top: 12px; }
        .fap-slots button { font: inherit; min-height: 44px; border: 1px solid #9aa5b1; border-radius: 8px; background: #fff; color: #1f2933; cursor: pointer; }
        .fap-slots button[aria-pressed="true"] { border: 2px solid #1f2933; font-weight: 700; background: #eef2f6; }
        .fap-slots button[aria-pressed="true"]::before { content: "✓ "; }
        .fap-total s { color: #7b8794; font-weight: 400; margin-right: 6px; }
        .linkish { background: none; border: 0; padding: 4px 0; font: inherit; font-size: .9rem; color: #52606d; text-decoration: underline; cursor: pointer; }
        .pay { background: #fff; border-radius: 12px; padding: 20px; border: 1px solid #e3e8ee; }
        .pay[hidden] { display: none; }
        .pay h2 { margin-top: 0; } .pay-note { color: #52606d; font-size: .9rem; }
        .later { margin: 4px 0 8px; }
        .later form { background: #fff; border: 1px solid #e3e8ee; border-radius: 12px; padding: 14px 16px; margin-top: 6px; }
        .later form[hidden] { display: none; }
        .later label { display: block; font-weight: 600; margin-bottom: 6px; }
        .later-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .later-row input { flex: 1 1 220px; font: inherit; padding: 10px 12px; border: 1px solid #9aa5b1; border-radius: 8px; }
        .later-row button { font: inherit; font-weight: 600; padding: 10px 16px; border: 0; border-radius: 8px; background: var(--brand); color: #fff; cursor: pointer; }
        .later-row button:disabled { opacity: .6; }
        .later-note { margin: 8px 0 0; font-size: .85rem; color: #52606d; }
        .later-msg { margin: 8px 0 0; overflow-wrap: anywhere; } .later-msg.is-error { color: #b42318; }
        body.embed { background: transparent; }
        body.embed main { padding: 0 0 16px; max-width: none; }
        body.embed footer { padding-bottom: 8px; }
    </style>
    @if ($form->style() === 'sketch')<link rel="stylesheet" href="{{ route('forms.style', [$form->slug, 'sketch.css']) }}">@endif
</head>
<body @class(['embed' => $embed, 'look-sketch' => $form->style() === 'sketch', 'look-plain' => $form->style() === 'plain', 'look-quiz' => $form->isQuiz(), 'motion-'.$form->motion() => true])>
@unless ($embed)
<header><div class="bar">
    @if ($form->logo())<img src="{{ $form->logo() }}" alt="{{ $form->brandName() }}" referrerpolicy="no-referrer" onerror="this.remove()">@endif
    <span class="name">{{ $form->brandName() }}</span>
</div></header>
@endunless
<main>
    @if ($done)
        @if ($entry->hasResults())
            @if ($cover = $form->coverPicture($entry->steps()))<figure class="fap-image fap-cover"><img src="{{ $cover }}" alt="" referrerpolicy="no-referrer"></figure>@endif
            <h1>{{ $form->headline }}</h1>
            <p class="intro">{{ $form->thank_you ?: 'Thank you for completing it. Here are your results.' }}</p>
            @foreach ($entry->scores['results'] as $r)
                <div class="done result">
                    <h2>{{ $r['title'] }}</h2>
                    @if ($line = \App\Services\Forms\FormScoring::scoreLine($r, $entry->scores))<p class="score"><strong>{{ $line }}</strong></p>@endif
                    {!! \App\Services\Forms\FormScoring::html((string) $r['text']) !!}
                </div>
            @endforeach
            <p class="intro">This page is private to you. Keep the link if you want to come back to your results.</p>
        @else
            <div class="done"><h2>Thank you</h2><p>{{ \App\Services\Orders\OrderDesk::thanks($entry, $form->thank_you ?: 'We have your details and will be in touch shortly.') }}</p></div>
        @endif
        @if ($report ?? null)@include('forms.partials.report', ['report' => $report])@endif
    @else
        <h1>{{ $uploadOnly ? 'Upload your documents' : $form->headline }}</h1>
        @if (! $uploadOnly && $form->intro)<p class="intro">{{ $form->intro }}</p>@endif
        @if ($uploadOnly && $files->isNotEmpty())<p class="intro">We already have: {{ $files->pluck('name')->implode(', ') }}</p>@endif
        <div class="hp" aria-hidden="true"><label>Website <input type="text" id="website_hp" tabindex="-1" autocomplete="off"></label></div>
        <div id="fap-welcome" class="welcome" role="status" hidden><span id="fap-welcome-text"></span><button type="button" id="fap-not-you">Not you?</button></div>
        <div id="form"></div>
        @if ($cfg['later'] ?? null)
            <div class="later">
                <button type="button" id="fap-later-open" class="linkish" aria-expanded="false" aria-controls="fap-later">Save and finish later</button>
                <form id="fap-later" hidden novalidate>
                    <label for="fap-later-email">Where should we email your link?</label>
                    <div class="later-row"><input type="email" id="fap-later-email" autocomplete="email" maxlength="190" placeholder="name@example.com"><button type="submit">Email my link</button></div>
                    <p class="later-note">We use this address only to send you the link.</p>
                </form>
                <p id="fap-later-msg" class="later-msg" role="status" hidden></p>
            </div>
        @endif
        <div id="fap-pay" class="pay" hidden><h2>Payment</h2><p class="pay-note">Pay securely by card. Your card details go straight to Stripe and never reach us.</p><div id="fap-pay-box"></div><button type="button" id="fap-pay-back" class="linkish">Back to the form</button></div>
        <div id="fap-captcha"></div><p id="fap-captcha-msg" class="captcha-msg" role="alert" hidden></p>
        <div class="trust" role="note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5z"/><path d="M9 12l2 2 4-4"/></svg>
            <div><strong>Your information is private and confidential</strong>
                <ul>
                    <li>Sent over an encrypted connection and stored securely, never on a public server.</li>
                    <li>Used only for this enquiry{{ $form->consentLabel() ? ', and shared only as you agree below' : '' }}. Never sold.</li>
                    <li>Any documents you upload are permanently deleted after {{ $form->delete_files_after_days }} days.</li>
                </ul>
                <a href="{{ $form->privacyUrl() }}" target="_blank" rel="noopener">Read our privacy notice</a>
            </div>
        </div>
        <div id="thanks" class="done" hidden><h2>Thank you</h2><p id="thanks-text"></p><p id="thanks-more" hidden>When you have your documents to hand, you can upload them with the secure link we have just emailed you, or come back to this page.</p></div>
    @endif
</main>
<footer>
    {{ $form->controller() }}{{ $form->controllerDetails() ? ' · '.$form->controllerDetails() : '' }}<br>
    @if ($form->privacyContact())Questions about your data: <a href="mailto:{{ $form->privacyContact() }}">{{ $form->privacyContact() }}</a> · @endif
    <a href="{{ $form->privacyUrl() }}" target="_blank" rel="noopener">Privacy notice</a>
</footer>
@unless ($done)
<script src="{{ asset('vendor/surveyjs/survey.core.min.js') }}"></script>
<script src="{{ asset('vendor/surveyjs/survey-js-ui.min.js') }}"></script>
<script>
(function () {
    const cfg = {!! json_encode($cfg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!};
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const tellHost = msg => { if (window.parent !== window) window.parent.postMessage(Object.assign({ fap: 1 }, msg), '*'); };
    // Esc closes the host's pop-up, unless it was meant for a field or an open list inside the form.
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape' || e.defaultPrevented) return;
        const t = e.target;
        if (t && t.closest && t.closest('input, textarea, select, [role=combobox], [role=listbox], .sv-popup')) return;
        tellHost({ type: 'escape' });
    });
    const hp = () => document.getElementById('website_hp').value;
    const post = (url, body) => fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });

    const survey = new Survey.Model(cfg.survey);
    const theme = { '--sjs-primary-backcolor': cfg.colour, '--sjs-primary-backcolor-dark': cfg.colour, '--sjs-primary-backcolor-light': cfg.colour + '22', '--sjs-general-backcolor-dim': '#f5f6f8' };
    survey.applyTheme({ cssVariables: theme });
    // The host page's own style (embed.js reads --fap-colour, --fap-font, --fap-radius, --fap-background and --fap-text
    // from the page). Each value is checked, so the page can only change these five things.
    window.addEventListener('message', e => {
        const d = e.data;
        if (window.parent === window || e.source !== window.parent || !d || d.fap !== 1 || d.type !== 'style' || typeof d.vars !== 'object') return;
        const ok = (k, re) => typeof d.vars[k] === 'string' && re.test(d.vars[k].trim()) ? d.vars[k].trim() : null;
        const colourRe = /^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%\/]+\)|hsla?\([\d\s.,%\/deg]+\))$/i;
        const c = ok('colour', colourRe), f = ok('font', /^[\w\s,'"-]{1,200}$/), r = ok('radius', /^\d{1,2}(\.\d+)?(px|rem|em)$/),
            bg = ok('background', /^(transparent|#[0-9a-f]{3,8}|rgba?\([\d\s.,%\/]+\)|hsla?\([\d\s.,%\/deg]+\))$/i), t = ok('text', colourRe);
        const root = document.documentElement.style;
        if (c) { Object.assign(theme, { '--sjs-primary-backcolor': c, '--sjs-primary-backcolor-dark': c, '--sjs-primary-backcolor-light': 'color-mix(in srgb, ' + c + ' 13%, transparent)' }); root.setProperty('--brand', c); }
        if (f) { theme['--sjs-font-family'] = f; document.body.style.fontFamily = f; root.setProperty('--fap-host-font', f); }
        if (r) { theme['--sjs-corner-radius'] = r; }
        if (bg) { theme['--sjs-general-backcolor-dim'] = bg; }
        if (t) { theme['--sjs-general-forecolor'] = t; document.body.style.color = t; }
        survey.applyTheme({ cssVariables: theme });
        tellHost({ type: 'height', height: document.body.scrollHeight });
    });
    survey.data = cfg.answers;
    if (cfg.startPage > 0 && survey.visiblePages[cfg.startPage]) survey.currentPage = survey.visiblePages[cfg.startPage];

    // "Remember me": a key kept in this browser (per website) fills in their name and email next time.
    const R = cfg.remember, STORE = 'fap-remember', TICK = '_fap_remember';
    let recalled = null;
    const storedKey = () => { try { const v = JSON.parse(localStorage.getItem(STORE) || 'null'); return v && typeof v.key === 'string' ? v.key : null; } catch (e) { return null; } };
    const keepKey = key => { try { if (key) localStorage.setItem(STORE, JSON.stringify({ key })); else localStorage.removeItem(STORE); } catch (e) {} };
    const plain = () => {
        const d = Object.assign({}, survey.data); survey.getAllQuestions().forEach(q => { if (q.getType() === 'file') delete d[q.name]; });
        delete d[TICK];
        if (recalled) Object.assign(d, recalled.values);
        return d;
    };
    if (R) {
        const emailQ = survey.getQuestionByName(R.emailKey);
        let tick = null;
        if (emailQ && emailQ.page) {
            tick = emailQ.page.addNewQuestion('checkbox', TICK, emailQ.page.elements.indexOf(emailQ) + 1);
            tick.titleLocation = 'hidden';
            tick.title = 'Remember me';
            tick.choices = [{ value: 'yes', text: 'Remember me on this device, so I can skip my details on other forms here' }];
        }
        const box = document.getElementById('fap-welcome');
        const show = (on, values) => Object.keys(values).forEach(k => {
            const q = survey.getQuestionByName(k); if (!q) return;
            q.visible = !on; if (!on && q.page) q.page.visible = true;
        });
        const apply = r => {
            recalled = { name: r.name || '', values: r.values || {} };
            Object.keys(recalled.values).forEach(k => survey.setValue(k, recalled.values[k]));
            show(true, recalled.values);
            if (tick) tick.visible = false;
            if (survey.currentPage && !survey.currentPage.isVisible && survey.visiblePages[0]) survey.currentPage = survey.visiblePages[0];
            document.getElementById('fap-welcome-text').textContent = recalled.name ? 'Welcome back, ' + recalled.name + '. We\'ll use your saved details.' : 'Welcome back. We\'ll use your saved details.';
            box.hidden = false;
            tellHost({ type: 'height', height: document.body.scrollHeight });
        };
        document.getElementById('fap-not-you').addEventListener('click', () => {
            const key = storedKey(); keepKey(null);
            post(R.forget, { key: key || '' });
            const values = recalled ? recalled.values : {};
            recalled = null;
            Object.keys(values).forEach(k => survey.clearValue(k));
            show(false, values);
            if (tick) tick.visible = true;
            box.hidden = true;
            if (emailQ && emailQ.page) survey.currentPage = emailQ.page;
            if (emailQ) emailQ.focus();
        });
        if (R.recalled) apply(R.recalled);
        else if (storedKey() && !survey.data[R.emailKey]) {
            post(R.recall, { key: storedKey() }).then(r => r.json()).then(j => { if (j.ok) apply(j); else keepKey(null); }).catch(() => {});
        }
    }
    const pageNo = () => survey.pages.indexOf(survey.currentPage) + 1;
    let timer = null;
    const save = () => { if (cfg.uploadOnly) return; clearTimeout(timer); timer = setTimeout(() => post(cfg.urls.save, { answers: plain(), page: pageNo(), website_hp: hp() }), 1200); };
    survey.onValueChanged.add(save);
    survey.onCurrentPageChanged.add(() => { clearTimeout(timer); post(cfg.urls.save, { answers: plain(), page: pageNo(), website_hp: hp() }); tellHost({ type: 'page' }); window.fapMotion && window.fapMotion(); });

    // "Save and finish later": saves what they have typed and emails them their private link.
    const later = document.getElementById('fap-later');
    if (cfg.later && later) {
        const open = document.getElementById('fap-later-open'), email = document.getElementById('fap-later-email'), msg = document.getElementById('fap-later-msg');
        const resize = () => tellHost({ type: 'height', height: document.body.scrollHeight });
        const say = (text, bad) => { msg.textContent = text; msg.classList.toggle('is-error', !!bad); msg.hidden = false; resize(); };
        open.addEventListener('click', () => {
            later.hidden = !later.hidden; open.setAttribute('aria-expanded', String(!later.hidden)); msg.hidden = true;
            if (!later.hidden) {
                const known = survey.getAllQuestions().find(q => q.inputType === 'email' && q.value);
                if (known && !email.value) email.value = known.value;
                email.focus();
            }
            resize();
        });
        later.addEventListener('submit', async e => {
            e.preventDefault();
            const button = later.querySelector('button'); button.disabled = true; clearTimeout(timer);
            try {
                const r = await post(cfg.later, { email: email.value, answers: plain(), page: pageNo(), website_hp: hp() }), j = await r.json().catch(() => ({}));
                if (r.ok && j.ok) { later.hidden = true; open.setAttribute('aria-expanded', 'false'); say('Saved. We have emailed your link, so you can close this page.'); }
                else say(r.status === 429 ? 'Please wait a minute and try again.' : (j.error || 'Sorry, that did not work. Please try again.') + (j.link && /Copy the link/.test(j.error || '') ? ' ' + j.link : ''), true);
            } catch (err) { say('Sorry, that did not work. Please try again.', true); }
            button.disabled = false;
        });
        survey.onComplete.add(() => { later.parentElement.hidden = true; });
    }

    // Real postcodes only (checked with postcodes.io) before moving on.
    survey.onServerValidateQuestions.add(async (s, opt) => {
        for (const key of cfg.postcodeFields) {
            if (opt.data[key] === undefined || !opt.data[key]) continue;
            try { const r = await (await fetch(cfg.urls.postcode + '?postcode=' + encodeURIComponent(opt.data[key]))).json();
                if (!r.valid) opt.errors[key] = 'Please enter a valid UK postcode (e.g. M1 1AA).'; } catch (e) {}
        }
        opt.complete();
    });

    // Files go straight to our private storage.
    survey.onUploadFiles.add((s, opt) => {
        const fd = new FormData(); fd.append('field', opt.name); opt.files.forEach(f => fd.append('files[]', f));
        fetch(cfg.urls.upload, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: fd })
            .then(r => r.ok ? r.json() : Promise.reject(r))
            .then(j => opt.callback(opt.files.map((f, i) => ({ file: f, content: (j.files[i] || {}).name || f.name }))))
            .catch(() => opt.callback([], ['Sorry, that upload did not work. Please use PDF, JPG, PNG or WEBP files under 10 MB.']));
    });

    // Company search from Companies House, filling in the company number, building and postcode.
    survey.onAfterRenderQuestion.add((s, opt) => {
        if (!cfg.companyFields.includes(opt.question.name)) return;
        const input = opt.htmlElement.querySelector('input'); if (!input || input.dataset.ch) return;
        input.dataset.ch = '1'; input.setAttribute('autocomplete', 'off');
        const wrap = input.parentElement; wrap.classList.add('ch-wrap');
        const list = document.createElement('ul'); list.className = 'ch-list'; list.hidden = true; wrap.appendChild(list);
        const badge = document.createElement('div'); badge.className = 'ch-match'; opt.htmlElement.appendChild(badge);
        if (survey.getValue('company_number')) badge.textContent = '✓ Matched: ' + (survey.getValue(opt.question.name) || '') + ' (' + survey.getValue('company_number') + ')';
        let t = null, results = [], active = -1;
        const pick = r => {
            survey.setValue(opt.question.name, r.name); survey.setValue('company_number', r.number);
            if (cfg.postcodeKey && r.postcode) survey.setValue(cfg.postcodeKey, r.postcode);
            if (cfg.buildingKey && r.address) survey.setValue(cfg.buildingKey, r.address.split(',')[0].trim());
            badge.textContent = '✓ Matched: ' + r.name + ' (' + r.number + ')' + (r.postcode ? '. Site postcode ' + r.postcode + ': change it below if you operate from a different site.' : '');
            list.hidden = true; input.value = r.name;
        };
        const draw = () => { list.innerHTML = ''; results.forEach((r, i) => { const li = document.createElement('li'); if (i === active) li.className = 'active';
            li.innerHTML = '<strong></strong><small></small>'; li.firstChild.textContent = r.name; li.lastChild.textContent = r.number + ' · ' + r.address;
            li.addEventListener('mousedown', e => { e.preventDefault(); pick(r); }); list.appendChild(li); }); list.hidden = results.length === 0; };
        input.addEventListener('input', () => { clearTimeout(t); badge.textContent = ''; survey.setValue('company_number', null); const q = input.value.trim();
            if (q.length < 2) { results = []; draw(); return; }
            t = setTimeout(() => fetch(cfg.urls.companies + '?q=' + encodeURIComponent(q)).then(r => r.json()).then(j => { results = j.results || []; active = -1; draw(); }).catch(() => {}), 320); });
        input.addEventListener('keydown', e => { if (list.hidden) return;
            if (e.key === 'ArrowDown') { active = Math.min(active + 1, results.length - 1); draw(); e.preventDefault(); }
            else if (e.key === 'ArrowUp') { active = Math.max(active - 1, 0); draw(); e.preventDefault(); }
            else if (e.key === 'Enter' && results[active]) { pick(results[active]); e.preventDefault(); } });
        input.addEventListener('blur', () => setTimeout(() => { list.hidden = true; }, 150));
    });

    // Address lookup: suggestions from a postcode or the first line as people type. They can always type it all themselves.
    survey.onAfterRenderQuestion.add((s, opt) => {
        if (!(cfg.addressFields || []).includes(opt.question.name)) return;
        const input = opt.htmlElement.querySelector('textarea'); if (!input || input.dataset.addr) return;
        input.dataset.addr = '1'; input.setAttribute('autocomplete', 'off');
        const wrap = input.parentElement; wrap.classList.add('ch-wrap');
        const list = document.createElement('ul'); list.className = 'ch-list'; list.hidden = true; list.setAttribute('role', 'listbox'); wrap.appendChild(list);
        let t = null, results = [], active = -1;
        const pick = r => { survey.setValue(opt.question.name, r.address); input.value = r.address; list.hidden = true; };
        const draw = () => { list.innerHTML = ''; results.forEach((r, i) => { const li = document.createElement('li'); if (i === active) li.className = 'active';
            li.setAttribute('role', 'option'); li.textContent = r.label; li.addEventListener('mousedown', e => { e.preventDefault(); pick(r); }); list.appendChild(li); });
            if (results.length) { const li = document.createElement('li'); li.innerHTML = '<small>Not listed? Just type your address.</small>'; li.addEventListener('mousedown', e => { e.preventDefault(); list.hidden = true; }); list.appendChild(li); }
            list.hidden = results.length === 0; };
        input.addEventListener('input', () => { clearTimeout(t); const q = input.value.trim();
            if (q.length < 3 || q.includes('\n')) { results = []; draw(); return; }
            t = setTimeout(() => fetch(cfg.urls.address + '?q=' + encodeURIComponent(q)).then(r => r.json()).then(j => { results = j.results || []; active = -1; draw(); }).catch(() => {}), 350); });
        input.addEventListener('keydown', e => { if (list.hidden) return;
            if (e.key === 'ArrowDown') { active = Math.min(active + 1, results.length - 1); draw(); e.preventDefault(); }
            else if (e.key === 'ArrowUp') { active = Math.max(active - 1, 0); draw(); e.preventDefault(); }
            else if (e.key === 'Enter' && results[active]) { pick(results[active]); e.preventDefault(); }
            else if (e.key === 'Escape') { list.hidden = true; } });
        input.addEventListener('blur', () => setTimeout(() => { list.hidden = true; }, 150));
    });

    // Paid order forms: "Is this your business?", the price as they choose, and the invitation code box.
    // The server prices the order again and checks the business and code; this only shows people where they stand.
    const O = cfg.order;
    let manual = false, codeOk = !!(O && O.code && O.code.invited);
    const money = p => '£' + (p / 100).toFixed(2);
    const showTotal = () => {
        if (!O) return;
        const chosen = survey.getValue(O.key) || [];
        const full = O.base.price_pence + O.options.filter(o => chosen.includes(o.value)).reduce((a, o) => a + o.price_pence, 0);
        const el = document.getElementById('fap-total');
        if (el) {
            if (manual) el.textContent = 'You pay nothing now. We will check your premises by hand first.';
            else if (codeOk) { el.innerHTML = '<s></s><span></span>'; el.firstChild.textContent = money(full); el.lastChild.textContent = 'Your invitation covers it: £0.00'; }
            else el.textContent = 'Total: ' + money(full) + ', one payment';
        }
        survey.completeText = manual || codeOk ? 'Send my order' : 'Pay ' + money(full);
    };
    // Everyone who orders gets the emails that explain their report (Martin, 2026-12-21), so the old tick box is a note.
    const showEmails = el => {
        el.querySelectorAll('.sd-question__header, .sd-question__content').forEach(x => { x.hidden = true; });
        if (el.querySelector('.fap-emails-note')) return;
        const n = document.createElement('div'); n.className = 'fap-note fap-emails-note';
        n.textContent = 'After your report, we will send you a few short emails that explain it, one part at a time. You can stop them at any time.'; el.appendChild(n);
    };
    if (O) {
        survey.onAfterRenderQuestion.add((s, opt) => {
            const name = opt.question.name;
            if (O.emails && name === O.emails) showEmails(opt.htmlElement);
            if (name === O.key && !document.getElementById('fap-total')) {
                const t = document.createElement('div'); t.id = 'fap-total'; t.className = 'fap-total'; t.setAttribute('aria-live', 'polite'); opt.htmlElement.appendChild(t); showTotal();
            }
            if (O.premises && name === O.premises.key && !document.getElementById('fap-premises-note')) {
                const n = document.createElement('div'); n.id = 'fap-premises-note'; n.className = 'fap-note'; n.hidden = true; n.setAttribute('aria-live', 'polite'); opt.htmlElement.appendChild(n); lookup();
            }
            if (O.code && name === O.code.key && !opt.htmlElement.dataset.code) {
                opt.htmlElement.dataset.code = '1';
                const input = opt.htmlElement.querySelector('input');
                const msg = document.createElement('div'); msg.className = 'fap-note'; msg.hidden = true; opt.htmlElement.appendChild(msg);
                const body = opt.htmlElement.querySelector('.sd-question__content') || input?.parentElement;
                if (O.code.invited) { // arrived with ?code=: never show the code itself
                    if (body) body.hidden = true; const h = opt.htmlElement.querySelector('.sd-question__header'); if (h) h.hidden = true;
                    msg.textContent = 'Your invitation has been applied.'; msg.hidden = false; showTotal();
                    return;
                }
                if (O.code.ended) { // the invitation in their link has run out or been used
                    const n = document.createElement('div'); n.className = 'fap-note'; n.textContent = 'Your invitation has ended or has already been used. Reply to the email it came in and we will send you a new one.';
                    opt.htmlElement.prepend(n);
                }
                if (body && !survey.getValue(name)) {
                    body.hidden = true; const h = opt.htmlElement.querySelector('.sd-question__header'); if (h) h.hidden = true;
                    const link = document.createElement('button'); link.type = 'button'; link.className = 'linkish'; link.textContent = 'Have a coupon code?';
                    link.addEventListener('click', () => { body.hidden = false; if (h) h.hidden = false; link.remove(); input && input.focus(); });
                    opt.htmlElement.prepend(link);
                }
                let t = null;
                const check = () => { clearTimeout(t); const v = (survey.getValue(name) || '').trim(); codeOk = false; msg.hidden = true; showTotal();
                    if (v.length < 4) return;
                    t = setTimeout(() => post(O.code.url, { code: v }).then(r => r.json()).then(j => { codeOk = !!j.valid; msg.textContent = codeOk ? 'Code accepted.' : 'That code is not valid, or it has already been used.'; msg.hidden = false; showTotal(); }).catch(() => {}), 500); };
                survey.onValueChanged.add((s2, o2) => { if (o2.name === name) check(); });
                if (survey.getValue(name)) check();
            }
        });
        // "Is this your business?": matches from Martin's Leads for the name and postcode, with the records we hold.
        let lt = null, reportable = {};
        const lookup = () => {
            if (!O.premises) return;
            const q = survey.getQuestionByName(O.premises.key); if (!q) return;
            const name = (survey.getValue(O.premises.name) || '').trim(), pc = (survey.getValue(O.premises.postcode) || '').trim();
            clearTimeout(lt);
            if (name.length < 2 || pc.length < 5) return;
            lt = setTimeout(() => fetch(O.premises.url + '?name=' + encodeURIComponent(name) + '&postcode=' + encodeURIComponent(pc)).then(r => r.json()).then(j => {
                reportable = {};
                const choices = (j.matches || []).map(m => { reportable[m.ref] = m.reportable;
                    return { value: m.ref, text: m.name + (m.address ? ', ' + m.address : '') + (m.records && m.records.length ? ' (' + m.records.join(', ') + ')' : '') }; });
                q.choices = choices.concat([{ value: 'none', text: O.premises.none }]);
                const v = survey.getValue(O.premises.key); if (v && v !== 'none' && !(v in reportable)) survey.clearValue(O.premises.key);
                if (!choices.length) survey.setValue(O.premises.key, 'none');
                premisesNote();
                tellHost({ type: 'height', height: document.body.scrollHeight });
            }).catch(() => {}), 600);
        };
        const premisesNote = () => {
            const v = survey.getValue(O.premises.key), n = document.getElementById('fap-premises-note');
            manual = !!v && (v === 'none' || reportable[v] === false);
            if (n) { n.hidden = !manual; n.textContent = 'We could not find public records for these premises yet. Send your order anyway: we will check by hand and contact you before you pay anything.'; }
            showTotal();
        };
        survey.onValueChanged.add((s, o) => {
            if (O.premises && (o.name === O.premises.name || o.name === O.premises.postcode)) lookup();
            if (O.premises && o.name === O.premises.key) premisesNote();
            if (o.name === O.key) showTotal();
        });
        showTotal();
    }

    // Booking forms: free times from the calendar, offered once the documents are uploaded. The server checks both again.
    const A = cfg.appointment;
    let loadTimes = null;
    if (A) {
        survey.onAfterRenderQuestion.add((s, opt) => {
            if (opt.question.name !== A.key || opt.htmlElement.querySelector('.fap-times')) return;
            const content = opt.htmlElement.querySelector('.sd-question__content'); if (content) content.hidden = true;
            const box = document.createElement('div'); box.className = 'fap-times'; opt.htmlElement.appendChild(box);
            const say = t => { box.textContent = ''; const n = document.createElement('div'); n.className = 'fap-note'; n.setAttribute('role', 'status'); n.textContent = t; box.appendChild(n); };
            const draw = days => {
                box.textContent = '';
                const chosen = survey.getValue(A.key) || '';
                const sel = document.createElement('select'); sel.className = 'fap-day'; sel.setAttribute('aria-label', 'Day');
                days.forEach(d => { const o = document.createElement('option'); o.value = d.date; o.textContent = d.label; sel.appendChild(o); });
                if (days.some(d => chosen.startsWith(d.date))) sel.value = chosen.slice(0, 10);
                const grid = document.createElement('div'); grid.className = 'fap-slots'; grid.setAttribute('role', 'group'); grid.setAttribute('aria-label', 'Time');
                const slots = () => { grid.textContent = '';
                    days.find(d => d.date === sel.value).times.forEach(t => {
                        const v = sel.value + ' ' + t, b = document.createElement('button'); b.type = 'button'; b.textContent = t;
                        b.setAttribute('aria-pressed', survey.getValue(A.key) === v ? 'true' : 'false');
                        b.addEventListener('click', () => { survey.setValue(A.key, v); grid.querySelectorAll('button').forEach(x => x.setAttribute('aria-pressed', x === b ? 'true' : 'false')); });
                        grid.appendChild(b);
                    });
                    tellHost({ type: 'height', height: document.body.scrollHeight }); };
                sel.addEventListener('change', () => { survey.clearValue(A.key); slots(); });
                box.append(sel, grid); slots();
            };
            loadTimes = () => { say('Looking for free times…');
                fetch(A.url, { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : Promise.reject(r)).then(j => {
                    const days = j.days || [], v = survey.getValue(A.key);
                    if (v && !days.some(d => d.times.includes(v.slice(11)) && v.startsWith(d.date))) survey.clearValue(A.key);
                    if (j.needs) say(j.needs); else if (!days.length) say('There are no free times in the next three weeks. Please reply to our email and we will find one for you.'); else draw(days);
                }).catch(() => say('Sorry, we cannot show our free times just now. Please reload this page to try again.')); };
            loadTimes();
        });
    }

    // Stripe's checkout, inside the form. The card details go to Stripe, never to us.
    let checkout = null;
    const pay = p => {
        const box = document.getElementById('fap-pay'), form = document.getElementById('form');
        const open = () => window.Stripe(p.key).initEmbeddedCheckout({ fetchClientSecret: () => Promise.resolve(p.client_secret) })
            .then(c => { checkout = c; form.hidden = true; box.hidden = false; c.mount('#fap-pay-box'); tellHost({ type: 'height', height: document.body.scrollHeight }); });
        if (window.Stripe) return open();
        const sc = document.createElement('script'); sc.src = 'https://js.stripe.com/v3/'; sc.onload = open; document.head.appendChild(sc);
    };
    document.getElementById('fap-pay-back')?.addEventListener('click', () => {
        if (checkout) { checkout.destroy(); checkout = null; }
        document.getElementById('fap-pay').hidden = true; document.getElementById('form').hidden = false;
    });

    // Cloudflare Turnstile: usually invisible, it only asks people to tick a box when it is unsure.
    let capId = null;
    const capMsg = document.getElementById('fap-captcha-msg');
    if (cfg.captcha) {
        window.fapCaptchaReady = () => { capId = turnstile.render('#fap-captcha', { sitekey: cfg.captcha, appearance: 'interaction-only', size: 'flexible',
            callback: () => { capMsg.hidden = true; } }); };
        const sc = document.createElement('script');
        sc.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=fapCaptchaReady'; sc.async = true; document.head.appendChild(sc);
    }
    const captchaToken = async () => {
        if (!cfg.captcha) return null;
        for (let i = 0; i < 40; i++) { const t = window.turnstile && capId !== null ? turnstile.getResponse(capId) : null; if (t) return t; await new Promise(r => setTimeout(r, 250)); }
        return null;
    };

    // Finish on the server, which checks everything again.
    let finished = false;
    survey.onCompleting.add((s, opt) => {
        if (finished) return;
        opt.allow = false;
        const remember = !!(R && !recalled && (survey.data[TICK] || []).length);
        captchaToken().then(captcha => post(cfg.urls.complete, { answers: plain(), website_hp: hp(), captcha, remember, embed: cfg.embed })).then(async r => {
            const j = await r.json().catch(() => ({}));
            if (j.pay) { pay(j.pay); return; }
            if (j.captcha) {
                capMsg.textContent = j.captcha; capMsg.hidden = false;
                if (window.turnstile && capId !== null) turnstile.reset(capId);
                return;
            }
            if (r.ok && j.ok) {
                finished = true; s.doComplete();
                if (j.remember) keepKey(j.remember);
                if (j.results && !cfg.uploadOnly) { tellHost({ type: 'complete', missing: false }); window.location.reload(); return; }
                if (cfg.redirect && !(j.missing && j.missing.length)) {
                    // The page chosen in the form's settings. Embedded, the host page goes there (its own data-redirect wins).
                    if (cfg.embed && window.parent !== window) tellHost({ type: 'complete', missing: false, redirect: cfg.redirect });
                    else window.location.href = cfg.redirect;
                    return;
                }
                document.getElementById('thanks-text').textContent = cfg.uploadOnly ? 'Thank you, we have your documents.' : j.message;
                document.getElementById('thanks-more').hidden = cfg.uploadOnly || !(j.missing && j.missing.length);
                document.getElementById('thanks').hidden = false; document.getElementById('form').hidden = true;
                document.querySelector('h1').hidden = true; const intro = document.querySelector('.intro'); if (intro) intro.hidden = true;
                tellHost({ type: 'complete', missing: !!(j.missing && j.missing.length) });
                return;
            }
            const errors = j.errors || {}; let first = null;
            Object.keys(errors).forEach(k => { const q = s.getQuestionByName(k); if (q) { q.addError(errors[k]); first = first || q; } });
            if (A && errors[A.key] && loadTimes) loadTimes();
            if (first) { s.currentPage = first.page; first.focus(); }
            else alert(r.status === 429 ? 'That was a few tries in a row. Your answers are safe: please wait a minute, then press the button again.' : 'Sorry, something went wrong. Please try again.');
        }).catch(() => alert('We could not reach the server, so your answers were not sent. Check your connection, then press the button again.'));
    });

    const el = document.getElementById('form');
    if (window.SurveyUI && SurveyUI.renderSurvey) SurveyUI.renderSurvey(survey, el); else survey.render(el);
})();
</script>
@endunless
@if ($embed)
<script>
// Inside another website: tell it how tall the form is so its frame fits without scrollbars. The body is measured, not
// the document, because a document is never shorter than its frame and the frame could then only grow.
(function () {
    if (window.parent === window) return;
    let last = 0;
    const send = () => { const h = document.body.scrollHeight; if (Math.abs(h - last) > 2) { last = h; window.parent.postMessage({ fap: 1, type: 'height', height: h }, '*'); } };
    new ResizeObserver(send).observe(document.body);
    window.addEventListener('load', send); send();
})();
</script>
@endif
</body>
</html>
