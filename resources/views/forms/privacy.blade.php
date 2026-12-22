<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Privacy notice | {{ $form->controller() }}</title>
    <style>
        body { margin: 0; font-family: {!! $form->fontStack() !!}; background: #f5f6f8; color: #1f2933; line-height: 1.6; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 16px 48px; }
        .card { background: #fff; border-radius: 12px; padding: 24px; border-top: 4px solid {{ $form->colour() }}; }
        h1 { font-size: 1.5rem; margin-top: 0; } h2 { font-size: 1.05rem; margin: 1.4rem 0 .3rem; }
    </style>
</head>
<body><main><div class="card">
    <h1>Privacy notice</h1>
    <p>This notice covers the information you give us on the form "{{ $form->headline }}".</p>
    <h2>Who is responsible for your information</h2>
    <p>{{ $form->controller() }}{{ $form->controllerDetails() ? ', '.$form->controllerDetails() : '' }}.
        @if ($form->privacyContact()) You can contact us about your information at <a href="mailto:{{ $form->privacyContact() }}">{{ $form->privacyContact() }}</a>.@endif</p>
    <h2>What we collect and why</h2>
    <p>The details you enter, your answers, and any documents you upload. Your answers are saved as you type, so you can come back to the form later; if you give us your email address and stop part way, we may send you up to {{ $form->max_reminders }} reminder{{ $form->max_reminders === 1 ? '' : 's' }} with a link back to it, each with a way to stop them. To save you typing, some answers may already be filled in from what you have told us before or from public records such as Companies House. We use all of this only to deal with your enquiry: to prepare what you asked for and to contact you about it. Our lawful basis is your request (taking steps at your request) and, where we pass your details on, your agreement.</p>
    @if ($form->remembersPeople())
    <p>If you tick "Remember me", your browser keeps a random key for this website, and we keep your name and email with it, so other forms here can fill them in for you. It lasts {{ \App\Models\RememberedPerson::MONTHS }} months from when you last use it. Press "Not you?" on any form to forget it straight away.</p>
    @endif
    <h2>Who we share it with</h2>
    @if ($form->consentLabel())
        <p>Only if you tick the box agreeing to it: "{{ $form->consentLabel() }}"</p>
    @else
        <p>We do not pass your details to anyone else, except the service providers that host our systems under strict confidentiality.</p>
    @endif
    <p>We never sell your information. Our service providers (hosting, email delivery) process it only on our instructions and under strict confidentiality.</p>
    <h2>How we keep it safe and for how long</h2>
    <p>Everything is sent over an encrypted connection and stored privately. Documents you upload are permanently deleted {{ $form->delete_files_after_days }} days after you send them. @if ($form->private_answers && $form->delete_entries_after_months)Your answers are also encrypted where we store them, and only we can open them. They are permanently deleted {{ $form->keptFor() }} after your last session with us, unless we have to keep them longer, for example because of a complaint or a legal claim. If you never finish the form, they are deleted within a year.@else Your other details are kept only as long as needed for your enquiry and any resulting service.@endif</p>
    <h2>Your rights</h2>
    <p>You can ask to see, correct or delete your information, or object to how we use it, at any time{{ $form->privacyContact() ? ' by emailing '.$form->privacyContact() : '' }}. You can also complain to the Information Commissioner's Office (ico.org.uk).</p>
</div></main></body>
</html>
