<?php

namespace App\Models;

use App\Services\Forms\FormLinks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * One form. `steps` is the draft being edited; people always see the published version, so a half-made
 * change never reaches a live website. Steps use the simple field format in FormSchema (lifted from Leads).
 */
class Form extends Model
{
    public const LOOKS = ['soft' => 'Soft (rounded, light)', 'bold' => 'Bold (white cards, dark outlines)'];

    public const FONTS = ['system' => 'Device default', 'inter' => 'Inter', 'grotesque' => 'Bricolage Grotesque headings, Inter text'];

    public const DEFAULT_COLOUR = '#2563eb';

    protected $fillable = ['workspace_id', 'site_id', 'name', 'slug', 'headline', 'intro', 'thank_you', 'steps', 'scoring', 'published_version_id',
        'logo_url', 'brand_colour', 'look', 'font', 'embed_sites', 'webhook_url', 'webhook_secret', 'webhook_on_abandon',
        'controller_name', 'controller_details', 'privacy_email', 'first_reminder_after_hours', 'reminder_every_days', 'max_reminders',
        'delete_files_after_days', 'active', 'imported_from'];

    protected $attributes = ['steps' => '[]', 'look' => 'soft', 'font' => 'system', 'first_reminder_after_hours' => 1, 'reminder_every_days' => 2,
        'max_reminders' => 2, 'delete_files_after_days' => 90, 'active' => true, 'webhook_on_abandon' => false];

    protected function casts(): array
    {
        return ['steps' => 'array', 'scoring' => 'array', 'active' => 'boolean', 'webhook_on_abandon' => 'boolean', 'webhook_secret' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::creating(function (Form $f) {
            $f->workspace_id ??= $f->site?->workspace_id ?? Workspace::main()->id;
            if (! $f->slug) {
                $f->slug = (Str::slug(Str::limit($f->name ?: 'form', 40, '')) ?: 'form').'-'.Str::lower(Str::random(5));
            }
            $f->webhook_secret ??= Str::random(40);
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class);
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'published_version_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function reportGuide(): HasOne
    {
        return $this->hasOne(ReportGuide::class);
    }

    /** Copies the draft into a new numbered version and makes it the live one. */
    public function publish(?User $by = null): FormVersion
    {
        $version = $this->versions()->create(['number' => (int) $this->versions()->max('number') + 1, 'steps' => $this->steps, 'scoring' => $this->scoring ?: null, 'published_by' => $by?->id]);
        $this->forceFill(['published_version_id' => $version->id])->save();
        $this->setRelation('publishedVersion', $version);

        return $version;
    }

    public function isPublished(): bool
    {
        return $this->published_version_id !== null;
    }

    public function hasUnpublishedChanges(): bool
    {
        return ! $this->isPublished() || $this->publishedVersion?->steps !== $this->steps
            || ($this->publishedVersion?->scoring ?: null) !== ($this->scoring ?: null);
    }

    /** The steps people see: the published version. */
    public function liveSteps(): array
    {
        return $this->publishedVersion?->steps ?? [];
    }

    /** How the live version scores answers (quizzes and self-assessments), or null. */
    public function liveScoring(): ?array
    {
        return $this->publishedVersion?->scoring ?: null;
    }

    /** @return list<array> every field across the live steps */
    public function fields(?array $steps = null): array
    {
        return collect($steps ?? $this->liveSteps())->flatMap(fn ($s) => $s['fields'] ?? [])->values()->all();
    }

    public function colour(): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $this->brand_colour) ? $this->brand_colour : self::DEFAULT_COLOUR;
    }

    public function brandName(): string
    {
        return (string) ($this->site?->name ?: $this->controller() ?: $this->name);
    }

    public function controller(): string
    {
        return (string) ($this->controller_name ?: $this->site?->controller_name ?: $this->site?->name ?: $this->workspace?->name);
    }

    public function controllerDetails(): ?string
    {
        return $this->controller_details ?: $this->site?->controller_details;
    }

    public function privacyContact(): ?string
    {
        return $this->privacy_email ?: $this->site?->privacy_email ?: $this->site?->reply_to;
    }

    public function publicUrl(): string
    {
        return FormLinks::route('forms.start', $this->slug);
    }

    public function embedScriptUrl(): string
    {
        return FormLinks::route('forms.embed', $this->slug);
    }

    /** What a website pastes where the form should appear. */
    public function embedSnippet(): string
    {
        return '<script src="'.$this->embedScriptUrl().'" async></script>';
    }

    /** For WordPress sites with the plugin (phase 3) or any page builder that takes a shortcode. */
    public function shortcode(): string
    {
        return '[formsandpages form="'.$this->slug.'"]';
    }

    /**
     * Sites allowed to show this form in a frame: the site's domains plus any extra ones on the form,
     * as https origins, with and without www.
     *
     * @return list<string>
     */
    public function embedOrigins(): array
    {
        return collect(preg_split('/[\s,]+/', (string) $this->site?->domains."\n".$this->embed_sites))
            ->map(fn ($s) => self::origin($s))->filter()
            ->flatMap(fn ($o) => [$o, preg_match('#^https://www\.#', $o) ? str_replace('https://www.', 'https://', $o) : str_replace('https://', 'https://www.', $o)])
            ->unique()->values()->all();
    }

    /** "example.com", "https://www.example.com/page" → "https://example.com" / "https://www.example.com". Only https, as browsers need. */
    public static function origin(?string $site): ?string
    {
        $site = trim((string) $site);
        if ($site === '') {
            return null;
        }
        $parts = parse_url(str_contains($site, '://') ? $site : 'https://'.$site);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        if (! preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host) || $scheme !== 'https') {
            return null;
        }

        return 'https://'.$host.(isset($parts['port']) && $parts['port'] !== 443 ? ':'.$parts['port'] : '');
    }

    /** The Content-Security-Policy that says who may frame this form: only us and the allowed sites. */
    public function frameAncestors(): string
    {
        return trim("frame-ancestors 'self' ".implode(' ', $this->embedOrigins()));
    }

    public function signingSecret(): string
    {
        if (! $this->webhook_secret) {
            $this->update(['webhook_secret' => Str::random(40)]);
        }

        return (string) $this->webhook_secret;
    }

    /** The agreement wording on the live form, as people see it now. */
    public function consentLabel(): ?string
    {
        return collect($this->fields())->firstWhere('key', 'consent')['options'][0]['label'] ?? null;
    }
}
