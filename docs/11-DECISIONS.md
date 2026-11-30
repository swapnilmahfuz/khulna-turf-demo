# Decisions Log

## Resolved by Owner (2026-11-29)

| ID | Topic | Decision |
|---|---|---|
| R1 | Hosting PHP | PHP 8.2 or newer is available on cPanel. **Exact version still to confirm — see O1.** |
| R2 | Pricing | Owner can change every price from Settings: weekday rate, weekend rate, and per-slot premiums. Whether the evening premium also applies on weekends is a price setting, not a code rule. |
| R3 | Discount | Staff may give any discount (fixed ৳ or %), but the **final booking total must be greater than ৳0**. |
| R4 | Maintenance | Owner selects a whole operational day; this locks all 16 slots individually. Owner can then release (free) any individual slots. |
| R5 | SMS language | English. |
| R6 | UI language | English. |
| R8 | Hosting (reference host checked 2026-11-29, same type to be bought) | MultiPHP offers PHP 8.3 and 8.4; **use PHP 8.4 + Laravel 13**. MariaDB 11.4. Cron Jobs available. LiteSpeed web server. Extensions all present except imagick (not needed). |
| R9 | SSH | Host provides Terminal/SSH → deploy with releases folder + `php artisan migrate` over SSH (zip upload kept as backup method). |
| R10 | Live streaming | System starts the camera live (EZVIZ RTSP → Turf Stream Box → YouTube). Client agrees to an always-on box at the turf. |
| R11 | Booked-customer viewing | Watch ID + password issued **only after full payment**; access limited to own slot; expires after slot. YouTube link leakage accepted. |
| R12 | SMS | Second SMS allowed: one "fully paid" SMS carrying watch login. Max 2 SMS per booking. |
| R13 | Public live | Public `/live` page only when Owner ticks Public Live. |
| R14 | Staff advance-booking limit (answers O4) | Staff may book up to **60 days** ahead, counted from the current operational date (inclusive). Owner has no limit. Applied in the demo in Phase 2; production must use the same rule (`staff_advance_days=60`, replacing the `staff_advance_months=2` example in 05-DATABASE-SCHEMA). |
| R15 | Void in the demo (Owner request, 2026-11-30) | Staff and Owner can void a booking with a reason + a **separate void PIN** (matches PRD §3.10 / TRD §6: the PIN is separate from the login password). The booking stays in the register as Voided and its slot becomes free. In the demo the Owner can change the void PIN (current PIN required; Staff cannot). It starts as `123456` until changed and is stored as plain text in the browser (demo only). Production stores a hashed PIN. No reprint counter is shown. |
| R17 | Simple retail POS in the demo (Owner request, 2026-11-30) | Owner can add products (name, optional category, whole-taka price, stock) and edit price/stock; Staff can sell but not add products (matches 06-PERMISSIONS). Fixed-taka order discount; the final total must stay above ৳0. Each sale gets a receipt (print, share image, download) that can be reopened from Reports. Percentage discount, product delete/hide and retail refunds are not in the demo. |
| R18 | Void PIN and refund (Owner decision, 2026-11-30; **locked**) | **1. Void** needs a reason + the **void PIN** (a separate 6-digit PIN, not the login password) for **both Staff and Owner**. The Owner sets/changes the PIN; Staff cannot. **2. Refund is decided once, inside the void:** tick "refund" and enter any amount from ৳1 up to the amount paid. Full or partial is the business's own call (for example a small refund if cancelled 24 h before, none just before the game, any amount for a special case) and the system applies **no refund policy**. Method is required; a reference for non-cash. **No instalments, no later refund, no standalone refund, no Expenses entry.** Not ticked = the paid money is kept. The void PIN covers the refund; no other PIN. **3. Accounting:** void removes the booking's value from booking sales (O8). A refund is **not an expense**: reports show a separate Refunds figure and a separate "kept from voided bookings" figure (paid − refunded), so collected = refunded + kept. Kept money counts as income in the demo's net figure. A Cash refund lowers expected cash. **4. Production:** `refunds` table with one row per booking at most, created in the void transaction (05-DATABASE-SCHEMA). Supersedes O7 and the earlier PIN-for-refund text (01-PRD §3.10, 02-APP-FLOW F5/F6, 06-PERMISSIONS, 07-API, 08-TESTING, CLAUDE.md all updated). |
| R16 | Booked colour | **Booked = orange** (`#c2570c`) in the demo. 03-UI-UX §3 still says blue; update when the production UI is built. |
| R19 | Dashboard collection (Owner request, 2026-11-30; **locked**) | The first dashboard card is **Today's collection** = money actually received on the **regular calendar day, 00:00–24:00 Asia/Dhaka** (booking payments + shop sales − refunds given that day, PRD §3.12). **This is the one exception to the 06:00 operational date:** slots, booking dates, "Turf bookings", sales value and cash sessions (O11) still use the operational date. Sales value (booked price + shop sales) is a separate card, labelled so it is not mistaken for money received. Production needs a separate `OperationalClock::calendarDate()` for this card and the same rule on the production dashboard (03-UI-UX screen 1). |
| R7 | Repository layout | Proposed: Laravel app in `production/` directory on `main` via PRs; demo stays at root. **Confirm in PR approval.** |

## Open — need Owner answer (defaults used until answered)

| ID | Question | DEFAULT used in this spec |
|---|---|---|
| O3 | Is a Thursday-night slot 13 (actually Friday 00:00) priced as weekday? | Day type follows the **operational date** → Thursday rate. |
| O5 | Can a slot be booked after it has started (walk-in)? | Yes, until the slot's end time. Past slots cannot be held. |
| O6 | Can Staff edit prices? (Original spec says "Owner and Staff"; Owner answer mentioned Owner.) | Owner only; Owner can grant Staff the `prices.edit` permission. |
| O8 | Voided booking in reports | Removed from booking sales value; any money kept/refunded shows in collections/refunds. |
| O9 | Reschedule / customer cancellation | Not in release 1. Cancellation = Void (void PIN). Reschedule = void + new booking. |
| O10 | SMS permanent failure | Retry up to 5 times over ~30 min; then "Failed" shown to Owner, who may press "Retry same SMS" (same event, never a second successful send). |
| O11 | Cash session period | One cash session per operational day; opening cash = last counted cash of previous session (Owner may override, audited). |
| O12 | POS Operator role at launch | Built but disabled until Owner creates such a user. |
| O13 | Retail returns | Not in release 1 (stock adjustment + manual refund expense only). |
| O14 | Split payment in one retail sale | Not in release 1 — one method per sale. |
| O15 | Scoreboard TV | TV opens a display link and follows phone controls by polling every 2 s. |
| O16 | Thermal printer model | Generic 80 mm ESC/POS via browser print; tested on Owner's printer in Phase 7. |
| O19 | Watch window grace | 10 min before slot start and 10 min after end (Owner setting). |
| O20 | Public live with no booking in the slot | Live still shows on public page. |
| O21 | EZVIZ model + turf upload speed | Must confirm RTSP works on the model; need ≥ 5 Mbps upload. |
| O17 | SMS gateway provider | Not chosen. Provider adapter + "log only" driver until chosen. |
| O18 | Money precision | Whole taka only (no paisa). |
| O22 | Sharing a receipt image (WhatsApp etc.) in production. The demo's image shows customer name and mobile. | Demo only for now. For production, Owner/Staff may share manually; the QR still opens the limited public view (no name, mobile or amounts). Please confirm. |
