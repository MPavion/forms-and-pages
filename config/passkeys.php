<?php

// Passkey sign-in for the admin (Martin, 2026-12-21), using Laravel's own MIT passkeys package
// through the MIT marcelweidum/filament-passkeys plugin. A passkey is saved on a PC (Windows Hello)
// or phone and needs that device's fingerprint, face or PIN, so it stands in for password + code.

$host = fn (?string $url) => $url ? parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST) : null;

$appHost = $host(env('APP_URL', 'http://localhost'));
$adminHost = $host(env('FORMS_ADMIN_DOMAIN'));
$publicHost = $host(env('FORMS_PUBLIC_DOMAIN'));

// Passkeys belong to one site name. Use the main domain (formsandpages.com) when the admin is on it or
// on one of its subdomains (admin.formsandpages.com), so a passkey keeps working if the admin moves
// between the two.
$sharedParent = $publicHost && collect([$appHost, $adminHost])->filter()->every(
    fn ($h) => $h === $publicHost || str_ends_with($h, '.'.$publicHost)
);

$origins = collect([env('APP_URL', 'http://localhost')])
    ->merge(collect([$adminHost, $publicHost])->filter()->map(fn ($h) => 'https://'.$h))
    ->map(fn ($o) => rtrim($o, '/'))
    ->unique()->values()->all();

return [

    // The site name passkeys are saved under. Override with PASSKEYS_RP_ID if ever needed.
    'relying_party_id' => env('PASSKEYS_RP_ID', $sharedParent ? $publicHost : $appHost),

    // The web addresses allowed to use passkeys: the app address plus the admin and public domains.
    'allowed_origins' => $origins,

    'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', config('app.key')),

    'timeout' => 60000,

    'guard' => 'web',

    'middleware' => ['web'],

    // Laravel's default asks for the password again through a "confirm password" page the admin does not
    // have. Adding a passkey happens on the profile page, which already needs the password and the
    // authenticator code to reach.
    'management_middleware' => [],

    'throttle' => 'throttle:6,1',

    'redirect' => '/admin',

];
