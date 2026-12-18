<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One of the personal follow-up emails written with a report. Sent only to people who ticked the guide's agreement box,
 * after the report is shown to them, one every few days, 8am to 8pm UK time, each with an unsubscribe link.
 */
class EntryReportEmail extends Model
{
    protected $fillable = ['entry_report_id', 'position', 'subject', 'body', 'spam_score', 'ai_score', 'notes', 'status', 'sent_at'];

    protected $attributes = ['status' => 'waiting', 'spam_score' => 0, 'ai_score' => 0];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'position' => 'integer', 'spam_score' => 'integer', 'ai_score' => 'integer'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(EntryReport::class, 'entry_report_id');
    }

    /** When it is due: a gap of days after the report reached them for each email before it. */
    public function dueAt(): ?Carbon
    {
        $start = $this->report?->approved_at ?? $this->report?->written_at;
        $gap = max(1, (int) ($this->report?->guide?->email_gap_days ?? 3));

        return $start?->copy()->addDays($gap * $this->position);
    }
}
