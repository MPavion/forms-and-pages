<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forms and Pages</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f5f6f8; color: #1f2933; line-height: 1.6; }
        main { max-width: 640px; margin: 0 auto; padding: 64px 16px; }
        h1 { font-size: 1.8rem; margin: 0 0 8px; }
        .card { background: #fff; border-radius: 12px; padding: 24px; margin-top: 24px; }
        footer { font-size: .85rem; color: #6b7785; margin-top: 32px; }
    </style>
</head>
<body><main>
    <h1>Forms and Pages</h1>
    <p>We host online forms for businesses. If you filled in a form here, it belongs to the business named on it, and they are responsible for your information.</p>
    <div class="card">
        <strong>Getting emails you don't want?</strong>
        <p>Every reminder we send has a link at the bottom to stop them. You can also reply to the email and ask.</p>
        <strong>Questions about your data?</strong>
        <p>Open the form's privacy notice (linked at the bottom of every form) for who to contact.</p>
    </div>
    @php($company = \App\Models\Setting::get('operator_details'))
    @if ($company)<footer>{{ $company }}</footer>@endif
</main></body>
</html>
