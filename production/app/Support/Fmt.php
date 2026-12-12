<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * How times are SHOWN: the 12-hour clock with am / pm ("7:30 pm"), because that is what the people here use.
 * Inside the system nothing changes: the day is still 00:00 to 24:00 Dhaka time (R20) and times are stored as before.
 */
final class Fmt
{
    /** "19:30" -> "7:30 pm", "00:00" and "24:00" -> "12:00 am", "12:00" -> "12:00 pm". */
    public static function hm(string $hhmm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);
        $h %= 24;
        $h12 = $h % 12 === 0 ? 12 : $h % 12;

        return sprintf('%d:%02d %s', $h12, $m, $h >= 12 ? 'pm' : 'am');
    }

    /** "18:00","19:30" -> "6:00 – 7:30 pm" (short, for narrow cards); "10:30","12:00" -> "10:30 am – 12:00 pm". */
    public static function range(string $from24, string $to24): string
    {
        $a = self::hm($from24);
        $b = self::hm($to24);
        if (substr($a, -2) === substr($b, -2)) {
            return substr($a, 0, -3).' – '.$b;
        }

        return $a.' – '.$b;
    }

    /** A date (or date-time) -> "13.12.2026": day first, then month, with dots. The only numeric date style shown anywhere (R67). Text dates like "13 Dec 2026" are unchanged. */
    public static function numDate(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : Carbon::parse($value)->format('d.m.Y');
    }

    /** The big "which day am I booking?" line for staff: "12th December 2026, Saturday". */
    public static function longDate(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : Carbon::parse(substr((string) $value, 0, 10))->format('jS F Y, l');
    }

    /** A date-time or time value -> "7:30 pm" (Dhaka time). */
    public static function time(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : Carbon::parse($value)->format('g:i a');
    }

    /** -> "4 Dec 2026, 7:30 pm" */
    public static function dateTime(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : Carbon::parse($value)->format('j M Y, g:i a');
    }

    /** -> "4 Dec, 7:30 pm" (no year: for things that happen today or soon) */
    public static function shortDateTime(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : Carbon::parse($value)->format('j M, g:i a');
    }
}
