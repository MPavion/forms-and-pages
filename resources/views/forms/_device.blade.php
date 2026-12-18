{{-- Phone, tablet or desktop layout. The screen is this window's, or the host page's when the form is embedded
     (embed.js sends it), or the device picked in the builder's preview. --}}
<style>
/* Plain style: no box around each question, like a classic form. */
body.look-plain .sd-element--with-frame { box-shadow: none !important; background: transparent !important; padding: 0 !important; border-radius: 0; }
body.look-plain .sd-body.sd-body--static { padding-top: 16px !important; padding-bottom: 32px !important; }
body.look-plain .sd-page { padding: 0 !important; gap: 16px !important; }
body.look-plain .sd-page__content { padding: 0 !important; gap: 18px !important; }
body.look-plain .sd-page__row { margin-top: 0 !important; }
.fap-heading { margin: 8px 0 0; font-size: 1.35rem; line-height: 1.25; }
.fap-sub { margin: 6px 0 0; opacity: .8; }
.fap-divider { border: 0; border-top: 1px solid rgba(0,0,0,.15); margin: 4px 0; }
.fap-image { margin: 0; } .fap-image img { display: block; max-width: 100%; height: auto; border-radius: 8px; }
.fap-image figcaption { font-size: .9em; opacity: .75; margin-top: 6px; }
{!! \App\Services\Forms\FormSchema::layoutCss($layoutSteps ?? []) !!}
</style>
<script>
(function () {
    var d = document.documentElement, host = 0;
    var v = parseInt(new URLSearchParams(location.search).get('vw'), 10); if (v > 0) host = v;
    var set = function () { var w = host || window.innerWidth; d.setAttribute('data-device', w < {{ \App\Services\Forms\FormSchema::PHONE_UNDER }} ? 'phone' : (w < {{ \App\Services\Forms\FormSchema::TABLET_UNDER }} ? 'tablet' : 'desktop')); };
    set();
    window.addEventListener('resize', set);
    window.addEventListener('message', function (e) {
        if (e.source === window.parent && window.parent !== window && e.data && e.data.fap === 1 && e.data.type === 'screen' && e.data.width > 0) { host = e.data.width; set(); }
    });
})();
</script>
