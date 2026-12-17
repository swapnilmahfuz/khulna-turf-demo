# 08 — Testing Strategy

## Layers

| Layer | Tool | Runs where | Proves |
|---|---|---|---|
| Demo unit | `node --test` | CI (existing) | Demo logic only — **not** production guarantees |
| Demo browser | Playwright `e2e/smoke.mjs` | CI (to add in Phase 2) | Demo UI flows |
| Production unit | PHPUnit / Pest | CI | BusinessClock, pricing, discount, totals, cash formula |
| Production feature | Laravel HTTP tests on **real MySQL** (CI service container) | CI | Routes, permissions, validation, transactions |
| Concurrency | Parallel PHP processes against MySQL | CI | Locks and unique keys really work |
| Browser | Playwright against Laravel (`php artisan serve`) | CI | Mobile/desktop layouts, critical flows |
| Manual | Real phones + 80 mm printer | Phase 7–8 | Printing, camera QR, 4G speed |

SQLite is **not** used for concurrency tests — it does not behave like InnoDB locking.

## Required test cases (from blueprint Part H)

| Area | Test |
|---|---|
| Schedule | All 16 slot start/end (slot 1 = 00:00–01:30, slot 16 = 22:30–24:00, all on the same date); `today()` at 23:59 vs 00:00; 06:00 is not a boundary |
| Pricing | Weekday/weekend by calendar date; Thursday 22:30 slot = weekday, Friday 00:00 slot = weekend; price change after booking doesn't change snapshot |
| Discount | Fixed and %; total must stay > 0 (100 % rejected; ৳1 total allowed) |
| Holds | Two users hold same slot concurrently → exactly one succeeds; same user second hold releases first; expiry at 5:00 by server time; expired hold is takeable; past slot can't be held; Staff > 2 months rejected, Owner allowed |
| Booking | Positive payment required (0 rejected); payment > total rejected; duplicate `request_key` → one booking; confirm after expiry rejected; parallel confirms → one booking |
| Payments | Partial → due correct; additional payments; overpayment rejected; duplicate payment key → one row; parallel payments can't exceed total |
| SMS | Max 2 per booking: one `confirmed`, at most one `fully_paid` (none if fully paid at confirmation); retries don't duplicate; `sent` never resent; reprint/partial payment/void send nothing |
| Receipt / QR | Reprint increments counter only; public `/v/{token}` shows no name/mobile/amounts; bad token → 404; rate limit |
| Entry | Blocked while due > 0; allowed when paid; only once; voided booking blocked |
| Void / refund | Void needs the valid void PIN for both roles; PIN lockout after 5; refund only inside the void, once, any amount 1…paid (full or partial), never more than paid, no instalment or later refund; non-cash refund needs a reference; no refund ticked = money kept; refund is not an expense and lowers expected cash only when Cash; void frees slot |
| Maintenance | Day block locks free slots; booked slots become conflicts, not overwritten; single-slot release; Staff forbidden; all audited |
| Retail | Checkout deducts stock; failed checkout deducts nothing; two parallel checkouts for last item → one succeeds; duplicate submit → one sale |
| Finance | Sales vs collections per PRD §3.12 example; no double-count when balance paid later; digital not in cash |
| Cash | Formula with opening, inflows, expenses, refunds, removals and additions; only Cash counts; note × quantity count; Match (0) / Tolerance (±৳1…100) / Mismatch (>±৳100) with Short or Over direction; every save kept with who and when; adjustments and starting-cash override allowed for Staff and Owner, append-only; future dates refused; daily report figures per day and per method; report generated many times a day replaces the previous one and counts up, last report per date kept as a snapshot, other dates separate, outdated detection |
| Roles | Every route × every role matrix test generated from 06-PERMISSIONS |
| Scoreboard | Start/pause/resume/reset elapsed math from timestamps |
| Public site | Public slots return only time/status/price (no name, mobile, code, amounts); held = In progress (R77), maintenance = Unavailable, voided booking frees the slot; date window today … +60 days (day 61 rejected, yesterday rejected); only the Owner can write news; title/story/https-image validation; hidden posts are not public and nothing is deleted; news text is escaped; public live only when running AND allowed, never leaks the URL otherwise; works at 390 px |
| Streaming | See 12-STREAMING §9 (credentials after full payment, window, fully-paid SMS once, per-slot isolation, broadcast end → Private, device token, public toggle) |
| UI | 390×844 and 1440×900: no horizontal scroll, slot grid 2 / 4 columns, touch targets ≥ 44 px |
| Recovery | Refresh mid-booking resumes own hold; retry after network error with same key is safe |

## CI gates
PR cannot merge unless: demo tests + build pass, production tests pass on MySQL 8, no `.env` or secrets in diff.
