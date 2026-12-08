<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The booking (ticket) number with a meaning (R62): KT-<yy><mm><dd><slot>, for the MATCH day and slot.
 * KT-2612086 = 8 December 2026, slot 6. KT-26120816 = the same day, slot 16.
 * If that slot was voided and booked again, the new ticket gets a counter: KT-2612086-1, then KT-2612086-2 ...
 * Bookings made before this rule keep their old numbers (KT-000123); nothing already printed or sent changes.
 * Call it inside the booking transaction, after the slot row is locked: only one booking at a time can own a slot, so the counter cannot clash.
 */
final class BookingCode
{
    public static function base(string $date, int $slot): string
    {
        return 'KT-'.substr($date, 2, 2).substr($date, 5, 2).substr($date, 8, 2).$slot;
    }

    /** The next free number for this day and slot. */
    public static function next(int $turfId, string $date, int $slot): string
    {
        $base = self::base($date, $slot);
        $n = (int) DB::table('bookings')->where('turf_id', $turfId)->where('slot_date', $date)->where('slot_no', $slot)->count();
        do {
            $code = $n === 0 ? $base : $base.'-'.$n;
            $n++;
        } while (DB::table('bookings')->where('code', $code)->exists());   // never reuse a number, even by accident

        return $code;
    }

    /** @return array{date:string,slot:int,again:int}|null what a new-style number says; null for old numbers or anything else */
    public static function parse(string $code): ?array
    {
        if (! preg_match('/^KT-(\d{2})(\d{2})(\d{2})(\d{1,2})(?:-(\d{1,3}))?$/', strtoupper(trim($code)), $m)) {
            return null;
        }
        $slot = (int) $m[4];
        if ($slot < 1 || $slot > 16 || ! checkdate((int) $m[2], (int) $m[3], 2000 + (int) $m[1])) {
            return null;
        }

        return ['date' => sprintf('20%s-%s-%s', $m[1], $m[2], $m[3]), 'slot' => $slot, 'again' => (int) ($m[5] ?? 0)];
    }
}
