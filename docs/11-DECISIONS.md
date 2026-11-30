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
| R18 | Void PIN and refunds (Owner decision, 2026-11-30; **locked**) | **1. Void:** needs a reason + the **void PIN** (a separate 6-digit PIN, not the login password) for **both Staff and Owner**. Void has **no refund option** and changes no money records by itself; the slot is freed and the booking stays as Voided. **2. Refund:** recorded afterwards as a **regular expense** with category **Refund**, linked to a **voided** booking (only voided bookings with money left can be chosen). **No PIN** for Staff or Owner. Amount is whole taka, ≤ paid − already refunded (split refunds allowed); non-cash methods need a reference. Nothing is edited or deleted. **3. Reports:** refund expenses reduce expected cash when the method is Cash, and are shown as the separate "Refunds" figure; they are **not** added to the Expenses total (a voided booking's value is already removed from booking sales, O8, so counting it again would double-deduct). **4. Production:** no separate `refunds` table in release 1; a refund is an `expenses` row (category Refund, `booking_id`). A voided booking whose money is not refunded simply keeps it. Supersedes O7 and the older PIN-for-refund text in 01-PRD §3.10, 02-APP-FLOW F5/F6, 06-PERMISSIONS, 07-API, 08-TESTING and CLAUDE.md (all updated). |
| R16 | Booked colour | **Booked = orange** (`#c2570c`) in the demo. 03-UI-UX §3 still says blue; update when the production UI is built. |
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
| O23 | PIN rules for the other items marked 🔑 in 06-PERMISSIONS (void expense, retail refund). R18 removed the PIN only for booking refunds. | Unchanged until answered: void expense and retail refund still need the void PIN. Please confirm or change. |
