{{-- A whole page: $r (PageRenderer), $css, $preview. --}}
@php
    $seo = $r->content['seo'];
    $first = collect($r->content['sections'])->first(fn ($s) => ($s['title'] ?? '') !== '');
    $title = $seo['title'] ?: ($first['title'] ?? $r->page->name);
    $about = $seo['description'] ?: \Illuminate\Support\Str::limit(html_entity_decode(strip_tags(str_replace('</p>', ' ', $first['text'] ?? ''))), 200);
    $share = $seo['image'] ?: ($first['image']['src'] ?? '');
@endphp
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($seo['hidden'] || $preview)<meta name="robots" content="noindex">@endif
    <title>{{ $title }} | {{ $r->site()?->name }}</title>
    <meta name="description" content="{{ trim($about) }}">
    <link rel="canonical" href="{{ $r->page->url() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $r->site()?->name }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ trim($about) }}">
    <meta property="og:url" content="{{ $r->page->url() }}">
    @if ($share)<meta property="og:image" content="{{ $share }}"><meta name="twitter:card" content="summary_large_image">@endif
    <style>{!! $css !!}</style>
</head>
<body class="pg-body">
<div class="pg" style="{{ $r->vars() }}">
@include('pages.frame-top')
<main>{!! implode('', $r->sections()) !!}</main>
@include('pages.frame-end')
</div>
<script>
(function () {
    // Forms load when needed: at the press of the button, or as the visitor gets near them. Without this script their links still work.
    var calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    var load = function (box) {
        if (box.dataset.loaded) return;
        box.dataset.loaded = '1';
        var s = document.createElement('script'), link = box.querySelector('a');
        s.src = box.dataset.form;
        s.setAttribute('data-target', '#' + box.closest('.sec').id + ' .form-box');
        if (box.dataset.site) s.setAttribute('data-site', box.dataset.site);
        s.onerror = function () { location.href = link.href; };
        s.onload = function () { link.parentNode.hidden = true; };
        document.body.appendChild(s);
    };
    document.querySelectorAll('.form-box').forEach(function (box) {
        if (box.dataset.start === 'button') {
            box.querySelector('a').addEventListener('click', function (e) {
                if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
                e.preventDefault(); load(box);
            });
        } else if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (seen, o) { if (seen.some(function (x) { return x.isIntersecting; })) { o.disconnect(); load(box); } }, { rootMargin: '300px' }).observe(box);
        } else load(box);
    });
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
        if (a.dataset.video) {
            e.preventDefault();
            var f = document.createElement('iframe');
            f.src = a.dataset.video; f.title = a.dataset.title; f.className = 'player';
            f.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media'; f.allowFullscreen = true;
            f.referrerPolicy = 'strict-origin-when-cross-origin';
            a.replaceWith(f); f.focus();
            return;
        }
        var to = (a.getAttribute('href') || '').charAt(0) === '#' && document.getElementById(a.getAttribute('href').slice(1));
        if (!to) return;
        e.preventDefault();
        var box = to.querySelector('.form-box');
        if (box) load(box); // a button to the form opens it, so nobody presses twice
        to.scrollIntoView({ behavior: calm ? 'auto' : 'smooth' });
    });
})();
</script>
</body>
</html>
