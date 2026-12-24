<?php

namespace App\Services\Forms;

use App\Support\Countries;
use Illuminate\Support\Str;

/**
 * Our own simple form format (steps of fields), lifted from Martin's Leads. The builder and the AI write it,
 * the server checks answers against it, and it is turned into SurveyJS JSON for the page.
 *
 * Field: {key, type, label, help?, required?, options?: [{value, label, icon?, score?, scores?}], rows? (grid), min?, max?, step?,
 *   min_label?, max_label? (slider, rating), scored? and score_group? (quizzes), visible_if?, prefill?, default?,
 *   width? (half or third: sits beside the questions next to it; full when left out),
 *   width_tablet?, width_phone? (full, half or third on those screens; by default thirds become halves on tablets
 *   and everything is full width on phones),
 *   columns? (1 to 4) and columns_phone? (1 or 2): choices side by side in one tick-box or pick-one question}
 * visible_if: {field, equals|not_equals|contains|at_least|at_most}, or {all: [...]} / {any: [...]}.
 */
class FormSchema
{
    public const TYPES = [
        'choice_images' => 'Tick boxes with pictures', 'checkbox' => 'Tick boxes', 'radio' => 'Pick one', 'yes_no' => 'Yes or no',
        'text' => 'Short text', 'textarea' => 'Long text', 'email' => 'Email', 'uk_mobile' => 'UK mobile', 'uk_postcode' => 'UK postcode',
        'company_search' => 'Company search (Companies House)', 'number' => 'Number', 'date' => 'Date', 'file' => 'File upload', 'info' => 'Text only',
        'dropdown' => 'Drop-down list', 'slider' => 'Slider', 'rating' => 'Rating scale', 'grid' => 'Grid (several rows, same choices)',
        'signature' => 'Signature', 'phone' => 'Phone (any country)',
        'heading' => 'Headline', 'divider' => 'Separator line', 'image' => 'Image',
        'country' => 'Country', 'address' => 'Address (with lookup)', 'hidden' => 'Hidden or live value',
        'premises' => 'Is this your business? (Martin\'s Leads)', 'order' => 'Order and payment', 'invite_code' => 'Invitation code',
        'appointment' => 'Appointment time (your booking calendar)',
    ];

    /** Types used by paid order forms (OrderDesk) and booking forms (Bookings): at most one of each per form. */
    public const ORDER_TYPES = ['premises', 'order', 'invite_code', 'appointment'];

    /** Most money a single order item can cost, in pence. */
    public const MAX_PRICE_PENCE = 100000;

    /**
     * Where a hidden field's value comes from, filled in when the form is opened (Martin, 2026-12-18). The person never
     * sees or changes it; show-only-if rules can use it.
     */
    public const HIDDEN_SOURCES = [
        'url' => 'A value in the link (e.g. ?service_id=11)', 'page_url' => 'The page address the form is on', 'referrer' => 'The page they came from',
        'date' => 'Today\'s date', 'datetime' => 'Date and time', 'utm_source' => 'Campaign source (utm_source)', 'utm_medium' => 'Campaign medium (utm_medium)',
        'utm_campaign' => 'Campaign name (utm_campaign)', 'utm_term' => 'Campaign term (utm_term)', 'utm_content' => 'Campaign content (utm_content)',
        'website' => 'The website it was filled in on', 'fixed' => 'A fixed value',
    ];

    /** Layout pieces: shown on the form, never answered (Martin, 2026-12-18). */
    public const DISPLAY_TYPES = ['info', 'heading', 'divider', 'image'];

    public static function isDisplay(array $field): bool
    {
        return in_array($field['type'] ?? null, self::DISPLAY_TYPES, true);
    }

    /** Types whose answers come from a list of options. Grid options are its columns. */
    public const CHOICE_TYPES = ['choice_images', 'checkbox', 'radio', 'dropdown', 'grid'];

    public const MAX_STEPS = 40;

    public const MAX_FIELDS_PER_STEP = 60;

    public const MAX_OPTIONS = 40;

    /** Drop-down lists may be long (years, products); people search them by typing. */
    public const MAX_DROPDOWN_OPTIONS = 300;

    /** Types whose choices can sit in columns, and how many columns they have unless set. */
    public const COLUMN_TYPES = ['checkbox' => 2, 'radio' => 1];

    public const MAX_COLUMNS = 4;

    /** Types that can show grey example text in an empty box. */
    public const PLACEHOLDER_TYPES = ['text', 'textarea', 'email', 'phone', 'uk_mobile', 'uk_postcode', 'number', 'company_search', 'address', 'dropdown', 'country'];

    /** Answer checks a question may have (2026-12-18): text length, number range, date range, how many ticks, same as another answer. */
    public const LENGTH_TYPES = ['text', 'textarea', 'address'];

    public const TICK_TYPES = ['checkbox', 'choice_images'];

    /** Types that can be checked against an earlier answer (e.g. "Confirm your email"). */
    public const SAME_AS_TYPES = ['text', 'email', 'phone', 'uk_mobile', 'number', 'date', 'uk_postcode'];

    /** A drawn signature as a PNG data address, at most about 300 KB. */
    public const MAX_SIGNATURE = 300000;

    /** What we may already know about a lead, filled in for them. */
    public const PREFILL = ['company_name', 'company_number', 'site_postcode', 'building', 'first_name', 'last_name', 'email', 'mobile', 'website'];

    public const ICONS = ['full', 'electricity', 'gas', 'water', 'waste', 'telecoms', 'broadband', 'mobile', 'card', 'insurance', 'building', 'document', 'solar', 'other'];

    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public const MAX_FILES = 3;

    /** A file question may allow more, up to this (e.g. the five contracts of a Contract Check). */
    public const MAX_FILES_LIMIT = 5;

    /** Cleans whatever the AI or an editor gave us into a safe set of steps. */
    public static function clean(mixed $steps): array
    {
        $out = [];
        $seen = [];
        $orderTypes = [];
        foreach (is_array($steps) ? array_slice($steps, 0, self::MAX_STEPS) : [] as $step) {
            $fields = [];
            foreach (array_slice((array) ($step['fields'] ?? []), 0, self::MAX_FIELDS_PER_STEP) as $f) {
                $type = $f['type'] ?? null;
                $key = self::key($f['key'] ?? '');
                if (! isset(self::TYPES[$type]) || $key === '' || isset($seen[$key]) || str_starts_with($key, '_')) {
                    continue;
                }
                if (in_array($type, self::ORDER_TYPES, true) && isset($orderTypes[$type])) {
                    continue; // one business match, one order, one code box and one appointment per form
                }
                $field = ['key' => $key, 'type' => $type, 'label' => Str::limit(trim((string) ($f['label'] ?? Str::headline($key))), 300, '')];
                if (! empty($f['help'])) {
                    $field['help'] = Str::limit(trim((string) $f['help']), 500, '');
                }
                if ($type === 'hidden') {
                    $from = isset(self::HIDDEN_SOURCES[$f['value_from'] ?? '']) ? $f['value_from'] : 'url';
                    $field['value_from'] = $from;
                    if ($from === 'url') {
                        $field['param'] = preg_match('/^[A-Za-z0-9_\-]{1,40}$/', (string) ($f['param'] ?? '')) ? $f['param'] : $key;
                    }
                    if ($from === 'fixed') {
                        $field['value'] = Str::limit(trim((string) ($f['value'] ?? '')), 250, '');
                    }
                }
                if (in_array($type, self::PLACEHOLDER_TYPES, true) && filled($f['placeholder'] ?? null)) {
                    $field['placeholder'] = Str::limit(trim((string) $f['placeholder']), 120, '');
                }
                foreach (self::cleanChecks($type, $f, $seen) as $k => $v) {
                    $field[$k] = $v;
                }
                if ($type === 'image') { // a picture from the web, https only
                    $src = trim((string) ($f['src'] ?? ''));
                    if ($src !== '' && str_starts_with(strtolower($src), 'https://') && filter_var($src, FILTER_VALIDATE_URL)) {
                        $field['src'] = Str::limit($src, 1000, '');
                    }
                }
                if (! in_array($type, self::DISPLAY_TYPES, true) && $type !== 'hidden' && ! empty($f['required'])) {
                    $field['required'] = true;
                }
                if (in_array($type, self::CHOICE_TYPES, true)) {
                    $field['options'] = self::options($f['options'] ?? [], $type === 'choice_images', $type === 'dropdown' ? self::MAX_DROPDOWN_OPTIONS : self::MAX_OPTIONS);
                    if (! $field['options']) {
                        continue;
                    }
                }
                if (isset(self::COLUMN_TYPES[$type])) {
                    foreach (['columns' => self::MAX_COLUMNS, 'columns_phone' => 2] as $k => $most) {
                        if (is_numeric($f[$k] ?? null)) {
                            $field[$k] = (int) max(1, min($most, (int) $f[$k]));
                        }
                    }
                }
                if ($type === 'file' && is_numeric($f['max_files'] ?? null)) {
                    $field['max_files'] = (int) max(1, min(self::MAX_FILES_LIMIT, (int) $f['max_files']));
                }
                if ($type === 'premises') { // the business name and postcode questions it searches with, asked before it
                    foreach (['name_field', 'postcode_field'] as $k) {
                        $other = self::key($f[$k] ?? '');
                        if ($other === '' || ! isset($seen[$other])) {
                            continue 2;
                        }
                        $field[$k] = $other;
                    }
                }
                if ($type === 'order') { // the main item, optional extras with prices, and the report it orders
                    $price = fn ($v) => is_numeric($v) ? (int) max(0, min(self::MAX_PRICE_PENCE, (int) $v)) : null;
                    $base = is_array($f['base'] ?? null) ? $f['base'] : [];
                    if ($price($base['price_pence'] ?? null) === null || blank($base['label'] ?? null)) {
                        continue;
                    }
                    $field['base'] = ['label' => Str::limit(trim((string) $base['label']), 200, ''), 'price_pence' => $price($base['price_pence'])];
                    $field['options'] = collect(self::options($f['options'] ?? [], false, 10))
                        ->map(function ($o) use ($f, $price) {
                            $raw = collect((array) ($f['options'] ?? []))->first(fn ($r) => is_array($r) && self::key($r['value'] ?? $r['label'] ?? '') === $o['value']);

                            return ($p = $price($raw['price_pence'] ?? null)) === null ? null : ['value' => $o['value'], 'label' => $o['label'], 'price_pence' => $p];
                        })->filter()->values()->all();
                    $field['report_type'] = preg_match('/^[a-z0-9-]{1,60}$/', (string) ($f['report_type'] ?? '')) ? $f['report_type'] : null;
                }
                if ($type === 'grid') {
                    $field['rows'] = self::options($f['rows'] ?? [], false);
                    if (! $field['rows']) {
                        continue;
                    }
                }
                if (in_array($type, ['slider', 'rating'], true)) {
                    [$min, $max] = $type === 'rating' ? [0, 10] : [-100000, 100000];
                    $field['min'] = (int) max($min, min($max, (int) ($f['min'] ?? ($type === 'rating' ? 1 : 0))));
                    $field['max'] = (int) max($field['min'] + 1, min($max, (int) ($f['max'] ?? ($type === 'rating' ? 5 : 10))));
                    $field['step'] = (int) max(1, min($field['max'] - $field['min'], (int) ($f['step'] ?? 1)));
                    foreach (['min_label', 'max_label'] as $k) {
                        if (filled($f[$k] ?? null)) {
                            $field[$k] = Str::limit(trim((string) $f[$k]), 60, '');
                        }
                    }
                    if (! empty($f['scored'])) {
                        $field['scored'] = true;
                    }
                }
                if (filled($f['score_group'] ?? null) && self::key($f['score_group']) !== '') {
                    $field['score_group'] = self::key($f['score_group']);
                }
                if (isset($f['default']) && ! in_array($type, ['signature', 'file', 'grid'], true)) {
                    $field['default'] = is_array($f['default']) ? array_values(array_map('strval', array_filter($f['default'], 'is_scalar'))) : (string) $f['default'];
                }
                if (in_array($f['prefill'] ?? null, self::PREFILL, true)) {
                    $field['prefill'] = $f['prefill'];
                }
                if (is_array($f['visible_if'] ?? null) && ($cond = self::condition($f['visible_if'], $seen))) {
                    $field['visible_if'] = $cond;
                }
                if (isset(self::WIDTHS[$f['width'] ?? ''])) {
                    $field['width'] = $f['width'];
                    foreach (['width_tablet', 'width_phone'] as $w) { // only matters beside other questions, so only kept with a desktop width
                        if (in_array($f[$w] ?? null, self::DEVICE_WIDTHS, true)) {
                            $field[$w] = $f[$w];
                        }
                    }
                }
                $seen[$key] = true;
                if (in_array($type, self::ORDER_TYPES, true)) {
                    $orderTypes[$type] = true;
                }
                $fields[] = $field;
            }
            if ($fields) {
                $out[] = ['title' => Str::limit(trim((string) ($step['title'] ?? 'Step '.(count($out) + 1))), 120, ''), 'fields' => $fields];
            }
        }

        return $out;
    }

    /** The optional answer checks for one question, tidied (see LENGTH_TYPES and friends). */
    private static function cleanChecks(string $type, array $f, array $seen): array
    {
        $out = [];
        $int = fn ($v, $lo, $hi) => is_numeric($v) ? (int) max($lo, min($hi, (int) $v)) : null;
        if (in_array($type, self::LENGTH_TYPES, true)) {
            $out['min_length'] = $int($f['min_length'] ?? null, 1, 5000);
            $out['max_length'] = $int($f['max_length'] ?? null, 1, 5000);
            if ($out['min_length'] && $out['max_length'] && $out['max_length'] < $out['min_length']) {
                $out['max_length'] = $out['min_length'];
            }
        }
        if ($type === 'number') {
            foreach (['min', 'max'] as $k) {
                $out[$k] = is_numeric($f[$k] ?? null) ? self::number($f[$k]) : null;
            }
            if ($out['min'] !== null && $out['max'] !== null && $out['max'] < $out['min']) {
                $out['max'] = $out['min'];
            }
            if (! empty($f['whole'])) {
                $out['whole'] = true;
            }
        }
        if ($type === 'date') {
            foreach (['min_date', 'max_date'] as $k) {
                $v = trim((string) ($f[$k] ?? ''));
                $out[$k] = $v === 'today' || (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) ? $v : null;
            }
        }
        if (in_array($type, self::TICK_TYPES, true)) {
            $out['min_choices'] = $int($f['min_choices'] ?? null, 1, self::MAX_OPTIONS);
            $out['max_choices'] = $int($f['max_choices'] ?? null, 1, self::MAX_OPTIONS);
            if ($out['min_choices'] && $out['max_choices'] && $out['max_choices'] < $out['min_choices']) {
                $out['max_choices'] = $out['min_choices'];
            }
        }
        if (in_array($type, self::SAME_AS_TYPES, true) && ($other = self::key($f['same_as'] ?? '')) !== '' && isset($seen[$other])) {
            $out['same_as'] = $other;
        }
        if (! in_array($type, self::DISPLAY_TYPES, true) && $type !== 'hidden' && filled($f['error'] ?? null)) {
            $out['error'] = Str::limit(trim((string) $f['error']), 150, '');
        }

        return array_filter($out, fn ($v) => $v !== null);
    }

    /** A date check value as Y-m-d ('today' is today in the UK). */
    public static function checkDate(string $v): string
    {
        return $v === 'today' ? now('Europe/London')->toDateString() : $v;
    }

    /** A field or option key: lower case letters, numbers and underscores. */
    public static function key(mixed $v): string
    {
        return Str::snake(preg_replace('/[^A-Za-z0-9_ ]/', '', (string) (is_scalar($v) ? $v : '')));
    }

    /** Choices (or grid rows): [{value, label, icon?, score?, scores?}]. Plain strings are accepted too. */
    private static function options(mixed $options, bool $icons, int $max = self::MAX_OPTIONS): array
    {
        return collect(is_array($options) ? $options : [])->take($max)->map(function ($o) use ($icons) {
            $o = is_array($o) ? $o : ['value' => $o, 'label' => $o];
            $value = self::key($o['value'] ?? $o['label'] ?? '');
            if ($value === '') {
                return null;
            }
            $opt = ['value' => $value, 'label' => Str::limit((string) ($o['label'] ?? Str::headline($value)), 200, '')];
            if ($icons && in_array($o['icon'] ?? null, self::ICONS, true)) {
                $opt['icon'] = $o['icon'];
            }
            if (is_numeric($o['score'] ?? null)) {
                $opt['score'] = self::number($o['score']);
            }
            $scores = collect(is_array($o['scores'] ?? null) ? $o['scores'] : [])
                ->mapWithKeys(fn ($n, $g) => is_numeric($n) && self::key($g) !== '' ? [self::key($g) => self::number($n)] : [])->take(10)->all();
            if ($scores) {
                $opt['scores'] = $scores;
            }

            return $opt;
        })->filter()->unique('value')->values()->all();
    }

    private static function number(mixed $n): int|float
    {
        $n = max(-10000, min(10000, (float) $n));

        return floor($n) == $n ? (int) $n : round($n, 2);
    }

    /**
     * A show-only-if rule about earlier questions: {field, equals | not_equals | contains | at_least | at_most},
     * or {all: [rules]} / {any: [rules]} to combine them (one level deep).
     */
    private static function condition(array $c, array $seen, int $depth = 0): ?array
    {
        foreach (['all', 'any'] as $join) {
            if (isset($c[$join]) && is_array($c[$join]) && $depth === 0) {
                $parts = array_values(array_filter(array_map(fn ($x) => is_array($x) ? self::condition($x, $seen, 1) : null, array_slice($c[$join], 0, 10))));

                return $parts ? [$join => $parts] : null;
            }
        }
        $field = self::key($c['field'] ?? '');
        if (! isset($seen[$field])) {
            return null;
        }
        foreach (['equals', 'not_equals', 'contains'] as $op) {
            if (isset($c[$op]) && is_scalar($c[$op])) {
                return ['field' => $field, $op => (string) $c[$op]];
            }
        }
        foreach (['at_least', 'at_most'] as $op) {
            if (isset($c[$op]) && is_numeric($c[$op])) {
                return ['field' => $field, $op => self::number($c[$op])];
            }
        }

        return null;
    }

    /** What the other system (Leads) already knew about this person, by prefill key. */
    public static function known(array $prefill): array
    {
        $known = array_intersect_key($prefill, array_flip(self::PREFILL));
        if (isset($known['mobile'])) {
            $known['mobile'] = self::normaliseMobile((string) $known['mobile']);
        }

        return array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : null, $known), fn ($v) => filled($v));
    }

    /**
     * Starting answers: defaults, then what we know, then anything else passed in under a field's own key,
     * then what they already typed.
     */
    public static function startingAnswers(array $steps, array $prefill = [], array $saved = []): array
    {
        $known = self::known($prefill);
        $answers = [];
        foreach (collect($steps)->flatMap(fn ($s) => $s['fields'] ?? []) as $f) {
            if (isset($f['default'])) {
                $answers[$f['key']] = $f['default'];
            }
            if (isset($f['prefill'], $known[$f['prefill']])) {
                $answers[$f['key']] = $known[$f['prefill']];
            } elseif (! in_array($f['type'], ['file', 'info', 'heading', 'divider', 'image', 'choice_images', 'checkbox', 'grid', 'signature'], true) && is_scalar($prefill[$f['key']] ?? null) && filled($prefill[$f['key']])) {
                $answers[$f['key']] = (string) $prefill[$f['key']];
            }
        }

        return array_merge($answers, $saved);
    }

    /**
     * The values of hidden fields for a new entry. $query is the link's values (the host page's when embedded),
     * $meta what FormController noted (utm, page address, referrer).
     */
    public static function hiddenValues(array $steps, array $query, array $meta, ?string $website = null): array
    {
        $now = now('Europe/London');
        $out = [];
        foreach (collect($steps)->flatMap(fn ($s) => $s['fields'] ?? [])->where('type', 'hidden') as $f) {
            $v = match ($f['value_from'] ?? 'url') {
                'url' => $query[$f['param'] ?? $f['key']] ?? null,
                'page_url' => $meta['source_url'] ?? $meta['page_url'] ?? null,
                'referrer' => $meta['referrer'] ?? null,
                'date' => $now->format('Y-m-d'),
                'datetime' => $now->format('Y-m-d H:i'),
                'website' => $website,
                'fixed' => $f['value'] ?? null,
                default => $meta[$f['value_from']] ?? null,
            };
            if (is_scalar($v) && trim((string) $v) !== '') {
                $out[$f['key']] = mb_substr(trim((string) $v), 0, 250);
            }
        }

        return $out;
    }

    /** Steps where every field is already known are skipped, so people are not asked twice. */
    public static function skippedSteps(array $steps, array $prefill = []): array
    {
        $known = self::known($prefill);
        $skip = [];
        foreach ($steps as $i => $step) {
            // Only required questions that always show need answering; optional and conditional ones do not hold a step back.
            $asks = collect($step['fields'])->filter(fn ($f) => ! self::isDisplay($f) && ! empty($f['required']) && ! isset($f['visible_if']));
            if ($asks->isNotEmpty() && $asks->every(fn ($f) => isset($f['prefill'], $known[$f['prefill']]) || filled($prefill[$f['key']] ?? null))) {
                $skip[] = $i;
            }
        }

        return $skip;
    }

    public static function visible(array $field, array $answers): bool
    {
        return ! isset($field['visible_if']) || self::holds($field['visible_if'], $answers);
    }

    /** Whether a show-only-if rule holds for these answers. Matches the rule the page builds for the browser. */
    public static function holds(array $c, array $answers): bool
    {
        if (isset($c['all'])) {
            return collect($c['all'])->every(fn ($x) => self::holds($x, $answers));
        }
        if (isset($c['any'])) {
            return collect($c['any'])->contains(fn ($x) => self::holds($x, $answers));
        }
        $value = $answers[$c['field'] ?? ''] ?? null;
        if (isset($c['contains'])) {
            return is_array($value) && in_array($c['contains'], array_map('strval', $value), true);
        }
        if (isset($c['at_least']) || isset($c['at_most'])) {
            if (! is_numeric($value)) {
                return false;
            }

            return isset($c['at_least']) ? (float) $value >= $c['at_least'] : (float) $value <= $c['at_most'];
        }
        if (isset($c['not_equals'])) {
            return is_array($value) ? ! in_array($c['not_equals'], $value, true) : (string) $value !== $c['not_equals'];
        }

        return is_array($value) ? in_array($c['equals'] ?? null, $value, true) : (string) $value === ($c['equals'] ?? null);
    }

    /** The same rule as a SurveyJS expression, for the browser. */
    public static function expression(array $c): string
    {
        foreach (['all' => ' and ', 'any' => ' or '] as $join => $glue) {
            if (isset($c[$join])) {
                return implode($glue, array_map(fn ($x) => '('.self::expression($x).')', $c[$join]));
            }
        }
        $f = '{'.$c['field'].'}';
        $q = fn ($v) => "'".addslashes((string) $v)."'";

        return match (true) {
            isset($c['contains']) => "{$f} contains ".$q($c['contains']),
            isset($c['not_equals']) => "{$f} != ".$q($c['not_equals']),
            isset($c['at_least']) => "{$f} >= ".$c['at_least'],
            isset($c['at_most']) => "{$f} <= ".$c['at_most'],
            default => "{$f} = ".$q($c['equals'] ?? ''),
        };
    }

    /** A phone number in any country: digits with an optional leading +. 00 becomes +. */
    public static function normalisePhone(?string $v): ?string
    {
        $v = trim((string) $v);
        if (! preg_match('/^\+?[\d\s().\-]{7,24}$/', $v)) {
            return null;
        }
        $plus = str_starts_with($v, '+');
        $digits = preg_replace('/\D/', '', $v);
        if (! $plus && str_starts_with($digits, '00')) {
            $plus = true;
            $digits = substr($digits, 2);
        }

        return strlen($digits) >= 7 && strlen($digits) <= 15 ? ($plus ? '+' : '').$digits : null;
    }

    /** A drawn signature: a PNG picture as a data address, of a sensible size. */
    public static function validSignature(mixed $v): bool
    {
        return is_string($v) && strlen($v) <= self::MAX_SIGNATURE && preg_match('#^data:image/png;base64,[A-Za-z0-9+/]+={0,2}$#', $v) === 1;
    }

    public static function normaliseMobile(?string $v): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $v);

        return preg_match('/^(?:44)?0?(7\d{9})$/', $digits, $m) ? '0'.$m[1] : null;
    }

    public static function normalisePostcode(?string $v): ?string
    {
        $v = strtoupper(preg_replace('/\s+/', '', (string) $v));

        return preg_match('/^[A-Z]{1,2}\d[A-Z\d]?\d[A-Z]{2}$/', $v) ? substr($v, 0, -3).' '.substr($v, -3) : null;
    }

    /** Turns our steps into SurveyJS JSON. */
    public static function toSurvey(array $steps, array $skip = []): array
    {
        $pages = [];
        foreach ($steps as $i => $step) {
            $fields = array_values(array_filter($step['fields'], fn ($f) => $f['type'] !== 'hidden')); // hidden values ride in the answers, not on the page
            $elements = self::rows(array_map(fn ($f) => self::element($f), $fields), $fields);
            $page = ['name' => 'step'.($i + 1), 'title' => $step['title'], 'elements' => $elements];
            if (in_array($i, $skip, true)) {
                $page['visible'] = false;
            }
            $pages[] = $page;
        }

        return ['pages' => $pages, 'showQuestionNumbers' => 'off', 'showProgressBar' => 'top', 'progressBarType' => 'pages',
            'questionErrorLocation' => 'bottom', 'completeText' => 'Submit', 'pageNextText' => 'Next', 'pagePrevText' => 'Back',
            'checkErrorsMode' => 'onValueChanged', 'textUpdateMode' => 'onTyping', 'showCompletedPage' => false, 'widthMode' => 'static'];
    }

    /** Question widths, as a share of the row. A question sits beside the one before while the row has room. */
    public const WIDTHS = ['half' => 0.5, 'third' => 1 / 3];

    /** Widths a question can take on tablets and phones. */
    public const DEVICE_WIDTHS = ['full', 'half', 'third'];

    /** Screen widths in CSS pixels: under 600 is a phone, under 1024 a tablet, the rest a desktop. */
    public const PHONE_UNDER = 600;

    public const TABLET_UNDER = 1024;

    /** A question's width on a device: what was set, or thirds as halves on tablets and full width on phones. */
    public static function widthOn(array $field, string $device): string
    {
        $desktop = isset(self::WIDTHS[$field['width'] ?? '']) ? $field['width'] : 'full';
        if ($device === 'desktop' || $desktop === 'full') {
            return $desktop;
        }

        return $field['width_'.$device] ?? ($device === 'tablet' ? 'half' : 'full');
    }

    /** How many columns a question's choices sit in: what was set. On phones one under another, unless two were chosen. */
    public static function columnsOn(array $field, string $device): int
    {
        $n = min($field['columns'] ?? self::COLUMN_TYPES[$field['type'] ?? ''] ?? 1, max(1, count($field['options'] ?? []))); // one tick box takes the full width

        return $device === 'phone' ? (isset(self::COLUMN_TYPES[$field['type'] ?? '']) && $n > 1 ? ($field['columns_phone'] ?? 1) : 1) : $n;
    }

    /**
     * The CSS that lays questions out differently on tablets and phones. The page marks <html data-device="…">
     * from the visitor's screen (the host page's screen when embedded), and each question's box is found by its key.
     */
    public static function layoutCss(array $steps): string
    {
        $basis = ['full' => '100%', 'half' => '50%', 'third' => '33.333%'];
        $css = [];
        foreach ($steps as $step) {
            foreach ($step['fields'] ?? [] as $f) {
                if (self::columnsOn($f, 'phone') === 2 && preg_match('/^[A-Za-z0-9_\-]+$/', (string) ($f['key'] ?? ''))) {
                    $q = 'html[data-device="phone"] [data-name="'.$f['key'].'"] ';
                    $css[] = $q.'.sd-selectbase--mobile{display:grid!important;grid-template-columns:1fr 1fr;column-gap:12px}';
                }
                if (! isset(self::WIDTHS[$f['width'] ?? '']) || ! preg_match('/^[A-Za-z0-9_\-]+$/', (string) ($f['key'] ?? ''))) {
                    continue;
                }
                foreach (['tablet', 'phone'] as $device) {
                    $w = $basis[self::widthOn($f, $device)];
                    $css[] = 'html[data-device="'.$device.'"] .sd-element-wrapper:has(> [data-name="'.$f['key'].'"])'
                        .'{flex:1 1 '.$w.'!important;max-width:'.$w.'!important;'.($w === '100%' ? 'min-width:100%!important;' : '').'}';
                }
            }
        }

        return implode("\n", $css);
    }

    /** Lays half and third width questions side by side (SurveyJS wraps them onto one line each on phones). */
    private static function rows(array $elements, array $fields): array
    {
        $used = 1.0;
        foreach ($fields as $i => $f) {
            $share = self::WIDTHS[$f['width'] ?? ''] ?? 1.0;
            if ($share < 1) {
                $elements[$i]['width'] = round($share * 100, 2).'%';
                $elements[$i]['minWidth'] = '220px';
                if ($used + $share <= 1.001) {
                    $elements[$i]['startWithNewLine'] = false;
                    $used += $share;

                    continue;
                }
            }
            $used = $share;
        }

        return $elements;
    }

    private static function element(array $f): array
    {
        $e = ['name' => $f['key'], 'title' => $f['label']];
        if (! empty($f['help'])) {
            $e['description'] = $f['help'];
        }
        if (! empty($f['required'])) {
            $e['isRequired'] = true;
        }
        if (isset($f['visible_if'])) {
            $e['visibleIf'] = self::expression($f['visible_if']);
        }
        if (! empty($f['placeholder'])) {
            $e['placeholder'] = $f['placeholder'];
        }
        $checks = self::surveyChecks($f);
        $choices = fn () => array_map(fn ($o) => ['value' => $o['value'], 'text' => $o['label']], $f['options'] ?? []);
        if ($f['type'] === 'slider' && (isset($f['min_label']) || isset($f['max_label']))) {
            $e['description'] = trim(($f['help'] ?? '').' '.implode(', ', array_filter([
                isset($f['min_label']) ? $f['min'].' = '.$f['min_label'] : null, isset($f['max_label']) ? $f['max'].' = '.$f['max_label'] : null])));
        }

        $el = $e + match ($f['type']) {
            'choice_images' => ['type' => 'imagepicker', 'multiSelect' => true, 'showLabel' => true, 'imageFit' => 'contain', 'imageHeight' => 72, 'imageWidth' => 96,
                'choices' => array_map(fn ($o) => ['value' => $o['value'], 'text' => $o['label'], 'imageLink' => self::iconSrc($o['icon'] ?? null)], $f['options'])],
            'checkbox' => ['type' => 'checkbox', 'choices' => $choices(), 'colCount' => self::columnsOn($f, 'desktop')],
            'radio' => ['type' => 'radiogroup', 'choices' => $choices(), 'colCount' => self::columnsOn($f, 'desktop')],
            'yes_no' => ['type' => 'radiogroup', 'choices' => [['value' => 'yes', 'text' => 'Yes'], ['value' => 'no', 'text' => 'No']], 'colCount' => 2],
            'textarea' => ['type' => 'comment', 'rows' => 3],
            'email' => ['type' => 'text', 'inputType' => 'email', 'autocomplete' => 'email', 'validators' => [['type' => 'email', 'text' => 'Please enter a valid email address.']]],
            'uk_mobile' => ['type' => 'text', 'inputType' => 'tel', 'autocomplete' => 'tel', 'placeholder' => '07123 456789',
                'validators' => [['type' => 'regex', 'regex' => '^\\s*(\\+44\\s?7|0?7)(\\s?\\d){9}\\s*$', 'text' => 'Please enter a UK mobile number starting 07.']]],
            'uk_postcode' => ['type' => 'text', 'autocomplete' => 'postal-code', 'placeholder' => 'e.g. PR8 1AB',
                'validators' => [['type' => 'regex', 'regex' => '^\\s*[A-Za-z]{1,2}\\d[A-Za-z\\d]?\\s*\\d[A-Za-z]{2}\\s*$', 'text' => 'Please enter a full UK postcode.']]],
            'company_search' => ['type' => 'text', 'placeholder' => 'Start typing your company name', 'autocomplete' => 'organization', 'dataList' => [], 'x_company_search' => true],
            'number' => ['type' => 'text', 'inputType' => 'number'],
            'date' => ['type' => 'text', 'inputType' => 'date'],
            'file' => ['type' => 'file', 'allowMultiple' => true, 'maxSize' => 10 * 1024 * 1024, 'storeDataAsText' => false, 'waitForUpload' => true,
                'acceptedTypes' => '.pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp'],
            'dropdown' => ['type' => 'dropdown', 'choices' => $choices(), 'placeholder' => 'Please choose…', 'searchEnabled' => count($f['options']) > 10],
            'slider' => ['type' => 'slider', 'min' => $f['min'], 'max' => $f['max'], 'step' => $f['step']],
            'rating' => ['type' => 'rating', 'rateMin' => $f['min'], 'rateMax' => $f['max'], 'rateStep' => $f['step'], 'displayMode' => 'buttons']
                + (isset($f['min_label']) ? ['minRateDescription' => $f['min_label']] : []) + (isset($f['max_label']) ? ['maxRateDescription' => $f['max_label']] : []),
            'grid' => ['type' => 'matrix', 'columns' => $choices(), 'rows' => array_map(fn ($o) => ['value' => $o['value'], 'text' => $o['label']], $f['rows']),
                'isAllRowRequired' => ! empty($f['required']), 'alternateRows' => true],
            'signature' => ['type' => 'signaturepad', 'dataFormat' => 'png', 'signatureWidth' => 500, 'signatureHeight' => 180, 'allowClear' => true,
                'penColor' => '#111827', 'placeholder' => 'Sign here with your finger or mouse'],
            'phone' => ['type' => 'text', 'inputType' => 'tel', 'autocomplete' => 'tel', 'placeholder' => 'e.g. 07123 456789 or +33 6 12 34 56 78',
                'validators' => [['type' => 'regex', 'regex' => '^\\s*\\+?[\\d\\s().\\-]{7,24}\\s*$', 'text' => 'Please enter a phone number, with the country code if outside the UK.']]],
            'info' => ['type' => 'html', 'html' => self::richText($f['label']).(! empty($f['help']) ? self::richText($f['help']) : '')],
            'premises' => ['type' => 'radiogroup', 'choices' => [['value' => 'none', 'text' => self::PREMISES_NONE]], 'x_premises' => true],
            'order' => ['type' => 'checkbox', 'colCount' => 1, 'x_order' => true,
                'description' => trim(($f['help'] ?? '').' Included: '.$f['base']['label'].', '.self::money($f['base']['price_pence']).'.'),
                'choices' => array_map(fn ($o) => ['value' => $o['value'], 'text' => $o['label'].' (+'.self::money($o['price_pence']).')'], $f['options'])],
            'invite_code' => ['type' => 'text', 'autocomplete' => 'off', 'placeholder' => 'Your code', 'maxLength' => 40, 'x_invite' => true],
            'appointment' => ['type' => 'text', 'readOnly' => true, 'placeholder' => 'Free times appear here once your documents are uploaded', 'x_appointment' => true],
            'country' => ['type' => 'dropdown', 'choices' => Countries::ordered(), 'placeholder' => 'Choose a country…', 'searchEnabled' => true, 'autocomplete' => 'country-name'],
            'address' => ['type' => 'comment', 'rows' => 3, 'autoGrow' => true, 'autocomplete' => 'street-address',
                'placeholder' => 'Start typing your address or postcode'],
            'heading' => ['type' => 'html', 'html' => '<h2 class="fap-heading">'.e($f['label']).'</h2>'.(! empty($f['help']) ? '<p class="fap-sub">'.e($f['help']).'</p>' : '')],
            'divider' => ['type' => 'html', 'html' => '<hr class="fap-divider">'],
            'image' => ['type' => 'html', 'html' => ! empty($f['src'])
                ? '<figure class="fap-image"><img src="'.e($f['src']).'" alt="'.e($f['label']).'" loading="lazy" referrerpolicy="no-referrer">'
                    .(! empty($f['help']) ? '<figcaption>'.e($f['help']).'</figcaption>' : '').'</figure>' : ''],
            default => ['type' => 'text'],
        };
        if (isset($checks['validators'], $el['validators'])) {
            $checks['validators'] = array_merge($el['validators'], $checks['validators']);
        }

        return array_merge($el, $checks);
    }

    public const PREMISES_NONE = 'None of these, or I am not sure';

    /** £29.99 from 2999. */
    public static function money(int $pence): string
    {
        return '£'.number_format($pence / 100, 2);
    }

    /** The same answer checks as FormDesk::check(), for the browser, so people see them as they type. */
    private static function surveyChecks(array $f): array
    {
        $msg = fn (string $default) => $f['error'] ?? $default;
        $e = [];
        $v = [];
        if (isset($f['min_length']) || isset($f['max_length'])) {
            $v[] = array_filter(['type' => 'text', 'minLength' => $f['min_length'] ?? null, 'maxLength' => $f['max_length'] ?? null, 'allowDigits' => true,
                'text' => $msg(self::lengthMessage($f))], fn ($x) => $x !== null);
            if (isset($f['max_length'])) {
                $e['maxLength'] = $f['max_length'];
            }
        }
        if ($f['type'] === 'number') {
            $v[] = array_filter(['type' => 'numeric', 'minValue' => $f['min'] ?? null, 'maxValue' => $f['max'] ?? null, 'text' => $msg(self::numberMessage($f))], fn ($x) => $x !== null);
            if (! empty($f['whole'])) {
                $v[] = ['type' => 'regex', 'regex' => '^\\s*-?\\d+\\s*$', 'text' => $msg('Please enter a whole number.')];
            }
        }
        if ($f['type'] === 'date') {
            foreach (['min_date' => 'min', 'max_date' => 'max'] as $k => $attr) {
                if (isset($f[$k])) {
                    $e[$attr] = self::checkDate($f[$k]);
                }
            }
        }
        if (isset($f['min_choices'])) {
            $e['minSelectedChoices'] = $f['min_choices'];
        }
        if (isset($f['max_choices'])) {
            $e['maxSelectedChoices'] = $f['max_choices'];
        }
        if (isset($f['same_as'])) {
            $v[] = ['type' => 'expression', 'expression' => '{'.$f['key'].'} = {'.$f['same_as'].'}', 'text' => $msg('This does not match.')];
        }
        if ($v) {
            $e['validators'] = $v;
        }

        return $e;
    }

    public static function lengthMessage(array $f): string
    {
        $min = $f['min_length'] ?? null;
        $max = $f['max_length'] ?? null;

        return match (true) {
            $min && $max => "Please use between {$min} and {$max} characters.",
            (bool) $min => "Please use at least {$min} characters.",
            default => "Please use no more than {$max} characters.",
        };
    }

    public static function numberMessage(array $f): string
    {
        $min = $f['min'] ?? null;
        $max = $f['max'] ?? null;

        return match (true) {
            $min !== null && $max !== null => "Please enter a number from {$min} to {$max}.",
            $min !== null => "Please enter a number of at least {$min}.",
            $max !== null => "Please enter a number no more than {$max}.",
            default => 'Please enter a number.',
        };
    }

    /**
     * Text blocks may use simple formatting: **bold**, *italic*, [a link](https://…), lists and new lines. Any HTML
     * typed in is shown as text, and only web and email links are allowed.
     */
    public static function richText(string $text): string
    {
        $html = (string) Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]);

        return preg_replace('/<a href="/', '<a target="_blank" rel="noopener" href="', $html);
    }

    /** The same text without the formatting marks, for plain emails: links keep their address. */
    public static function plainText(string $text): string
    {
        $text = preg_replace('/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+|mailto:[^\s)]+)\)/', '$1 ($2)', $text);
        $text = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/s', '$1', $text);

        return preg_replace('/(?<![\w*])\*(?=[^\s*])([^*\n]+?)(?<=[^\s*])\*(?![\w*])/', '$1', $text);
    }

    /** The picture for a choice, inlined as a data address so it shows inside any website's frame. */
    public static function iconSrc(?string $icon): string
    {
        static $cache = [];
        $icon = in_array($icon, self::ICONS, true) ? $icon : 'other';

        return $cache[$icon] ??= 'data:image/svg+xml;base64,'.base64_encode((string) @file_get_contents(public_path("forms/icons/{$icon}.svg")));
    }
}
