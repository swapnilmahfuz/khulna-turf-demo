# CLAUDE.md — Khulna Turf V2.0

Read this file fully at the start of every session.

## What this repo is
- **Root (`/`)**: the existing static demo (Vite + vanilla JS, localStorage). It is deployed to GitHub Pages from `main`. **Never break it, never delete it.**
- **`docs/`**: the locked specification. It is the source of truth for every business rule.
- **`production/`**: the Laravel 13 / PHP 8.4 / MariaDB 11.4 production app (built phase by phase).
- **`stream-box/`**: the Turf Stream Box agent (ffmpeg + polling script). Added in Phase 6b.

## Before writing any code
1. Read `docs/README.md`, then every doc relevant to the task. `docs/11-DECISIONS.md` overrides older text.
2. Do only the phase named in the prompt (see `docs/09-ROADMAP.md`). Do not start the next phase.
3. If a business rule is missing or unclear, **stop and ask**. Never invent a rule. Record the answer in `docs/11-DECISIONS.md`.
4. Make a short plan and show it before editing files.

## Hard rules (never break)
- Operational date runs 06:00 → 06:00 Asia/Dhaka. Slots 1–16; slots 13–16 belong to the previous calendar date. Always use the `OperationalClock` service, never raw `date()`. One exception (R19): the dashboard card "Today's collection" uses the regular calendar day 00:00–24:00 Asia/Dhaka (`OperationalClock::calendarDate()`).
- Money is whole taka (`INT UNSIGNED`). No floats.
- Double booking must be impossible at **database** level (`slot_occupancies` primary key + transactions + `FOR UPDATE`). Never rely on frontend timers or JS checks.
- Every money-changing request carries a `request_key` (UNIQUE) so retries can't duplicate anything.
- Booking total > 0; payment > 0; never overpay; never negative due; stock never negative.
- Never hard-delete bookings, payments, refunds, sales or audit logs.
- SMS: max 2 per booking (`booking.confirmed`, `booking.fully_paid`), via outbox with UNIQUE `event_key`.
- Watch credentials only when fully paid; revoke on void/refund; window is slot ±grace.
- Role checks are server-side (policies + middleware). The void PIN (a separate 6-digit PIN, not the login password) is required for every void, for both Staff and Owner. A booking refund can only be given **during the void**, once, with any amount from ৳1 to the amount paid (Staff or Owner decides; no instalments, no later refund). See R18 in `docs/11-DECISIONS.md`.
- Public endpoints (`/v/{token}`, `/watch`, `/live`) never expose customer name, mobile or amounts.
- No secrets in Git (`.env`, stream keys, RTSP passwords, OAuth tokens). Use `.env.example`.
- Production must run on cPanel shared hosting: no Redis, WebSockets, Docker, Node server or long-running workers. Cron runs `schedule:run` every minute.

## Workflow
- One phase = one branch = one Pull Request into `main`. Never push to `main` directly, never force-push, never rewrite history.
- Add or update tests with every change. Concurrency tests must run on real MySQL/MariaDB, not SQLite.
- Before opening a PR, run: demo `npm test && npm run build`, and production `composer test` (or `php artisan test`).
- The PR description lists: what changed, tests run with results, what was NOT done, and open questions.
- Never claim something works without running it. If something can't be run here, say so.

## Commands
- Demo: `npm ci`, `npm test`, `npm run build`, `npm run dev`
- Production (inside `production/`): `composer install`, `php artisan migrate`, `php artisan test`

## Talking to the Owner
The Owner prefers **simple, casual Bangla or simple English** with no heavy technical words. Keep summaries short: what was done, what to check, what decision is needed.
