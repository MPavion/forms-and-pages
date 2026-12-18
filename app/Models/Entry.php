<?php

namespace App\Models;

use App\Services\Forms\FormLinks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** One person's go at a form, reached by a private link (the token) so they can come back to it. */
class Entry extends Model
{
    public const STATUSES = [
        'sent' => 'Not opened yet', 'opened' => 'Opened', 'started' => 'Part filled',
        'awaiting_documents' => 'Done, documents to come', 'completed' => 'Completed',
    ];

    public const COLOURS = ['sent' => 'gray', 'opened' => 'info', 'started' => 'warning', 'awaiting_documents' => 'warning', 'completed' => 'success'];

    protected $fillable = ['form_id', 'form_version_id', 'site_id', 'token', 'external_ref', 'prefill', 'answers', 'scores', 'meta', 'page_reached', 'status', 'email',
        'opened_at', 'started_at', 'last_activity_at', 'abandoned_at', 'completed_at', 'reminders_sent', 'last_reminded_at', 'upload_link_sent_at',
        'unsubscribed_at', 'files_deleted_at', 'webhook_sent_at', 'webhook_error', 'sheet_sent_at', 'sheet_error'];

    protected $attributes = ['status' => 'sent', 'page_reached' => 0, 'reminders_sent' => 0];

    protected function casts(): array
    {
        return ['prefill' => 'array', 'answers' => 'array', 'scores' => 'array', 'meta' => 'array', 'opened_at' => 'datetime', 'started_at' => 'datetime',
            'last_activity_at' => 'datetime', 'abandoned_at' => 'datetime', 'completed_at' => 'datetime', 'last_reminded_at' => 'datetime',
            'upload_link_sent_at' => 'datetime', 'unsubscribed_at' => 'datetime', 'files_deleted_at' => 'datetime', 'webhook_sent_at' => 'datetime', 'sheet_sent_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (Entry $e) => $e->token ??= Str::random(40));
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** The website the person used (null for older entries and private links: the form's main website). */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** The form, set to show and write as the website this person used. */
    public function brandedForm(): Form
    {
        return $this->form->forSite($this->site_id ? $this->site : null);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'form_version_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(EntryFile::class);
    }

    public function report(): HasOne
    {
        return $this->hasOne(EntryReport::class);
    }

    /** The questions this person answered: their version, else the live one. */
    public function steps(): array
    {
        return $this->version?->steps ?? $this->form->liveSteps();
    }

    /** How this person's version scores answers, else the live one's. Null when the form is not scored. */
    public function scoring(): ?array
    {
        return $this->version ? ($this->version->scoring ?: null) : $this->form->liveScoring();
    }

    /** True when there are results to show this person. */
    public function hasResults(): bool
    {
        return ! empty($this->scores['results']);
    }

    public function fields(): array
    {
        return $this->form->fields($this->steps());
    }

    public function url(): string
    {
        return FormLinks::route('forms.show', [$this->form->slug, $this->token]);
    }

    public function uploadUrl(): string
    {
        return $this->url().'?upload=1';
    }

    public function unsubscribeUrl(): string
    {
        return FormLinks::route('forms.unsubscribe', [$this->form->slug, $this->token]);
    }

    public function isDone(): bool
    {
        return in_array($this->status, ['awaiting_documents', 'completed'], true);
    }

    /** "Part filled (step 2 of 4)" */
    public function statusLabel(): string
    {
        $label = self::STATUSES[$this->status] ?? $this->status;
        $steps = count($this->steps());

        return $this->status === 'started' && $steps ? "{$label} (step ".max(1, $this->page_reached)." of {$steps})" : $label;
    }

    /** The agreement wording this person ticked: what was saved with their entry, else what the form says now. */
    public function consentText(): ?string
    {
        return ($this->meta['consent_text'] ?? null) ?: $this->form?->consentLabel();
    }
}
