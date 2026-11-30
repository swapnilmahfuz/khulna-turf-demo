# 13 — Claude Code Prompts (copy-paste, one per session)

How to use:
- Start a **new Claude Code session** for each phase, on this repository.
- Paste the prompt for that phase **only**.
- Let it plan first. Read the plan, then reply "go ahead".
- At the end it opens a PR. Check that GitHub Actions is green, then merge.
- Never paste two phases into one session.

---

## Phase 2 — Demo fixes

```
Read CLAUDE.md and docs/ fully. Do Phase 2 from docs/09-ROADMAP.md only.

On branch demo/phase-2-fixes, fix the existing static demo (root folder, do not touch production/):
1. Booking advance must be > 0 (domain.js totals + form default).
2. Use the regular calendar day (Asia/Dhaka, R20; originally 06:00–06:00) for "today", the date picker min, and the overview. Slots that already ended can't be held.
3. Staff cannot book more than 2 calendar months ahead; Owner has no limit.
4. Label "Held" → "On Hold"; status text at least 12px.
5. Live studio: embed the YouTube video (youtube-nocookie) when live, instead of only a link.
6. Escape product names in the cart.
7. Add unit tests for each fix. Run the Playwright smoke test in CI (install Chromium in the workflow).
8. Add paths-ignore for production/** and docs/** to pages.yml.

Show me the plan first. After my OK: implement, run npm test and npm run build, open a PR with results.
```

## Phase 3 — Production foundation

```
Read CLAUDE.md and docs/ fully. Do Phase 3 only.

On branch prod/phase-3-foundation, create the Laravel 13 app in production/ (PHP 8.4, MariaDB 11.4):
- Session auth with login rate limit; roles owner/staff/pos_operator; permissions tables + policies (docs/06-PERMISSIONS.md).
- ALL migrations from docs/05-DATABASE-SCHEMA.md and docs/12-STREAMING.md §7 (whole taka INT UNSIGNED, FKs, unique keys, CHECKs).
- BusinessClock service + full unit tests (all 16 slots 00:00–24:00, 23:59 vs 00:00, no 06:00 boundary, R20).
- Append-only audit log service; system_settings; slot price settings with history.
- Owner PIN set/verify with 5-try lockout.
- Seeder: one turf, 16 slot definitions, default prices from docs, one Owner account (password from .env).
- Base Blade layout ported from the demo style (mobile bottom tabs, desktop sidebar).
- GitHub Actions workflow production.yml: PHP 8.4 + MariaDB 11.4 service, run migrations + tests on production/** changes.

Plan first. After my OK: implement, run all tests, open a PR.
```

## Phase 4 — Booking engine (most important)

```
Read CLAUDE.md and docs/ fully. Do Phase 4 only.

On branch prod/phase-4-booking implement: calendar + /api/slots polling, holds, booking confirmation, payments, voids (void PIN for Staff and Owner, with an optional one-time refund of any amount up to paid decided during the void; no standalone or later refund — R18), entry authorization, receipt (80 mm), QR verification, SMS outbox with "log" driver — exactly as docs/02-APP-FLOW.md, docs/04-TRD.md §4–5 and docs/07-API.md.

Concurrency is the top priority:
- slot_occupancies primary key + SELECT ... FOR UPDATE inside DB transactions.
- request_key idempotency on bookings, payments and void/refund.
- Write real parallel tests on MariaDB: two users holding the same slot, two confirms at once, double payment submit. Each must end with exactly one success.
- Also include watch credential issue/revoke + booking.fully_paid outbox event (docs/12-STREAMING §4–5); the streaming itself comes later.

Cover every Booking/Payment/SMS/QR/Entry/Void row of docs/08-TESTING.md.
Plan first. After my OK: implement, run tests, open a PR listing each test.
```

## Phase 5 — Retail and finance

```
Read CLAUDE.md and docs/ fully. Do Phase 5 only.
On branch prod/phase-5-retail-finance implement: products/categories/SKU, stock movements, POS checkout (row locks, request_key), retail receipt, sales history, expenses, the daily cash check by date (no cash sessions; manual cash adjustments, starting-cash override, count by notes, Match / Tolerance ±৳100 / Mismatch — R21–R23), the saved daily report (generated many times a day, last one kept per date), and reports keeping all 9 figures separate (PRD §3.12) with date range + CSV.
Include parallel stock test (last item, two checkouts → one wins) and the finance examples in docs/08-TESTING.md.
Plan first. After my OK: implement, test, open a PR.
```

## Phase 6 — Operations

```
Read CLAUDE.md and docs/ fully. Do Phase 6 only.
On branch prod/phase-6-operations implement: the public site (docs/01-PRD §3.17, R24: public Slots up to 60 days with only time/status/price, News written by the Owner, Live tab only when allowed; no customer data ever), staff management, maintenance day block with per-slot release and conflict list (R4), scoreboard with server-timestamp timer + TV display link polling every 2 s, audit history screen.
Generate a role × route permission test from docs/06-PERMISSIONS.md.
Plan first. After my OK: implement, test, open a PR.
```

## Phase 6b — Streaming

```
Read CLAUDE.md and docs/ fully, especially docs/12-STREAMING.md. Do Phase 6b only.
On branch prod/phase-6b-streaming implement:
- Server: Connect YouTube (OAuth, encrypted refresh token), persistent live stream, scheduler that creates/binds/goes-live/ends/sets-Private per-slot broadcasts, public live toggle, /watch login + window + status polling, device command/heartbeat API with device token, Live Control screen.
- stream-box/: agent script (polls commands, runs and restarts ffmpeg RTSP→RTMP, heartbeat), systemd service file, and a step-by-step setup guide in simple English for a non-technical person.
- Mock the YouTube API in tests. Never commit keys.
Also write docs/STREAM-BOX-TEST.md: how to test without the real camera (any RTSP test source or a video file).
Plan first. After my OK: implement, test, open a PR.
```

## Phase 7 — Integrations
```
Read CLAUDE.md and docs/ fully. Do Phase 7 only.
SMS provider = <NAME + API docs link>. Add its driver behind the SmsGateway interface, keep the log driver for dev. Tune the 80 mm receipt print CSS. Add scheduler jobs (outbox, hold cleanup, daily backup with 14-day retention, log pruning). Plan first, then PR.
```

## Phase 8 — Deployment
```
Read CLAUDE.md and docs/10-DEPLOYMENT.md. Do Phase 8 only.
Write a release workflow that builds a production zip on tag prod-v*, and a step-by-step SSH deploy guide for cPanel (PHP 8.4 binary path, cron line, .env, migrations, caches, rollback, backup restore drill). Do not run anything against the live server yourself. Plan first, then PR.
```
