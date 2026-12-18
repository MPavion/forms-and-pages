/* Forms and Pages: shows a form inside your page. Paste <script src="…/embed.js" async></script> where it should appear.
   Optional: data-target="#css-selector" to place it elsewhere, data-redirect="https://…" to go to a page once it is finished,
   data-site="short-name" to show it in a particular website's look (normally worked out from the page's address).
   To match your site, set any of these in your own CSS (on .fap-form or a parent): --fap-colour, --fap-font,
   --fap-radius (e.g. 8px), --fap-background, --fap-text. Without them the form uses its website's look.
   Listen for the "formsandpages:complete" event to run your own code (event.detail.missing is true when documents are still to come). */
(function () {
    var START = {!! json_encode($start, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
    var TITLE = {!! json_encode($title, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
    var me = document.currentScript;
    if (!me || me.dataset.fapDone) return;
    me.dataset.fapDone = '1';
    var origin = new URL(START).origin;
    var box = document.createElement('div');
    box.className = 'fap-form';
    var target = me.getAttribute('data-target') ? document.querySelector(me.getAttribute('data-target')) : null;
    if (target) target.appendChild(box); else me.parentNode.insertBefore(box, me.nextSibling);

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
    q.set('vw', String(window.innerWidth)); // the visitor's screen, so the form uses its phone, tablet or desktop layout

    var frame = document.createElement('iframe');
    frame.src = START + '?' + q.toString();
    frame.title = TITLE;
    frame.setAttribute('scrolling', 'no');
    frame.style.cssText = 'display:block;width:100%;min-height:420px;height:640px;border:0;overflow:hidden;background:transparent';
    box.appendChild(frame);
    var VARS = { colour: '--fap-colour', font: '--fap-font', radius: '--fap-radius', background: '--fap-background', text: '--fap-text' };
    var sendStyle = function () {
        var cs = getComputedStyle(box), vars = {}, any = false;
        for (var k in VARS) { var v = cs.getPropertyValue(VARS[k]).trim(); if (v) { vars[k] = v.slice(0, 200); any = true; } }
        if (any && frame.contentWindow) frame.contentWindow.postMessage({ fap: 1, type: 'style', vars: vars }, origin);
    };
    frame.addEventListener('load', sendStyle);
    var screenTimer;
    window.addEventListener('resize', function () {
        clearTimeout(screenTimer);
        screenTimer = setTimeout(function () { frame.contentWindow && frame.contentWindow.postMessage({ fap: 1, type: 'screen', width: window.innerWidth }, origin); }, 150);
    });

    window.addEventListener('message', function (e) {
        if (e.origin !== origin || e.source !== frame.contentWindow || !e.data || e.data.fap !== 1) return;
        if (e.data.type === 'height' && e.data.height > 0) frame.style.height = Math.ceil(e.data.height) + 'px';
        if (e.data.type === 'page' && frame.getBoundingClientRect().top < 0) frame.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (e.data.type === 'complete') {
            box.dispatchEvent(new CustomEvent('formsandpages:complete', { bubbles: true, detail: { missing: !!e.data.missing } }));
            var to = me.getAttribute('data-redirect');
            if (to && /^(https?:)?\//.test(to)) location.href = to;
            else if (typeof e.data.redirect === 'string' && /^https:\/\//.test(e.data.redirect)) location.href = e.data.redirect;
        }
    });
})();
