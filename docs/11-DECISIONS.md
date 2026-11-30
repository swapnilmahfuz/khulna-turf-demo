# Decisions Log

## Resolved by Owner (2026-11-29)

| ID | Topic | Decision |
|---|---|---|
| R1 | Hosting PHP | PHP 8.2 or newer is available on cPanel. **Exact version still to confirm — see O1.** |
| R2 | Pricing | Owner can change every price from Settings: weekday rate, weekend rate, and per-slot premiums. Whether the evening premium also applies on weekends is a price setting, not a code rule. |
| R3 | Discount | Staff may give any discount (fixed ৳ or %), but the **final booking total must be greater than ৳0**. |
| R4 | Maintenance | Owner selects a whole day; this locks all 16 slots individually. Owner can then release (free) any individual slots. |
| R5 | SMS language | English. |
| R6 | UI language | English. |
| R8 | Hosting (reference host checked 2026-11-29, same type to be bought) | MultiPHP offers PHP 8.3 and 8.4; **use PHP 8.4 + Laravel 13**. MariaDB 11.4. Cron Jobs available. LiteSpeed web server. Extensions all present except imagick (not needed). |
| R9 | SSH | Host provides Terminal/SSH → deploy with releases folder + `php artisan migrate` over SSH (zip upload kept as backup method). |
| R10 | Live streaming | System starts the camera live (EZVIZ RTSP → Turf Stream Box → YouTube). Client agrees to an always-on box at the turf. |
| R11 | Booked-customer viewing | Watch ID + password issued **only after full payment**; access limited to own slot; expires after slot. YouTube link leakage accepted. |
| R12 | SMS | Second SMS allowed: one "fully paid" SMS carrying watch login. Max 2 SMS per booking. |
| R13 | Public live | Public `/live` page only when Owner ticks Public Live. |
| R14 | Staff advance-booking limit (answers O4) | Staff may book up to **60 days** ahead, counted from today, Asia/Dhaka calendar date (inclusive). Owner has no limit. Applied in the demo in Phase 2; production must use the same rule (`staff_advance_days=60`, replacing the `staff_advance_months=2` example in 05-DATABASE-SCHEMA). |
| R15 | Void in the demo (Owner request, 2026-11-30) | Staff and Owner can void a booking with a reason + a **separate void PIN** (matches PRD §3.10 / TRD §6: the PIN is separate from the login password). The booking stays in the register as Voided and its slot becomes free. In the demo the Owner can change the void PIN (current PIN required; Staff cannot). It starts as `123456` until changed and is stored as plain text in the browser (demo only). Production stores a hashed PIN. No reprint counter is shown. |
| R17 | Simple retail POS in the demo (Owner request, 2026-11-30) | Owner can add products (name, optional category, whole-taka price, stock) and edit price/stock; Staff can sell but not add products (matches 06-PERMISSIONS). Fixed-taka order discount; the final total must stay above ৳0. Each sale gets a receipt (print, share image, download) that can be reopened from Reports. Percentage discount, product delete/hide and retail refunds are not in the demo. |
| R18 | Void PIN and refund (Owner decision, 2026-11-30; **locked**) | **1. Void** needs a reason + the **void PIN** (a separate 6-digit PIN, not the login password) for **both Staff and Owner**. The Owner sets/changes the PIN; Staff cannot. **2. Refund is decided once, inside the void:** tick "refund" and enter any amount from ৳1 up to the amount paid. Full or partial is the business's own call (for example a small refund if cancelled 24 h before, none just before the game, any amount for a special case) and the system applies **no refund policy**. Method is required; a reference for non-cash. **No instalments, no later refund, no standalone refund, no Expenses entry.** Not ticked = the paid money is kept. The void PIN covers the refund; no other PIN. **3. Accounting:** void removes the booking's value from booking sales (O8). A refund is **not an expense**: reports show a separate Refunds figure and a separate "kept from voided bookings" figure (paid − refunded), so collected = refunded + kept. Kept money counts as income in the demo's net figure. A Cash refund lowers expected cash. **4. Production:** `refunds` table with one row per booking at most, created in the void transaction (05-DATABASE-SCHEMA). Supersedes O7 and the earlier PIN-for-refund text (01-PRD §3.10, 02-APP-FLOW F5/F6, 06-PERMISSIONS, 07-API, 08-TESTING, CLAUDE.md all updated). |
| R16 | Booked colour | **Booked = orange** (`#c2570c`) in the demo. 03-UI-UX §3 still says blue; update when the production UI is built. |
| R19 | Dashboard order (Owner request, 2026-11-30) | The first dashboard card is **Today's collection** = money actually received today (booking payments + shop sales − refunds given that day, PRD §3.12). Sales value (booked price + shop sales) is a separate card, labelled so it is not mistaken for money received. Applies to the production dashboard (03-UI-UX screen 1) too. "Today" is the regular day (R20). |
| R20 | The day is the regular calendar day (Owner decision, 2026-11-30; **locked; supersedes the 06:00–06:00 operational date**) | A day is **00:00–24:00 Asia/Dhaka** everywhere: slots, bookings, "today", date picker, dashboard, sales value, collections, reports, cash sessions, the Staff 60-day limit, ended slots and weekday/weekend pricing. **06:00 is not a boundary**; it was only where the old slot list started. The 16 slots are renumbered in time order: **slot 1 = 00:00–01:30 … slot 5 = 06:00–07:30 … slot 16 = 22:30–24:00, all on their own date**. A Friday 00:00 slot is a weekend slot (this also settles O3). The default evening premium (+৳400) is slots 13–16 (18:00–24:00). The service is now `BusinessClock` (was `OperationalClock`); the DB column is `slot_date`. The demo migrates data saved under the old rule once (old slot 0–11 → 4–15 on the same date; old slot 12–15 → 0–3 on the next date). |
| R21 | Daily cash check and daily report (Owner request, 2026-11-30) | A **Daily cash** screen (demo tab) lets Staff or Owner count the drawer for a calendar day (R20) and see any mismatch. **Expected cash = starting cash + cash in − cash expenses − cash refunds − cash taken out + cash added** (PRD §3.13; only method Cash counts, bKash/Nagad/Card are listed separately as "not in the drawer"). **Starting cash** = the last counted cash before that day; only the Owner can override it. **Manual adjustments** (cash taken out for savings / Owner transfer / bank deposit, or added) are **Owner only**, need a reason, and are append-only (corrected with an opposite entry); this follows the `cash.move` rule in 06-PERMISSIONS. **Counting** is by note (৳1000, 500, 200, 100, 50, 20, 10, 5 × quantity) plus Others (coins/loose cash), whole taka only. **Difference = counted − expected**: 0 = Match, below 0 = Short, above 0 = Over (Short and Over are both a mismatch; no tolerance). Staff and Owner can both save a count; every save is kept with who and when, the newest is the current one. Future dates are refused. **Generate daily report** shows, for the chosen day, the PRD §3.12 figures kept separate (booking sales value, booking collections, outstanding, retail sales and collections, refunds, expenses, digital totals per method), the cash drawer breakdown and the latest saved check; it can be printed, shared as an image or downloaded. It notes when figures changed after the last count. The old all-time "Cash reconciliation" panel on the Expenses tab was removed. |
| R7 | Repository layout | Proposed: Laravel app in `production/` directory on `main` via PRs; demo stays at root. **Confirm in PR approval.** |

## Open — need Owner answer (defaults used until answered)

| ID | Question | DEFAULT used in this spec |
|---|---|---|
| O5 | Can a slot be booked after it has started (walk-in)? | Yes, until the slot's end time. Past slots cannot be held. |
| O6 | Can Staff edit prices? (Original spec says "Owner and Staff"; Owner answer mentioned Owner.) | Owner only; Owner can grant Staff the `prices.edit` permission. |
| O8 | Voided booking in reports | Removed from booking sales value; any money kept/refunded shows in collections/refunds. |
| O9 | Reschedule / customer cancellation | Not in release 1. Cancellation = Void (void PIN). Reschedule = void + new booking. |
| O10 | SMS permanent failure | Retry up to 5 times over ~30 min; then "Failed" shown to Owner, who may press "Retry same SMS" (same event, never a second successful send). |
| O11 | Cash session period | One cash session per calendar day (R20); opening cash = last counted cash of previous session (Owner may override, audited). |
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
