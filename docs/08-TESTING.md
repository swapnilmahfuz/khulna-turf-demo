# 08 — Testing Strategy

## Layers

| Layer | Tool | Runs where | Proves |
|---|---|---|---|
| Demo unit | `node --test` | CI (existing) | Demo logic only — **not** production guarantees |
| Demo browser | Playwright `e2e/smoke.mjs` | CI (to add in Phase 2) | Demo UI flows |
| Production unit | PHPUnit / Pest | CI | OperationalClock, pricing, discount, totals, cash formula |
| Production feature | Laravel HTTP tests on **real MySQL** (CI service container) | CI | Routes, permissions, validation, transactions |
| Concurrency | Parallel PHP processes against MySQL | CI | Locks and unique keys really work |
| Browser | Playwright against Laravel (`php artisan serve`) | CI | Mobile/desktop layouts, critical flows |
| Manual | Real phones + 80 mm printer | Phase 7–8 | Printing, camera QR, 4G speed |

SQLite is **not** used for concurrency tests — it does not behave like InnoDB locking.

## Required test cases (from blueprint Part H)

| Area | Test |
|---|---|
| Schedule | All 16 slot start/end; slots 13–16 map to previous operational date; `currentOperationalDate` at 05:59 vs 06:00 |
| Pricing | Weekday/weekend by operational date; Thursday slot 13 = weekday; price change after booking doesn't change snapshot |
| Discount | Fixed and %; total must stay > 0 (100 % rejected; ৳1 total allowed) |
| Holds | Two users hold same slot concurrently → exactly one succeeds; same user second hold releases first; expiry at 5:00 by server time; expired hold is takeable; past slot can't be held; Staff > 2 months rejected, Owner allowed |
| Booking | Positive payment required (0 rejected); payment > total rejected; duplicate `request_key` → one booking; confirm after expiry rejected; parallel confirms → one booking |
| Payments | Partial → due correct; additional payments; overpayment rejected; duplicate payment key → one row; parallel payments can't exceed total |
| SMS | Max 2 per booking: one `confirmed`, at most one `fully_paid` (none if fully paid at confirmation); retries don't duplicate; `sent` never resent; reprint/partial payment/void send nothing |
| Receipt / QR | Reprint increments counter only; public `/v/{token}` shows no name/mobile/amounts; bad token → 404; rate limit |
| Entry | Blocked while due > 0; allowed when paid; only once; voided booking blocked |
| Void / refund | Void needs the valid void PIN for both roles; PIN lockout after 5; void has no refund option and changes no money rows; refund = Refund expense on a voided booking only; no PIN for either role; refund ≤ paid − already refunded; non-cash refund needs a reference; refund is excluded from the Expenses total but lowers expected cash when Cash; void frees slot |
| Maintenance | Day block locks free slots; booked slots become conflicts, not overwritten; single-slot release; Staff forbidden; all audited |
| Retail | Checkout deducts stock; failed checkout deducts nothing; two parallel checkouts for last item → one succeeds; duplicate submit → one sale |
| Finance | Sales vs collections per PRD §3.12 example; no double-count when balance paid later; digital not in cash |
| Cash | Formula with opening, inflows, expenses, refunds, removals; history kept; performer recorded |
| Roles | Every route × every role matrix test generated from 06-PERMISSIONS |
| Scoreboard | Start/pause/resume/reset elapsed math from timestamps |
| Streaming | See 12-STREAMING §9 (credentials after full payment, window, fully-paid SMS once, per-slot isolation, broadcast end → Private, device token, public toggle) |
| UI | 390×844 and 1440×900: no horizontal scroll, slot grid 2 / 4 columns, touch targets ≥ 44 px |
| Recovery | Refresh mid-booking resumes own hold; retry after network error with same key is safe |

## CI gates
PR cannot merge unless: demo tests + build pass, production tests pass on MySQL 8, no `.env` or secrets in diff.
