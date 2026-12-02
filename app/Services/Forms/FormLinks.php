<?php

namespace App\Services\Forms;

use App\Models\Setting;

/** Builds public form links on the form domain (formsandpages.com) when one is set, otherwise on APP_URL. */
class FormLinks
{
    public static function domain(): ?string
    {
        $d = strtolower(trim((string) (Setting::get('public_domain') ?? config('forms.public_domain'))));
        $d = preg_replace('#^https?://#', '', rtrim($d, '/'));

        return preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d) ? $d : null;
    }

    public static function route(string $name, mixed $params = []): string
    {
        $url = route($name, $params);
        $domain = self::domain();

        return $domain ? preg_replace('#^https?://[^/]+#', 'https://'.$domain, $url) : $url;
    }
}
