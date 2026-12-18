<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * How the AI writes a report for one form: Martin's guide (what the report is for, how to read the answers and
 * results, tone, what never to say), brain items with the marking criteria, which AI, and whether he checks each
 * report before the person sees it.
 */
class ReportGuide extends Model
{
    protected $fillable = ['workspace_id', 'form_id', 'active', 'provider', 'model', 'backup_provider', 'guide', 'brain_items',
        'hold_for_review', 'min_answers', 'disclaimer', 'email_count', 'email_gap_days', 'email_guide', 'email_consent_field', 'newsletter_field',
        'notifuse_list', 'notifuse_key', 'notifuse_answers', 'pdf'];

    protected $attributes = ['active' => false, 'hold_for_review' => true, 'min_answers' => 3, 'email_count' => 0, 'email_gap_days' => 3, 'pdf' => false, 'notifuse_answers' => false];

    /** Question types that can be a "tick to agree" box. */
    public const TICK_TYPES = ['checkbox', 'yes_no'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'hold_for_review' => 'boolean', 'brain_items' => 'array', 'min_answers' => 'integer', 'email_count' => 'integer',
            'email_gap_days' => 'integer', 'pdf' => 'boolean', 'notifuse_answers' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (ReportGuide $g) {
            $g->workspace_id ??= $g->form?->workspace_id;
            $g->brain_items = collect($g->brain_items ?? [])->map(fn ($id) => (int) preg_replace('/\D/', '', (string) $id))
                ->filter()->unique()->values()->all() ?: null;
        });
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(EntryReport::class);
    }

    public static function providers(): array
    {
        return collect(config('reports.providers'))->map(fn ($p) => $p['label'])->all();
    }

    /** The AI that writes first: this form's choice, else the default under Settings, else Claude. */
    public function mainProvider(): string
    {
        $p = $this->provider ?: Setting::get('ai_default_provider') ?: 'anthropic';

        return isset(config('reports.providers')[$p]) ? $p : 'anthropic';
    }

    public function modelFor(string $provider): string
    {
        return $provider === $this->mainProvider() && filled($this->model) ? trim($this->model) : config("reports.providers.{$provider}.model");
    }

    /** @return list<string> providers to try, in order, that have a key */
    public function providerChain(): array
    {
        return collect([$this->mainProvider(), $this->backup_provider])->filter()->unique()
            ->filter(fn ($p) => isset(config('reports.providers')[$p]))->values()->all();
    }

    public const DEFAULT_DISCLAIMER = 'This report is based only on your answers and is for reflection. It is not a diagnosis or professional advice. '
        .'If you are worried about your health or wellbeing, please speak to your GP or a qualified professional.';

    public function disclaimerText(): string
    {
        return trim((string) $this->disclaimer) ?: self::DEFAULT_DISCLAIMER;
    }

    /** Did they tick this question? A yes, or any option ticked in a tick box (an agreement box has one option). */
    public static function ticked(Entry $entry, ?string $key): bool
    {
        if (! $key) {
            return false;
        }
        $field = collect($entry->fields())->firstWhere('key', $key);
        $value = $entry->answers[$key] ?? null;
        if (! $field || $value === null || $value === '' || $value === []) {
            return false;
        }
        if ($field['type'] === 'checkbox') {
            return is_array($value) ? $value !== [] : filled($value);
        }

        return in_array(is_string($value) ? strtolower(trim($value)) : $value, ['yes', 'y', 'true', '1', 'agree', 'i agree', true, 1], true);
    }

    /** The wording of the box they ticked, kept with what it allowed. */
    public static function tickWording(Entry $entry, ?string $key): ?string
    {
        $f = $key ? collect($entry->fields())->firstWhere('key', $key) : null;
        if (! $f) {
            return null;
        }
        $options = collect($f['options'] ?? [])->pluck('label')->implode(' / ');

        return trim(strip_tags($f['label']).($options && $f['type'] === 'checkbox' ? ': '.$options : ''));
    }

    /** @return array<string, string> tick questions of a form, for the admin's drop-downs */
    public static function tickFields(?Form $form): array
    {
        return $form ? collect($form->fields())->filter(fn ($f) => in_array($f['type'], self::TICK_TYPES, true))
            ->mapWithKeys(fn ($f) => [$f['key'] => Str::limit(strip_tags($f['label']), 80)])->all() : [];
    }

    public function wantsEmails(Entry $entry): bool
    {
        return $this->email_count > 0 && self::ticked($entry, $this->email_consent_field);
    }

    /** This survey's name inside the Notifuse "assessments" field. */
    public function notifuseKey(): string
    {
        return Str::slug($this->notifuse_key ?: $this->form?->slug ?: 'form-'.$this->form_id, '_');
    }

    /** For a form whose guide is switched on. */
    public static function activeFor(Form $form): ?self
    {
        return self::where('form_id', $form->id)->where('active', true)->first();
    }
}
