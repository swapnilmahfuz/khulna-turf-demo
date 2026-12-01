# Khulna Turf: production app (Laravel 13)

Phase 3 (foundation). Spec: `../docs/`. Rules that must never break: `../CLAUDE.md`.

## What is here
- Login (rate limited), roles Owner / Staff / POS Operator, permissions from `docs/06`, server-side on every route.
- All database tables from `docs/05` and `docs/12 §7`, with CHECK constraints, unique keys and `RESTRICT` foreign keys.
- `App\Support\BusinessClock`: the only place that knows "today" and slot times (regular calendar day, Asia/Dhaka, no 06:00 boundary).
- Append-only audit log (model guard + database triggers), `system_settings`, slot prices with history, the void PIN (5 wrong tries lock 15 minutes).
- Seeder: one turf, 16 slots, starting prices, default settings, the first Owner from `.env`.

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
Bookings, payments, voids and refunds (Phase 4), shop and cash (5), public site and operations (6), streaming server part (6b), SMS provider (7), the one-page installer and release zip (8).
