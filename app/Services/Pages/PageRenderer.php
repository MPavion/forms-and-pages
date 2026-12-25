<?php

namespace App\Services\Pages;

use App\Models\Form;
use App\Models\Page;
use App\Models\Site;
use App\Services\Forms\FormLinks;
use Illuminate\Support\HtmlString;

/**
 * Turns a page's sections into HTML. The builder's canvas, the preview and the live page all use this, so what
 * Martin edits is what people see. With $edit on, empty parts are shown with a hint and words carry data-edit
 * (where they belong in the section) so the builder can make them editable in place.
 */
class PageRenderer
{
    public const LIVE = 'live';

    public const PREVIEW = 'preview'; // forms show their draft and nothing is saved

    public const EDIT = 'edit';

    /** @param array $content cleaned by PageSchema::clean() */
    public function __construct(public Page $page, public array $content, public string $mode = self::LIVE) {}

    /** @return array<string, string> section id => HTML */
    public function sections(?array $only = null): array
    {
        $out = [];
        $titled = false;
        $before = null;
        foreach ($this->content['sections'] as $s) {
            // The first headline on the page is its h1, the rest h2.
            $level = ! $titled && ($s['title'] ?? '') !== '' ? 1 : 2;
            $titled = $titled || $level === 1;
            if ($only === null || in_array($s['id'], $only, true)) {
                // Two white sections in a row get a thin line between them.
                $out[$s['id']] = view('pages.section', ['r' => $this, 's' => $s, 'level' => $level,
                    'ruled' => $before === 'plain' && $s['background'] === 'plain'])->render();
            }
            $before = $s['background'];
        }

        return $out;
    }

    public function editing(): bool
    {
        return $this->mode === self::EDIT;
    }

    /** A line of plain words. Empty ones are left out, except while editing, where they show a hint. */
    public function line(array $s, string $path, string $tag, string $class = '', string $hint = 'Type here'): HtmlString
    {
        $v = (string) data_get($s, $path, '');
        if ($v === '' && ! $this->editing()) {
            return new HtmlString('');
        }

        return new HtmlString('<'.$tag.($class ? ' class="'.e($class).'"' : '').$this->edit($path, 'line', $hint).'>'.e($v).'</'.$tag.'>');
    }

    /** Words with bold, italic, links and lists. Already cleaned by PageSchema::rich(). */
    public function rich(array $s, string $path, string $class = '', string $hint = 'Type here'): HtmlString
    {
        $v = (string) data_get($s, $path, '');
        if ($v === '' && ! $this->editing()) {
            return new HtmlString('');
        }

        return new HtmlString('<div class="'.e(trim('rich '.$class)).'"'.$this->edit($path, 'rich', $hint).'>'.$v.'</div>');
    }

    private function edit(string $path, string $kind, string $hint): string
    {
        return $this->editing() ? ' data-edit="'.e($path).'" data-kind="'.$kind.'" data-hint="'.e($hint).'"' : '';
    }

    public function button(array $s, string $key, string $class = 'btn', string $hint = 'Button words'): HtmlString
    {
        $b = $s[$key] ?? ['label' => '', 'link' => ''];
        if ($this->editing()) {
            return new HtmlString('<span class="'.e($class).($b['label'] === '' ? ' is-unset' : '').'"'.$this->edit($key.'.label', 'line', $hint).'>'.e($b['label']).'</span>');
        }
        $href = $this->href($b['link']);

        return new HtmlString($b['label'] === '' || ! $href ? '' : '<a class="'.e($class).'" href="'.e($href).'">'.e($b['label']).'</a>');
    }

    public function href(string $link): ?string
    {
        if ($link === 'form') {
            $form = collect($this->content['sections'])->firstWhere('type', 'form');

            return $form ? '#s-'.$form['id'] : null;
        }

        return ($link === 'booking' ? $this->page->bookingUrl($this->content) : $link) ?: null;
    }

    public function image(array $s, string $class = '', bool $first = false): HtmlString
    {
        $i = $s['image'];
        if ($i['src'] === '') {
            return new HtmlString($this->editing() ? '<div class="pic-empty '.e($class).'" data-pick="image">Click to add a picture</div>' : '');
        }

        return new HtmlString('<img class="'.e($class).'" src="'.e($i['src']).'" alt="'.e($i['alt']).'"'.($first ? ' fetchpriority="high"' : ' loading="lazy"')
            .' referrerpolicy="no-referrer"'.($this->editing() ? ' data-pick="image"' : '').'>');
    }

    public function form(string $slug): ?Form
    {
        return $this->page->form($slug)?->forSite($this->site());
    }

    /** People can fill this form in now. */
    public function open(?Form $form): bool
    {
        return (bool) ($form?->active && $form->isPublished());
    }

    /** The website's look, name and small print. */
    public function site(): ?Site
    {
        return $this->page->site;
    }

    public function colour(): string
    {
        $c = (string) $this->site()?->colour();

        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? Form::readable($c) : Form::DEFAULT_COLOUR;
    }

    /** CSS variables the page's styles use. Fonts come from fixed lists or the brain, so quotes are the only risk. */
    public function vars(): string
    {
        $font = fn (?string $f) => preg_replace('/[^\w\s,\'"-]/', '', $f ?? Site::fontStack(null));

        return '--brand:'.$this->colour().';--text-font:'.$font($this->site()?->bodyFont()).';--head-font:'.$font($this->site()?->headingFont());
    }

    /** The website's front page, from its first web address. */
    public function home(): ?string
    {
        $first = preg_split('/[\s,]+/', (string) $this->site()?->domains, -1, PREG_SPLIT_NO_EMPTY)[0] ?? null;

        return Form::origin($first);
    }

    /** The privacy notice of the first form on the page, worded for this website. */
    public function privacyUrl(): ?string
    {
        foreach ($this->content['sections'] as $s) {
            if ($s['type'] === 'form' && $form = $this->form($s['form'])) {
                return FormLinks::route('forms.privacy', ['slug' => $form->slug] + ($form->siteBySlug($this->site()?->slug) ? ['site' => $this->site()->slug] : []));
            }
        }

        return null;
    }
}
