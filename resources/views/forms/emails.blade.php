<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Emails: {{ $form->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f4f4f5; color: #18181b; }
        .note { background: #fffbeb; border-bottom: 1px solid #fcd34d; color: #78350f; padding: 8px 16px; font-size: .85rem; display: flex; flex-wrap: wrap; gap: 6px 16px; justify-content: space-between; }
        .note a { color: inherit; }
        main { max-width: 760px; margin: 0 auto; padding: 20px 16px 48px; }
        h1 { font-size: 1.25rem; margin: 0 0 16px; }
        section { margin: 0 0 24px; }
        h2 { font-size: 1rem; margin: 0; }
        .when { margin: 2px 0 8px; color: #52525b; font-size: .88rem; }
        .mail { background: #fff; border: 1px solid #e4e4e7; border-radius: 12px; overflow: hidden; }
        .off .mail { opacity: .55; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: 2px 12px; margin: 0; padding: 12px 16px; border-bottom: 1px solid #e4e4e7; font-size: .88rem; }
        dt { color: #71717a; } dd { margin: 0; overflow-wrap: anywhere; } .subject { font-weight: 600; }
        .body { padding: 16px; white-space: pre-wrap; overflow-wrap: anywhere; }
    </style>
</head>
<body>
<div class="note" role="note"><span><strong>Email preview</strong> with made-up answers, from your saved draft. Nothing is sent.</span>
    @if ($form->allSites()->count() > 1)
        <span>@foreach ($form->allSites() as $s)<a href="{{ route('admin.forms.emails', ['form' => $form, 'site' => $s->slug]) }}">{{ $s->name }}</a>@unless ($loop->last) · @endunless @endforeach</span>
    @endif
</div>
<main>
    <h1>Emails from {{ $form->name }}</h1>
    @foreach ($emails as $m)
        <section @class(['off' => ! $m['sent']])>
            <h2>{{ $m['name'] }}</h2>
            <p class="when">{{ $m['when'] }}</p>
            <div class="mail">
                <dl><dt>From</dt><dd>{{ $m['from'] }}</dd><dt>To</dt><dd>{{ $m['to'] }}</dd>@if ($m['reply_to'])<dt>Replies to</dt><dd>{{ $m['reply_to'] }}</dd>@endif<dt>Subject</dt><dd class="subject">{{ $m['subject'] }}</dd></dl>
                <div class="body">{{ $m['body'] }}</div>
            </div>
        </section>
    @endforeach
    <p class="when">The report-ready and follow-up emails of an AI report are written for each person, so they are shown with the report under AI reports.</p>
</main>
</body>
</html>
