<?php

namespace App\Services\Forms;

use App\Models\Form;
use Illuminate\Support\Str;

/**
 * Behind the drag-and-drop builder. The builder edits the same steps format Claude writes (FormSchema), so both
 * keep working. Saving never loses anything quietly: if cleaning would drop a question, an option or a rule,
 * the draft is not saved and the builder lists what to fix.
 */
class FormBuilder
{
    /** The field list on the left of the builder, in groups. */
    public const GROUPS = [
        'Basic' => ['text', 'textarea', 'number', 'date'],
        'Choices' => ['radio', 'checkbox', 'dropdown', 'yes_no'], // tick boxes with pictures: a switch on Tick boxes (Martin, 2026-12-18)
        'Scales' => ['rating', 'slider', 'grid'],
        'Contact' => ['email', 'phone', 'uk_mobile', 'uk_postcode', 'address', 'country', 'company_search'],
        'Advanced' => ['file', 'signature', 'hidden'],
        'Layout' => ['heading', 'info', 'divider', 'image'], // plus Page break, which adds a step
    ];

    /**
     * Saves the builder's draft: a list of steps, or {steps, scoring} to save the results of a quiz with them.
     *
     * @return array{ok: bool, problems: list<string>, unpublished?: bool, steps?: array}
     */
    public static function save(Form $form, mixed $raw): array
    {
        [$steps, $scoring, $withScoring] = self::parts($raw);
        $problems = array_merge(self::problems($steps), $withScoring ? self::scoringProblems($scoring) : []);
        if ($problems) {
            return ['ok' => false, 'problems' => $problems];
        }
        $form->update(['steps' => FormSchema::clean($steps)] + ($withScoring ? ['scoring' => FormScoring::clean($scoring)] : []));

        return ['ok' => true, 'problems' => [], 'unpublished' => $form->refresh()->hasUnpublishedChanges(), 'steps' => $form->steps];
    }

    /** @return array{0: mixed, 1: ?array, 2: bool} the steps, the scoring, and whether scoring was sent at all */
    private static function parts(mixed $raw): array
    {
        return is_array($raw) && array_key_exists('steps', $raw)
            ? [$raw['steps'], is_array($raw['scoring'] ?? null) && $raw['scoring'] !== [] ? $raw['scoring'] : null, true]
            : [$raw, null, false];
    }

    /**
     * What would be lost if these results were saved as they are, in plain words. Empty when all is well.
     *
     * @return list<string>
     */
    public static function scoringProblems(?array $scoring): array
    {
        if (! $scoring) {
            return [];
        }
        $problems = [];
        $keys = [];
        $totals = is_array($scoring['totals'] ?? null) ? $scoring['totals'] : [];
        if (count($totals) > FormScoring::MAX_TOTALS) {
            $problems[] = 'A form can have at most '.FormScoring::MAX_TOTALS.' totals.';
        }
        foreach ($totals as $t) {
            $key = FormSchema::key(is_array($t) ? ($t['key'] ?? '') : $t);
            if ($key === '') {
                $problems[] = 'A total needs a name.';
            } elseif (isset($keys[$key])) {
                $problems[] = "Two totals have the same name ({$key}).";
            }
            $keys[$key] = true;
        }
        $results = array_values(is_array($scoring['results'] ?? null) ? $scoring['results'] : []);
        if (! $results) {
            $problems[] = 'Add at least one result, or switch results off.';
        }
        if (count($results) > FormScoring::MAX_RESULTS) {
            $problems[] = 'A form can have at most '.FormScoring::MAX_RESULTS.' results.';
        }
        foreach ($results as $i => $r) {
            $name = 'Result '.($i + 1);
            if (! is_array($r) || blank($r['title'] ?? null)) {
                $problems[] = "{$name} needs a title.";

                continue;
            }
            $ranges = array_merge(isset($r['min']) || isset($r['max']) ? [$r] : [], is_array($r['when'] ?? null) ? $r['when'] : []);
            foreach ($ranges as $c) {
                if (is_numeric($c['min'] ?? null) && is_numeric($c['max'] ?? null) && $c['min'] > $c['max']) {
                    $problems[] = "{$name} runs from {$c['min']} to {$c['max']}, so nobody can get it. Swap the two numbers.";
                }
            }
            $kept = FormScoring::clean(['totals' => $totals, 'results' => [$r]])['results'][0] ?? null;
            $asked = array_diff(array_keys(array_filter($r, fn ($v) => $v !== null && $v !== '')), ['title', 'text', 'section', 'hide_score', 'always']);
            if (! $kept || array_diff($asked, array_keys($kept))) {
                $problems[] = "{$name} needs to know when it is shown: pick a total and a score from or to, or choose \"Everyone\".";
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Things worth a look before publishing. None of them stops it.
     *
     * @return list<string>
     */
    public static function warnings(Form $form, array $steps, ?array $scoring): array
    {
        $out = [];
        $fields = $form->fields($steps);
        $byKey = collect($fields)->keyBy('key');
        $name = fn (array $f) => '"'.(Str::limit(trim((string) ($f['label'] ?? '')), 50) ?: $f['key']).'"';

        $texts = collect([$form->headline, $form->intro, $form->thank_you])
            ->merge(collect($fields)->flatMap(fn ($f) => [$f['label'] ?? '', $f['help'] ?? '', ...array_column($f['options'] ?? [], 'label')]))
            ->merge(collect($scoring['results'] ?? [])->flatMap(fn ($r) => [$r['title'] ?? '', $r['text'] ?? '']));
        $notes = $texts->filter(fn ($t) => preg_match('/\bMARTIN\s*:/', (string) $t))->count();
        if ($notes) {
            $out[] = $notes === 1 ? 'There is still a note to you ("MARTIN:") in the wording. People would see it.' : "There are still {$notes} notes to you (\"MARTIN:\") in the wording. People would see them.";
        }

        foreach ($fields as $f) {
            foreach (self::ruleParts($f['visible_if'] ?? []) as $c) {
                $on = $byKey[$c['field']] ?? null;
                $value = $c['equals'] ?? $c['not_equals'] ?? $c['contains'] ?? null;
                $values = ($on['type'] ?? null) === 'yes_no' ? ['yes', 'no'] : array_column($on['options'] ?? [], 'value');
                if ($on && $value !== null && $values && ! in_array($value, $values, true)) {
                    $out[] = $name($f).' depends on an answer to '.$name($on).' that is no longer one of its choices.';
                }
            }
            if ($f['type'] === 'image' && empty($f['src'])) {
                $out[] = 'A picture has no web address, so nothing will show there.';
            }
        }

        $gone = array_diff(self::lockedKeys($form), $byKey->keys()->all());
        $gone = collect($form->fields())->whereIn('key', $gone)->reject(fn ($f) => FormSchema::isDisplay($f));
        if ($gone->isNotEmpty() && $form->entries()->whereIn('status', ['started', 'awaiting_documents', 'completed'])->exists()) {
            $out[] = 'People have answered questions that are no longer here: '.$gone->take(3)->map($name)->implode(', ').($gone->count() > 3 ? ' and '.($gone->count() - 3).' more' : '').'. Their answers are kept.';
        }

        $hasEmail = $byKey->contains(fn ($f) => $f['type'] === 'email');
        if (! empty($scoring['email']) && ! $hasEmail) {
            $out[] = 'Results are set to be emailed, but the form does not ask for an email address.';
        }

        return array_values(array_unique(array_merge($out, FormScoring::warnings($scoring, $fields))));
    }

    /** The single rules inside a show-only-if rule. @return list<array> */
    private static function ruleParts(array $c): array
    {
        return $c === [] ? [] : ($c['all'] ?? $c['any'] ?? [$c]);
    }

    /**
     * "Try it": the totals and results these answers would give, and which questions would be shown.
     *
     * @return array{ok: bool, problems?: list<string>, totals?: array, results?: array, visible?: list<string>}
     */
    public static function tryOut(mixed $raw, mixed $answers): array
    {
        [$steps, $scoring] = self::parts($raw);
        if ($problems = array_merge(self::problems($steps), self::scoringProblems($scoring))) {
            return ['ok' => false, 'problems' => $problems];
        }
        $answers = is_array($answers) ? $answers : [];
        $fields = collect(FormSchema::clean($steps))->flatMap(fn ($s) => $s['fields'])->values()->all();
        $scoring = FormScoring::clean($scoring);
        $labels = collect($scoring['totals'] ?? [])->pluck('label', 'key');
        $scores = FormScoring::results($scoring, $fields, $answers);

        return ['ok' => true,
            'totals' => collect(FormScoring::totals($fields, $answers))->map(fn ($t, $k) => ['key' => $k,
                'label' => $labels[$k] ?? ($k === FormScoring::DEFAULT_TOTAL ? 'Total score' : Str::headline($k)), 'score' => $t['score'], 'max' => $t['max']])->values()->all(),
            'results' => collect($scores['results'] ?? [])->map(fn ($r) => ['title' => $r['title'], 'score' => FormScoring::scoreLine($r, $scores), 'html' => FormScoring::html($r['text'])])->all(),
            'visible' => collect($fields)->filter(fn ($f) => FormSchema::visible($f, $answers))->pluck('key')->values()->all()];
    }

    /**
     * What would stop these steps from saving as they are, in plain words. Empty when all is well.
     *
     * @return list<string>
     */
    public static function problems(mixed $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            return ['The form needs at least one step with a question.'];
        }
        $problems = [];
        if (count($raw) > FormSchema::MAX_STEPS) {
            $problems[] = 'A form can have at most '.FormSchema::MAX_STEPS.' steps.';
        }
        $seen = [];
        $fieldCount = 0;
        foreach (array_values($raw) as $s => $step) {
            $fields = is_array($step['fields'] ?? null) ? $step['fields'] : [];
            $where = 'Step '.($s + 1);
            if ($fields === []) {
                $problems[] = "{$where} has no questions. Add one or delete the step.";
            }
            if (count($fields) > FormSchema::MAX_FIELDS_PER_STEP) {
                $problems[] = "{$where} has more than ".FormSchema::MAX_FIELDS_PER_STEP.' questions. Split it into two steps.';
            }
            foreach ($fields as $f) {
                $fieldCount++;
                $name = '"'.mb_strimwidth(trim((string) ($f['label'] ?? '')) ?: 'Untitled', 0, 50, '…').'"';
                $key = FormSchema::key($f['key'] ?? '');
                if (! isset(FormSchema::TYPES[$f['type'] ?? null])) {
                    $problems[] = "{$name} has an unknown question type.";
                }
                if ($key === '' || str_starts_with($key, '_')) {
                    $problems[] = "{$name} needs a key (letters, numbers and underscores).";
                } elseif (isset($seen[$key])) {
                    $problems[] = "{$name} has the same key as another question ({$key}). Keys must be different.";
                }
                if (in_array($f['type'] ?? null, FormSchema::CHOICE_TYPES, true)) {
                    $problems = array_merge($problems, self::optionProblems($f['options'] ?? [], $name, $f['type'] === 'grid' ? 'column' : 'option',
                        $f['type'] === 'dropdown' ? FormSchema::MAX_DROPDOWN_OPTIONS : FormSchema::MAX_OPTIONS));
                }
                if (($f['type'] ?? null) === 'grid') {
                    $problems = array_merge($problems, self::optionProblems($f['rows'] ?? [], $name, 'row'));
                }
                if (is_array($f['visible_if'] ?? null)) {
                    foreach (self::ruleFields($f['visible_if']) as $ref) {
                        if (! isset($seen[$ref])) {
                            $problems[] = "{$name} is shown only if another question is answered, but that question (".($ref ?: 'none')
                                .') is missing or comes after it. Move it earlier or remove the rule.';
                        }
                    }
                }
                if ($key !== '') {
                    $seen[$key] = true;
                }
            }
        }
        if ($fieldCount === 0 && ! $problems) {
            $problems[] = 'The form needs at least one question.';
        }

        return array_values(array_unique($problems));
    }

    /** @return list<string> */
    private static function optionProblems(mixed $options, string $name, string $word, int $max = FormSchema::MAX_OPTIONS): array
    {
        $options = is_array($options) ? $options : [];
        if ($options === []) {
            return ["{$name} needs at least one {$word}."];
        }
        if (count($options) > $max) {
            return ["{$name} has more than {$max} {$word}s."];
        }
        $values = [];
        foreach ($options as $o) {
            $value = FormSchema::key(is_array($o) ? ($o['value'] ?? $o['label'] ?? '') : $o);
            if ($value === '') {
                return ["{$name} has a {$word} with no text."];
            }
            if (isset($values[$value])) {
                return ["{$name} has two {$word}s with the same value ({$value})."];
            }
            $values[$value] = true;
        }

        return [];
    }

    /** The questions a show-only-if rule looks at. @return list<string> */
    public static function ruleFields(array $c): array
    {
        foreach (['all', 'any'] as $join) {
            if (isset($c[$join]) && is_array($c[$join])) {
                return array_merge(...array_map(fn ($x) => is_array($x) ? self::ruleFields($x) : [''], array_values($c[$join])) ?: [[]]);
            }
        }

        return [FormSchema::key($c['field'] ?? '')];
    }

    /** Keys people have already answered under (the published version), which should not be renamed. @return list<string> */
    public static function lockedKeys(Form $form): array
    {
        return array_values(array_map(fn ($f) => $f['key'], $form->fields()));
    }
}
