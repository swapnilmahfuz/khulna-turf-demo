# Phase 0 — Repository Audit

> Historical snapshot of the demo at the audited commit. Where it mentions the 06:00 operational date or slots 13–16, those rules were replaced by R20 (regular calendar day) in `11-DECISIONS.md`.

Audited commit: `d3012e0316f74f3b4194c972a8fad3aaedb0af6a` (only commit, only branch `main`). Date: 2026-11-29.

## 1. Architecture summary

A static single-page demo. Vanilla JS + Vite 6, no backend.

- `index.html` — empty shell (`#app`, `#modal`, `#toast`).
- `app.js` (~24 KB) — all UI, rendering, state and event binding. Full re-render on each change, 1-second tick for hold timers.
- `domain.js` (~1.8 KB) — `slots`, `price`, `money`, `totals`, `checkout`, `confirmBooking`.
- `style.css` (~15 KB) — responsive layout, slot colours, print rules.
- `tests/domain.test.js` — 5 unit tests (`node --test`).
- `e2e/smoke.mjs` — Playwright smoke script, manual only, hard-coded `/usr/bin/chromium`.
- `.github/workflows/pages.yml` — `npm ci` → `npm test` → `vite build` → deploy Pages.

All state is one localStorage key `khulna-turf-v2`. Role selector is cosmetic.

## 2. Test and deployment status

- `node --test`: **5/5 pass** (Node 22 in audit environment; CI uses Node 24).
- `vite build` and Playwright smoke: **not run** in audit (no package install / Chromium available).
- CI runs unit tests only — the smoke test is never run in CI.
- GitHub Actions: run #1 failed, run #2 (manual, 2026-11-21) succeeded. Live URL serves the page.

## 3. Gap matrix

Legend: ✅ implemented (demo-grade) · 🟡 partial · ❌ missing · ❓ Owner decision · 🏗 needs production infrastructure

| Requirement | Status | Notes |
|---|---|---|
| 16 × 90-min slots, 06:00 → 06:00 | ✅ | Tested |
| Operational vs calendar date | 🟡 | Slots 13–16 attach to correct date, but "today" uses calendar date |
| Weekday/weekend + slot 9–12 premium | ✅ | Hard-coded, not configurable |
| Configurable prices + audit | ❌ | |
| Price snapshot | 🟡 | `base`/`total` stored on booking |
| Fixed discount | ✅ | |
| Percentage discount | ❌ | |
| 5-minute hold + countdown | 🟡 | Browser-only; no staff identity; multi-tab multi-hold 🏗 |
| Concurrency-safe confirmation | ❌ 🏗 | |
| Positive payment required | ❌ | Demo accepts ৳0 advance |
| Staff 2-month limit | ❌ | |
| Additional payments | 🟡 | "Collect due" exists; no reference/history |
| Refund / void / Owner PIN | ❌ | |
| Exactly-one SMS | 🟡 | Simulated counter only 🏗 |
| Receipt + QR | 🟡 | Not 80 mm formatted; QR checks local browser only |
| Secure QR verification | ❌ 🏗 | Demo QR exposes name + mobile |
| Entry authorization | ❌ | |
| Maintenance blocking | 🟡 | Per-slot only; no day block, conflict flag or audit |
| Slot colours/labels, 2-per-row mobile | ✅ | Label "Held" not "On Hold"; status text 9 px |
| POS cart/checkout/stock deduction | ✅ | "Other" not "Bank/Other" |
| SKU, category CRUD, retail receipt, stock audit | ❌ | |
| Concurrent stock / double-submit safety | ❌ 🏗 | |
| Expenses | 🟡 | No category, reference, entered-by, time |
| Sales vs collections reporting | 🟡 | No collections figure; overview mixes them; no date ranges |
| Cash reconciliation | 🟡 | Excludes digital ✅; opening cash fixed 0; no refunds/removals; no performer |
| Roles (Owner/Staff/POS Operator) | 🟡 | Cosmetic; no POS Operator |
| Authentication, CSRF, rate limiting | ❌ 🏗 | |
| Staff management, Settings, Audit history | ❌ | |
| Scoreboard + TV view | ❌ | |
| Streaming control | 🟡 | Flag + URL only; no embed |
| Public live view | ❌ 🏗 | |
| Customer records | ❌ | |
| Reschedule / cancellation | ❌ ❓ | Not specified |

## 4. Bugs and risks in the demo

1. `totals()` accepts `advance = 0`; form defaults to 0 → violates positive-payment rule.
2. `today()` returns calendar date. Between 00:00–06:00 the overview shows the wrong day and the date picker `min` hides the current operational day (slots 13–16 unbookable). Past slots remain bookable at any time.
3. No Staff advance-booking limit.
4. Holds have no user identity; one user can hold multiple slots via tabs; expired-hold cleanup only on Bookings tab.
5. QR deep link (`#verify=ID`) opens the full receipt with name and mobile.
6. Booking ID = `KT-` + base-36 timestamp → guessable, collision-prone across devices.
7. Money as floats (`step=0.01`).
8. "Slots remaining" ignores blocked/held slots.
9. Minor: cart product names not HTML-escaped; owner name hard-coded in header; no storage schema version.

## 5. Worth preserving

Visual design and colour language, mobile 2-column slot grid, CSV formula-injection guard, consistent output escaping, hold release on dialog close.
