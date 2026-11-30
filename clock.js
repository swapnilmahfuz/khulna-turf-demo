// Date helpers for the demo (Owner decision R20: the business day is the regular calendar day, 00:00–24:00 Asia/Dhaka).
// Timezone is Asia/Dhaka (UTC+6, no DST). A date "YYYY-MM-DD" runs from 00:00 to 24:00 Dhaka time.
// Slot 1 (index 0) = 00:00–01:30 … slot 16 (index 15) = 22:30–24:00. 06:00 is NOT a day boundary.
const MIN = 60000;
const HOUR = 60 * MIN;
const DAY = 24 * HOUR;
const DHAKA_OFFSET = 6 * HOUR;
export const SLOT_MINUTES = 90;
export const STAFF_MAX_DAYS_AHEAD = 60; // Owner decision R14 (2026-11-29): 60 days

const dayStartMs = (date) => Date.parse(date + 'T00:00:00+06:00'); // Dhaka midnight

/** Today's date (YYYY-MM-DD) in Asia/Dhaka for a timestamp. */
export function calendarDate(now = Date.now()) {
  return new Date(now + DHAKA_OFFSET).toISOString().slice(0, 10);
}

/** Start of slot `id` (0–15) on a date, in epoch ms. */
export const slotStartMs = (date, id) => dayStartMs(date) + id * SLOT_MINUTES * MIN;
/** End of slot `id` (0–15) on a date, in epoch ms. */
export const slotEndMs = (date, id) => slotStartMs(date, id) + SLOT_MINUTES * MIN;
/** A slot that has already ended cannot be held or booked (docs O5). */
export const isEnded = (date, id, now = Date.now()) => slotEndMs(date, id) <= now;

/** Add whole days to a YYYY-MM-DD date string. */
export const addDays = (date, n) => new Date(Date.parse(date + 'T00:00:00Z') + n * DAY).toISOString().slice(0, 10);

/** Last date Staff may book: today + 60 days. */
export function maxStaffDate(today) {
  return addDays(today, STAFF_MAX_DAYS_AHEAD);
}

/** Owner has no limit. Anything that is not exactly "Owner" is treated as Staff. */
export function withinBookingLimit(role, date, now = Date.now()) {
  return role === 'Owner' || date <= maxStaffDate(calendarDate(now));
}

/** Throws a friendly error if this role may not hold/book this slot right now. */
export function assertCanBook(role, date, id, now = Date.now()) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || Number.isNaN(dayStartMs(date))) throw Error('Choose a valid date.');
  if (isEnded(date, id, now)) throw Error('This slot has already ended.');
  if (!withinBookingLimit(role, date, now)) throw Error('Staff can book up to 60 days ahead. Ask the Owner for later dates.');
}
