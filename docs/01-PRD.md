# 01 — Product Requirements Document

## 1. Product

Khulna Turf is a staff-operated management system for a commercial football turf in Khulna, Bangladesh. It covers bookings, payments, retail, expenses, cash, reports, maintenance, scoreboard and a public YouTube Live page.

Release 1 serves **one turf**; every table carries `turf_id` so more turfs can be added later.

## 2. Users

| Role | Who | Main jobs |
|---|---|---|
| Owner | Business owner | Everything: settings, prices, staff, maintenance, streaming, voids, all reports |
| Staff | Front-desk staff | Bookings, payments, entry, retail, expenses, scoreboard, permitted reports |
| POS Operator | Shop counter (optional) | Retail checkout and retail receipts only |
| Public | Customers / viewers | Look at slot availability (status and price), read turf news, watch the live stream when the Owner allows it, view booking verification status (limited) |

Customers never book online. They phone or walk in; Staff or Owner books for them.

## 3. Locked business rules

### 3.1 Schedule
- Open 24 hours. 16 fixed slots of 90 minutes covering the regular day: slot 1 = 00:00–01:30 … slot 5 = 06:00–07:30 … slot 16 = 22:30–24:00. Every slot belongs to its own calendar date; there is no 06:00 day boundary (R20).
- Timezone Asia/Dhaka (UTC+6, no DST).

### 3.2 Holds
- Selecting an available slot creates an exclusive **5-minute hold** recorded against the user.
- One active hold per user. Others see the slot as **On Hold**.
- Expiry is decided by server time, never by the browser timer.
- Confirming with a positive payment before expiry turns the hold into a booking.

### 3.3 Booking
- Required: customer name, valid BD mobile `01[3-9]XXXXXXXX`, date, slot, price snapshot, discount (optional), **payment > ৳0**, payment method, staff identity.
- Final total after discount **must be > ৳0**. Payment must be ≤ total.
- Staff may book up to 2 months ahead; Owner has no limit.
- Confirmation is one server-side database transaction.
- A confirmed booking never disappears because of an unpaid balance.

### 3.4 Pricing and discount
- Weekday = Sunday–Thursday, Weekend = Friday–Saturday (by the booking's calendar date; a Friday 00:00 slot is a weekend slot).
- Owner sets price per day-type per slot from Settings. Every change audited with old/new values.
- Discount: fixed ৳ or percentage. Total stays > 0.
- Booking stores a permanent snapshot: base price, discount type/value/amount, total.

### 3.5 Payments
- Methods: Cash, bKash, Nagad, Card, Bank/Other. Reference required for non-cash methods.
- Supports advance, additional payments, full payment, refunds, history.
- No negative amounts, no negative due, no overpayment.
- `paid = Σ payments − Σ refunds`, `due = total − paid` (voided bookings: due = 0).

### 3.6 Entry
- Entry authorized only when the booking is **fully paid**, not voided, and Staff presses **Authorize Entry**. A valid QR alone never authorizes entry.

### 3.7 SMS (updated 2026-11-29 — see 12-STREAMING §5)
- Maximum **two** SMS per booking, English, sent after the transaction commits:
  1. **Confirmation** — code, date, slot time, paid, due (plus watch login if already fully paid).
  2. **Fully paid** — sent once, the first time due reaches 0 after confirmation; contains watch login.
- No QR, no reminder, cancellation or other SMS.
- Outbox with unique event keys `booking.confirmed:{id}` and `booking.fully_paid:{id}`; retries never create a second successful send.

### 3.8 Receipt and QR
- 80 mm printable receipt with turf name, booking code, customer name/mobile, date, slot, price, discount, total, paid, due, method, QR.
- QR → `/v/{random token}`. Public view shows booking code, date, slot and status only (no name, mobile or amounts). Logged-in staff see full details and the entry action.
- The receipt shown to the customer and the shared image **do include name and mobile** (R30). Only the public QR page hides them.
- Staff and Owner have a **Verify QR** option in the app: camera scan or type the code; it shows full details and the Authorize Entry button (R30).
- Reprint never sends SMS or records payment.

### 3.9 Maintenance
- Owner only. Owner picks a day → each free slot of that day is locked individually.
- Slots with existing bookings are **not** overridden; they are listed as conflicts for manual resolution.
- Owner can release any locked slot. All block/release actions audited.

### 3.10 Void and refund
- Void requires the **void PIN** (a separate 6-digit PIN, not the login password) for both Staff and Owner. Records booking, reason, who voided, time. Frees the slot.
- **The refund is decided once, during the void.** Staff or Owner ticks "refund" and enters any amount from ৳1 up to the amount paid; full or partial is the business's own call (for example by how early the customer cancels) and the system applies no policy. No instalments, no later and no standalone refund. If not ticked, the paid money is kept. Method is required, and a reference for non-cash. The void PIN covers the refund; no other PIN. (Owner decision R18.)
- Refunds are manual accounting records. Nothing is ever hard-deleted.

### 3.11 Retail POS
- Catalog with categories, SKU, price, stock. Cart, quantity, checkout, one payment method, retail receipt, sales history.
- Stock never negative, failed checkout never deducts, double submit never creates two sales.
- Every stock change is a stock movement with user and reason.

### 3.12 Finance
Reports MUST keep these separate: booking sales value, booking collections, booking outstanding, retail sales, retail collections, refunds, expenses, physical cash, digital totals (per method). A refund is **not** an expense: the refunds figure is separate and is not included in the expenses figure. Money kept from a voided booking (paid − refunded) is reported as its own figure, so every collected taka is explained.

A partially paid booking adds its full total to booking sales (on its date) and only paid money to collections (on the payment date). Later balance payments add to collections only.

### 3.13 Cash reconciliation
`Expected = Opening + Cash inflows − Cash expenses − Cash refunds − Cash removed`
`Difference = Counted − Expected`. Only method = Cash counts. Who and when recorded; history kept.

### 3.14 Expenses
Category, description, amount, method, date/time, entered by, optional reference. Feed reports and cash.

### 3.15 Scoreboard
Team names, scores, timer (start, pause, resume, reset), fullscreen TV view. Owner and Staff operate. Not overlaid on stream.

### 3.16 Streaming (replaced 2026-11-29 — full detail in 12-STREAMING)
- A Turf Stream Box sends the EZVIZ camera feed (RTSP) to YouTube Live. Owner starts/stops it from the system.
- The system creates a separate Unlisted YouTube broadcast per booked slot and makes it Private when the slot ends.
- Fully paid bookings get a Watch ID + password, valid from slot start −10 min to slot end +10 min.
- Public `/live` page only when Owner ticks **Public Live**.
- The site makes no promise that the YouTube link cannot be copied during a slot.

### 3.17 Public site (Owner decision R24, 2026-11-30)
- A public site needs no login and has three navigation tabs: **Slots**, **News** and **Live**.
- **Slots:** pick a date from today up to **60 days ahead** (the same window as Staff). Each of the 16 slots shows only its time, **status** and **list price**. Status: Available, In progress (a held slot: somebody is paying right now, R77), Booked, Unavailable (maintenance), Ended. The public NEVER sees customer names, mobiles, booking codes or any customer's payment amounts. Customers still book by phone or in person (no online booking, §4).
- **News / stories:** the Owner writes posts (title up to 100 characters, story up to 2000, optional https image link), edits them, and can hide or show them again. Posts are never deleted. The public sees published posts only, newest first. Only the Owner can write.
- **Live:** the public sees the video only when the stream is running AND the Owner ticked Public Live (§3.16). Otherwise it says "Not live right now" and the stream link is never sent to the public.
- **Look and contact (R25):** a football-field, night-match design with the Khulna Turf logo; slots grouped by time of day with ended slots folded away; a "Call to book" button that shows the phone number the Owner entered (none set: "Call or visit the turf"). Motion is decorative and switched off for visitors who prefer reduced motion.

## 4. Out of scope for release 1
Online customer booking, payment gateway, automatic refunds, reminder/cancellation SMS, fully hidden (non-YouTube) video, retail returns, split retail payments, multi-turf UI, Bangla UI, scoreboard overlay on stream.

## 5. Success criteria
- Two staff on different phones can never both book the same slot.
- Every taka in reports can be traced to a booking payment, sale, refund or expense row.
- A booking screen on a phone loads in < 2 s on 4G and needs ≤ 4 taps from calendar to confirmed.
