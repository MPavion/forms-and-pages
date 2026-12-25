{{-- One section of a page: $r (PageRenderer), $s (the cleaned section), $level (1 for the page's first headline), $ruled (line above). Words are escaped or cleaned in PageRenderer. --}}
@php
    $h = 'h'.$level;
    $edit = $r->editing();
    $pic = isset($s['image']) && ($s['image']['src'] !== '' || $edit);
@endphp
<section id="s-{{ $s['id'] }}" class="sec sec-{{ $s['type'] }} bg-{{ $s['background'] }}{{ isset($s['layout']) ? ' is-'.$s['layout'] : '' }}{{ $pic ? ' has-pic' : '' }}{{ $ruled ? ' ruled' : '' }}">
<div class="in">
@switch($s['type'])
@case('hero')
    <div class="words">
        {{ $r->line($s, 'title', $h, '', 'Your headline') }}
        {{ $r->rich($s, 'text', 'lead', 'A line or two under the headline') }}
        @if ($edit || $s['button']['label'] !== '' || $s['button2']['label'] !== '')<div class="btns">{{ $r->button($s, 'button') }}{{ $r->button($s, 'button2', 'btn btn-2', 'Second button (optional)') }}</div>@endif
        {{ $r->line($s, 'note', 'p', 'small', 'Small line under the button (optional)') }}
    </div>
    @if ($s['layout'] !== 'centre'){{ $r->image($s, 'pic', $level === 1) }}@endif
    @break
@case('picture_text')
    {{ $r->image($s, 'pic') }}
    <div class="words">
        {{ $r->line($s, 'title', $h, '', 'Heading') }}
        {{ $r->rich($s, 'text') }}
        @if ($edit || $s['button']['label'] !== '')<div class="btns">{{ $r->button($s, 'button', 'btn', 'Button (optional)') }}</div>@endif
    </div>
    @break
@case('text')
    {{ $r->line($s, 'title', $h, '', 'Heading') }}
    {{ $r->rich($s, 'text') }}
    @break
@case('benefits')
@case('steps')
    {{ $r->line($s, 'title', $h, '', 'Heading') }}
    {{ $r->rich($s, 'text', 'intro', 'A line under the heading (optional)') }}
    @if ($s['items'])
    <{{ $s['type'] === 'steps' ? 'ol' : 'ul' }} class="items" role="list">
        @foreach ($s['items'] as $n => $item)
        <li>
            <span class="mark" aria-hidden="true">@if ($s['type'] === 'steps'){{ $n + 1 }}@else<svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>@endif</span>
            <div>{{ $r->line($s, "items.$n.title", $level === 1 ? 'h2' : 'h3', 'item-title', 'Short title') }}{{ $r->rich($s, "items.$n.text", '', 'More about it (optional)') }}</div>
        </li>
        @endforeach
    </{{ $s['type'] === 'steps' ? 'ol' : 'ul' }}>
    @endif
    @break
@case('testimonials')
    {{ $r->line($s, 'title', $h, '', 'Heading') }}
    <div class="items">
        @foreach ($s['items'] as $n => $item)
        <figure>
            <blockquote>{{ $r->rich($s, "items.$n.quote", '', 'What they said') }}</blockquote>
            @if ($edit || $item['name'] !== '' || $item['detail'] !== '')<figcaption>{{ $r->line($s, "items.$n.name", 'strong', '', 'Name or initials') }}{{ $r->line($s, "items.$n.detail", 'span', '', 'Such as "coaching client" (optional)') }}</figcaption>@endif
        </figure>
        @endforeach
    </div>
    @break
@case('faq')
    {{ $r->line($s, 'title', $h, '', 'Heading') }}
    @foreach ($s['items'] as $n => $item)
        @if ($edit)
        <div class="qa">{{ $r->line($s, "items.$n.question", 'p', 'q', 'The question') }}{{ $r->rich($s, "items.$n.answer", '', 'The answer') }}</div>
        @elseif ($item['question'] !== '')
        <details class="qa"><summary class="q">{{ $item['question'] }}</summary>{{ $r->rich($s, "items.$n.answer") }}</details>
        @endif
    @endforeach
    @break
@case('cta')
    {{ $r->line($s, 'title', $h, '', 'Heading') }}
    {{ $r->rich($s, 'text', '', 'A line above the button (optional)') }}
    <div class="btns">{{ $r->button($s, 'button') }}</div>
    @break
@case('form')
    @php($form = $r->form($s['form']))
    {{ $r->line($s, 'title', $h, '', 'Heading (optional)') }}
    {{ $r->rich($s, 'text', '', 'A line above the form (optional)') }}
    @if ($r->mode === 'live')
        @if ($r->open($form))
            @php($start = route('forms.start', ['slug' => $form->slug, 'site' => $r->site()?->slug], false))
            <div class="form-box" data-form="{{ route('forms.embed', $form->slug, false) }}" data-site="{{ $form->siteBySlug($r->site()?->slug) ? $r->site()->slug : '' }}" data-start="{{ $s['layout'] }}">
                @if ($s['layout'] === 'button')<div class="btns"><a class="btn" href="{{ $start }}">{{ $s['start'] ?: 'Start' }}</a></div>
                @else<p class="form-link"><a href="{{ $start }}">Open the form</a></p>@endif
            </div>
        @else
            <p>This form is closed at the moment.</p>
        @endif
    @else
        @if ($edit && $s['layout'] === 'button')<div class="btns">{{ $r->line($s, 'start', 'span', 'btn', 'Start') }}</div><p class="small">The form opens here when someone presses the button.</p>@endif
        @if ($form)<iframe class="form-try" src="{{ route('admin.forms.preview', ['form' => $form->id, 'site' => $r->site()?->slug]) }}" title="{{ $form->name }}" loading="lazy" @if ($edit) inert tabindex="-1" @endif></iframe>
        @elseif ($edit)<div class="pic-empty">Choose one of your forms on the right</div>@endif
    @endif
    @break
@case('booking')
    @php($to = $s['url'] ?: $r->page->bookingUrl($r->content))
    {{ $r->line($s, 'title', $h, '', 'Heading') }}
    {{ $r->rich($s, 'text', '', 'A line above the button (optional)') }}
    @if ($edit)<div class="btns">{{ $r->line($s, 'label', 'span', 'btn', 'See free times') }}</div>
    @elseif ($to)<div class="btns"><a class="btn" href="{{ $to }}">{{ $s['label'] ?: 'See free times' }}</a></div>@endif
    {{ $r->line($s, 'note', 'p', 'small', 'Small line under the button (optional)') }}
    @break
@case('video')
    @php($video = \App\Services\Pages\PageSchema::video($s['url']))
    {{ $r->line($s, 'title', $h, '', 'Heading (optional)') }}
    @if ($video && ! $edit && $video['kind'] === 'file')
        <video class="player" controls preload="none" playsinline src="{{ $video['src'] }}" @if ($s['image']['src']) poster="{{ $s['image']['src'] }}" @endif></video>
    @elseif ($video && ! $edit)
        {{-- Nothing is asked of YouTube or Vimeo until someone presses play. --}}
        <a class="player" href="{{ $s['url'] }}" data-video="{{ $video['src'] }}" data-title="{{ $s['title'] ?: 'Video' }}">@if ($s['image']['src'])<img src="{{ $s['image']['src'] }}" alt="" loading="lazy" referrerpolicy="no-referrer">@endif<span class="play"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>Play the video</span></a>
    @elseif ($edit)
        <div class="player">@if ($s['image']['src'])<img src="{{ $s['image']['src'] }}" alt="">@endif<span class="play">{{ $video ? 'Video ready. Try it in Preview.' : 'Add the video\'s address on the right' }}</span></div>
    @endif
    {{ $r->line($s, 'caption', 'p', 'small', 'Caption (optional)') }}
    @break
@case('note')
    {{ $r->rich($s, 'text', 'small', 'Small print') }}
    @break
@endswitch
</div>
</section>
