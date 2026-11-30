// Operational-date helpers for the demo (docs/01-PRD §3.1, docs/04-TRD §3).
// Timezone is Asia/Dhaka (UTC+6, no DST). The business day starts 06:00 Dhaka
// and ends 06:00 the next calendar day. 06:00 Dhaka == 00:00 UTC, so an
// operational day "YYYY-MM-DD" runs from YYYY-MM-DDT00:00Z for 24 hours.
const MIN = 60000;
const HOUR = 60 * MIN;
const DAY = 24 * HOUR;
const DHAKA_OFFSET = 6 * HOUR;
const OPERATIONAL_START = 6 * HOUR; // business day starts 06:00 local
export const SLOT_MINUTES = 90;
export const STAFF_MAX_DAYS_AHEAD = 60; // Owner decision R14 (2026-11-29): 60 days

const dayStartMs = (date) => Date.parse(date + 'T00:00:00Z');

/** Operational date (YYYY-MM-DD) for a timestamp: Dhaka wall clock minus 6 hours. */
export function operationalDate(now = Date.now()) {
  return new Date(now + DHAKA_OFFSET - OPERATIONAL_START).toISOString().slice(0, 10);
}

/**
 * Regular calendar date in Asia/Dhaka (00:00–24:00). Used ONLY for the dashboard's "Today's collection" (Owner decision R19);
 * slots, bookings and cash sessions keep using the operational date above.
 */
export function calendarDate(now = Date.now()) {
  return new Date(now + DHAKA_OFFSET).toISOString().slice(0, 10);
}

/** Start of slot `id` (0–15) on an operational date, in epoch ms. */
export const slotStartMs = (date, id) => dayStartMs(date) + id * SLOT_MINUTES * MIN;
/** End of slot `id` (0–15) on an operational date, in epoch ms. */
export const slotEndMs = (date, id) => slotStartMs(date, id) + SLOT_MINUTES * MIN;
/** A slot that has already ended cannot be held or booked (docs O5). */
export const isEnded = (date, id, now = Date.now()) => slotEndMs(date, id) <= now;

/** Last operational date Staff may book: today + 60 days. */
export function maxStaffDate(today) {
  return new Date(dayStartMs(today) + STAFF_MAX_DAYS_AHEAD * DAY).toISOString().slice(0, 10);
}

/** Owner has no limit. Anything that is not exactly "Owner" is treated as Staff. */
export function withinBookingLimit(role, date, now = Date.now()) {
  return role === 'Owner' || date <= maxStaffDate(operationalDate(now));
}

/** Throws a friendly error if this role may not hold/book this slot right now. */
export function assertCanBook(role, date, id, now = Date.now()) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || Number.isNaN(dayStartMs(date))) throw Error('Choose a valid date.');
  if (isEnded(date, id, now)) throw Error('This slot has already ended.');
  if (!withinBookingLimit(role, date, now)) throw Error('Staff can book up to 60 days ahead. Ask the Owner for later dates.');
}
