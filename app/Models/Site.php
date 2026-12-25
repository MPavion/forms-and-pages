<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A website Martin runs. Its forms may be shown on its domains, emails to people go out in its name,
 * and its own logo, colour and font are used wherever one of its forms is shown.
 */
class Site extends Model
{
    /** Font choices, as CSS font stacks that need nothing downloaded. */
    public const FONTS = [
        'system' => ['Device default (clean, modern)', 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'],
        'serif' => ['Classic serif', 'Georgia, Cambria, "Times New Roman", serif'],
        'humanist' => ['Warm and friendly', '"Trebuchet MS", "Segoe UI", Candara, "Gill Sans", sans-serif'],
    ];

    public const MOTIONS = ['none' => 'None', 'subtle' => 'Subtle', 'lively' => 'Lively'];

    public const LOOKS = ['standard' => 'Standard', 'plain' => 'Plain (no boxes around questions)', 'sketch' => 'Hand-drawn sketch'];

    protected $fillable = ['workspace_id', 'name', 'slug', 'domains', 'from_name', 'from_email', 'reply_to', 'controller_name', 'controller_details',
        'privacy_email', 'logo_url', 'brand_colour', 'font', 'look', 'motion', 'brain_item_id', 'brain_brand', 'brain_synced_at', 'brain_error',
        'notifuse_workspace_id', 'notifuse_api_key', 'booking_url'];

    protected $hidden = ['notifuse_api_key'];

    protected function casts(): array
    {
        return ['brain_brand' => 'array', 'brain_synced_at' => 'datetime', 'notifuse_api_key' => 'encrypted'];
    }

    /** The colour to use: typed on the website, else from its brain brand item. */
    public function colour(): ?string
    {
        return $this->brand_colour ?: ($this->brain_brand['colour'] ?? null);
    }

    public function logo(): ?string
    {
        return $this->logo_url ?: ($this->brain_brand['logo'] ?? null);
    }

    public function look(): ?string
    {
        return $this->look ?: ($this->brain_brand['style'] ?? null);
    }

    /** The CSS font for text: chosen on the website, else the brain's body font (with a fallback for devices without it). */
    public function bodyFont(): string
    {
        if ($this->font || empty($this->brain_brand['body_font'])) {
            return self::fontStack($this->font);
        }

        return "'".$this->brain_brand['body_font']."', ".self::fontStack('system');
    }

    /** The CSS font for headings: the brain's headline font, else the same as the text. */
    public function headingFont(): string
    {
        if ($this->font || empty($this->brain_brand['heading_font'])) {
            return $this->bodyFont();
        }

        return "'".$this->brain_brand['heading_font']."', ".self::fontStack('serif');
    }

    protected static function booted(): void
    {
        static::saving(function (Site $s) {
            if (blank($s->slug)) {
                $base = Str::slug(str_replace('.', ' ', (string) $s->name)) ?: 'site'; // "martinpavion.com" → "martinpavion-com"
                $slug = $base;
                for ($i = 2; static::where('workspace_id', $s->workspace_id)->where('slug', $slug)->whereKeyNot($s->getKey())->exists(); $i++) {
                    $slug = $base.'-'.$i;
                }
                $s->slug = $slug;
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** Forms whose main website this is. */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    /** Pages made in the page builder for this website. */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /** Forms that are also shown on this website. */
    public function sharedForms(): BelongsToMany
    {
        return $this->belongsToMany(Form::class);
    }

    /** @return list<string> the bare host names, e.g. "martinpavion.com", "www.martinpavion.com" */
    public function hosts(): array
    {
        return collect(preg_split('/[\s,]+/', (string) $this->domains))
            ->map(fn ($d) => Form::origin($d))->filter()
            ->map(fn ($o) => (string) parse_url($o, PHP_URL_HOST))
            ->flatMap(fn ($h) => [$h, str_starts_with($h, 'www.') ? substr($h, 4) : 'www.'.$h])
            ->unique()->values()->all();
    }

    public static function fontStack(?string $font): string
    {
        return self::FONTS[$font][1] ?? self::FONTS['system'][1];
    }

    /** @return array<string, string> */
    public static function fontOptions(): array
    {
        return array_map(fn ($f) => $f[0], self::FONTS);
    }
}
