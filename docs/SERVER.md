# Server setup and switch-over

Nothing here has been done yet. Each step on the VPS needs Martin's OK, and the database backup steps come first.

## 1. Install (no effect on anything live)

- Folder: `/home/martinsleads/htdocs/formsandpages` (its own git checkout of `MPavion/forms-and-pages`, read-only deploy key, PHP `php8.3`).
- `composer install --no-dev --optimize-autoloader`, copy `.env.example` to `.env`, `php8.3 artisan key:generate`, `touch database/database.sqlite`, `php8.3 artisan migrate --force`, `php8.3 artisan filament:optimize`. No `storage:link`: documents stay private.
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://admin.formsandpages.com`, `FORMS_PUBLIC_DOMAIN=formsandpages.com`, `FORMS_ADMIN_DOMAIN=admin.formsandpages.com`, `FORMS_LEGACY_URL=https://martinsleads.com` (Leads answers `/f/` on its own domain too; check one old link before relying on it), `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`.
- Admin: `php8.3 artisan forms:make-admin martin@... --name="Martin"`; he signs in, changes the password and sets up the authenticator app.
- Admin > Settings: Resend key, default sender (a domain verified in Resend), Companies House key, operator details. Press "New API key for Leads" and enter it in Leads.
- Queue: a systemd service like `martinsleads-v2-queue`, named `formsandpages-queue`, running `php8.3 artisan queue:work --sleep=3 --max-time=3600`.
- Scheduler: `/etc/cron.d/formsandpages` (mode 644): `* * * * * martinsleads cd /home/martinsleads/htdocs/formsandpages && php8.3 artisan schedule:run >> /dev/null 2>&1`.
- Cloudflare: add `admin.formsandpages.com` (proxied). nginx: a new server block for `admin.formsandpages.com` pointing at `formsandpages/public`, certificate with certbot webroot like the existing one.

## 2. Copy the Cut My Utility Bills forms

```bash
cd /home/martinsleads/htdocs/v2.martinsleads.com && php8.3 artisan db:backup --name=predeploy-forms-import
cd /home/martinsleads/htdocs/formsandpages && php8.3 artisan forms:import-leads \
  --database=/home/martinsleads/htdocs/v2.martinsleads.com/database/database.sqlite \
  --files=/home/martinsleads/htdocs/v2.martinsleads.com/storage/app/private \
  --site="Cut My Utility Bills" --webhook=https://martinsleads.com/<leads receiver path>
```

The import only reads Leads' database. Running it again later copies only new entries, so run it once more straight after the switch.

## 3. Switch formsandpages.com

In `/etc/nginx/sites-enabled/formsandpages.com.conf`, send `/`, `/f/`, `/vendor/surveyjs/` and `/forms/icons/` to the new app's `public` folder. **Keep `/u/` on Leads**: it is Leads' cold email opt-out link. Test with `nginx -t`, reload, then open both CMUB forms, an old private link, and an embed on cutmyutilitybills.com.

To undo: put the old nginx file back and reload. Leads still has its forms and nothing in it was changed.
