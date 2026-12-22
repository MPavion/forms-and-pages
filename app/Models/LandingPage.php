<?php

namespace App\Models;

use App\Services\Forms\FormLinks;
use App\Services\Forms\LandingContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The page that introduces a form, mostly a self-assessment, and holds it. One per form, in the website's look.
 * `content` is the draft; people only see `published`, so a half-made change never goes live.
 */
class LandingPage extends Model
{
    protected $fillable = ['form_id', 'content', 'made_by_ai'];

    protected $attributes = ['content' => '{}'];

    protected function casts(): array
    {
        return ['content' => 'array', 'published' => 'array', 'published_at' => 'datetime'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function isPublished(): bool
    {
        return $this->published !== null;
    }

    public function hasUnpublishedChanges(): bool
    {
        // Compared after cleaning, so the order of the parts never counts as a change.
        return ! $this->isPublished() || LandingContent::clean($this->published) !== LandingContent::clean($this->content);
    }

    /** People can open it: the page and its form are both live. */
    public function isLive(): bool
    {
        return $this->isPublished() && $this->form?->active && $this->form->isPublished();
    }

    /** @return list<string> what must be put right before it can be published */
    public function problems(): array
    {
        return LandingContent::problems(LandingContent::clean($this->content), $this->form);
    }

    /** Makes the draft the live page. Only from the admin, by Martin. */
    public function publish(?User $by = null): void
    {
        $this->forceFill(['published' => LandingContent::clean($this->content), 'published_at' => now(), 'published_by' => $by?->id])->save();
    }

    public function unpublish(): void
    {
        $this->forceFill(['published' => null, 'published_at' => null, 'published_by' => null])->save();
    }

    public function url(?Site $site = null): string
    {
        return FormLinks::route('forms.about', ['slug' => $this->form->slug] + ($site && $site->id !== $this->form->site_id ? ['site' => $site->slug] : []));
    }

    public function state(): string
    {
        return ! $this->isPublished() ? 'draft' : (! $this->isLive() ? 'published, but its form is not live' : ($this->hasUnpublishedChanges() ? 'live, draft changes waiting' : 'live'));
    }
}
