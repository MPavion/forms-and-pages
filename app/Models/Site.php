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

    protected $fillable = ['workspace_id', 'name', 'slug', 'domains', 'from_name', 'from_email', 'reply_to', 'controller_name', 'controller_details',
        'privacy_email', 'logo_url', 'brand_colour', 'font'];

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
