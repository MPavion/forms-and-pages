<?php

namespace App\Models;

use App\Services\Forms\FormLinks;
use App\Services\Pages\PageSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A page made in the page builder: a stack of sections in its website's look (PageSchema).
 * `content` is the draft; people only see `published`, so a half-made change never goes live.
 * Not to be confused with LandingPage, the one-per-form introduction at /f/{form}/about.
 */
class Page extends Model
{
    protected $fillable = ['workspace_id', 'site_id', 'name', 'slug', 'content'];

    protected $attributes = ['content' => '{}'];

    protected function casts(): array
    {
        return ['content' => 'array', 'published' => 'array', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Page $p) {
            $p->workspace_id ??= $p->site?->workspace_id ?? Workspace::main()->id;
            $p->slug = $p->slug ?: self::freeSlug($p->name);
        });
    }

    /** A web address no other page has, made from a name. */
    public static function freeSlug(string $name): string
    {
        $base = trim(Str::limit(Str::slug($name), 60, ''), '-') ?: 'page';
        for ($slug = $base, $i = 2; static::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function isPublished(): bool
    {
        return $this->published !== null;
    }

    public function hasUnpublishedChanges(): bool
    {
        return ! $this->isPublished() || $this->published !== PageSchema::clean($this->content);
    }

    /** @return list<array{id: ?string, text: string}> */
    public function problems(): array
    {
        return PageSchema::problems(PageSchema::clean($this->content), $this);
    }

    /** Makes the draft the live page. Only from the admin, by Martin. */
    public function publish(?User $by = null): void
    {
        $this->forceFill(['published' => PageSchema::clean($this->content), 'published_at' => now(), 'published_by' => $by?->id])->save();
    }

    public function unpublish(): void
    {
        $this->forceFill(['published' => null, 'published_at' => null, 'published_by' => null])->save();
    }

    public function state(): string
    {
        return ! $this->isPublished() ? 'draft' : ($this->hasUnpublishedChanges() ? 'live, draft changes waiting' : 'live');
    }

    public function url(): string
    {
        return FormLinks::route(config('forms.short_page_links') ? 'pages.short' : 'pages.show', $this->slug);
    }

    /** One of this workspace's forms, by the name in its web address. */
    public function form(?string $slug): ?Form
    {
        return $slug ? Form::where('workspace_id', $this->workspace_id)->where('slug', $slug)->first() : null;
    }

    /** Where "booking" buttons go: the page's booking section if it has its own link, else the website's. */
    public function bookingUrl(array $content): ?string
    {
        return collect($content['sections'])->first(fn ($s) => $s['type'] === 'booking' && $s['url'] !== '')['url'] ?? (PageSchema::https($this->site?->booking_url) ?: null);
    }

    /** An unpublished copy with the same words and look. */
    public function duplicate(?string $name = null): self
    {
        $name = Str::limit($name ?: 'Copy of '.$this->name, 120, '');

        return self::create(['workspace_id' => $this->workspace_id, 'site_id' => $this->site_id, 'name' => $name, 'content' => $this->content]);
    }
}
