/* Forms and Pages: shows a form inside your page. Paste <script src="…/embed.js" async></script> where it should appear.
   Optional: data-target="#css-selector" to place it elsewhere, data-redirect="https://…" to go to a page once it is finished,
   data-site="short-name" to show it in a particular website's look (normally worked out from the page's address).
   To match your site, set any of these in your own CSS (on .fap-form or a parent): --fap-colour, --fap-font,
   --fap-radius (e.g. 8px), --fap-background, --fap-text. Without them the form uses its website's look.
   Listen for the "formsandpages:complete" event to run your own code (event.detail.missing is true when documents are still to come).

   Pop-up: add data-popup to show the form in a pop-up instead. It opens from any element with data-fap-open="{{ $slug }}",
   from window.FormsAndPages.open("{{ $slug }}"), and from these triggers (combine with commas):
     data-popup="click"      only when something is clicked (the default)
     data-popup="delay:20"   after 20 seconds on the page
     data-popup="exit"       when the mouse heads for the browser's close or address bar (computers only)
     data-popup="scroll:50"  once the visitor has scrolled half the page
   data-button="Take the quiz" also puts a button where the script sits. data-popup-days="7" (the default) keeps the
   automatic triggers quiet for that many days after someone closes it; 0 shows it on every visit. Once the form is
   finished the automatic triggers never show it again in that browser. The form only loads when the pop-up opens. */
(function () {
    var START = {!! json_encode($start, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
    var TITLE = {!! json_encode($title, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
    var SLUG = {!! json_encode($slug, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
    var me = document.currentScript;
    if (!me || me.dataset.fapDone) return;
    me.dataset.fapDone = '1';
    var origin = new URL(START).origin;
    var popup = me.hasAttribute('data-popup');

    var box = document.createElement('div');
    box.className = 'fap-form';

    // The address the frame opens, with the page's tracking details. Worked out when the form is shown.
    var startUrl = function (width) {
        var here = new URL(location.href), q = new URLSearchParams();
        q.set('embed', '1');
        ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'keyword', 'gclid', 'fbclid'].forEach(function (k) {
            var v = here.searchParams.get(k); if (v) q.set(k, v.slice(0, 250));
        });
        q.set('src', (location.origin + location.pathname).slice(0, 250));
        var site = me.getAttribute('data-site') || (me.src ? new URL(me.src).searchParams.get('site') : '');
        if (site) q.set('site', site.slice(0, 60));
        if (document.referrer) q.set('ref', document.referrer.slice(0, 250));
        if (location.search) q.set('hq', location.search.slice(0, 1000)); // the page's own link values, for hidden fields
        q.set('vw', String(width)); // the visitor's screen, so the form uses its phone, tablet or desktop layout
        return START + '?' + q.toString();
    };

    var frame = null;
    var hooks = { page: null, complete: null, escape: null };
    var frameWidth = function () { return popup ? Math.min(window.innerWidth, 720) : window.innerWidth; };

    // Puts the form's frame in the box and listens to it. Called at once on a page, on first opening for a pop-up.
    var mount = function () {
        frame = document.createElement('iframe');
        frame.src = startUrl(frameWidth());
        frame.title = TITLE;
        frame.setAttribute('scrolling', 'no');
        frame.style.cssText = 'display:block;width:100%;min-height:420px;height:640px;border:0;overflow:hidden;background:transparent';
        box.appendChild(frame);
        var VARS = { colour: '--fap-colour', font: '--fap-font', radius: '--fap-radius', background: '--fap-background', text: '--fap-text' };
        frame.addEventListener('load', function () {
            var cs = getComputedStyle(box), vars = {}, any = false;
            for (var k in VARS) { var v = cs.getPropertyValue(VARS[k]).trim(); if (v) { vars[k] = v.slice(0, 200); any = true; } }
            if (any && frame.contentWindow) frame.contentWindow.postMessage({ fap: 1, type: 'style', vars: vars }, origin);
        });
        var screenTimer;
        window.addEventListener('resize', function () {
            clearTimeout(screenTimer);
            screenTimer = setTimeout(function () { frame.contentWindow && frame.contentWindow.postMessage({ fap: 1, type: 'screen', width: frameWidth() }, origin); }, 150);
        });
        window.addEventListener('message', function (e) {
            if (e.origin !== origin || e.source !== frame.contentWindow || !e.data || e.data.fap !== 1) return;
            if (e.data.type === 'height' && e.data.height > 0) frame.style.height = Math.ceil(e.data.height) + 'px';
            if (e.data.type === 'page') {
                if (hooks.page) hooks.page();
                else if (frame.getBoundingClientRect().top < 0) frame.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            if (e.data.type === 'escape' && hooks.escape) hooks.escape();
            if (e.data.type === 'complete') {
                if (hooks.complete) hooks.complete();
                else if (frame.getBoundingClientRect().top < 0) frame.scrollIntoView({ behavior: 'smooth', block: 'start' }); // the results replace the form, above where they pressed Submit
                box.dispatchEvent(new CustomEvent('formsandpages:complete', { bubbles: true, detail: { missing: !!e.data.missing } }));
                var to = me.getAttribute('data-redirect');
                if (to && /^(https?:)?\//.test(to)) location.href = to;
                else if (typeof e.data.redirect === 'string' && /^https:\/\//.test(e.data.redirect)) location.href = e.data.redirect;
            }
        });
    };

    if (!popup) {
        var target = me.getAttribute('data-target') ? document.querySelector(me.getAttribute('data-target')) : null;
        if (target) target.appendChild(box); else me.parentNode.insertBefore(box, me.nextSibling);
        mount();
        return;
    }

    // ---- Pop-up ----
    if (!document.getElementById('fap-popup-css')) {
        var css = document.createElement('style');
        css.id = 'fap-popup-css';
        css.textContent =
            '.fap-overlay{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:24px;background:rgba(20,20,28,.55);opacity:0;transition:opacity .2s ease}' +
            '.fap-overlay.fap-shown{opacity:1}.fap-overlay[hidden]{display:none}' +
            '.fap-panel{position:relative;display:flex;flex-direction:column;width:100%;max-width:720px;max-height:calc(100vh - 48px);overflow:hidden;background:var(--fap-background,#fff);color:var(--fap-text,inherit);border-radius:var(--fap-radius,16px);box-shadow:0 24px 64px rgba(0,0,0,.3);transform:translateY(12px);transition:transform .2s ease}' +
            '.fap-scroll{overflow:auto;-webkit-overflow-scrolling:touch;overscroll-behavior:contain;padding:48px 8px 8px}' +
            '.fap-overlay.fap-shown .fap-panel{transform:none}' +
            '.fap-close{position:absolute;z-index:1;top:6px;right:6px;width:40px;height:40px;border:0;border-radius:50%;background:var(--fap-background,#fff);color:inherit;font:28px/1 sans-serif;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.15)}' +
            '.fap-close:hover,.fap-close:focus-visible{filter:brightness(.92)}' +
            '.fap-lock{overflow:hidden}' +
            '@media (max-width:599px){.fap-overlay{padding:0}.fap-panel{max-width:none;height:100%;max-height:none;border-radius:0}}' +
            '@media (prefers-reduced-motion:reduce){.fap-overlay,.fap-panel{transition:none}}';
        document.head.appendChild(css);
    }

    var overlay = document.createElement('div');
    overlay.className = 'fap-overlay';
    overlay.hidden = true;
    var panel = document.createElement('div');
    panel.className = 'fap-panel';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'true');
    panel.setAttribute('aria-label', TITLE);
    panel.tabIndex = -1;
    var closer = document.createElement('button');
    closer.type = 'button';
    closer.className = 'fap-close';
    closer.setAttribute('aria-label', 'Close');
    closer.textContent = '\u00d7';
    var scroller = document.createElement('div');
    scroller.className = 'fap-scroll';
    scroller.appendChild(box);
    panel.appendChild(closer);
    panel.appendChild(scroller);
    overlay.appendChild(panel);
    document.body.appendChild(overlay);

    var KEY = 'fap-popup:' + SLUG;
    var memory = function () { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } };
    var remember = function (k, v) { try { var m = memory(); m[k] = v; localStorage.setItem(KEY, JSON.stringify(m)); } catch (e) {} };
    var days = parseFloat(me.getAttribute('data-popup-days'));
    if (!(days >= 0)) days = 7;
    var quiet = function () {
        var m = memory();
        return !!m.done || (days > 0 && m.closed && Date.now() - m.closed < days * 864e5);
    };

    // While open, the rest of the page can't be reached by keyboard or screen reader.
    var inerted = [];
    var setInert = function (on) {
        if (on) {
            inerted = Array.prototype.filter.call(document.body.children, function (el) { return el !== overlay && !el.inert && el.tagName !== 'SCRIPT'; });
            inerted.forEach(function (el) { el.inert = true; });
        } else { inerted.forEach(function (el) { el.inert = false; }); inerted = []; }
    };
    var isOpen = false, opener = null, autoShown = false;
    var open = function (auto) {
        if (isOpen) return;
        if (auto && (autoShown || quiet())) return;
        if (auto) autoShown = true;
        isOpen = true;
        opener = document.activeElement;
        if (!frame) mount();
        overlay.hidden = false;
        document.documentElement.classList.add('fap-lock');
        setInert(true);
        requestAnimationFrame(function () { overlay.classList.add('fap-shown'); panel.focus(); });
    };
    var close = function () {
        if (!isOpen) return;
        isOpen = false;
        remember('closed', Date.now());
        overlay.classList.remove('fap-shown');
        overlay.hidden = true;
        document.documentElement.classList.remove('fap-lock');
        setInert(false);
        if (opener && opener.focus) opener.focus();
    };
    hooks.page = function () { scroller.scrollTop = 0; };
    hooks.complete = function () { remember('done', 1); };

    closer.addEventListener('click', close);
    overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
    document.addEventListener('keydown', function (e) { if (isOpen && e.key === 'Escape') close(); });
    hooks.escape = close; // Esc pressed inside the form
    document.addEventListener('click', function (e) {
        var el = e.target && e.target.closest ? e.target.closest('[data-fap-open]') : null;
        if (el && el.getAttribute('data-fap-open') === SLUG) { e.preventDefault(); open(false); }
    });
    window.FormsAndPages = window.FormsAndPages || { popups: {}, open: function (s) { var p = this.popups[s]; if (p) p.open(false); }, close: function (s) { var p = this.popups[s]; if (p) p.close(); } };
    window.FormsAndPages.popups[SLUG] = { open: open, close: close };

    var label = me.getAttribute('data-button');
    if (label) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'fap-open-button';
        button.setAttribute('data-fap-open', SLUG);
        button.textContent = label.slice(0, 80);
        me.parentNode.insertBefore(button, me.nextSibling);
    }

    (me.getAttribute('data-popup') || 'click').split(',').forEach(function (part) {
        var bits = part.trim().split(':'), kind = bits[0], n = parseFloat(bits[1]);
        if (kind === 'delay') {
            setTimeout(function () { open(true); }, Math.max(0, n >= 0 ? n : 20) * 1000);
        } else if (kind === 'exit') {
            if (!window.matchMedia || !window.matchMedia('(pointer:fine)').matches) return;
            document.addEventListener('mouseout', function (e) { if (!e.relatedTarget && e.clientY <= 0) open(true); });
        } else if (kind === 'scroll') {
            var share = Math.min(100, Math.max(0, n >= 0 ? n : 50)) / 100;
            var check = function () {
                var max = document.documentElement.scrollHeight - window.innerHeight;
                if (max <= 0 || window.scrollY / max >= share) { window.removeEventListener('scroll', check); open(true); }
            };
            window.addEventListener('scroll', check, { passive: true });
        }
    });
})();
