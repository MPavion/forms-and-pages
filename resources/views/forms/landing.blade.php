{{-- A form's landing page: $form (shown for its website), $c (LandingContent::clean), $site, $startUrl, $pageUrl, $preview. Plain text only, always escaped. --}}
@php
    $cta = $c['cta'] ?: 'Start';
    $paras = fn (string $t) => collect(preg_split("/\n\s*\n/", $t))->map(fn ($p) => trim($p))->filter();
@endphp
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $c['headline'] }} | {{ $form->brandName() }}</title>
    <meta name="description" content="{{ $c['subhead'] }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $form->brandName() }}">
    <meta property="og:title" content="{{ $c['headline'] }}">
    <meta property="og:description" content="{{ $c['subhead'] }}">
    <meta property="og:url" content="{{ $pageUrl }}">
    @if ($c['image_url'])<meta property="og:image" content="{{ $c['image_url'] }}"><meta name="twitter:card" content="summary_large_image">@endif
    <style>
        :root { --brand: {{ $form->colour() }}; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 1.0625rem/1.65 {!! $form->fontStack() !!}; background: #fff; color: #1f2933; }
        h1, h2 { font-family: {!! $form->headingFontStack() !!}; line-height: 1.2; text-wrap: balance; }
        h1 { font-size: clamp(1.9rem, 6vw, 3rem); margin: 0 0 .6em; }
        h2 { font-size: 1.4rem; margin: 0 0 .6em; }
        p { margin: 0 0 1em; }
        .wrap { max-width: 720px; margin: 0 auto; padding: 0 20px; }
        header { border-bottom: 3px solid var(--brand); }
        header .wrap { max-width: 1040px; padding-block: 14px; display: flex; align-items: center; gap: 12px; }
        header img { max-height: 48px; max-width: 200px; object-fit: contain; }
        header span { font-weight: 700; font-size: 1.1rem; }
        .hero { padding-block: 48px 40px; }
        .hero .lead { font-size: 1.2rem; color: #3e4c59; }
        .hero img { display: block; width: 100%; height: auto; border-radius: 14px; margin: 0 0 28px; }
        .go { display: inline-block; background: var(--brand); color: #fff; font: inherit; font-weight: 700; text-decoration: none; padding: 14px 28px; border-radius: 10px; }
        .go:hover { filter: brightness(.92); }
        .go:focus-visible, a:focus-visible, summary:focus-visible { outline: 3px solid var(--brand); outline-offset: 3px; }
        .small { font-size: .9rem; color: #52606d; margin: 14px 0 0; } .small a { color: inherit; }
        #assessment { scroll-margin-top: 16px; }
        #assessment:not(:empty) { max-width: 860px; margin: 0 auto 48px; padding: 20px; background: #f5f6f8; border-radius: 14px; }
        section.part { padding: 32px 0; border-top: 1px solid #e3e8ee; }
        section.part ul { margin: 0; padding-left: 1.2em; } section.part li { margin: 0 0 .5em; } section.part li::marker { color: var(--brand); }
        details { border-bottom: 1px solid #e3e8ee; padding: 14px 0; }
        summary { cursor: pointer; font-weight: 700; }
        details:last-child { border-bottom: 0; }
        details p { margin: .7em 0 0; }
        .limits { font-size: .92rem; color: #3e4c59; }
        footer { background: #f5f6f8; font-size: .85rem; color: #52606d; padding-block: 24px; }
        footer a { color: inherit; }
        .draft { background: #1f2933; color: #fff; text-align: center; padding: 8px 16px; font-size: .9rem; }
    </style>
</head>
<body>
@if ($preview)<div class="draft">Preview of the draft. The start button does not work here.</div>@endif
<header><div class="wrap">
    @if ($form->logo())<img src="{{ $form->logo() }}" alt="{{ $form->brandName() }}" referrerpolicy="no-referrer" onerror="this.nextElementSibling.hidden=false;this.remove()">@endif
    <span @if ($form->logo()) hidden @endif>{{ $form->brandName() }}</span>
</div></header>
<main>
    <div class="wrap hero">
        <h1>{{ $c['headline'] }}</h1>
        @if ($c['subhead'])<p class="lead">{{ $c['subhead'] }}</p>@endif
        @if ($c['image_url'])<img src="{{ $c['image_url'] }}" alt="{{ $c['image_alt'] }}" referrerpolicy="no-referrer">@endif
        <a class="go" href="{{ $startUrl }}">{{ $cta }}</a>
        <p class="small">Your answers are private. <a href="{{ $form->privacyUrl() }}" target="_blank" rel="noopener">Read the privacy notice</a></p>
    </div>
    <div id="assessment" aria-live="polite"></div>
    <div class="wrap">
        @if ($c['for_who'])<section class="part"><h2>Who it is for</h2>@foreach ($paras($c['for_who']) as $p)<p>{{ $p }}</p>@endforeach</section>@endif
        @if ($c['bullets'])<section class="part"><h2>What you will get</h2><ul>@foreach ($c['bullets'] as $b)<li>{{ $b }}</li>@endforeach</ul></section>@endif
        @if ($c['about'])<section class="part"><h2>About it</h2>@foreach ($paras($c['about']) as $p)<p>{{ $p }}</p>@endforeach</section>@endif
        @if ($c['faq'])<section class="part"><h2>Questions people ask</h2>@foreach ($c['faq'] as $f)<details><summary>{{ $f['q'] }}</summary>@foreach ($paras($f['a']) as $p)<p>{{ $p }}</p>@endforeach</details>@endforeach</section>@endif
        @if ($c['for_who'] || $c['bullets'] || $c['about'] || $c['faq'])<section class="part"><a class="go" href="{{ $startUrl }}">{{ $cta }}</a></section>@endif
        @if ($c['disclaimer'])<section class="part limits"><h2>Please note</h2>@foreach ($paras($c['disclaimer']) as $p)<p>{{ $p }}</p>@endforeach</section>@endif
    </div>
</main>
<footer><div class="wrap">
    {{ $form->controller() }}{{ $form->controllerDetails() ? ' · '.$form->controllerDetails() : '' }}<br>
    @if ($form->privacyContact())Questions about your data: <a href="mailto:{{ $form->privacyContact() }}">{{ $form->privacyContact() }}</a> · @endif
    <a href="{{ $form->privacyUrl() }}" target="_blank" rel="noopener">Privacy notice</a>
</div></footer>
@unless ($preview)
<script>
// The form loads only when someone presses start, so a visit to this page is never counted as a start.
// Without this script the button is an ordinary link to the form's own page.
(function () {
    var box = document.getElementById('assessment'), loaded = false;
    document.querySelectorAll('a.go').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
            e.preventDefault();
            if (!loaded) {
                loaded = true;
                var s = document.createElement('script');
                s.src = {!! json_encode(route('forms.embed', $form->slug, false), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) !!};
                s.setAttribute('data-target', '#assessment');
                @if ($site)s.setAttribute('data-site', {!! json_encode($site->slug, JSON_HEX_TAG) !!});@endif
                s.onerror = function () { location.href = a.href; };
                document.body.appendChild(s);
            }
            box.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        });
    });
})();
</script>
@endunless
</body>
</html>
