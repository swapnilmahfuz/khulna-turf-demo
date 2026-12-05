<?php

namespace Tests\Unit;

use App\Support\BusinessClock;
use App\Support\Fmt;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** R20: the business day is the regular calendar day, 00:00-24:00 Asia/Dhaka. There is no 06:00 boundary. */
class BusinessClockTest extends TestCase
{
    private BusinessClock $clock;

    protected function setUp(): void
    {
        $this->clock = new BusinessClock;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set('UTC');
    }

    private function dhaka(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'Asia/Dhaka');
    }

    public function test_all_16_slots_cover_the_whole_calendar_day(): void
    {
        $prevEnd = $this->dhaka('2026-12-02 00:00:00');
        for ($n = 1; $n <= 16; $n++) {
            $start = $this->clock->slotStart('2026-12-02', $n);
            $end = $this->clock->slotEnd('2026-12-02', $n);
            $this->assertTrue($start->equalTo($prevEnd), "slot {$n} starts where the last one ended");
            $this->assertSame(90, (int) $start->diffInMinutes($end));
            $this->assertSame('2026-12-02', $start->format('Y-m-d'), "slot {$n} starts on the same date");
            $prevEnd = $end;
        }
        $this->assertTrue($prevEnd->equalTo($this->dhaka('2026-12-03 00:00:00')), 'slot 16 ends at 24:00');
    }

    public function test_slot_labels_first_and_last_and_all_sixteen(): void
    {
        // shown in the 12-hour clock (am / pm); start24 and end24 keep the plain HH:MM for code (the end of slot 16 is 24:00)
        $this->assertSame(['start' => '12:00 am', 'end' => '1:30 am', 'range' => '12:00 – 1:30 am', 'start24' => '00:00', 'end24' => '01:30'], $this->clock->slotLabels(1));
        $this->assertSame(['start' => '10:30 pm', 'end' => '12:00 am', 'range' => '10:30 pm – 12:00 am', 'start24' => '22:30', 'end24' => '24:00'], $this->clock->slotLabels(16));
        $this->assertSame(['start' => '6:00 am', 'end' => '7:30 am', 'range' => '6:00 – 7:30 am', 'start24' => '06:00', 'end24' => '07:30'], $this->clock->slotLabels(5), '6:00 am is just another slot start');
        $this->assertSame(['start' => '6:00 pm', 'end' => '7:30 pm', 'range' => '6:00 – 7:30 pm', 'start24' => '18:00', 'end24' => '19:30'], $this->clock->slotLabels(13));
        $this->assertSame('10:30 am – 12:00 pm', $this->clock->slotLabels(8)['range'], 'across noon both words are kept');
        $this->assertSame('12:00 – 1:30 pm', $this->clock->slotLabels(9)['range']);
        $this->assertSame(['12:00 pm', '12:00 am', '12:30 pm', '1:00 am', '11:59 pm'], array_map(fn ($t) => Fmt::hm($t), ['12:00', '00:00', '12:30', '01:00', '23:59']), 'noon is pm, midnight is am');
    }

    #[DataProvider('slotAtProvider')]
    public function test_slot_number_at_a_time_of_day(string $time, int $slot): void
    {
        $this->assertSame($slot, $this->clock->slotNumberAt($this->dhaka("2026-12-02 {$time}")));
    }

    public static function slotAtProvider(): array
    {
        return [
            ['00:00:00', 1], ['01:29:59', 1], ['01:30:00', 2], ['05:59:59', 4], ['06:00:00', 5],
            ['12:00:00', 9], ['17:59:59', 12], ['18:00:00', 13], ['22:29:59', 15], ['22:30:00', 16], ['23:59:59', 16],
        ];
    }

    public function test_today_flips_at_dhaka_midnight_and_not_at_06_00(): void
    {
        $this->assertSame('2026-12-01', $this->clock->today($this->dhaka('2026-12-01 23:59:59')));
        $this->assertSame('2026-12-02', $this->clock->today($this->dhaka('2026-12-02 00:00:00')));
        $this->assertSame('2026-12-02', $this->clock->today($this->dhaka('2026-12-02 05:59:59')), 'still the 2nd before 06:00');
        $this->assertSame('2026-12-02', $this->clock->today($this->dhaka('2026-12-02 06:00:00')));
        $this->assertSame('2026-12-02', $this->clock->today(CarbonImmutable::parse('2026-12-01 18:00:00', 'UTC')), '18:00 UTC = 00:00 Dhaka');
        $this->assertSame('2026-12-01', $this->clock->today(CarbonImmutable::parse('2026-12-01 17:59:59', 'UTC')));
    }

    public function test_it_does_not_depend_on_the_servers_timezone(): void
    {
        date_default_timezone_set('America/New_York');
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 18:30:00', 'UTC'));
        $this->assertSame('2026-12-02', $this->clock->today());
        $this->assertSame(1, $this->clock->slotNumberAt());
        $this->assertSame('Asia/Dhaka', $this->clock->now()->timezoneName);
    }

    public function test_a_slot_ends_exactly_at_its_end_time_and_a_running_slot_is_not_ended(): void
    {
        $this->assertFalse($this->clock->isEnded('2026-12-02', 1, $this->dhaka('2026-12-02 01:29:59')));
        $this->assertTrue($this->clock->isEnded('2026-12-02', 1, $this->dhaka('2026-12-02 01:30:00')));
        $this->assertFalse($this->clock->isEnded('2026-12-02', 16, $this->dhaka('2026-12-02 23:59:59')), 'slot 16 ends at 24:00');
        $this->assertTrue($this->clock->isEnded('2026-12-02', 16, $this->dhaka('2026-12-03 00:00:00')));
        $this->assertTrue($this->clock->hasStarted('2026-12-02', 5, $this->dhaka('2026-12-02 06:00:00')));
        $this->assertFalse($this->clock->hasStarted('2026-12-02', 5, $this->dhaka('2026-12-02 05:59:59')));
    }

    public function test_weekend_is_friday_and_saturday_by_the_calendar_date(): void
    {
        $this->assertSame('weekday', $this->clock->dayType('2026-12-03'), 'Thursday');
        $this->assertSame('weekend', $this->clock->dayType('2026-12-04'), 'Friday');
        $this->assertSame('weekend', $this->clock->dayType('2026-12-05'), 'Saturday');
        $this->assertSame('weekday', $this->clock->dayType('2026-12-06'), 'Sunday');
        // Thursday 22:30 slot belongs to Thursday (weekday); Friday 00:00 slot belongs to Friday (weekend)
        $this->assertSame('weekday', $this->clock->dayType($this->clock->slotStart('2026-12-03', 16)->format('Y-m-d')));
        $this->assertSame('weekend', $this->clock->dayType($this->clock->slotStart('2026-12-04', 1)->format('Y-m-d')));
    }

    public function test_staff_may_book_up_to_60_days_ahead_inclusive(): void
    {
        $this->assertSame('2027-01-30', $this->clock->maxStaffDate($this->dhaka('2026-12-01 23:59:59')));
        $this->assertSame('2027-01-31', $this->clock->maxStaffDate($this->dhaka('2026-12-02 00:00:00')));
        $this->assertSame('2027-01-30', $this->clock->maxStaffDate(CarbonImmutable::parse('2026-12-01 17:59:59', 'UTC')));
    }

    public function test_bad_input_is_refused(): void
    {
        foreach ([[fn () => $this->clock->slotStart('2026-12-02', 0)], [fn () => $this->clock->slotStart('2026-12-02', 17)],
            [fn () => $this->clock->slotStart('2026-13-01', 1)], [fn () => $this->clock->slotStart('02-12-2026', 1)],
            [fn () => $this->clock->dayType('2026-02-30')]] as [$fn]) {
            try {
                $fn();
                $this->fail('expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
