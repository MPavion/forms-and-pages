# Handoff: passkey sign-in for the admin (2026-12-21)

## What Martin asked
"Can we add passkey support that I can save to my PC and phone rather than having to faff with the 2FA codes?"

## What was built
- **Login page:** a "Sign in with a passkey" button under the usual form. The browser asks for the device's fingerprint, face or PIN and signs straight in, with no password or authenticator code.
- **Profile page** (`/admin/profile`, top-right menu, new): name, email and password, the authenticator app (Filament's own), and a **Passkeys** box: type a name ("Office PC", "My phone"), press Add, follow the device prompt. Each passkey shows when it was last used and has a Remove button.
- Password + authenticator code keep working as the backup. `ADMIN_TWO_STEP` is unchanged.

## How
- `marcelweidum/filament-passkeys` 4.1 (MIT, Filament 5) on top of Laravel's own `laravel/passkeys` 0.3 (MIT) and `web-auth/webauthn-lib` (MIT). All new dependencies are MIT.
- `User` implements `Laravel\Passkeys\Contracts\PasskeyUser` with `PasskeyAuthenticatable`.
- Migration `2026_12_21_000200_create_passkeys_table` (copied from the package).
- `config/passkeys.php`: relying party = `formsandpages.com` in production (so `admin.formsandpages.com` and `formsandpages.com/admin` both work), allowed origins from `APP_URL`, `FORMS_ADMIN_DOMAIN`, `FORMS_PUBLIC_DOMAIN`. `management_middleware` is empty because Laravel's default (`password.confirm`) needs a confirm-password page Filament does not have; reaching the profile page already takes password + code (or a passkey).
- Both sign-in and adding require user verification (fingerprint, face or PIN), not just a tap.
- Plain-English wording in `lang/vendor/filament-passkeys/en/passkeys.php`.
- The plugin's CSS/JS are published into `public/css|js/marcelweidum` by `filament:upgrade` on `composer install` (git-ignored like Filament's own).

## Tests
`tests/Feature/PasskeysTest.php` (8): login button and profile box show; adding starts without a confirm-password page and needs sign-in; a real signed passkey sign-in (made with a test key) opens the admin with two-step on and no code; another website's origin, a bad signature and a passkey without fingerprint/PIN are refused; a non-admin with a passkey is still kept out; you can remove only your own passkeys; the site name works out right for production, local and unrelated addresses. Full suite: 173 passed.
Also checked by hand in Chromium with a virtual authenticator: signed in with password, added "Office PC", signed out, signed back in with the passkey.

## Deploy
Merging deploys like earlier updates with new tables and libraries: it needs `composer install` (new libraries) and `migrate` (the `passkeys` table). Nothing to set in `.env`. If `APP_KEY` is ever changed, set `PASSKEYS_USER_HANDLE_SECRET` to the old key first or the passkeys stop matching.

## For Martin, once live
Sign in as usual, open Profile (top right), type "Office PC", press Add and accept Windows Hello. On the phone: sign in, Profile, "My phone", Add. From then on press "Sign in with a passkey".
