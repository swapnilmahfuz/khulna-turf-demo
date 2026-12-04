<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * The one place that knows what "today" and "slot N" mean (docs/04 §3, R20).
 * The business day is the regular calendar day, 00:00 to 24:00 Asia/Dhaka. There is NO 06:00 boundary.
 * Slot 1 = 00:00-01:30 ... slot 16 = 22:30-24:00, all on the same calendar date.
 * Never use date('Y-m-d') or now()->toDateString() for business logic: use this class.
 */
final class BusinessClock
{
    public const SLOT_COUNT = 16;

    public const SLOT_MINUTES = 90;

    public const TIMEZONE = 'Asia/Dhaka';

    /** Friday and Saturday are weekend days (by the booking's calendar date). */
    private const WEEKEND_ISO_DAYS = [5, 6];

    public function now(): CarbonImmutable
    {
        return Carbon::now(self::TIMEZONE)->toImmutable();
    }

    /** The Dhaka calendar date (Y-m-d) of an instant; defaults to now. */
    public function today(?CarbonInterface $at = null): string
    {
        $at ??= $this->now();

        return CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->format('Y-m-d');
    }

    public function slotStart(string $date, int $slot): CarbonImmutable
    {
        $this->assertDate($date);
        $this->assertSlot($slot);

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date.' 00:00:00', self::TIMEZONE)
            ->addMinutes(($slot - 1) * self::SLOT_MINUTES);
    }

    /** End of the slot as an instant (slot 16 ends at 00:00 of the next date, which is "24:00" on this date). */
    public function slotEnd(string $date, int $slot): CarbonImmutable
    {
        return $this->slotStart($date, $slot)->addMinutes(self::SLOT_MINUTES);
    }

    /**
     * The words shown for a slot: 12-hour clock ("7:30 pm", "12:00 am"). start24 / end24 keep the plain "HH:MM" for code
     * (the end of slot 16 is "24:00": midnight at the end of that date).
     */
    public function slotLabels(int $slot): array
    {
        $this->assertSlot($slot);
        $start = ($slot - 1) * self::SLOT_MINUTES;
        $end = $start + self::SLOT_MINUTES;
        $s24 = sprintf('%02d:%02d', intdiv($start, 60), $start % 60);
        $e24 = sprintf('%02d:%02d', intdiv($end, 60), $end % 60);

        return ['start' => Fmt::hm($s24), 'end' => Fmt::hm($e24), 'range' => Fmt::range($s24, $e24), 'start24' => $s24, 'end24' => $e24];
    }

    /** Which slot (1..16) an instant falls in, by Dhaka local time. */
    public function slotNumberAt(?CarbonInterface $at = null): int
    {
        $local = CarbonImmutable::instance($at ?? $this->now())->setTimezone(self::TIMEZONE);
        $minutes = $local->hour * 60 + $local->minute;

        return intdiv($minutes, self::SLOT_MINUTES) + 1;
    }

    public function hasStarted(string $date, int $slot, ?CarbonInterface $now = null): bool
    {
        return ($now ?? $this->now())->greaterThanOrEqualTo($this->slotStart($date, $slot));
    }

    /** A slot has ended once its end time has been reached. A slot that is running can still be booked (O5). */
    public function isEnded(string $date, int $slot, ?CarbonInterface $now = null): bool
    {
        return ($now ?? $this->now())->greaterThanOrEqualTo($this->slotEnd($date, $slot));
    }

    /** weekday | weekend, from the calendar date (Friday 00:00 is already weekend; Thursday 22:30 is weekday). */
    public function dayType(string $date): string
    {
        $this->assertDate($date);
        $iso = (int) CarbonImmutable::createFromFormat('Y-m-d', $date, self::TIMEZONE)->format('N');

        return in_array($iso, self::WEEKEND_ISO_DAYS, true) ? 'weekend' : 'weekday';
    }

    public function addDays(string $date, int $days): string
    {
        $this->assertDate($date);

        return CarbonImmutable::createFromFormat('Y-m-d', $date, self::TIMEZONE)->addDays($days)->format('Y-m-d');
    }

    /** Last date a Staff member may book: today + N days, inclusive (R14). The Owner has no limit. */
    public function maxStaffDate(?CarbonInterface $now = null, int $days = 60): string
    {
        return $this->addDays($this->today($now), $days);
    }

    private function assertDate(string $date): void
    {
        $d = CarbonImmutable::createFromFormat('!Y-m-d', $date, self::TIMEZONE);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $d === false || $d->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException("Not a valid date (Y-m-d): {$date}");
        }
    }

    private function assertSlot(int $slot): void
    {
        if ($slot < 1 || $slot > self::SLOT_COUNT) {
            throw new InvalidArgumentException("Slot must be 1..16, got {$slot}");
        }
    }
}
