<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Booking\BookingService;
use App\Support\BookingCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The ticket number says the match day and slot (R62): KT-2612086 = 8 Dec 2026, slot 6; a re-booking after a void adds -1, -2... */
class BookingCodeTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        $this->setPin();
    }

    public function test_the_number_is_the_match_date_and_the_slot(): void
    {
        $staff = $this->staff();
        $this->assertSame('KT-2612086', $this->bookSlot($staff, '2026-12-08', 6, 500)->code);
        $this->assertSame('KT-26120816', $this->bookSlot($staff, '2026-12-08', 16, 500)->code, 'two-digit slots stay readable');
        $this->assertSame('KT-2701011', $this->bookSlot($staff, '2027-01-01', 1, 500)->code);
        $this->assertSame(['date' => '2026-12-08', 'slot' => 6, 'again' => 0], BookingCode::parse('KT-2612086'));
        $this->assertSame(['date' => '2026-12-08', 'slot' => 16, 'again' => 0], BookingCode::parse('kt-26120816'));
        $this->assertSame(['date' => '2026-12-08', 'slot' => 6, 'again' => 2], BookingCode::parse('KT-2612086-2'));
        foreach (['KT-000123', 'KT-2613086', 'KT-2612080', 'KT-26120817', 'KT-261208', 'ABC', ''] as $notOurs) {
            $this->assertNull(BookingCode::parse($notOurs), $notOurs.' is old-style or invalid');
        }
    }

    public function test_after_a_void_the_next_ticket_for_the_same_slot_gets_a_counter_and_nothing_is_ever_reused(): void
    {
        $staff = $this->staff();
        $first = $this->bookSlot($staff, '2026-12-08', 6, 500);
        $this->assertSame('KT-2612086', $first->code);
        app(BookingService::class)->void($staff, $first->code, 'customer cancelled', '482913');
        $second = $this->bookSlot($staff, '2026-12-08', 6, 500);
        $this->assertSame('KT-2612086-1', $second->code);
        app(BookingService::class)->void($staff, $second->code, 'again', '482913');
        $third = $this->bookSlot($staff, '2026-12-08', 6, 500);
        $this->assertSame('KT-2612086-2', $third->code);
        // other slots and days are not affected
        $this->assertSame('KT-2612087', $this->bookSlot($staff, '2026-12-08', 7, 500)->code);
        $this->assertSame('KT-2612096', $this->bookSlot($staff, '2026-12-09', 6, 500)->code);
        $this->assertSame(5, DB::table('bookings')->distinct()->count('code'), 'every number is different');
        // the old bookings keep their numbers
        $this->assertSame('KT-2612086', Booking::query()->find($first->id)->code);
        $this->assertSame('voided', Booking::query()->find($first->id)->status);
    }

    public function test_old_numbers_keep_working_and_a_clash_with_one_is_skipped(): void
    {
        $this->insertBooking(['code' => 'KT-000123', 'slot_date' => '2026-12-08', 'slot_no' => 5]);
        $this->assertSame(1, Booking::query()->where('code', 'KT-000123')->count());
        // a number that exists already (however it got there) is never given again
        $this->insertBooking(['code' => 'KT-2612086', 'slot_date' => '2026-12-20', 'slot_no' => 2]);
        $this->assertSame('KT-2612086-1', BookingCode::next(1, '2026-12-08', 6));
    }

    public function test_find_booking_understands_new_numbers_and_the_first_part_lists_a_whole_day(): void
    {
        $staff = $this->staff();
        $this->bookSlot($staff, '2026-12-08', 6, 500);
        $this->bookSlot($staff, '2026-12-08', 7, 500, ['mobile' => '01722222222']);
        $this->bookSlot($staff, '2026-12-09', 6, 500, ['mobile' => '01733333333']);
        $r = $this->actingAs($staff)->get('/bookings?q=KT-2612086')->assertOk();
        $r->assertSee('KT-2612086')->assertDontSee('KT-2612087');
        $r = $this->actingAs($staff)->get('/bookings?q=kt261208')->assertOk();
        $r->assertSee('KT-2612086')->assertSee('KT-2612087')->assertDontSee('KT-2612096');
        $this->actingAs($staff)->get('/bookings?q=KT-2612086-1')->assertOk()->assertDontSee('KT-2612086<', false);
        $this->actingAs($staff)->get('/bookings/KT-2612086')->assertOk()->assertSee('KT-2612086');
    }
}
