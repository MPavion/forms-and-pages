<?php

namespace App\Services\Forms;

use Illuminate\Support\Str;

/**
 * Quizzes and self-assessments. Options carry points (`score`, or `scores` for several totals at once), rating and
 * slider answers can count their own number (`scored`), and each total has results: score bands with a title and text.
 *
 * The scoring settings, kept beside the steps and published with them:
 * {
 *   "totals":  [{"key": "inattention", "label": "Inattention"}],     optional; "total" is used when none are named
 *   "results": [{"total": "inattention", "min": 0, "max": 12, "title": "Few signs", "text": "Your score was {score} out of {max}..."}],
 *   "show_score": true,      show "12 out of 36" beside each result
 *   "email": true            email the results with their private link
 * }
 * A field's points go to its `score_group`, else to "total". Hidden questions never count.
 */
class FormScoring
{
    public const DEFAULT_TOTAL = 'total';

    /** Tidies scoring settings. Null when there is nothing to score. */
    public static function clean(mixed $s): ?array
    {
        if (is_string($s)) {
            $s = json_decode($s, true);
        }
        if (! is_array($s) || $s === []) {
            return null;
        }
        $totals = collect(is_array($s['totals'] ?? null) ? $s['totals'] : [])->take(10)->map(function ($t) {
            $t = is_array($t) ? $t : ['key' => $t];
            $key = FormSchema::key($t['key'] ?? '');

            return $key === '' ? null : ['key' => $key, 'label' => Str::limit(trim((string) ($t['label'] ?? Str::headline($key))), 80, '')];
        })->filter()->unique('key')->values();
        $known = $totals->pluck('key')->push(self::DEFAULT_TOTAL)->all();
        $results = collect(is_array($s['results'] ?? null) ? $s['results'] : [])->take(40)->map(function ($r) use ($known) {
            if (! is_array($r) || ! is_numeric($r['min'] ?? null) || ! is_numeric($r['max'] ?? null) || blank($r['title'] ?? null)) {
                return null;
            }
            $total = FormSchema::key($r['total'] ?? self::DEFAULT_TOTAL) ?: self::DEFAULT_TOTAL;

            return in_array($total, $known, true) ? ['total' => $total, 'min' => $r['min'] + 0, 'max' => max($r['min'] + 0, $r['max'] + 0),
                'title' => Str::limit(trim((string) $r['title']), 150, ''), 'text' => Str::limit(trim((string) ($r['text'] ?? '')), 4000, '')] : null;
        })->filter()->values()->all();
        if (! $results) {
            return null;
        }

        return array_filter(['totals' => $totals->all(), 'results' => $results,
            'show_score' => (bool) ($s['show_score'] ?? true), 'email' => (bool) ($s['email'] ?? false)], fn ($v) => $v !== []);
    }

    /**
     * Each total's score and highest possible score, counting only questions this person was shown.
     *
     * @return array<string, array{score: int|float, max: int|float}>
     */
    public static function totals(array $fields, array $answers): array
    {
        $sum = [];
        $add = function (string $group, int|float $score, int|float $max) use (&$sum) {
            $sum[$group] ??= ['score' => 0, 'max' => 0];
            $sum[$group]['score'] += $score;
            $sum[$group]['max'] += $max;
        };
        foreach ($fields as $f) {
            if (! FormSchema::visible($f, $answers)) {
                continue;
            }
            $group = $f['score_group'] ?? self::DEFAULT_TOTAL;
            $value = $answers[$f['key']] ?? null;
            if (in_array($f['type'], ['slider', 'rating'], true) && ! empty($f['scored'])) {
                $add($group, is_numeric($value) ? $value + 0 : 0, $f['max']);

                continue;
            }
            $options = collect($f['options'] ?? []);
            if ($options->isEmpty() || ! $options->contains(fn ($o) => isset($o['score']) || isset($o['scores']))) {
                continue;
            }
            $points = fn (array $o) => (isset($o['score']) ? [$group => $o['score']] : []) + ($o['scores'] ?? []);
            $groups = $options->flatMap(fn ($o) => array_keys($points($o)))->unique();
            $picked = match ($f['type']) {
                'grid' => array_values(is_array($value) ? $value : []),
                'checkbox', 'choice_images' => is_array($value) ? $value : [],
                default => filled($value) && is_scalar($value) ? [$value] : [],
            };
            $times = $f['type'] === 'grid' ? count($f['rows']) : 1;
            foreach ($groups as $g) {
                $each = $options->map(fn ($o) => $points($o)[$g] ?? 0);
                $max = in_array($f['type'], ['checkbox', 'choice_images'], true) ? $each->filter(fn ($n) => $n > 0)->sum() : $each->max() * $times;
                $score = $options->whereIn('value', $picked)->sum(fn ($o) => ($points($o)[$g] ?? 0) * ($f['type'] === 'grid' ? count(array_keys($picked, $o['value'], true)) : 1));
                $add($g, $score, $max);
            }
        }

        return $sum;
    }

    /**
     * What this person gets: their totals and the result for each, with {score}, {max}, {score:name} and {max:name}
     * filled in. Kept on the entry so later edits to the form never change a result someone was given.
     */
    public static function results(?array $scoring, array $fields, array $answers): ?array
    {
        if (! $scoring || empty($scoring['results'])) {
            return null;
        }
        $totals = self::totals($fields, $answers);
        $labels = collect($scoring['totals'] ?? [])->pluck('label', 'key')->all();
        $fill = function (string $text, string $total) use ($totals) {
            $text = preg_replace_callback('/\{(score|max):([a-z0-9_]+)\}/', fn ($m) => self::show($totals[$m[2]][$m[1]] ?? 0), $text);

            return strtr($text, ['{score}' => self::show($totals[$total]['score'] ?? 0), '{max}' => self::show($totals[$total]['max'] ?? 0)]);
        };
        $results = [];
        foreach (collect($scoring['results'])->groupBy('total') as $total => $bands) {
            $score = $totals[$total]['score'] ?? 0;
            $band = $bands->first(fn ($b) => $score >= $b['min'] && $score <= $b['max']);
            if ($band) {
                $results[] = ['total' => $total, 'label' => $labels[$total] ?? ($total === self::DEFAULT_TOTAL ? 'Your score' : Str::headline($total)),
                    'score' => $score, 'max' => $totals[$total]['max'] ?? 0, 'title' => $fill($band['title'], $total), 'text' => $fill($band['text'], $total)];
            }
        }

        return ['totals' => (object) $totals, 'results' => $results, 'show_score' => (bool) ($scoring['show_score'] ?? true)];
    }

    /** Plain text of the results, for the email. */
    public static function text(array $scores): string
    {
        return collect($scores['results'] ?? [])->map(fn ($r) => ($r['title'])
            .(! empty($scores['show_score']) ? "\n".$r['label'].': '.self::show($r['score']).' out of '.self::show($r['max']) : '')
            .(filled($r['text']) ? "\n\n".$r['text'] : ''))->implode("\n\n---\n\n");
    }

    public static function show(int|float $n): string
    {
        return floor($n) == $n ? (string) (int) $n : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
