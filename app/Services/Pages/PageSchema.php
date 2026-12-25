<?php

namespace App\Services\Pages;

use App\Models\Form;
use App\Models\Page;
use App\Services\Forms\LandingContent;
use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The page format: {sections: [{id, type, layout?, background?, ...words}], seo: {title, description, image, hidden}}.
 * The builder and Claude both write it, and clean() is the only way in, so nothing unsafe is ever stored.
 *
 * Kinds of value: line (plain text), rich (bold, italic, links and lists), button {label, link}, image {src, alt},
 * url (https), form (a form's web address name), items (a list, each with the section's "item" values).
 */
class PageSchema
{
    public const MAX_SECTIONS = 40;

    public const MAX_ITEMS = 24;

    public const BACKGROUNDS = ['plain' => 'White', 'tint' => 'Light tint', 'brand' => 'Brand colour'];

    /** The section library, in the order the builder shows it. The first layout is the default. */
    public const SECTIONS = [
        'hero' => ['label' => 'Opening', 'help' => 'The headline, one main button and a picture. Start the page with this.',
            'fields' => ['title' => 'line', 'text' => 'rich', 'button' => 'button', 'button2' => 'button', 'note' => 'line', 'image' => 'image'],
            'layouts' => ['right' => 'Picture right', 'left' => 'Picture left', 'top' => 'Picture above', 'centre' => 'Words only']],
        'text' => ['label' => 'Text', 'help' => 'A heading and some words.', 'fields' => ['title' => 'line', 'text' => 'rich']],
        'picture_text' => ['label' => 'Picture and text', 'help' => 'A picture beside some words.',
            'fields' => ['title' => 'line', 'text' => 'rich', 'button' => 'button', 'image' => 'image'], 'layouts' => ['left' => 'Picture left', 'right' => 'Picture right']],
        'benefits' => ['label' => 'Benefits', 'help' => 'What people get, as a list with ticks or in columns.',
            'fields' => ['title' => 'line', 'text' => 'rich'], 'item' => ['title' => 'line', 'text' => 'rich'], 'item_label' => 'benefit',
            'layouts' => ['list' => 'List with ticks', 'two' => 'Two columns', 'three' => 'Three columns']],
        'steps' => ['label' => 'How it works', 'help' => 'Numbered steps.',
            'fields' => ['title' => 'line', 'text' => 'rich'], 'item' => ['title' => 'line', 'text' => 'rich'], 'item_label' => 'step',
            'layouts' => ['down' => 'Down the page', 'across' => 'Side by side']],
        'testimonials' => ['label' => 'Testimonials', 'help' => 'What clients said. Real words only, with their permission.',
            'fields' => ['title' => 'line'], 'item' => ['quote' => 'rich', 'name' => 'line', 'detail' => 'line'], 'item_label' => 'testimonial',
            'layouts' => ['two' => 'Two columns', 'one' => 'One below another']],
        'faq' => ['label' => 'Questions', 'help' => 'Questions people ask. Each answer opens with a click.',
            'fields' => ['title' => 'line'], 'item' => ['question' => 'line', 'answer' => 'rich'], 'item_label' => 'question'],
        'cta' => ['label' => 'Button', 'help' => 'A short line and a button.',
            'fields' => ['title' => 'line', 'text' => 'rich', 'button' => 'button']],
        'form' => ['label' => 'Your form', 'help' => 'One of your published forms, on the page.',
            'fields' => ['title' => 'line', 'text' => 'rich', 'form' => 'form', 'start' => 'line'],
            'layouts' => ['now' => 'Show the form', 'button' => 'Open it with a button']],
        'booking' => ['label' => 'Booking', 'help' => 'A button to your booking calendar.',
            'fields' => ['title' => 'line', 'text' => 'rich', 'label' => 'line', 'url' => 'url', 'note' => 'line']],
        'video' => ['label' => 'Video', 'help' => 'YouTube, Vimeo or an MP4. It loads only when someone presses play.',
            'fields' => ['title' => 'line', 'url' => 'url', 'image' => 'image', 'caption' => 'line']],
        'note' => ['label' => 'Footer note', 'help' => 'Small print, such as a disclaimer.', 'fields' => ['text' => 'rich']],
    ];

    /** @return array{sections: list<array>, seo: array} */
    public static function clean(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $sections = $ids = [];
        foreach (array_slice(array_values((array) ($raw['sections'] ?? [])), 0, self::MAX_SECTIONS) as $s) {
            $type = is_array($s) && is_string($s['type'] ?? null) ? $s['type'] : '';
            if (! isset(self::SECTIONS[$type])) {
                continue;
            }
            $def = self::SECTIONS[$type];
            $id = is_string($s['id'] ?? null) && preg_match('/^[a-z0-9]{4,16}$/', $s['id']) && ! isset($ids[$s['id']]) ? $s['id'] : Str::lower(Str::random(8));
            $ids[$id] = true;
            $out = ['id' => $id, 'type' => $type];
            if (isset($def['layouts'])) {
                $out['layout'] = self::choice($s['layout'] ?? null, $def['layouts']);
            }
            $out['background'] = self::choice($s['background'] ?? null, self::BACKGROUNDS);
            $out += self::values($def['fields'], $s);
            if (isset($def['item'])) {
                $out['items'] = collect((array) ($s['items'] ?? []))->filter(fn ($i) => is_array($i))->take(self::MAX_ITEMS)
                    ->map(fn ($i) => self::values($def['item'], $i))->values()->all();
            }
            $sections[] = $out;
        }
        $seo = is_array($raw['seo'] ?? null) ? $raw['seo'] : [];

        return ['sections' => $sections, 'seo' => ['title' => self::line($seo['title'] ?? '', 120), 'description' => self::line($seo['description'] ?? '', 320),
            'image' => self::https($seo['image'] ?? ''), 'hidden' => filter_var($seo['hidden'] ?? false, FILTER_VALIDATE_BOOL)]];
    }

    private static function choice(mixed $v, array $from): string
    {
        return is_string($v) && isset($from[$v]) ? $v : array_key_first($from);
    }

    private static function values(array $fields, array $from): array
    {
        $out = [];
        foreach ($fields as $key => $kind) {
            $v = $from[$key] ?? null;
            $a = is_array($v) ? $v : [];
            $out[$key] = match ($kind) {
                'rich' => self::rich($v),
                'button' => ['label' => self::line($a['label'] ?? '', 80), 'link' => self::link($a['link'] ?? '')],
                'image' => ['src' => self::https($a['src'] ?? ''), 'alt' => self::line($a['alt'] ?? '', 250)],
                'url' => self::https($v),
                'form' => is_string($v) && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $v) ? $v : '',
                default => self::line($v, 300),
            };
        }

        return $out;
    }

    public static function line(mixed $v, int $max): string
    {
        return is_scalar($v) ? trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), 0, $max)) : '';
    }

    public static function https(mixed $v): string
    {
        $v = is_string($v) ? trim($v) : '';

        $start = app()->isLocal() ? 'https?' : 'https'; // a copy running on your own computer has no https

        return strlen($v) <= 1000 && preg_match('#^'.$start.'://[^\s<>"\'\\\\]+$#', $v) ? $v : '';
    }

    /** Where a button goes: "form" or "booking" (a section on this page or the website's calendar), a web address, an email or a phone number. */
    public static function link(mixed $v): string
    {
        $v = is_string($v) ? trim($v) : '';
        if (in_array($v, ['form', 'booking'], true) || preg_match('/^mailto:[^\s<>"\'@]+@[^\s<>"\'@]+$/', $v) || preg_match('/^tel:\+?[0-9 ]{5,20}$/', $v)) {
            return $v;
        }

        return self::https($v);
    }

    /** Bold, italic, links and lists only. Plain text (as Claude may write it) becomes paragraphs. */
    public static function rich(mixed $v): string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '') {
            return '';
        }
        if (! preg_match('/<\/?(p|br|strong|b|em|i|a|ul|ol|li)\b/i', $v)) {
            $v = collect(preg_split("/\n\s*\n/", $v))->map(fn ($p) => '<p>'.preg_replace('/\r?\n/', '<br>', e(trim($p), false)).'</p>')->implode('');
        }
        $html = trim(self::sanitizer()->sanitize($v));
        if (! preg_match('/<(p|ul|ol)\b/', $html)) { // bold or links typed without paragraphs around them
            $html = collect(preg_split("/\n\s*\n/", $html))->map(fn ($p) => '<p>'.preg_replace('/\r?\n/', '<br />', trim($p)).'</p>')->implode('');
        }

        return trim(str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($html)))) === '' ? '' : $html;
    }

    private static ?HtmlSanitizer $sanitizer = null;

    private static function sanitizer(): HtmlSanitizer
    {
        $config = new HtmlSanitizerConfig;
        foreach (['p', 'br', 'strong', 'em', 'ul', 'ol', 'li'] as $tag) {
            $config = $config->allowElement($tag);
        }
        foreach (['b', 'i', 'u', 'span', 'div', 'h1', 'h2', 'h3', 'h4', 'blockquote'] as $tag) {
            $config = $config->blockElement($tag); // the words stay, the tag goes
        }

        return self::$sanitizer ??= new HtmlSanitizer($config->allowElement('a', ['href'])->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks(false)->forceAttribute('a', 'rel', 'noopener')->withMaxInputLength(20000));
    }

    /**
     * What must be put right before a page can go live, in plain words.
     *
     * @return list<array{id: ?string, text: string}>
     */
    public static function problems(array $c, Page $page): array
    {
        $out = [];
        $add = function (?array $s, string $text) use (&$out) {
            $out[] = ['id' => $s['id'] ?? null, 'text' => ($s ? self::SECTIONS[$s['type']]['label'].': ' : '').$text];
        };
        if (! $c['sections']) {
            $add(null, 'Add at least one section.');
        } elseif (! collect($c['sections'])->contains(fn ($s) => ($s['title'] ?? '') !== '')) {
            $add(null, 'The page needs a headline.');
        }
        $hasForm = collect($c['sections'])->contains(fn ($s) => $s['type'] === 'form');
        foreach ($c['sections'] as $s) {
            if (LandingContent::hasNote([$s])) {
                $add($s, 'replace the note in square brackets with the real words, or delete it.');
            }
            foreach (['button', 'button2'] as $b) {
                if (($s[$b]['label'] ?? '') === '') {
                    if ($s['type'] === 'cta' && $b === 'button') {
                        $add($s, 'the button needs some words.');
                    }

                    continue;
                }
                $link = $s[$b]['link'];
                if ($link === '') {
                    $add($s, 'choose where the button "'.$s[$b]['label'].'" goes.');
                } elseif ($link === 'form' && ! $hasForm) {
                    $add($s, 'the button "'.$s[$b]['label'].'" goes to the form, but there is no form on this page.');
                } elseif ($link === 'booking' && ! $page->bookingUrl($c)) {
                    $add($s, 'the button "'.$s[$b]['label'].'" goes to your booking calendar, but no booking link is set for this website.');
                }
            }
            if (($s['image']['src'] ?? '') !== '' && $s['image']['alt'] === '' && $s['type'] !== 'video') {
                $add($s, 'describe the picture in a few words, for people who can\'t see it.');
            }
            if ($s['type'] === 'form') {
                $form = $page->form($s['form']);
                if (! $form) {
                    $add($s, 'choose which form to show.');
                } elseif (! $form->isPublished() || ! $form->active) {
                    $add($s, 'the form "'.$form->name.'" is not live yet. Publish it first.');
                }
            }
            if ($s['type'] === 'booking' && ! ($s['url'] ?: $page->site?->booking_url)) {
                $add($s, 'add your booking link here, or once for the whole website under Sites.');
            }
            if ($s['type'] === 'video' && ! self::video($s['url'])) {
                $add($s, 'add a YouTube, Vimeo or MP4 address.');
            }
            if (isset(self::SECTIONS[$s['type']]['item']) && ! $s['items']) {
                $add($s, 'add at least one '.self::SECTIONS[$s['type']]['item_label'].', or delete the section.');
            }
        }

        return $out;
    }

    /** @return array{kind: string, src: string}|null how to play this address */
    public static function video(string $url): ?array
    {
        if (preg_match('#^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#', $url, $m)) {
            return ['kind' => 'frame', 'src' => 'https://www.youtube-nocookie.com/embed/'.$m[1].'?autoplay=1&rel=0'];
        }
        if (preg_match('#^https://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?:/([a-z0-9]+))?#', $url, $m)) {
            return ['kind' => 'frame', 'src' => 'https://player.vimeo.com/video/'.$m[1].'?autoplay=1&dnt=1'.(isset($m[2]) ? '&h='.$m[2] : '')];
        }

        return preg_match('#^https://[^?\#]+\.mp4([?\#]|$)#i', $url) ? ['kind' => 'file', 'src' => $url] : null;
    }

    /** A new section of this type as the builder adds it: words to type over, never made-up claims. */
    public static function starter(string $type): array
    {
        $item = fn (array ...$items) => $items;

        return ['type' => $type] + match ($type) {
            'hero' => ['title' => 'Your headline', 'text' => 'One or two lines on what people get and why it matters to them.', 'button' => ['label' => 'Get started', 'link' => '']],
            'text' => ['title' => 'Heading', 'text' => 'Click here and type.'],
            'picture_text' => ['title' => 'Heading', 'text' => 'Click here and type.'],
            'benefits' => ['title' => 'What you will get', 'items' => $item(['title' => 'First benefit'], ['title' => 'Second benefit'], ['title' => 'Third benefit'])],
            'steps' => ['title' => 'How it works', 'items' => $item(['title' => 'First step'], ['title' => 'Second step'], ['title' => 'Third step'])],
            'testimonials' => ['title' => 'What clients say', 'items' => $item(['quote' => '[ADD: a client\'s own words]', 'name' => '[ADD: first name or initials]'])],
            'faq' => ['title' => 'Questions people ask', 'items' => $item(['question' => 'A question', 'answer' => 'The answer.'])],
            'cta' => ['title' => 'Ready to start?', 'button' => ['label' => 'Get started', 'link' => '']],
            'form' => ['title' => '', 'start' => 'Start'],
            'booking' => ['title' => 'Book a time', 'label' => 'See free times'],
            'video' => ['title' => ''],
            'note' => ['text' => LandingContent::DISCLAIMER],
        };
    }
}
