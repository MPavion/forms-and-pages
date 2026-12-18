<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cloudflare Turnstile, a free check that a person (not a bot) is sending the form. Keys are entered under
 * Admin > Settings. The address it checks with is Cloudflare's own, fixed here, so it does not go through PublicUrl.
 */
class Turnstile
{
    private const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function siteKey(): ?string
    {
        $k = trim((string) Setting::get('turnstile_site_key'));

        return $k !== '' && filled(Setting::get('turnstile_secret')) ? $k : null;
    }

    public static function ready(): bool
    {
        return self::siteKey() !== null;
    }

    /** True when Cloudflare confirms the token. When Cloudflare cannot be reached, people are let through (the hidden trap still runs). */
    public static function passes(?string $token, ?string $ip): bool
    {
        if (! self::ready()) {
            return true;
        }
        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }
        try {
            $r = Http::asForm()->timeout(8)->post(self::VERIFY, array_filter(['secret' => Setting::get('turnstile_secret'), 'response' => $token, 'remoteip' => $ip]));
            if (! $r->successful()) {
                return true;
            }

            return (bool) $r->json('success');
        } catch (Throwable $e) {
            report($e);

            return true;
        }
    }
}
