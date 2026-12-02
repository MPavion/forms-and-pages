<?php

namespace App\Services\Forms;

use Illuminate\Support\Str;

/**
 * Our own simple form format (steps of fields), lifted from Martin's Leads. The builder and the AI write it,
 * the server checks answers against it, and it is turned into SurveyJS JSON for the page.
 *
 * Field: {key, type, label, help?, required?, options?: [{value, label, icon?}], visible_if?: {field, equals|contains}, prefill?, default?}
 */
class FormSchema
{
    public const TYPES = [
        'choice_images' => 'Tick boxes with pictures', 'checkbox' => 'Tick boxes', 'radio' => 'Pick one', 'yes_no' => 'Yes or no',
        'text' => 'Short text', 'textarea' => 'Long text', 'email' => 'Email', 'uk_mobile' => 'UK mobile', 'uk_postcode' => 'UK postcode',
        'company_search' => 'Company search (Companies House)', 'number' => 'Number', 'date' => 'Date', 'file' => 'File upload', 'info' => 'Text only',
    ];

    /** What we may already know about a lead, filled in for them. */
    public const PREFILL = ['company_name', 'company_number', 'site_postcode', 'building', 'first_name', 'last_name', 'email', 'mobile', 'website'];

    public const ICONS = ['full', 'electricity', 'gas', 'water', 'waste', 'telecoms', 'broadband', 'mobile', 'card', 'insurance', 'building', 'document', 'solar', 'other'];

    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public const MAX_FILES = 3;

    /** Cleans whatever the AI or an editor gave us into a safe set of steps. */
    public static function clean(mixed $steps): array
    {
        $out = [];
        $seen = [];
        foreach (is_array($steps) ? array_slice($steps, 0, 6) : [] as $step) {
            $fields = [];
            foreach (array_slice((array) ($step['fields'] ?? []), 0, 10) as $f) {
                $type = $f['type'] ?? null;
                $key = Str::snake(preg_replace('/[^A-Za-z0-9_ ]/', '', (string) ($f['key'] ?? '')));
                if (! isset(self::TYPES[$type]) || $key === '' || isset($seen[$key]) || str_starts_with($key, '_')) {
                    continue;
                }
                $seen[$key] = true;
                $field = ['key' => $key, 'type' => $type, 'label' => Str::limit(trim((string) ($f['label'] ?? Str::headline($key))), 200, '')];
                if (! empty($f['help'])) {
                    $field['help'] = Str::limit(trim((string) $f['help']), 300, '');
                }
                if ($type !== 'info' && ! empty($f['required'])) {
                    $field['required'] = true;
                }
                if (in_array($type, ['choice_images', 'checkbox', 'radio'], true)) {
                    $field['options'] = collect((array) ($f['options'] ?? []))->take(12)->map(function ($o) {
                        $o = is_array($o) ? $o : ['value' => $o, 'label' => $o];
                        $value = Str::snake(preg_replace('/[^A-Za-z0-9_ ]/', '', (string) ($o['value'] ?? $o['label'] ?? '')));

                        return $value === '' ? null : array_filter(['value' => $value, 'label' => Str::limit((string) ($o['label'] ?? Str::headline($value)), 80, ''),
                            'icon' => in_array($o['icon'] ?? null, self::ICONS, true) ? $o['icon'] : null]);
                    })->filter()->unique('value')->values()->all();
                    if (! $field['options']) {
                        continue;
                    }
                }
                if (isset($f['default'])) {
                    $field['default'] = is_array($f['default']) ? array_values(array_map('strval', $f['default'])) : (string) $f['default'];
                }
                if (in_array($f['prefill'] ?? null, self::PREFILL, true)) {
                    $field['prefill'] = $f['prefill'];
                }
                $cond = $f['visible_if'] ?? null;
                if (is_array($cond) && isset($seen[$cond['field'] ?? '']) && (isset($cond['equals']) || isset($cond['contains']))) {
                    $field['visible_if'] = isset($cond['contains'])
                        ? ['field' => $cond['field'], 'contains' => (string) $cond['contains']]
                        : ['field' => $cond['field'], 'equals' => (string) $cond['equals']];
                }
                $fields[] = $field;
            }
            if ($fields) {
                $out[] = ['title' => Str::limit(trim((string) ($step['title'] ?? 'Step '.(count($out) + 1))), 80, ''), 'fields' => $fields];
            }
        }

        return $out;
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
            } elseif (! in_array($f['type'], ['file', 'info', 'choice_images', 'checkbox'], true) && is_scalar($prefill[$f['key']] ?? null) && filled($prefill[$f['key']])) {
                $answers[$f['key']] = (string) $prefill[$f['key']];
            }
        }

        return array_merge($answers, $saved);
    }

    /** Steps where every field is already known are skipped, so people are not asked twice. */
    public static function skippedSteps(array $steps, array $prefill = []): array
    {
        $known = self::known($prefill);
        $skip = [];
        foreach ($steps as $i => $step) {
            // Only required questions that always show need answering; optional and conditional ones do not hold a step back.
            $asks = collect($step['fields'])->filter(fn ($f) => $f['type'] !== 'info' && ! empty($f['required']) && ! isset($f['visible_if']));
            if ($asks->isNotEmpty() && $asks->every(fn ($f) => isset($f['prefill'], $known[$f['prefill']]) || filled($prefill[$f['key']] ?? null))) {
                $skip[] = $i;
            }
        }

        return $skip;
    }

    public static function visible(array $field, array $answers): bool
    {
        $c = $field['visible_if'] ?? null;
        if (! $c) {
            return true;
        }
        $value = $answers[$c['field']] ?? null;
        if (isset($c['contains'])) {
            return is_array($value) && in_array($c['contains'], array_map('strval', $value), true);
        }

        return is_array($value) ? in_array($c['equals'], $value, true) : (string) $value === $c['equals'];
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
            $elements = array_map(fn ($f) => self::element($f), $step['fields']);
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
            $c = $f['visible_if'];
            $e['visibleIf'] = isset($c['contains']) ? "{{$c['field']}} contains '".addslashes($c['contains'])."'" : "{{$c['field']}} = '".addslashes($c['equals'])."'";
        }
        $choices = fn () => array_map(fn ($o) => ['value' => $o['value'], 'text' => $o['label']], $f['options'] ?? []);

        return $e + match ($f['type']) {
            'choice_images' => ['type' => 'imagepicker', 'multiSelect' => true, 'showLabel' => true, 'imageFit' => 'contain', 'imageHeight' => 72, 'imageWidth' => 96,
                'choices' => array_map(fn ($o) => ['value' => $o['value'], 'text' => $o['label'], 'imageLink' => self::iconSrc($o['icon'] ?? null)], $f['options'])],
            'checkbox' => ['type' => 'checkbox', 'choices' => $choices(), 'colCount' => 2],
            'radio' => ['type' => 'radiogroup', 'choices' => $choices()],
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
            'info' => ['type' => 'html', 'html' => '<p>'.e($f['label']).'</p>'.(! empty($f['help']) ? '<p>'.e($f['help']).'</p>' : '')],
            default => ['type' => 'text'],
        };
    }

    /** The picture for a choice, inlined as a data address so it shows inside any website's frame. */
    public static function iconSrc(?string $icon): string
    {
        static $cache = [];
        $icon = in_array($icon, self::ICONS, true) ? $icon : 'other';

        return $cache[$icon] ??= 'data:image/svg+xml;base64,'.base64_encode((string) @file_get_contents(public_path("forms/icons/{$icon}.svg")));
    }
}
