# 02 — Application Flow

## F1. Login
1. User opens site → `/login` → mobile/email + password.
2. Rate-limited (5 tries/min per account + IP). Success → Dashboard for Owner/Staff, POS for POS Operator.
3. Session cookie (HttpOnly, Secure, SameSite=Lax), idle timeout 8 h DEFAULT.

## F2. New booking (Staff/Owner)
1. **Calendar** → pick a date (default = today, Asia/Dhaka). Grid polls every 10 s.
2. Tap a green slot → `POST /holds`.
   - Server transaction: release any expired holds on that slot, release this user's previous hold, insert hold (expires = now + 5 min).
   - Fails if slot is booked, blocked, held by someone else, past its end time, or beyond Staff 2-month limit.
3. Booking form opens with server countdown. Enter mobile first → existing customer name auto-fills.
4. Enter discount (fixed/%), payment amount (> 0), method, reference. Live summary: Total, Paid, Due.
5. **Confirm** → `POST /bookings` with hold id + idempotency key.
   - Server transaction (see 04-TRD §4): validate hold is this user's and not expired → recompute price from current settings → validate total > 0 and 0 < payment ≤ total → upsert customer → insert booking (+snapshot), payment, status history, SMS outbox row, audit → convert slot occupancy to booking → delete hold → commit.
   - Same idempotency key re-submitted → returns the same booking (no duplicate).
6. After commit: try sending SMS immediately; cron retries if needed.
7. Receipt screen: Print / Done.
8. Cancel or hold expiry → hold released, slot green again.

## F3. Collect balance
Booking details → **Collect payment** → amount (≤ due), method, reference → `POST /bookings/{id}/payments` (idempotent). Updates paid/due. If due becomes 0 for the first time → issue watch credentials + queue the one `booking.fully_paid` SMS (12-STREAMING §5). Otherwise no SMS.

## F4. Entry authorization
1. Customer shows QR or booking code. Staff scans QR (phone camera opens `/v/{token}`) or searches.
2. Logged-in staff view shows full details, payment state.
3. If due > 0 → "Collect ৳X first" button (F3). If due = 0 → **Authorize Entry** → `POST /bookings/{id}/entry` (once per booking).
4. Public (not logged in) view shows only code, date, slot, "Confirmed / Fully paid / Balance due / Void".

## F5. Void (void PIN) with optional one-time refund
Booking details → **Void** → reason + void PIN (Staff and Owner both) → optionally tick **Refund money to the customer** → amount (1 … paid, full or partial), method, reference (non-cash) → transaction: verify PIN (lockout after 5 wrong) → booking status Voided → void record → refund row if ticked → free slot occupancy → audit. No SMS. Not ticked = the paid money is kept.

## F6. Refund
There is **no standalone refund**. A refund can only be given once, during the void (F5).

## F7. Maintenance day (Owner)
1. Maintenance Calendar → pick a day → reason → **Block day**.
2. Server: for each of 16 slots — free/expired-hold → create block slot; booked or actively held → mark as conflict.
3. Result screen: "14 slots blocked, 2 conflicts" with conflict list (booking code, customer) for manual action.
4. Owner can tap any blocked slot → **Release** (individually) or **Release all**.

## F8. Retail sale
POS → tap products (stock shown) → adjust qty → method (+ reference) → **Complete sale** (idempotency key) → transaction locks product rows, checks stock, deducts, inserts sale/items/payment/movements → receipt → new sale.

## F9. Expense
Expenses → **Add** → category, description, amount, method, date/time (default now), reference → save. Cash expenses count in that day's cash check (F10).

## F10. Daily cash check and report (R21–R23)
Daily cash → pick the day → screen shows starting cash (last counted cash; Staff or Owner may override), cash in (bookings, shop), cash expenses, cash refunds, manual adjustments by Staff or Owner (cash taken out / added, with reason) → **expected cash**. Staff or Owner enters the count by note × quantity + others → **difference** (green Match / orange Tolerance within ±৳100 / red Mismatch) → **Save cash check** (every save kept with who and when). There is **no cash session to open or close**; each date stands on its own and the next day's starting cash is the last counted cash.
**Generate daily report** builds the report for that date from the current figures and saves it as **the** report of that date. It can be generated **many times a day** by Staff or Owner; each run replaces the previous one (the screen says how many times it was generated). **View last report** reopens the saved report exactly as generated (print, share as an image, download). If figures changed after it was generated the screen says so, and Generate again updates it.

## F11. Scoreboard
Scoreboard → team names → +/− scores, Start/Pause/Resume/Reset timer → **Open TV view** (display link). TV polls state every 2 s; timer computed from server timestamps so it never drifts.

## F12. Streaming
See 12-STREAMING. Live Control (Owner) → **Connect YouTube** (once) → **Start Camera Live** (command to Stream Box) → scheduler opens/closes per-slot broadcasts → booked viewers log in at `/watch` → **Public Live** toggle controls `/live`.

## F13. Error recovery
- Refresh during booking form → hold still valid server-side; reopening the slot resumes the user's own hold.
- Network loss on submit → retry with same idempotency key is safe.
- Hold expired on submit → clear message "Your hold expired — select the slot again"; nothing saved.
