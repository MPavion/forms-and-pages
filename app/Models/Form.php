<?php

namespace App\Models;

use App\Jobs\SyncFormToBrain;
use App\Services\Forms\FormLinks;
use App\Services\Forms\FormSchema;
use App\Services\Reports\BrainClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One form. `steps` is the draft being edited; people always see the published version, so a half-made
 * change never reaches a live website. Steps use the simple field format in FormSchema (lifted from Leads).
 */
class Form extends Model
{
    /** A form's style: its website's, or one chosen for this form. */
    public const MOTIONS = ['site' => 'Same as the website', 'none' => 'None', 'subtle' => 'Subtle', 'lively' => 'Lively'];

    public const LOOKS = ['site' => 'Same as the website', 'standard' => 'Standard', 'plain' => 'Plain (no boxes around questions)', 'sketch' => 'Hand-drawn sketch'];

    public const FONTS = ['system' => 'Device default', 'inter' => 'Inter', 'grotesque' => 'Bricolage Grotesque headings, Inter text'];

    /** Kinds of form, for the forms list filter (Martin, 2026-12-18). */
    public const CATEGORIES = ['administrative' => 'Administrative (contact, intake, sign-ups, payments)', 'self_assessment' => 'Self-assessments and quizzes',
        'other' => 'Other'];

    public const DEFAULT_COLOUR = '#2563eb';

    /** Set by forSite(): the website this form is being shown on, when it is not the main one. */
    protected ?Site $shownOn = null;

    protected $fillable = ['workspace_id', 'site_id', 'name', 'slug', 'headline', 'intro', 'thank_you', 'steps', 'scoring', 'published_version_id',
        'logo_url', 'brand_colour', 'look', 'motion', 'font', 'embed_sites', 'webhook_url', 'webhook_secret', 'webhook_on_abandon', 'redirect_url', 'notify_emails', 'sheet_url', 'captcha',
        'controller_name', 'controller_details', 'privacy_email', 'first_reminder_after_hours', 'reminder_every_days', 'max_reminders',
        'delete_files_after_days', 'active', 'imported_from', 'button_texts', 'category', 'made_by_ai', 'remember_me', 'save_later',
        'private_answers', 'delete_entries_after_months'];

    // brain_item_id, brain_synced_at, brain_error: set by FormBrainItem only.

    protected $attributes = ['steps' => '[]', 'look' => 'site', 'motion' => 'site', 'font' => 'system', 'first_reminder_after_hours' => 1, 'reminder_every_days' => 2,
        'max_reminders' => 2, 'delete_files_after_days' => 90, 'active' => true, 'webhook_on_abandon' => false, 'private_answers' => false];

    protected function casts(): array
    {
        return ['brain_synced_at' => 'datetime', 'steps' => 'array', 'scoring' => 'array', 'button_texts' => 'array', 'active' => 'boolean', 'webhook_on_abandon' => 'boolean', 'remember_me' => 'boolean', 'save_later' => 'boolean', 'private_answers' => 'boolean', 'webhook_secret' => 'encrypted'];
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
        static::updated(function (Form $f) {
            if ($f->wasChanged('delete_entries_after_months')) {
                $f->entries()->whereNotNull('deletion_notice_at')->update(['deletion_notice_at' => null]); // the date moved: give fresh notice
            }
            if ($f->wasChanged('private_answers') && $f->private_answers) { // entries from before are encrypted too
                $f->entries()->eachById(fn (Entry $e) => $e->setRelation('form', $f)->encryptExisting());
            }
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

    /** The page that introduces this form, if it has one. */
    public function landingPage(): HasOne
    {
        return $this->hasOne(LandingPage::class);
    }

    /** Copies the draft into a new numbered version and makes it the live one. */
    public function publish(?User $by = null): FormVersion
    {
        $version = $this->versions()->create(['number' => (int) $this->versions()->max('number') + 1, 'steps' => $this->steps, 'scoring' => $this->scoring ?: null, 'published_by' => $by?->id]);
        $this->forceFill(['published_version_id' => $version->id])->save();
        $this->setRelation('publishedVersion', $version);
        if (BrainClient::canWrite()) {
            SyncFormToBrain::dispatch($this->id); // its description in the brain, never answers
        }

        return $version;
    }

    public function isPublished(): bool
    {
        return $this->published_version_id !== null;
    }

    public function hasUnpublishedChanges(): bool
    {
        return ! $this->isPublished() || self::sorted($this->publishedVersion?->steps) !== self::sorted($this->steps)
            || self::sorted($this->publishedVersion?->scoring ?: null) !== self::sorted($this->scoring ?: null);
    }

    /** The settings in a fixed order, so saving the same thing in another order never counts as a change. */
    private static function sorted(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        if (! array_is_list($v)) {
            ksort($v);
        }

        return array_map(self::sorted(...), $v);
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

    /** Extra websites this form is also shown on. Its main website is site(). */
    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class);
    }

    /**
     * A copy to start a new form from: same questions, scoring, websites, look and settings, as a draft nobody can
     * answer until it is published. Entries, versions and the webhook secret are not copied. A report guide comes
     * across switched off.
     */
    public function duplicate(?string $name = null): self
    {
        $copy = $this->replicate(['slug', 'published_version_id', 'webhook_secret', 'imported_from', 'made_by_ai', 'brain_item_id', 'brain_synced_at', 'brain_error',
            'entries_count', 'started_count', 'done_count', 'abandoned_count']);
        $copy->name = Str::limit($name ?: 'Copy of '.$this->name, 120, '');
        $copy->save();
        $copy->sites()->sync($this->sites()->pluck('sites.id')->all());
        if ($guide = $this->reportGuide) {
            $copy->reportGuide()->save($guide->replicate(['form_id'])->forceFill(['active' => false]));
        }

        return $copy;
    }

    /** @return Collection<int, Site> the main website first, then the others */
    /** Forms whose main website is this one, or that are also on it. */
    public function scopeOnSite(Builder $query, int $siteId): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('site_id', $siteId)->orWhereHas('sites', fn (Builder $s) => $s->where('sites.id', $siteId)));
    }

    public function allSites(): Collection
    {
        return collect([$this->site])->merge($this->sites)->filter()->unique('id')->values();
    }

    /** One of this form's websites, by its short name. */
    public function siteBySlug(?string $slug): ?Site
    {
        return $slug ? $this->allSites()->firstWhere('slug', $slug) : null;
    }

    /** The website of this form that a page address belongs to, e.g. "https://www.example.com/quiz". */
    public function siteByUrl(?string $url): ?Site
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));

        return $host ? $this->allSites()->first(fn (Site $s) => in_array($host, $s->hosts(), true)) : null;
    }

    /**
     * Show this form as it appears on one of its websites (its look, name and privacy details).
     * Null goes back to the main website.
     */
    public function forSite(?Site $site): static
    {
        $this->shownOn = $site && $site->workspace_id === $this->workspace_id ? $site : null;

        return $this;
    }

    /** The website the form is being shown for: the one set with forSite(), else its main one. */
    public function brandSite(): ?Site
    {
        return $this->shownOn ?? $this->site;
    }

    /** The website's colour, else the form's own, else the default. */
    public function colour(): string
    {
        foreach ([$this->brandSite()?->colour(), $this->brand_colour] as $c) {
            if (preg_match('/^#[0-9a-fA-F]{6}$/', (string) $c)) {
                return self::readable($c);
            }
        }

        return self::DEFAULT_COLOUR;
    }

    public function logo(): ?string
    {
        return $this->brandSite()?->logo() ?: $this->logo_url ?: null;
    }

    /** "standard" or "sketch": the form's own choice, else its website's. */
    public const BUTTONS = ['submit' => 'Submit', 'next' => 'Next', 'back' => 'Back'];

    /** The form's button wording over SurveyJS settings, defaults where none is set. */
    public function withButtons(array $survey): array
    {
        $t = array_filter(array_map(fn ($v) => is_string($v) ? trim(mb_substr($v, 0, 40)) : null, (array) ($this->button_texts ?? [])));

        return array_merge($survey, ['completeText' => $t['submit'] ?? self::BUTTONS['submit'], 'pageNextText' => $t['next'] ?? self::BUTTONS['next'],
            'pagePrevText' => $t['back'] ?? self::BUTTONS['back']]);
    }

    public function style(): string
    {
        $look = in_array($this->look, ['standard', 'plain', 'sketch'], true) ? $this->look : $this->brandSite()?->look();

        return in_array($look, ['plain', 'sketch'], true) ? $look : 'standard';
    }

    /** Animation between steps and on hover and click: the form's own choice, else its website's, else lively for quizzes and subtle for the rest. */
    public function motion(): string
    {
        $m = in_array($this->motion, ['none', 'subtle', 'lively'], true) ? $this->motion : $this->brandSite()?->motion;

        return in_array($m, ['none', 'subtle', 'lively'], true) ? $m : ($this->isQuiz() ? 'lively' : 'subtle');
    }

    /** Quizzes and self-assessments (forms with results) get the playful look: answers as cards, a picture on the results. */
    public function isQuiz(): bool
    {
        return filled($this->isPublished() ? $this->liveScoring() : $this->scoring);
    }

    /** The first picture in these steps, shown again above the results, or null. */
    public function coverPicture(?array $steps = null): ?string
    {
        return collect($this->fields($steps))->first(fn ($f) => ($f['type'] ?? null) === 'image' && filled($f['src'] ?? null))['src'] ?? null;
    }

    /** Where to send people once they finish: a https address, or null. */
    public function redirectTo(): ?string
    {
        $u = trim((string) $this->redirect_url);

        return preg_match('#^https://[^\s<>"]+$#', $u) ? $u : null;
    }

    /** How long a private form's entries are kept, in words: "2 years", "18 months". */
    public function keptFor(): string
    {
        $m = (int) $this->delete_entries_after_months;
        [$n, $unit] = $m % 12 === 0 ? [intdiv($m, 12), 'year'] : [$m, 'month'];

        return $n.' '.Str::plural($unit, $n);
    }

    /** "Remember me" keeps a name and email outside the entry, so a private form never offers it. */
    public function remembersPeople(): bool
    {
        return $this->remember_me && ! $this->private_answers;
    }

    /** Paid orders and bookings are finished in one go, so they never offer "Save and finish later". */
    public function savesForLater(): bool
    {
        return (bool) $this->save_later && ! collect($this->liveSteps())->flatMap(fn ($s) => $s['fields'] ?? [])->contains(fn ($f) => in_array($f['type'], FormSchema::ORDER_TYPES, true));
    }

    /** The addresses told about each new entry (up to 5). */
    public function notifyEmails(): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $this->notify_emails))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()->take(5)->values()->all();
    }

    public function fontStack(): string
    {
        return $this->brandSite()?->bodyFont() ?? Site::fontStack(null);
    }

    public function headingFontStack(): string
    {
        return $this->brandSite()?->headingFont() ?? Site::fontStack(null);
    }

    /**
     * Buttons show white text on the brand colour, so a light colour is darkened just enough for the text
     * to be readable (contrast 4.5:1, the accessibility standard). Dark enough colours are left alone.
     */
    public static function readable(string $hex): string
    {
        $rgb = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        for ($i = 0; $i < 40 && self::contrastWithWhite($rgb) < 4.5; $i++) {
            $rgb = array_map(fn ($c) => (int) floor($c * 0.95), $rgb);
        }

        return '#'.implode('', array_map(fn ($c) => str_pad(dechex($c), 2, '0', STR_PAD_LEFT), $rgb));
    }

    private static function contrastWithWhite(array $rgb): float
    {
        $l = array_map(fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);

        return 1.05 / (0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2] + 0.05);
    }

    public function brandName(): string
    {
        return (string) ($this->brandSite()?->name ?: $this->controller() ?: $this->name);
    }

    public function controller(): string
    {
        $site = $this->brandSite();

        return (string) ($this->controller_name ?: $site?->controller_name ?: $site?->name ?: $this->workspace?->name);
    }

    public function controllerDetails(): ?string
    {
        return $this->controller_details ?: $this->brandSite()?->controller_details;
    }

    public function privacyContact(): ?string
    {
        $site = $this->brandSite();

        return $this->privacy_email ?: $site?->privacy_email ?: $site?->reply_to;
    }

    /** The privacy notice, worded for the website the form is being shown on. */
    public function privacyUrl(): string
    {
        $site = $this->shownOn && $this->shownOn->id !== $this->site_id ? ['site' => $this->shownOn->slug] : [];

        return route('forms.privacy', ['slug' => $this->slug] + $site);
    }

    /** The form's own page on Forms and Pages. For a website other than the main one, it is shown in that website's look. */
    public function publicUrl(?Site $site = null): string
    {
        return FormLinks::route('forms.start', ['slug' => $this->slug] + ($site && $site->id !== $this->site_id ? ['site' => $site->slug] : []));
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
     * Sites allowed to show this form in a frame: the domains of all its websites plus any extra ones on the form,
     * as https origins, with and without www.
     *
     * @return list<string>
     */
    public function embedOrigins(): array
    {
        return collect(preg_split('/[\s,]+/', $this->allSites()->pluck('domains')->implode("\n")."\n".$this->embed_sites))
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
