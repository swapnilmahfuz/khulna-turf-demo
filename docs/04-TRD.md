# 04 — Technical Requirements Document

## 1. Stack

| Layer | Choice |
|---|---|
| Language | PHP ≥ 8.3 preferred (see below) |
| Framework | **Laravel 13 on PHP 8.4** (confirmed available on reference host) |
| Database | MySQL 8.0+ or MariaDB 10.6+, InnoDB, `utf8mb4` |
| Views | Blade + Alpine.js, plain CSS ported from the demo |
| Assets | Built with Vite in CI/locally; built files deployed (no Node on server) |
| Auth | Laravel session auth (no SPA tokens) |
| Jobs | Laravel scheduler via one cPanel cron line; database queue processed with `--stop-when-empty` |
| QR | Server-generated SVG (e.g. `chillerlan/php-qrcode` or `endroid/qr-code`) |

**Why Laravel 13:** Laravel 12 requires PHP 8.2 but its security fixes end 24 Feb 2027 — only ~3 months away. Laravel 13 requires PHP 8.3 and has security fixes until Q1 2028. Reference host offers PHP 8.4 in MultiPHP Manager → **decided: PHP 8.4 + Laravel 13** (R8).

## 2. Repository layout (proposed, R7)
```
/                 existing Vite demo (unchanged, deployed to GitHub Pages)
/docs             these specifications
/production       Laravel application
/.github/workflows/pages.yml        demo only (add paths-ignore: production/**, docs/**)
/.github/workflows/production.yml   PHP tests on production/** changes
```

## 3. Time and dates
- `APP_TIMEZONE=Asia/Dhaka`; DB session `time_zone='+06:00'`. Bangladesh has no DST.
- One service `BusinessClock`: `today(now)` = Asia/Dhaka calendar date of `now`; `slotStart(date, n)` = date 00:00 + (n−1)×90 min; `slotEnd` = start + 90 min. The day is the regular calendar day, 00:00–24:00 (R20).
- Day type (weekday/weekend) is read from the booking's calendar date (so Friday 00:00 is weekend).
- All business logic uses `BusinessClock`; never `date('Y-m-d')` directly.

## 4. Concurrency design

### 4.1 Slot occupancy table (the lock)
`slot_occupancies` has PRIMARY KEY `(turf_id, slot_date, slot_no)`. A row exists only while a slot is held, booked or blocked. This single key makes double-booking impossible at the database level.

**Create hold** (one transaction):
1. `DELETE FROM slot_holds WHERE user_id = ?` (and its occupancy) — one hold per user. `slot_holds.user_id` is UNIQUE as a second guard.
2. `SELECT … FROM slot_occupancies WHERE pk = ? FOR UPDATE`.
3. If row is an **expired** hold → delete it. If any other row → reject "Slot not available".
4. `INSERT` hold and occupancy (kind = hold). A concurrent insert hits the primary key → caught → "Slot was just taken".

**Confirm booking** (one transaction):
1. Lock the user's hold + occupancy `FOR UPDATE`; require `expires_at > NOW()` (DB time).
2. Check idempotency key: if a booking with this `request_key` exists → return it.
3. Validate, insert booking/payment/history/outbox/audit, update occupancy kind = booking, delete hold, commit.

Expired holds never block anyone, because step 3 of "create hold" treats them as free. Cron cleanup is housekeeping only.

### 4.2 Payments and sales
- Every write form carries a UUID `request_key`; UNIQUE on `booking_payments`, `refunds`, `retail_sales`, `bookings`.
- Booking payment: lock booking row `FOR UPDATE`, recompute paid from rows, reject if amount > due.
- Retail checkout: lock product rows `FOR UPDATE` in id order (avoids deadlock), check `stock_qty >= qty`, deduct, insert. `stock_qty` is `UNSIGNED` as a final guard.
- Deadlock / lock timeout → retry transaction up to 3 times (`DB::transaction($fn, 3)`).

### 4.3 Live view without WebSockets
Calendar polls `GET /api/slots?date=` every 10 s; scoreboard TV every 2 s; public live page every 30 s. Responses are small JSON with ETag.

## 5. SMS outbox
- Max 2 SMS per booking (12-STREAMING §5). `sms_outbox.event_key` UNIQUE (`booking.confirmed:{id}`, `booking.fully_paid:{id}`), inserted inside the same transaction as the booking/payment.
- After commit: dispatch send attempt. Scheduler every minute: claim rows `status IN (pending, retry) AND next_attempt_at <= NOW()` using `UPDATE … SET status='sending', locked_until=…` then send.
- Backoff 1, 2, 5, 10, 15 min; 5 attempts then `failed`.
- Provider adapter interface `SmsGateway::send(to, text): result`. Drivers: `log` (dev, now), real provider later (O17). Provider message id stored; a row with status `sent` is never re-sent.
- Text (≤ 160 GSM chars, uses `Tk` not `৳` to avoid Unicode double cost):
  `Khulna Turf: Booking KT-2911014 confirmed. 29 Nov 2026, 18:00-19:30. Paid Tk 500. Due Tk 2,100. Thank you.`

## 6. Security
- Passwords: bcrypt (Laravel default). Owner-set void PIN (used by both Staff and Owner to void a booking): separate 6-digit hash, 5 wrong tries → 15 min lock, per-action verification (never cached in session).
- Authorization: Laravel Gates/Policies on every route + middleware by role; checks also inside service layer.
- CSRF on all forms; `SameSite=Lax`, `Secure`, `HttpOnly` cookies; session regenerated on login.
- Rate limits: login 5/min, PIN 5/15 min, public verify 30/min per IP, public slots/news/live 60/min per IP, API polling 60/min per user. Public slot responses contain only `{slot_no, start, end, status, price}`; responses may be cached for a few seconds.
- Validation via Form Requests; integers only for money; mobile regex `^01[3-9]\d{8}$`.
- Secrets only in `.env` on server (never committed). `.env.example` committed.
- QR token: 32 random URL-safe chars, not derived from id. Public endpoint returns no PII or amounts.
- Security headers: CSP (allow youtube-nocookie.com frame), X-Frame-Options DENY (except TV), Referrer-Policy.
- Audit log append-only: no update/delete routes; model blocks updates.

## 7. Performance
Pages server-rendered; JS ≤ 50 KB gzipped; indexed queries; reports use date-range indexed sums. Target < 300 ms server time on shared hosting.

## 8. Logging and backup
Laravel daily log files (14 days). Daily `mysqldump` via cron to a non-public folder + cPanel backups; restore tested before go-live (10-DEPLOYMENT).
