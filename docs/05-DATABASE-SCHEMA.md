# 05 — Database Schema (draft for validation)

InnoDB, `utf8mb4_unicode_ci`. All tables have `id BIGINT UNSIGNED PK` (unless stated), `created_at`, `updated_at`. Money = `INT UNSIGNED` whole taka. FK = foreign key with `ON DELETE RESTRICT` (nothing important is ever hard-deleted).

## 1. People and access

**users** — `name`, `login` (mobile or email) UNIQUE, `password`, `role` ENUM(owner, staff, pos_operator), `is_active`, `pin_hash` NULL (Owner only), `pin_failed_count`, `pin_locked_until` NULL, `last_login_at`.

**permissions** — `key` UNIQUE (e.g. `prices.edit`, `reports.finance`, `expenses.create`).
**role_permissions** — `role`, `permission_id`; UNIQUE(role, permission_id). Defaults seeded from 06-PERMISSIONS.
**user_permissions** — per-user extra grants/denials: `user_id`, `permission_id`, `allow` BOOL; UNIQUE(user_id, permission_id).

**customers** — `turf_id` FK, `name`, `mobile` CHAR(11); UNIQUE(turf_id, mobile); `notes` NULL.

## 2. Turf, slots, prices

**turfs** — `name`, `code`, `timezone` ('Asia/Dhaka'), `is_active`.

**slot_definitions** — `turf_id`, `slot_no` 1–16, `start_time`, `end_time`, `crosses_midnight` BOOL; UNIQUE(turf_id, slot_no).

**offers** (R80) — `turf_id`, `name`, `starts_on`, `ends_on`, `all_slots` BOOL, `amount` INT UNSIGNED (all slots), `is_active`, `removed_at` NULL (never deleted), `created_by`. **offer_slots** — `offer_id`, `slot_no`, `amount` (when not all slots), UNIQUE(offer_id, slot_no). `online_checkouts` also keeps `offer_amount`, `offer_name`.

**slot_prices** — `turf_id`, `day_type` ENUM(weekday, weekend), `slot_no`, `price` INT UNSIGNED, `effective_from` DATETIME, `created_by` FK users. Current price = latest `effective_from <= now`. Rows never edited — a change inserts a new row (built-in price history) + audit log.
Index (turf_id, day_type, slot_no, effective_from).

## 3. Holds and bookings

**slot_occupancies** — PK(`turf_id`, `slot_date`, `slot_no`), `kind` ENUM(hold, booking, block, reserved), `slot_hold_id` NULL, `booking_id` NULL, `maintenance_slot_id` NULL, `expires_at` NULL (holds only).

**slot_reservations** (R48) — `id`, `turf_id`, `slot_date`, `slot_no`, `customer_name`, `customer_mobile`, `note` NULL, `status` ENUM(active, released, converted, expired), `request_key` UNIQUE, `reserved_by`, `reserved_at`, `released_by` NULL, `released_at` NULL, `booking_id` NULL. While `active`, its slot has a `slot_occupancies` row of kind `reserved` (no expiry time).
➜ The single source of truth for "is this slot taken". See 04-TRD §4.

**slot_holds** — `turf_id`, `slot_date`, `slot_no`, `user_id` UNIQUE, `expires_at`, `token` CHAR(36).

**bookings**
| Column | Notes |
|---|---|
| `turf_id`, `customer_id` | FK |
| `code` | `KT-2612086` = 8 Dec 2026, slot 6 (R62); `KT-2612086-1` for a re-booking after a void; old bookings keep `KT-000123`; UNIQUE |
| `verify_token` | CHAR(32) random, UNIQUE |
| `request_key` | CHAR(36) UNIQUE (idempotency) |
| `slot_date`, `slot_no` | Index (turf_id, slot_date, slot_no) — not unique (voided bookings stay) |
| `starts_at`, `ends_at` | DATETIME, computed at creation |
| `customer_name_snapshot`, `customer_mobile_snapshot` | as printed on receipt |
| `day_type`, `base_price` | snapshot |
| `discount_type` ENUM(none, fixed, percent), `discount_value`, `discount_amount` | snapshot |
| `offer_amount`, `offer_name` (R80) | the offer taken off the list price (`base_price`) before any staff discount; `total = base_price - offer_amount - discount_amount` |
| `total` | > 0 (CHECK) |
| `paid_total`, `refunded_total` | cached, recomputed in transactions |
| `status` | ENUM(confirmed, voided) |
| `entry_authorized_at`, `entry_authorized_by` | NULL until entry |
| `created_by` | FK users |
| `receipt_print_count` | INT |

CHECKs (MySQL 8.0.16+/MariaDB 10.2+): `total > 0`, `paid_total - refunded_total BETWEEN 0 AND total`.

**booking_status_history** — `booking_id`, `from_status`, `to_status`, `reason` NULL, `user_id`, `created_at`.

**booking_payments** — `booking_id`, `amount` > 0, `method` ENUM(cash, bkash, nagad, card, bank_other), `reference` NULL, `kind` ENUM(advance, additional), `received_by`, `received_at`, `request_key` UNIQUE. Index (received_at), (method, received_at).

**booking_voids** — `booking_id` UNIQUE, `reason`, `initiated_by` (Staff or Owner), `pin_verified_at`, `created_at`.

**refunds** — `source_type` ENUM(booking) (retail refunds are not in release 1, O13), `source_id` **UNIQUE per source** (at most one refund per booking, created inside the void transaction), `amount` > 0 and ≤ the booking's paid total, `method`, `reference` NULL (required for non-cash), `reason`, `processed_by`, `refunded_at`, `request_key` UNIQUE. Money kept from a voided booking = paid − refund (derived, not stored).

## 4. Maintenance

**maintenance_blocks** — `turf_id`, `slot_date`, `reason`, `created_by`. UNIQUE(turf_id, slot_date) for an active block (soft: `released_at` NULL).
**maintenance_slots** — `maintenance_block_id`, `slot_no`, `state` ENUM(blocked, conflict, released), `conflict_booking_id` NULL, `released_by` NULL, `released_at` NULL; UNIQUE(block_id, slot_no).

## 5. SMS

**sms_outbox** — `event_key` UNIQUE (`booking.confirmed:{id}` or `booking.fully_paid:{id}`), `booking_id`, `to_mobile`, `body`, `status` ENUM(pending, sending, sent, retry, failed), `attempts`, `next_attempt_at`, `locked_until` NULL, `provider`, `provider_message_id` NULL, `last_error` NULL, `sent_at` NULL.

## 6. Retail

**product_categories** — `turf_id`, `name`; UNIQUE(turf_id, name).
**products** — `turf_id`, `category_id`, `sku` UNIQUE per turf, `name`, `price` INT UNSIGNED, `stock_qty` INT UNSIGNED, `is_active`.
**stock_movements** — `product_id`, `change` INT (signed), `balance_after` INT UNSIGNED, `reason` ENUM(sale, adjustment, restock, void_sale), `reference_type`/`reference_id` NULL, `note` NULL, `user_id`, `created_at`.
**retail_sales** — `turf_id`, `code` UNIQUE (`RS-000045`), `request_key` UNIQUE, `subtotal`, `total`, `status` ENUM(completed, voided), `sold_by`, `sold_at`.
**retail_sale_items** — `retail_sale_id`, `product_id`, `name_snapshot`, `sku_snapshot`, `unit_price`, `qty` > 0, `line_total`.
**retail_payments** — `retail_sale_id`, `amount`, `method`, `reference` NULL, `received_at`.

## 7. Expenses and cash

**expense_categories** — `turf_id`, `name` UNIQUE per turf.
**expenses** — `turf_id`, `category_id`, `description`, `amount` > 0, `method`, `spent_at`, `reference` NULL, `entered_by`, `voided_at` NULL, `voided_by` NULL.
**cash_openings** — `turf_id`, `cash_date` UNIQUE per turf, `amount` INT UNSIGNED, `set_by`, `set_at` (override of a day's starting cash; without a row the starting cash is the last counted cash of an earlier date). There are **no cash sessions** (R23).
**cash_movements** — `turf_id`, `cash_date`, `type` ENUM(removed, added), `amount` > 0, `reason`, `user_id`, `created_at` (owner withdrawals, bank deposits, float top-ups).
**cash_reconciliations** — `turf_id`, `cash_date` (many rows per date, newest = current), `expected_cash` (**signed**, R33), `counted_cash`, `denominations` JSON (note value → quantity), `others` INT, `difference` INT (signed), `verdict` ENUM(match, tolerance, mismatch), `direction` ENUM(none, short, over), `breakdown` JSON (opening, inflows, expenses, refunds, removed), `note` NULL, `performed_by`, `performed_at`.
**daily_reports** — `turf_id`, `report_date` UNIQUE per turf (one row per date, **overwritten each time the report is generated**), `snapshot` JSON (the full report as generated), `generated_by`, `generated_at`, `times_generated` INT (R23).

## 8. Operations

**streaming_settings** — `turf_id` UNIQUE, `camera_live` BOOL, `public_live_enabled` BOOL, `watch_grace_minutes` (default 10), `updated_by`.
Streaming tables `stream_devices`, `stream_device_commands`, `youtube_connections`, `stream_broadcasts`, `watch_credentials`, `watch_logins` → see 12-STREAMING §7.
**news_posts** — `turf_id`, `title` (≤ 100), `body` (≤ 2000), `image_url` NULL (https only, ≤ 300), `is_published` BOOL, `published_at`, `created_by`, `updated_by`. Never hard-deleted (hide with `is_published = false`); changes audited (R24).
**scoreboard_sessions** — `turf_id`, `team_a`, `team_b`, `score_a`, `score_b`, `timer_status` ENUM(stopped, running, paused), `timer_started_at` NULL, `elapsed_seconds` INT, `display_token` CHAR(32) UNIQUE, `updated_by`, `is_current`.

## 9. System

**audit_logs** — `user_id` NULL, `action` (e.g. `booking.void`), `subject_type`, `subject_id`, `before` JSON NULL, `after` JSON NULL, `ip`, `user_agent`, `created_at`. Index (subject_type, subject_id), (user_id, created_at), (action, created_at). Append-only.
**system_settings** — `turf_id` NULL, `key`, `value` JSON; UNIQUE(turf_id, key). E.g. `staff_advance_days=60`, `hold_minutes=5`, `receipt_footer`, `contact_phone` (shown on the public site, R25).
Plus Laravel defaults: `sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens`.

## 10. Derived values (never stored as truth)
- `due = total − (paid_total − refunded_total)` for confirmed bookings; 0 for voided.
- Report figures always summed from payment/refund/expense rows, never from cached totals.
