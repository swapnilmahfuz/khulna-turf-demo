# 10 — Deployment Plan (cPanel shared hosting)

## 1. Information needed from Owner (Phase 1.5)
- PHP version available in **MultiPHP Manager** (need 8.3+ for Laravel 13).
- PHP extensions: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo` (no `bcmath`, `gd` or `imagick` needed: money is whole taka and the QR is SVG).
- MySQL or MariaDB version (**Databases → phpMyAdmin** shows it).
- **Cron Jobs** menu present? (If not → deployment blocker.)
- **Terminal / SSH** access? Composer available?
- Domain/subdomain to use (e.g. `app.khulnaturf.com` for staff, `khulnaturf.com/live` public).

## 2. Folder layout on server
```
/home/USER/khulna-turf/          ← Laravel app (NOT inside public_html)
/home/USER/khulna-turf/public/   ← subdomain document root points here
/home/USER/backups/              ← daily DB dumps (not web-accessible)
```
If the host doesn't allow changing a document root, use `public_html/index.php` that loads `../khulna-turf/bootstrap` (documented fallback).

## 3. Build and release
- GitHub Actions builds a release zip on tag `prod-vX.Y.Z`: `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, excludes `.env`, tests, node_modules.
- With SSH: upload, unzip to `releases/vX.Y.Z`, switch `current` symlink, `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`.
- Without SSH: upload zip via File Manager, extract, run migrations from a one-time protected maintenance route (disabled after use) or via cron one-shot.
- `.env` created once on server by hand from `.env.example`; never in Git.

## 3a. Installer (Phase 8, R36)
The release zip contains the app with `vendor/`, `INSTALL-KEY.txt` and `public/install.php`. The Owner follows `docs/14-DEPLOY-GUIDE.md`: upload, extract, point the document root to `public/`, open `/install.php`, type the key, the database and the Owner, add the cron line. The installer writes `.env`, runs migrations and seeders, builds the caches and locks itself. Update = upload a new zip, press **Update** on the same page.

## 4. Cron (one line)
```
* * * * * /opt/cpanel/ea-php84/root/usr/bin/php /home/USER/khulna-turf/artisan schedule:run >> /dev/null 2>&1
```
Use the ea-php84 binary path: the default `/usr/local/bin/php` follows the system default (8.2 on the reference host) and would fail with Laravel 13.
Scheduler runs: SMS outbox every minute, expired hold cleanup every 5 min, daily DB backup 04:00, log pruning daily.

## 5. Backups
- Daily `mysqldump --single-transaction` gzipped to `/home/USER/backups`, keep 14 days.
- Weekly copy downloaded by Owner (or to cloud storage later).
- **Restore drill** before go-live: restore a dump into a test database and open the app against it.

## 6. Go-live checklist
- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS (cPanel AutoSSL) forced.
- Owner account + PIN created; demo/sample data not seeded.
- Rate limits and security headers verified.
- Test bookings on two real phones at once; test 80 mm print; test SMS to Owner phone.
- GitHub Pages demo still live and clearly labelled "Demo".

## 6a. Reference host results (2026-11-29)
PHP 8.2 default, 8.3/8.4 selectable; MariaDB 11.4.14; cron present; LiteSpeed; memory_limit 128M, max_execution_time 30, upload_max_filesize 2M (raise to 64M in MultiPHP INI Editor for zip uploads); imagick missing (QR uses SVG/gd). Create the database with `utf8mb4_unicode_ci` explicitly (server default charset is latin1).

## 6b. Turf Stream Box
Always-on device at the turf (the turf PC, a mini PC, Raspberry Pi 5 or old laptop; Windows or Linux) on the same network as the camera, wired Ethernet preferred, on a UPS. Installs `ffmpeg` plus the agent as a startup service. It needs the camera RTSP URL, the YouTube stream key and the device token. Turf internet needs ≥ 5 Mbps upload.

## 7. Known blockers to confirm
| Blocker | Impact | Fallback |
|---|---|---|
| No cron | SMS retries and backups won't run | Different host or plan |
| PHP < 8.3 only | Laravel 12, security support ends Feb 2027 | Ask host to enable 8.3+ |
| No SSH | Slower releases | Zip upload procedure above |
| Unlisted live won't embed on client channel | Booked-viewer page can't show video | Use public-but-rotated broadcasts, or a paid video service |
| Camera RTSP off / unsupported | No feed | Enable in EZVIZ app or change camera |
