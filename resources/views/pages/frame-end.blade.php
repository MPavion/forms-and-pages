{{-- The website's footer: $r (PageRenderer). --}}
@php($site = $r->site())
@php($contact = $site?->privacy_email ?: $site?->reply_to)
@php($privacy = $r->privacyUrl())
<footer class="end"><div class="in">
    <p>{{ $site?->controller_name ?: $site?->name }}{{ $site?->controller_details ? ' · '.$site->controller_details : '' }}</p>
    @if ($contact || $privacy)<p>@if ($contact)Questions? <a href="mailto:{{ $contact }}">{{ $contact }}</a>@endif @if ($privacy)<a href="{{ $privacy }}" target="_blank" rel="noopener">Privacy notice</a>@endif</p>@endif
</div></footer>
