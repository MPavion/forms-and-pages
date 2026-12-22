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
/* Quizzes and self-assessments (Form::isQuiz): answers as big cards, rounded pictures. */
body.look-quiz .fap-image img { width: 100%; border-radius: 18px; }
body.look-quiz .fap-cover { margin-bottom: 18px; }
body.look-quiz .sd-element--with-frame { border-radius: 18px; }
body.look-quiz .sd-radio, body.look-quiz .sd-checkbox { padding: 0; margin-bottom: 8px; }
body.look-quiz .sd-radio .sd-selectbase__label, body.look-quiz .sd-checkbox .sd-selectbase__label { width: 100%; padding: 12px 14px; border: 2px solid rgba(0,0,0,.1); border-radius: 14px; background: #fff; cursor: pointer; }
body.look-quiz .sd-radio .sd-selectbase__label:hover, body.look-quiz .sd-checkbox .sd-selectbase__label:hover { border-color: var(--brand); }
body.look-quiz .sd-radio.sd-item--checked .sd-selectbase__label, body.look-quiz .sd-checkbox.sd-item--checked .sd-selectbase__label { border-color: var(--brand); background: color-mix(in srgb, var(--brand) 12%, #fff); }
body.look-quiz .done { border-left: 0; border-top: 6px solid var(--brand); border-radius: 18px; }
/* Animation (Form::motion): only for people whose device does not ask for less motion. */
@media (prefers-reduced-motion: no-preference) {
  @keyframes fap-in-subtle { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
  @keyframes fap-in-lively { from { opacity: 0; transform: translateX(36px) scale(.98); } to { opacity: 1; transform: none; } }
  @keyframes fap-pop { 0% { transform: scale(1); } 40% { transform: scale(.94); } 100% { transform: scale(1); } }
  body.motion-subtle .sd-page.fap-enter, body.motion-subtle .sd-completedpage { animation: fap-in-subtle .25s ease-out both; }
  body.motion-lively .sd-page.fap-enter, body.motion-lively .sd-completedpage { animation: fap-in-lively .4s cubic-bezier(.2,.9,.3,1.2) both; }
  body.motion-lively .sd-page.fap-enter .sd-row { animation: fap-in-subtle .35s ease-out both; }
  body.motion-lively .sd-page.fap-enter .sd-row:nth-child(2) { animation-delay: .05s; }
  body.motion-lively .sd-page.fap-enter .sd-row:nth-child(3) { animation-delay: .1s; }
  body.motion-lively .sd-page.fap-enter .sd-row:nth-child(n+4) { animation-delay: .15s; }
  body.motion-subtle .sd-btn, body.motion-subtle .sd-navigation__next-btn, body.motion-subtle .sd-navigation__prev-btn, body.motion-subtle .sd-navigation__complete-btn, body.motion-subtle .sd-item, body.motion-subtle .sd-rating__item, body.motion-subtle .sd-imagepicker__item,
  body.motion-lively .sd-btn, body.motion-lively .sd-navigation__next-btn, body.motion-lively .sd-navigation__prev-btn, body.motion-lively .sd-navigation__complete-btn, body.motion-lively .sd-item, body.motion-lively .sd-rating__item, body.motion-lively .sd-imagepicker__item {
    transition: transform .15s ease, box-shadow .15s ease, background-color .15s ease, filter .15s ease; }
  body.motion-subtle .sd-btn:hover, body.motion-subtle .sd-navigation__next-btn:hover, body.motion-subtle .sd-navigation__prev-btn:hover, body.motion-subtle .sd-navigation__complete-btn:hover { filter: brightness(1.06); }
  body.motion-subtle .sd-btn:active, body.motion-subtle .sd-navigation__next-btn:active, body.motion-subtle .sd-navigation__prev-btn:active, body.motion-subtle .sd-navigation__complete-btn:active { transform: scale(.98); }
  body.motion-lively .sd-btn:hover, body.motion-lively .sd-navigation__next-btn:hover, body.motion-lively .sd-navigation__prev-btn:hover, body.motion-lively .sd-navigation__complete-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,0,0,.15); }
  body.motion-lively .sd-btn:active, body.motion-lively .sd-navigation__next-btn:active, body.motion-lively .sd-navigation__prev-btn:active, body.motion-lively .sd-navigation__complete-btn:active { transform: translateY(0) scale(.96); }
  body.motion-lively .sd-item:hover, body.motion-lively .sd-imagepicker__item:hover { transform: translateX(3px); }
  body.motion-lively .sd-rating__item:hover { transform: translateY(-2px); }
  body.motion-lively .sd-item--checked .sd-item__decorator, body.motion-lively .sd-rating__item--selected { animation: fap-pop .25s ease-out; }
}
{!! \App\Services\Forms\FormSchema::layoutCss($layoutSteps ?? []) !!}
</style>
<script>
(function () {
    var d = document.documentElement, host = 0;
    var v = parseInt(new URLSearchParams(location.search).get('vw'), 10); if (v > 0) host = v;
    var set = function () { var w = host || window.innerWidth; d.setAttribute('data-device', w < {{ \App\Services\Forms\FormSchema::PHONE_UNDER }} ? 'phone' : (w < {{ \App\Services\Forms\FormSchema::TABLET_UNDER }} ? 'tablet' : 'desktop')); };
    set();
    // Replays the step animation after a step change (the CSS above does the rest).
    window.fapMotion = function () {
        requestAnimationFrame(function () {
            document.querySelectorAll('.sd-page').forEach(function (p) { p.classList.remove('fap-enter'); void p.offsetWidth; p.classList.add('fap-enter'); });
        });
    };
    window.addEventListener('resize', set);
    window.addEventListener('message', function (e) {
        if (e.source === window.parent && window.parent !== window && e.data && e.data.fap === 1 && e.data.type === 'screen' && e.data.width > 0) { host = e.data.width; set(); }
    });
})();
</script>
