# 03 — UI/UX Specification

## 1. Principles
Mobile first (360–430 px). Large touch targets (≥ 44 px). Few taps for routine work. Clear BDT figures (`৳1,800`, tabular numbers). Confirm before destructive actions. Clear success/error toasts. No decorative animation. Keep the demo's visual language (deep green `#153f32` brand, soft status cards, rounded panels).

## 2. Layout
- **Phone:** top bar (turf name, user menu) + bottom tab bar: Dashboard · Calendar · POS · Money · More. "More" holds the rest.
- **Tablet/desktop:** left sidebar (as in demo), content max-width 1280 px.
- **TV (scoreboard):** fullscreen, black background, huge numerals, no navigation.
- **Print:** 80 mm receipt layout (72 mm printable), monospace-friendly, black only.

## 3. Slot status
| Status | Colour | Label |
|---|---|---|
| Available | Green `#31835a` | AVAILABLE |
| On Hold | Yellow `#946d0e` | ON HOLD · by {staff} · 03:12 |
| Booked | Blue `#386dae` | BOOKED · {code} · Due ৳X / PAID |
| Blocked | Red `#b75555` | BLOCKED · Maintenance |
| Past | Grey | ENDED |

Text label always shown (not colour alone). Status text ≥ 12 px. Phone: 2 cards per row; tablet 3; desktop 4. Each card: slot no., time (e.g. `00:00–01:30`, `22:30–24:00`), price, status.

## 4. Screens

| # | Screen | Key elements |
|---|---|---|
| 1 | Dashboard | Today's date; **Today's collection first (money actually received today, 00:00–24:00, R19)**; slots booked/free ("free" = still available now, ended slots are not counted); booking sales vs collected today; due outstanding; retail today; cash expected; next 3 matches (**only matches that have not ended; an ended slot disappears from the dashboard, R29**) |
| 2 | Booking Calendar | Date picker with ‹ › day buttons, "Today" button, slot grid, legend |
| 3 | New Booking | Hold countdown bar, mobile (numeric keypad), name, discount (৳/% toggle), payment, method chips, reference, live Total/Paid/Due, Confirm |
| 4 | Booking Details | Status, customer, snapshot, payment history, actions: Collect, Refund, Entry, Receipt, Void |
| 5 | Payment Collection | Due shown large, amount (default = due), method chips, reference |
| 6 | Booking Receipt | 80 mm preview + Print; reprint counter |
| 7 | QR Verification | Public: code/date/slot/status. Staff/Owner: a **Verify QR** menu option (camera scan or type the code, R30) shows full details + Authorize Entry |
| 8 | Retail POS | Category tabs, product tiles with stock, cart drawer (bottom sheet on phone), method, Complete |
| 9 | Product Inventory | List, add/edit product, stock adjust with reason, movement history |
| 10 | Sales History | Filter by date/method, open receipt |
| 11 | Expenses | List by date, add form, category filter |
| 12 | Cash Reconciliation (Daily cash) | Date picker (default today), starting cash, cash in, cash paid out, manual adjustments (Staff or Owner), expected cash, drawer count by note × quantity + others, difference (green Match / orange Tolerance within ±৳100 / red Mismatch, with Short or Over), save, history of counts, **Generate daily report** (print / share image / download) and **View last report** (the last report generated for that date is kept; no cash sessions) — R21, R23 |
| 13 | Financial Reports | Date range; cards for each of the 9 figures in PRD §3.12; method breakdown; CSV export |
| 14 | Staff Management | Users, role, active toggle, reset password, set Owner PIN |
| 15 | Maintenance Calendar | Month view, day block, per-slot release, conflict list |
| 16 | Scoreboard | Team names, big +/− buttons, timer controls, Open TV view |
| 17 | Live Streaming Control | Connect YouTube, Stream Box online/offline + last heartbeat, Start/Stop Camera Live, Public Live toggle, today's broadcasts list with status/errors |
| 18 | Public Live View | Embedded player or "Not live right now" (only when Public Live on) |
| 18b | Customer Watch Login + Watch Page | Watch ID + password; then player, or "Starts at 18:00" / "Session ended" |
| 19 | Settings | Turf name, prices grid (weekday/weekend × 16 slots), SMS template preview, receipt footer |
| 21 | Public Site (no login, night-match football look, R25) | Logo header, top navigation **Slots · News · Live** (a LIVE badge when the stream is on), date picker today … +60 days, slot cards with time / status / price only, news cards (title, date, image, story), live player or "Not live right now"; works at 360 px — R24 |
| 22 | Public Site manager (Owner) | Open public site, public-live state, **phone number for Call to book**, news list with New post / Edit / Hide / Show |
| 20 | Audit History | Filter by user/action/date, before/after diff |

## 5. Components
Status badge, money display, method chip group, bottom sheet, confirm dialog (typed reason for void), PIN pad (6 digits, masked), toast, empty state, skeleton loader.

## 6. Accessibility
Contrast ≥ 4.5:1 for text, focus rings, labels on all inputs, `aria-live` for countdown and toasts, works at 200 % zoom.
