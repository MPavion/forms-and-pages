{{-- The website's header: $r (PageRenderer). --}}
@php($name = $r->site()?->name ?? '')
@php($home = $r->home())
<header class="top"><div class="in">
    @if ($home)<a href="{{ $home }}" title="Go to {{ $name }}">@endif
    @if ($r->site()?->logo())<img src="{{ $r->site()->logo() }}" alt="{{ $name }}" referrerpolicy="no-referrer" onerror="this.nextElementSibling.hidden=false;this.remove()"><span hidden>{{ $name }}</span>@else<span>{{ $name }}</span>@endif
    @if ($home)</a>@endif
</div></header>
