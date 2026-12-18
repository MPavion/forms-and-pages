<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The AI report written for one finished entry. People see it only once it is "ready" (approved, when the guide holds reports). */
class EntryReport extends Model
{
    public const STATUSES = [
        'queued' => 'Waiting to be written', 'writing' => 'Being written', 'held' => 'Waiting for your approval', 'ready' => 'Shown to them',
        'skipped' => 'Not made (not enough answers)', 'failed' => 'Could not be written', 'over_cap' => 'Waiting: monthly AI limit reached',
    ];

    public const COLOURS = ['queued' => 'gray', 'writing' => 'info', 'held' => 'warning', 'ready' => 'success', 'skipped' => 'gray', 'failed' => 'danger', 'over_cap' => 'warning'];

    protected $fillable = ['entry_id', 'report_guide_id', 'status', 'provider', 'model', 'title', 'summary', 'sections', 'inputs', 'input_tokens', 'output_tokens',
        'cost_micro_usd', 'attempts', 'error', 'approved_by', 'approved_at', 'edited', 'written_at', 'emailed_at', 'pdf_path'];

    protected $attributes = ['status' => 'queued', 'attempts' => 0, 'edited' => false];

    protected function casts(): array
    {
        return ['sections' => 'array', 'inputs' => 'array', 'approved_at' => 'datetime', 'written_at' => 'datetime', 'emailed_at' => 'datetime', 'edited' => 'boolean'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function guide(): BelongsTo
    {
        return $this->belongsTo(ReportGuide::class, 'report_guide_id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(EntryReportEmail::class)->orderBy('position');
    }

    public function isVisible(): bool
    {
        return $this->status === 'ready' && filled($this->title) && ! empty($this->sections);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** "£0.04" */
    public function costLabel(): string
    {
        $pounds = $this->cost_micro_usd / 1_000_000 * (float) config('reports.gbp_per_usd');

        return $this->cost_micro_usd ? '£'.number_format($pounds, $pounds < 1 ? 3 : 2) : '£0';
    }

    /** The report as plain text, for emails and copying. */
    public function text(): string
    {
        $parts = [$this->title, $this->summary];
        foreach ($this->sections ?? [] as $s) {
            $parts[] = mb_strtoupper((string) $s['heading'])."\n".$s['body'];
        }

        return trim(implode("\n\n", array_filter($parts)));
    }
}
