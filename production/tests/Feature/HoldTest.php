<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Booking\HoldService;
use App\Services\Booking\SlotService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class HoldTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private HoldService $holds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        $this->holds = app(HoldService::class);
    }

    private function code(callable $fn): ?string
    {
        try {
            $fn();

            return null;
        } catch (BookingException $e) {
            return $e->errorCode;
        }
    }

    public function test_a_hold_locks_the_slot_for_five_minutes_by_server_time(): void
    {
        $a = $this->staff();
        $b = $this->staff();
        $h = $this->holds->create($a, '2026-12-05', 14);
        $this->assertSame('2026-12-02 10:05:00', $h['expires_at']);
        $this->assertSame('2026-12-02 10:00:00', $h['server_now']);
        $this->assertSame('SLOT_TAKEN', $this->code(fn () => $this->holds->create($b, '2026-12-05', 14)));
        $this->nowIs('2026-12-02 10:04:59');
        $this->assertSame('SLOT_TAKEN', $this->code(fn () => $this->holds->create($b, '2026-12-05', 14)), 'still held at 4:59');
        $this->nowIs('2026-12-02 10:05:00');
        $this->assertNull($this->code(fn () => $this->holds->create($b, '2026-12-05', 14)), 'an expired hold never blocks anyone');
        $this->assertSame(1, DB::table('slot_holds')->count(), 'the expired hold was replaced');
        $this->assertSame($b->id, (int) DB::table('slot_holds')->value('user_id'));
    }

    public function test_the_hold_time_comes_from_the_hold_minutes_setting(): void
    {
        app(Settings::class)->set('hold_minutes', 3, $this->owner());
        $h = $this->holds->create($this->staff(), '2026-12-05', 14);
        $this->assertSame('2026-12-02 10:03:00', $h['expires_at']);
    }

    public function test_one_hold_per_user_picking_another_slot_releases_the_first(): void
    {
        $a = $this->staff();
        $this->holds->create($a, '2026-12-05', 14);
        $this->holds->create($a, '2026-12-05', 15);
        $this->assertSame(1, DB::table('slot_holds')->where('user_id', $a->id)->count());
        $this->assertSame(1, DB::table('slot_occupancies')->count());
        $this->assertNull($this->code(fn () => $this->holds->create($this->staff(), '2026-12-05', 14)), 'the first slot is free again');
    }

    public function test_re_clicking_my_own_slot_keeps_a_single_hold(): void
    {
        $a = $this->staff();
        $this->holds->create($a, '2026-12-05', 14);
        $this->holds->create($a, '2026-12-05', 14);
        $this->assertSame(1, DB::table('slot_holds')->count());
        $this->assertSame(1, DB::table('slot_occupancies')->count());
    }

    public function test_booked_and_blocked_slots_cannot_be_held(): void
    {
        $a = $this->staff();
        $this->bookSlot($a, '2026-12-05', 14);
        $this->assertSame('SLOT_TAKEN', $this->code(fn () => $this->holds->create($this->staff(), '2026-12-05', 14)));
        DB::table('slot_occupancies')->insert(['turf_id' => $this->turf()->id, 'slot_date' => '2026-12-05', 'slot_no' => 3, 'kind' => 'block', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('SLOT_TAKEN', $this->code(fn () => $this->holds->create($this->staff(), '2026-12-05', 3)));
    }

    public function test_a_slot_that_has_ended_cannot_be_held_but_a_running_one_can(): void
    {
        $a = $this->staff();
        $this->nowIs('2026-12-02 10:30:00');                                   // slot 8 = 10:30-12:00 is running
        $this->assertNull($this->code(fn () => $this->holds->create($a, '2026-12-02', 8)));
        $this->assertSame('PAST_SLOT', $this->code(fn () => $this->holds->create($a, '2026-12-02', 7)), 'slot 7 ended at 10:30');
        $this->assertSame('PAST_SLOT', $this->code(fn () => $this->holds->create($a, '2026-12-01', 14)));
        $this->nowIs('2026-12-02 12:00:00');
        $this->assertSame('PAST_SLOT', $this->code(fn () => $this->holds->create($a, '2026-12-02', 8)), 'ended at 12:00');
    }

    public function test_staff_can_hold_up_to_60_days_ahead_and_the_owner_further(): void
    {
        $staff = $this->staff();
        $this->assertNull($this->code(fn () => $this->holds->create($staff, '2027-01-31', 14)), 'today + 60 days is allowed');
        $this->assertSame('BEYOND_LIMIT', $this->code(fn () => $this->holds->create($staff, '2027-02-01', 14)), 'day 61');
        $this->assertNull($this->code(fn () => $this->holds->create($this->owner(), '2027-06-01', 14)));
    }

    public function test_pos_operators_cannot_hold(): void
    {
        $this->expectException(HttpException::class);
        $this->holds->create($this->pos(), '2026-12-05', 14);
    }

    public function test_only_the_owner_of_a_hold_can_release_it(): void
    {
        $a = $this->staff();
        $b = $this->staff();
        $h = $this->holds->create($a, '2026-12-05', 14);
        $this->holds->release($b, $h['hold_id']);
        $this->assertSame(1, DB::table('slot_holds')->count(), 'someone else cannot release it');
        $this->holds->release($a, $h['hold_id']);
        $this->assertSame(0, DB::table('slot_holds')->count());
        $this->assertSame(0, DB::table('slot_occupancies')->count());
    }

    public function test_cleanup_removes_only_expired_holds(): void
    {
        $a = $this->staff();
        $b = $this->staff();
        $this->holds->create($a, '2026-12-05', 14);
        $this->nowIs('2026-12-02 10:03:00');
        $this->holds->create($b, '2026-12-05', 15);
        $this->nowIs('2026-12-02 10:06:00');   // a's hold expired at 10:05, b's at 10:08
        $this->assertSame(1, $this->holds->cleanupExpired());
        $this->assertSame([$b->id], DB::table('slot_holds')->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, DB::table('slot_occupancies')->count());
    }

    public function test_the_calendar_data_shows_status_price_and_who_holds(): void
    {
        $a = $this->staff();
        $b = $this->staff();
        $this->bookSlot($b, '2026-12-05', 14, 500);
        $this->holds->create($a, '2026-12-05', 15);
        $slots = app(SlotService::class);
        $mine = collect($slots->forDate('2026-12-05', $a->id));
        $theirs = collect($slots->forDate('2026-12-05', $b->id));
        $this->assertCount(16, $mine);
        $this->assertSame('booked', $mine[13]['status']);
        $this->assertSame(2100, $mine[13]['booking']['due'], 'Saturday evening ৳2,600 minus ৳500 paid');
        $this->assertSame('hold', $mine[14]['status']);
        $this->assertTrue($mine[14]['hold']['mine']);
        $this->assertFalse($theirs[14]['hold']['mine']);
        $this->assertSame(300, $mine[14]['hold']['expires_in']);
        $this->assertSame(2600, $mine[14]['price'], 'Saturday 19:30 is a weekend evening slot');
        $this->assertSame('available', $mine[0]['status']);
        $this->assertSame(['booked' => 1, 'available' => 14, 'hold' => 1, 'blocked' => 0, 'reserved' => 0, 'ended' => 0, 'total' => 16], $slots->summary($mine->all()));
    }

    public function test_ended_slots_are_marked_ended_unless_they_are_booked(): void
    {
        $a = $this->staff();
        $this->nowIs('2026-12-02 05:00:00');
        $this->bookSlot($a, '2026-12-02', 5, 500);                                  // 06:00-07:30
        $this->nowIs('2026-12-02 08:00:00');
        $slots = collect(app(SlotService::class)->forDate('2026-12-02', $a->id));
        $this->assertSame('ended', $slots[0]['status']);
        $this->assertSame('booked', $slots[4]['status'], 'a booked slot keeps showing its booking');
        $this->assertSame('available', $slots[6]['status'], 'slot 7 (09:00-10:30) has not started');
        $this->assertSame(['booked' => 1, 'available' => 11, 'hold' => 0, 'blocked' => 0, 'reserved' => 0, 'ended' => 4, 'total' => 16], app(SlotService::class)->summary($slots->all()));
    }
}
