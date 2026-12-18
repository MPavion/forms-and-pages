<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How the AI writes a report for one form: Martin's guide (what the report is for, how to read the answers and
 * results, tone, what never to say), brain items with the marking criteria, which AI, and whether he checks each
 * report before the person sees it.
 */
class ReportGuide extends Model
{
    protected $fillable = ['workspace_id', 'form_id', 'active', 'provider', 'model', 'backup_provider', 'guide', 'brain_items',
        'hold_for_review', 'min_answers', 'disclaimer'];

    protected $attributes = ['active' => false, 'hold_for_review' => true, 'min_answers' => 3];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'hold_for_review' => 'boolean', 'brain_items' => 'array', 'min_answers' => 'integer'];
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

    /** For a form whose guide is switched on. */
    public static function activeFor(Form $form): ?self
    {
        return self::where('form_id', $form->id)->where('active', true)->first();
    }
}
