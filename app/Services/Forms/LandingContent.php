<?php

namespace App\Services\Forms;

use App\Models\Form;

/**
 * The words on a landing page: {headline, subhead, for_who, bullets: [..], cta, about, faq: [{q, a}], disclaimer, image_url, image_alt}.
 * Plain text only. Nothing here is ever printed as HTML without escaping.
 */
class LandingContent
{
    /** Longest text for each plain part. */
    public const TEXT = ['headline' => 160, 'subhead' => 400, 'for_who' => 600, 'cta' => 60, 'about' => 2000, 'disclaimer' => 1500, 'image_url' => 500, 'image_alt' => 200];

    public const MAX_BULLETS = 6;

    public const MAX_FAQ = 8;

    public const SHAPE = '{headline, subhead?, for_who?, bullets?: [text], cta?, about?, faq?: [{q, a}], disclaimer, image_url? (https), image_alt?}';

    /** The policy wording for general coaching and wellbeing content, offered as a starting point. */
    public const DISCLAIMER = 'This content is for informational purposes and does not replace professional medical or psychological advice. Always consult a qualified healthcare professional for specific concerns.';

    /** Notes to the author left in drafts, e.g. "MARTIN: put the link here" or "[ADD: price]". */
    private const NOTE = '/\bMARTIN:|\[(?:ADD|AUTHOR|GAP|MARTIN)\b/u';

    /** @return array<string, mixed> every part present, trimmed and cut to length */
    public static function clean(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $text = fn ($v, int $max) => is_scalar($v) ? trim(mb_substr(trim((string) $v), 0, $max)) : '';
        $out = [];
        foreach (self::TEXT as $key => $max) {
            $out[$key] = $text($raw[$key] ?? '', $max);
        }
        if (! preg_match('#^https://[^\s<>"\']+$#', $out['image_url'])) {
            $out['image_url'] = '';
        }
        // The admin's repeater sends [{text: ..}], everything else sends plain text.
        $out['bullets'] = collect((array) ($raw['bullets'] ?? []))->map(fn ($b) => $text(is_array($b) ? ($b['text'] ?? '') : $b, 240))
            ->filter()->take(self::MAX_BULLETS)->values()->all();
        $out['faq'] = collect((array) ($raw['faq'] ?? []))->filter(fn ($f) => is_array($f))
            ->map(fn ($f) => ['q' => $text($f['q'] ?? '', 200), 'a' => $text($f['a'] ?? '', 1000)])
            ->filter(fn ($f) => $f['q'] !== '' && $f['a'] !== '')->take(self::MAX_FAQ)->values()->all();

        return $out;
    }

    /** @return list<string> why it cannot go live yet */
    public static function problems(array $c, ?Form $form): array
    {
        $out = [];
        if ($c['headline'] === '') {
            $out[] = 'The page needs a headline.';
        }
        if ($form?->category === 'self_assessment' && $c['disclaimer'] === '') {
            $out[] = 'A self-assessment page needs a disclaimer.';
        }
        if (self::hasNote($c)) {
            $out[] = 'The page still has a note to you in it, such as "MARTIN:" or "[ADD:". Replace it with the real words.';
        }
        if (! $form?->isPublished() || ! $form->active) {
            $out[] = 'Publish the form first, so the page has something to show.';
        } elseif (self::hasNote([$form->liveSteps(), $form->liveScoring(), $form->intro, $form->thank_you])) {
            $out[] = 'The live form still has a note to you in its questions or results, such as "MARTIN:". Fix the form and publish it again first.';
        }

        return $out;
    }

    public static function hasNote(array $parts): bool
    {
        $found = false;
        array_walk_recursive($parts, function ($v) use (&$found) {
            $found = $found || (is_string($v) && preg_match(self::NOTE, $v));
        });

        return $found;
    }
}
