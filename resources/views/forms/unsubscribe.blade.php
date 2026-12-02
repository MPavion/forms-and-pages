<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Reminders | {{ $form->brandName() }}</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f5f6f8; color: #1f2933; line-height: 1.6; }
        main { max-width: 560px; margin: 0 auto; padding: 48px 16px; }
        .card { background: #fff; border-radius: 12px; padding: 24px; border-top: 4px solid {{ $form->colour() }}; }
        h1 { font-size: 1.3rem; margin-top: 0; }
        button { background: {{ $form->colour() }}; color: #fff; border: 0; border-radius: 8px; padding: 10px 18px; font-size: 1rem; cursor: pointer; }
    </style>
</head>
<body><main><div class="card">
    @if ($done)
        <h1>You won't get any more reminders</h1>
        <p>We won't email you about "{{ $form->headline }}" again. If you change your mind, your answers are still saved at your private link.</p>
    @else
        <h1>Stop reminders?</h1>
        <p>We'll stop emailing you reminders about "{{ $form->headline }}".</p>
        <form method="post"><button type="submit">Stop reminders</button></form>
    @endif
</div></main></body>
</html>
