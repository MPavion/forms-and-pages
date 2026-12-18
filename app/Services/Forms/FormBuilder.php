<?php

namespace App\Services\Forms;

use App\Models\Form;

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
     * Saves the builder's steps as the draft.
     *
     * @return array{ok: bool, problems: list<string>, unpublished?: bool, steps?: array}
     */
    public static function save(Form $form, mixed $raw): array
    {
        $problems = self::problems($raw);
        if ($problems) {
            return ['ok' => false, 'problems' => $problems];
        }
        $form->update(['steps' => FormSchema::clean($raw)]);

        return ['ok' => true, 'problems' => [], 'unpublished' => $form->refresh()->hasUnpublishedChanges(), 'steps' => $form->steps];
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
                    $problems = array_merge($problems, self::optionProblems($f['options'] ?? [], $name, $f['type'] === 'grid' ? 'column' : 'option'));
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
    private static function optionProblems(mixed $options, string $name, string $word): array
    {
        $options = is_array($options) ? $options : [];
        if ($options === []) {
            return ["{$name} needs at least one {$word}."];
        }
        if (count($options) > FormSchema::MAX_OPTIONS) {
            return ["{$name} has more than ".FormSchema::MAX_OPTIONS." {$word}s."];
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
