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

    public const MAX_TOTALS = 10;

    public const MAX_RESULTS = 60;

    /** Tidies scoring settings. Null when there is nothing to score. */
    public static function clean(mixed $s): ?array
    {
        if (is_string($s)) {
            $s = json_decode($s, true);
        }
        if (! is_array($s) || $s === []) {
            return null;
        }
        $totals = collect(is_array($s['totals'] ?? null) ? $s['totals'] : [])->take(self::MAX_TOTALS)->map(function ($t) {
            $t = is_array($t) ? $t : ['key' => $t];
            $key = FormSchema::key($t['key'] ?? '');

            return $key === '' ? null : ['key' => $key, 'label' => Str::limit(trim((string) ($t['label'] ?? Str::headline($key))), 80, '')];
        })->filter()->unique('key')->values();
        $known = $totals->pluck('key')->push(self::DEFAULT_TOTAL)->all();
        $results = collect(is_array($s['results'] ?? null) ? $s['results'] : [])->take(self::MAX_RESULTS)->map(fn ($r) => is_array($r) ? self::cleanResult($r, $known) : null)
            ->filter()->values()->all();
        if (! $results) {
            return null;
        }

        return array_filter(['totals' => $totals->all(), 'results' => $results,
            'show_score' => (bool) ($s['show_score'] ?? true), 'email' => (bool) ($s['email'] ?? false)], fn ($v) => $v !== []);
    }

    /**
     * One result: shown when all its conditions hold. Conditions: a total's score from `min` to `max`; `when`, a list of
     * such ranges on other totals; `highest`, a total that beat every other (ties go to the first listed); or `always`.
     * Results share a `section` (by default their total): only the first that matches in each section is shown.
     */
    private static function cleanResult(array $r, array $known): ?array
    {
        if (blank($r['title'] ?? null)) {
            return null;
        }
        $range = function ($c) use ($known) {
            $total = FormSchema::key($c['total'] ?? self::DEFAULT_TOTAL) ?: self::DEFAULT_TOTAL;
            if (! in_array($total, $known, true) || (! is_numeric($c['min'] ?? null) && ! is_numeric($c['max'] ?? null))) {
                return null;
            }

            return array_filter(['total' => $total, 'min' => is_numeric($c['min'] ?? null) ? $c['min'] + 0 : null,
                'max' => is_numeric($c['max'] ?? null) ? $c['max'] + 0 : null], fn ($v) => $v !== null);
        };
        $out = [];
        if (isset($r['min']) || isset($r['max'])) {
            if (! $main = $range($r)) {
                return null;
            }
            $out += $main;
        }
        if (isset($r['when'])) {
            $when = array_map($range, is_array($r['when']) ? array_slice($r['when'], 0, 10) : []);
            if (! $when || in_array(null, $when, true)) {
                return null;
            }
            $out['when'] = $when;
        }
        if (isset($r['highest'])) {
            $h = FormSchema::key($r['highest']);
            if (! in_array($h, $known, true)) {
                return null;
            }
            $out['highest'] = $h;
        }
        if (! $out) { // shown to everyone; results saved before `always` was kept only have their section to go by
            if (empty($r['always']) && blank($r['section'] ?? null)) {
                return null;
            }
            $out['always'] = true;
        }
        $section = FormSchema::key($r['section'] ?? '') ?: ($out['total'] ?? $out['highest'] ?? 'result');
        if (isset($out['highest'])) {
            $section = FormSchema::key($r['section'] ?? '') ?: 'result';
        }

        return ['section' => $section] + $out + ['title' => Str::limit(trim((string) $r['title']), 150, ''),
            'text' => Str::limit(trim((string) ($r['text'] ?? '')), 6000, '')] + (! empty($r['hide_score']) ? ['hide_score' => true] : []);
    }

    /** Whether a result's conditions hold for these totals. */
    private static function matches(array $r, array $totals, array $order): bool
    {
        $in = fn ($c) => ($score = $totals[$c['total']]['score'] ?? 0) >= ($c['min'] ?? -INF) && $score <= ($c['max'] ?? INF);
        if (isset($r['total']) && ! $in($r)) {
            return false;
        }
        foreach ($r['when'] ?? [] as $c) {
            if (! $in($c)) {
                return false;
            }
        }
        if (isset($r['highest'])) {
            $top = collect($order)->reduce(fn ($carry, $k) => $carry === null || ($totals[$k]['score'] ?? 0) > ($totals[$carry]['score'] ?? 0) ? $k : $carry);

            return $top === $r['highest'];
        }

        return true;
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
        // Totals in the order they were named, for "highest" (ties go to the first).
        $order = collect($scoring['totals'] ?? [])->pluck('key')->all() ?: [self::DEFAULT_TOTAL];
        $results = [];
        foreach (collect($scoring['results'])->groupBy(fn ($r) => $r['section'] ?? $r['total'] ?? 'result') as $bands) {
            $band = $bands->first(fn ($b) => self::matches($b, $totals, $order));
            if (! $band) {
                continue;
            }
            $total = $band['total'] ?? $band['highest'] ?? null;
            $results[] = ['section' => $band['section'] ?? $total, 'total' => $total,
                'label' => $total ? ($labels[$total] ?? ($total === self::DEFAULT_TOTAL ? 'Your score' : Str::headline($total))) : null,
                'score' => $total ? ($totals[$total]['score'] ?? 0) : null, 'max' => $total ? ($totals[$total]['max'] ?? 0) : null,
                'score_line' => $total !== null && empty($band['hide_score']) && ($scoring['show_score'] ?? true),
                'title' => $fill($band['title'], (string) $total), 'text' => $fill($band['text'], (string) $total)];
        }

        return ['totals' => (object) $totals, 'results' => $results, 'show_score' => (bool) ($scoring['show_score'] ?? true)];
    }

    /**
     * Scores nobody planned for: points without results, results nobody can get, and gaps or overlaps between score bands.
     *
     * @return list<string>
     */
    public static function warnings(?array $scoring, array $fields): array
    {
        $points = self::totals(array_map(fn ($f) => array_diff_key($f, ['visible_if' => 1]), $fields), []);
        if (empty($scoring['results'])) {
            return $points ? ['Answers have points, but there are no results, so people will only see the thank-you message.'] : [];
        }
        $labels = collect($scoring['totals'] ?? [])->pluck('label', 'key');
        $label = fn (string $k) => '"'.($labels[$k] ?? ($k === self::DEFAULT_TOTAL ? 'Total score' : Str::headline($k))).'"';
        $out = [];
        $used = collect($scoring['results'])->flatMap(fn ($r) => array_merge([$r['total'] ?? null, $r['highest'] ?? null], array_column($r['when'] ?? [], 'total')))->filter()->unique();
        foreach ($used as $k) {
            if (! isset($points[$k])) {
                $out[] = 'Results use '.$label($k).', but no answer gives points to it.';
            }
        }
        // Plain score bands, one section at a time. Sections with other kinds of result are left to "Try it".
        foreach (collect($scoring['results'])->groupBy(fn ($r) => $r['section'] ?? $r['total'] ?? 'result') as $bands) {
            $k = $bands[0]['total'] ?? null;
            if (! $k || ! isset($points[$k]) || $bands->contains(fn ($b) => ($b['total'] ?? null) !== $k || isset($b['when']) || isset($b['highest']) || isset($b['always']))) {
                continue;
            }
            $max = (int) min(1000, $points[$k]['max']);
            $missing = [];
            $twice = [];
            for ($n = self::lowest($fields, $k); $n <= $max; $n++) {
                $hits = $bands->filter(fn ($b) => $n >= ($b['min'] ?? -INF) && $n <= ($b['max'] ?? INF))->count();
                if ($hits === 0) {
                    $missing[] = $n;
                } elseif ($hits > 1) {
                    $twice[] = $n;
                }
            }
            if ($missing) {
                $out[] = 'No result for '.$label($k).' at '.self::spans($missing).'.';
            }
            if ($twice) {
                $out[] = 'More than one result fits '.$label($k).' at '.self::spans($twice).'. People see the first one.';
            }
            foreach ($bands as $b) {
                if (($b['min'] ?? -INF) > $points[$k]['max']) {
                    $out[] = 'Nobody can reach "'.$b['title'].'": it needs '.self::show($b['min']).' and the most anyone can score is '.self::show($points[$k]['max']).'.';
                }
            }
        }

        return $out;
    }

    /** The lowest score this total can have when every question is answered, never above 0 (questions can be skipped). */
    private static function lowest(array $fields, string $total): int
    {
        $low = 0;
        foreach ($fields as $f) {
            $points = collect($f['options'] ?? [])->map(fn ($o) => ($o['scores'][$total] ?? 0) + (($f['score_group'] ?? self::DEFAULT_TOTAL) === $total ? ($o['score'] ?? 0) : 0));
            $low += in_array($f['type'], ['checkbox', 'choice_images'], true) ? $points->filter(fn ($n) => $n < 0)->sum() : min(0, $points->min() ?? 0) * ($f['type'] === 'grid' ? count($f['rows'] ?? []) : 1);
        }

        return (int) max(-1000, $low);
    }

    /** [3, 4, 5, 9] as "3 to 5 and 9". */
    private static function spans(array $numbers): string
    {
        $spans = [];
        foreach ($numbers as $n) {
            $last = count($spans) - 1;
            if ($last >= 0 && $spans[$last][1] === $n - 1) {
                $spans[$last][1] = $n;
            } else {
                $spans[] = [$n, $n];
            }
        }

        return collect($spans)->map(fn ($s) => $s[0] === $s[1] ? (string) $s[0] : $s[0].' to '.$s[1])->join(', ', ' and ');
    }

    /** Plain text of the results, for the email. */
    public static function text(array $scores): string
    {
        return collect($scores['results'] ?? [])->map(fn ($r) => ($r['title'])
            .(self::scoreLine($r, $scores) ? "\n".self::scoreLine($r, $scores) : '')
            .(filled($r['text']) ? "\n\n".FormSchema::plainText($r['text']) : ''))->implode("\n\n---\n\n");
    }

    /** "Inattention: 12 out of 36", or null when this result does not show a score. */
    public static function scoreLine(array $r, array $scores): ?string
    {
        $show = $r['score_line'] ?? (! empty($scores['show_score']) && isset($r['total']));

        return $show && isset($r['score']) ? $r['label'].': '.self::show($r['score']).' out of '.self::show($r['max']) : null;
    }

    /** Result text as safe HTML: **bold**, *italic*, links and lists, line breaks kept and web addresses made into links. */
    public static function html(string $text): string
    {
        return trim(FormSchema::richText($text));
    }

    public static function show(int|float $n): string
    {
        return floor($n) == $n ? (string) (int) $n : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
