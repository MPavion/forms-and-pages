<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Preview: {{ $form->headline }}</title>
    <link rel="stylesheet" href="{{ \App\Http\Controllers\FormBuilderController::assetUrl('survey.css') }}">
    @include('forms._device')
    <style>
        :root { --brand: {{ $form->colour() }}; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: {!! $form->fontStack() !!}; background: #f5f6f8; color: #1f2933; }
        .pv { position: sticky; top: 0; z-index: 30; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between;
              background: #fffbeb; border-bottom: 1px solid #fcd34d; padding: 8px 12px; font-size: .85rem; color: #78350f; }
        .pv button { font: inherit; border: 1px solid #d97706; background: #fff; color: #92400e; border-radius: 6px; padding: 4px 10px; cursor: pointer; }
        .pv button:hover { background: #fef3c7; }
        .pv select { font: inherit; border: 1px solid #d97706; border-radius: 6px; padding: 3px 6px; background: #fff; color: #92400e; max-width: 220px; }
        header { background: #fff; border-bottom: 3px solid var(--brand); }
        .bar { max-width: 860px; margin: 0 auto; padding: 14px 16px; display: flex; align-items: center; gap: 12px; }
        .bar img { max-height: 48px; max-width: 200px; object-fit: contain; }
        .bar .name { font-weight: 700; font-size: 1.1rem; }
        main { max-width: 860px; margin: 0 auto; padding: 24px 16px 40px; }
        h1, h2 { font-family: {!! $form->headingFontStack() !!}; }
        h1 { font-size: 1.6rem; margin: 0 0 6px; }
        .intro { margin: 0 0 18px; color: #52606d; }
        .done { background: #fff; border-radius: 12px; padding: 28px; border-left: 5px solid var(--brand); }
    </style>
    @if ($form->style() === 'sketch')<link rel="stylesheet" href="{{ \App\Http\Controllers\FormBuilderController::assetUrl('sketch.css') }}">@endif
</head>
<body @class(['look-sketch' => $form->style() === 'sketch', 'look-plain' => $form->style() === 'plain', 'look-quiz' => filled($form->scoring), 'motion-'.$form->motion() => true])>
<div class="pv" role="note">
    <span><strong>Preview</strong> of your saved draft. Nothing you type here is kept.</span>
    <span><label>Go to <select id="goto" aria-label="Go to a step"></select></label>
        <button type="button" id="fill">Fill with test answers</button> <button type="button" id="again">Start again</button></span>
</div>
<header><div class="bar">
    @if ($form->logo())<img src="{{ $form->logo() }}" alt="{{ $form->brandName() }}" referrerpolicy="no-referrer" onerror="this.remove()">@endif
    <span class="name">{{ $form->brandName() }}</span>
</div></header>
<main>
    <h1>{{ $form->headline }}</h1>
    @if ($form->intro)<p class="intro">{{ $form->intro }}</p>@endif
    <div id="form"></div>
    <div id="thanks" class="done" hidden><h2>Thank you</h2><p>{{ $form->thank_you ?: 'We have your details and will be in touch shortly.' }}</p>
        <p><em>Preview only: nothing was sent or saved.</em></p></div>
</main>
<script src="{{ \App\Http\Controllers\FormBuilderController::assetUrl('survey.js') }}"></script>
<script src="{{ \App\Http\Controllers\FormBuilderController::assetUrl('survey-ui.js') }}"></script>
<script>
(function () {
    const cfg = {!! json_encode($cfg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!};
    const el = document.getElementById('form');
    let survey;
    const start = () => {
        survey = new Survey.Model(cfg.survey);
        survey.applyTheme({ cssVariables: { '--sjs-primary-backcolor': cfg.colour, '--sjs-primary-backcolor-dark': cfg.colour, '--sjs-primary-backcolor-light': cfg.colour + '22', '--sjs-general-backcolor-dim': '#f5f6f8' } });
        survey.data = cfg.answers;
        survey.onUploadFiles.add((s, opt) => opt.callback(opt.files.map(f => ({ file: f, content: f.name }))));
        survey.onComplete.add(() => { document.getElementById('thanks').hidden = false; el.hidden = true; go.value = 'thanks'; });
        survey.onCurrentPageChanged.add(() => { go.value = String(survey.visiblePages.indexOf(survey.currentPage)); window.fapMotion && window.fapMotion(); });
        el.hidden = false; document.getElementById('thanks').hidden = true; el.innerHTML = '';
        if (window.SurveyUI && SurveyUI.renderSurvey) SurveyUI.renderSurvey(survey, el); else survey.render(el);
        go.innerHTML = '';
        survey.visiblePages.forEach((pg, i) => go.add(new Option('Step ' + (i + 1) + ': ' + (pg.title || pg.name), String(i))));
        go.add(new Option('Thank-you page', 'thanks'));
        go.value = '0';
    };
    // Jump straight to any step, or the thank-you page, without filling in the ones before.
    const go = document.getElementById('goto');
    go.addEventListener('change', () => {
        if (go.value === 'thanks') { document.getElementById('thanks').hidden = false; el.hidden = true; return; }
        document.getElementById('thanks').hidden = true; el.hidden = false;
        const pg = survey.visiblePages[+go.value]; if (pg) survey.currentPage = pg;
    });
    // Test answers: the first choice, a middle value on scales, and simple text, so every step can be clicked through.
    const fill = () => {
        survey.getAllQuestions().forEach(q => {
            const t = q.getType(), choices = (q.visibleChoices || q.choices || []).map(c => c.value);
            if (t === 'html' || t === 'file' || t === 'signaturepad') return;
            if (t === 'checkbox' || t === 'imagepicker') q.value = choices.slice(0, 1);
            else if (t === 'radiogroup' || t === 'dropdown') q.value = choices[0];
            else if (t === 'rating') q.value = Math.round((q.rateMin + q.rateMax) / 2);
            else if (t === 'slider') q.value = Math.round((q.min + q.max) / 2);
            else if (t === 'matrix') { const v = {}; q.rows.forEach(r => { v[r.value] = q.columns[0] && q.columns[0].value; }); q.value = v; }
            else if (q.inputType === 'email') q.value = 'test@example.com';
            else if (q.inputType === 'tel') q.value = '07123456789';
            else if (q.inputType === 'number') q.value = 1;
            else if (q.inputType === 'date') q.value = new Date().toISOString().slice(0, 10);
            else if (q.getType() === 'text' && /postcode|postal/.test(q.autocomplete || '')) q.value = 'PR8 1AB';
            else q.value = 'Test answer';
        });
    };
    document.getElementById('fill').addEventListener('click', fill);
    document.getElementById('again').addEventListener('click', start);
    start();
})();
</script>
</body>
</html>
