# Khulna Turf: production app (Laravel 13)

Phases 3 (foundation) and 4 (booking engine). Spec: `../docs/`. Rules that must never break: `../CLAUDE.md`.

## What is here
- Login (rate limited), roles Owner / Staff / POS Operator, permissions from `docs/06`, server-side on every route.
- All database tables from `docs/05` and `docs/12 §7`, with CHECK constraints, unique keys and `RESTRICT` foreign keys.
- `App\Support\BusinessClock`: the only place that knows "today" and slot times (regular calendar day, Asia/Dhaka, no 06:00 boundary).
- Append-only audit log (model guard + database triggers), `system_settings`, slot prices with history, the void PIN (5 wrong tries lock 15 minutes).
- Seeder: one turf, 16 slots, starting prices, default settings, the first Owner from `.env`.

## Phase 4: booking engine
- Calendar with the 16 slots of a date (polls `/api/slots` every 10 s; ended slots are hidden behind a button, R29), exclusive 5-minute holds, booking confirmation with the first payment, extra payments, entry authorization (only when fully paid), void with the void PIN and the one-time refund (R18), 80 mm receipt with name and mobile (R30), QR page for the public (code/date/slot/status only) and the full view for Staff/Owner, a **Verify QR** page, SMS outbox (log driver) and watch logins for fully paid bookings.
- **Double booking is impossible at database level**: the primary key of `slot_occupancies` is the lock. Every money action is one transaction that locks the rows it changes and carries a `request_key`.
- Real race tests start several PHP processes against the real database (`tests/Concurrency`).
- Scheduler (one cron line `* * * * * php artisan schedule:run`): `sms:process` every minute, `holds:cleanup` every 5 minutes.

## Phase 5: shop and money
- Products with categories, SKU and stock (every change is a stock movement), POS checkout (row locks, `request_key`, fixed-taka discount), 80 mm sale receipt, sales history, expenses (void: Owner directly, Staff with the void PIN).
- Daily cash check by date (no cash sessions): expected cash, count by notes, Match / Tolerance (±৳100) / Mismatch with Short or Over, adjustments and starting cash for Staff and Owner (append-only), every save kept.
- Daily report saved per date (generate many times, the last one is kept, flagged outdated if figures change), Reports page with all figures separate (a refund is not an expense) and CSV export, Dashboard first card "Today's collection".

## Phase 6: operations and public site
- Public site at `/` (Slots, News, Live): time, status and list price only, no customer data (R24/R25). Staff dashboard is `/dashboard`.
- Owner: news, Live control (link + two switches), staff management, maintenance day block, audit screen (read-only). Staff and Owner: scoreboard with a TV link (`/tv/{token}`, follows phone controls every 2 s).
- A role x route permission test is generated from docs/06.

## Phase 6b: streaming server
- Stream Box API (`/api/device/commands`, `/api/device/heartbeat`, bearer token, no session), Live control (devices, Connect YouTube, latest broadcasts), `streams:tick` every minute (one Unlisted broadcast per slot, ended and made Private at the slot end), the customer's `/watch` page (Watch ID + password, lock after 5 wrong tries), public live from free-slot broadcasts only (R35).
- Needs `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` in `.env` (setup steps: docs/12 section 10). The real YouTube calls are only tested with a fake here; the Owner's real channel test is still to do.

## Phase 8: install on cPanel
- `bin/make-release.sh vX.Y.Z` builds the release zip (also run by GitHub Actions on a `prod-v*` tag); `bin/check-release.sh` checks it.
- `public/install.php` is the one-page installer (key, hosting check, database, Owner, `.env`, migrations, lock) and the update page. Guide: `docs/14-DEPLOY-GUIDE.md`.
- Owner **Health** page and `php artisan app:preflight` (cron heartbeat, database, debug off, https, SMS queue).

## Phase 9: prices
- Price per weekday and slot, special prices for a date, a password lock (open 15 minutes or one save), HOT labels (R37).

## Phase 10: online booking
- Public booking form, 5-minute hold only when Pay is pressed, payment gateway (SSLCommerz; a fake one for tests and demos), booking made only after the server confirms the payment, ticket picture with QR on a secret link, Online page for refunds due. Settings: `PAYMENT_DRIVER` (none / fake / bkash / sslcommerz), `BKASH_*`, `SSLCOMMERZ_*` (R38, R41).

## Phase 11: Feed
- News became **Feed**: Stories (one picture, 24 hours) and News (15 days unless Keep). Expired items and their picture files are deleted by the every-minute job (R39). Pictures live in `public/uploads/`.

## Phase 12: Store
- Public **Store** page: products the Owner ticks, with photo, price and Available / Sold out (same stock as the shop register). No buying yet (R40).

## Run it on your computer
```
cd production
composer install
cp .env.example .env            # then fill DB_* and OWNER_LOGIN / OWNER_PASSWORD (min 8 characters)
php artisan key:generate
php artisan migrate --seed
php artisan serve
```
Needs PHP 8.3+ (8.4 on the host) and MariaDB 10.6+/11.4 or MySQL 8. Tests need a real MariaDB/MySQL (not SQLite): create a database `khulna_turf_test` and run `php vendor/bin/phpunit` (DB settings can be overridden with `DB_*` environment variables).

## Not built yet
SMS provider, 80 mm printer tuning and daily backups (Phase 7).
