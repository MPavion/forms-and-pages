# Server setup and switch-over

Section 1 is done (2026-12-02). Each later step on the VPS needs Martin's OK, and the database backup steps come first.

## 1. Install (no effect on anything live)

- Folder: `/home/martinsleads/htdocs/formsandpages` (its own git checkout of `MPavion/forms-and-pages`, read-only deploy key, PHP `php8.3`).
- `composer install --no-dev --optimize-autoloader`, copy `.env.example` to `.env`, `php8.3 artisan key:generate`, `touch database/database.sqlite`, `php8.3 artisan migrate --force`, `php8.3 artisan filament:optimize`. No `storage:link`: documents stay private.
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://admin.formsandpages.com`, `FORMS_PUBLIC_DOMAIN=formsandpages.com`, `FORMS_ADMIN_DOMAIN=admin.formsandpages.com`, `FORMS_LEGACY_URL=https://martinsleads.com` (Leads answers `/f/` on its own domain too; check one old link before relying on it), `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`.
- Admin: `php8.3 artisan forms:make-admin martin@... --name="Martin"`; he signs in, changes the password and sets up the authenticator app.
- Admin > Settings: Resend key, default sender (a domain verified in Resend), Companies House key, operator details. Press "New API key for Leads" and enter it in Leads.
- Background jobs (done 2026-12-02, Martin chose the user crontab over systemd): three lines in the `martinsleads` user's crontab (`crontab -u martinsleads -l`): `schedule:run` every minute; `queue:work --stop-when-empty --max-time=55` every minute under `flock /tmp/fap-queue.lock`; and `/home/martinsleads/deploy-formsandpages.sh` every 5 minutes under `flock /tmp/deploy-fap.lock` (deploys when the branch in `/home/martinsleads/deploy-branch-formsandpages` moves).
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

**Done in part (2026-12-19, Martin's OK):** `/f/` now goes to Forms and Pages (through `/__fap/index.php`), except `/u/` and `/f/cut-my-utility-bills-(quote|brokers)`, which stay on Leads until those two forms are moved. Forms the app doesn't know redirect to martinsleads.com. Backup of the previous file: `/root/nginx-backup-2026-12-18-f-switch/`. Cloud sessions can't run approved server commands (no approval prompt reaches them, Remote Control included): Martin pastes them in himself, so give him commands without blank lines (pasting turned one into a non-breaking space that nginx refused).

**Still to do for pages (needs Martin's OK):** pages work now at `/f/p/{address}`. nginx answers `/p/` with 404 and, when checked on 2026-12-24, adds `X-Robots-Tag: noindex, nofollow` to everything, which keeps pages out of Google whatever their own setting says. To change: let `location ~ ^/f/` also match `/p/`, drop that header for `/p/` and `/f/p/` only, `nginx -t`, reload, then set `FORMS_SHORT_PAGE_LINKS=true` in `.env` and run `php artisan config:cache`. To undo: restore the old file, reload and remove the setting.

Original plan:

In `/etc/nginx/sites-enabled/formsandpages.com.conf`, send `/`, `/f/`, `/vendor/surveyjs/` and `/forms/icons/` to the new app's `public` folder. **Keep `/u/` on Leads**: it is Leads' cold email opt-out link. Test with `nginx -t`, reload, then open both CMUB forms, an old private link, and an embed on cutmyutilitybills.com.

To undo: put the old nginx file back and reload. Leads still has its forms and nothing in it was changed.

## PDF reports (only after Martin says yes)

Browsershot needs Node, Puppeteer and Chrome on the VPS. Nothing else uses them.

```bash
# as root, once
apt-get install -y nodejs npm
cd /path/to/the/forms/app && npm install puppeteer   # downloads its own Chrome into ~/.cache/puppeteer
php8.3 artisan tinker --execute="echo strlen(app(App\Services\Reports\PdfMaker::class)->bytes(App\Models\EntryReport::where('status','ready')->first()));"
```

If Node or Chrome are not on the usual path, set `BROWSERSHOT_NODE`, `BROWSERSHOT_NPM` or `BROWSERSHOT_CHROME` in `.env`. Puppeteer installed outside the app folder (so the git checkout stays clean): `BROWSERSHOT_NODE_MODULES=/home/martinsleads/browsershot/node_modules`. Then switch "PDF reports" on under Admin > Settings, and "Attach a PDF" on each report guide that should send one.

