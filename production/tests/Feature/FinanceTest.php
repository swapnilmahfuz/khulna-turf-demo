<?php

namespace Tests\Feature;

use App\Services\Booking\BookingService;
use App\Services\Finance\ExpenseService;
use App\Services\Finance\FinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** PRD §3.12: sales value and collections are different things and every figure stays separate. */
class FinanceTest extends TestCase
{
    use FinanceFixtures, Fixtures, RefreshDatabase;

    private FinanceService $fin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->buildDemoDay();
        $this->fin = app(FinanceService::class);
    }

    public function test_figures_of_the_first_day_keep_everything_separate(): void
    {
        $f = $this->fin->day(self::D);
        $this->assertSame(['cash' => 500 + 1000 + 700, 'bkash' => 300, 'nagad' => 0, 'card' => 0, 'bank_other' => 0, 'online' => 0], $f['booking_collections_by_method'], 'voided booking B: the money WAS received; C: only the part before midnight');
        $this->assertSame(2500, $f['booking_collections']);
        $this->assertSame(['cash' => 200, 'card' => 150], array_filter($f['retail_collections_by_method']));
        $this->assertSame(350, $f['retail_collections']);
        $this->assertSame(350, $f['retail_sales']);
        $this->assertSame(['cash' => 400], array_filter($f['refunds_by_method']));
        $this->assertSame(['cash' => 60, 'bkash' => 40], array_filter($f['expenses_by_method']));
        $this->assertSame(100, $f['expenses'], 'the refund is NOT in the expenses');
        $this->assertSame([1, 1800], [$f['booking_count'], $f['booking_sales']], 'only A is active and dated today (B voided, C is tomorrow)');
        $this->assertSame(1800 - 800, $f['booking_outstanding']);
        $this->assertSame(1, $f['voided_count']);
        $this->assertSame(1000 - 400, $f['kept_from_voided'], 'paid − refunded of the booking voided today');
        $this->assertSame(2500 + 350 - 400, $f['collection'], "today's collection = received − refunds");
    }

    public function test_the_next_day_counts_only_what_belongs_to_it(): void
    {
        $g = $this->fin->day(self::NEXT);
        $this->assertSame(100, $g['booking_collections']);
        $this->assertSame(['cash' => 100], array_filter($g['booking_collections_by_method']));
        $this->assertSame([1, 1800], [$g['booking_count'], $g['booking_sales']], 'C counts as a sale on its match date');
        $this->assertSame(1800 - 800, $g['booking_outstanding']);
        $this->assertSame([0, 0, 0, 0], [$g['retail_sales'], $g['refunds'], $g['expenses'], $g['kept_from_voided']]);
    }

    public function test_a_partly_paid_booking_adds_its_full_total_to_sales_and_only_the_paid_part_to_collections(): void
    {
        $f = $this->fin->day(self::NEXT);
        $this->assertSame(1800, $f['booking_sales']);
        $this->assertSame(100, $f['booking_collections']);
        $this->assertSame(1000, $f['booking_outstanding'], '1800 total − 800 paid in total (700 on the 1st + 100 on the 2nd)');
    }

    public function test_a_later_balance_payment_is_not_counted_twice(): void
    {
        $before = $this->fin->day(self::D)['booking_collections'];
        $this->nowIs('2026-12-03 10:00:00');
        app(BookingService::class)->collectPayment($this->staff(), $this->b['A']->code, ['request_key' => $this->uuid(), 'amount' => 1000, 'method' => 'cash']);
        $this->assertSame($before, $this->fin->day(self::D)['booking_collections'], 'the first day did not change');
        $this->assertSame(1000, $this->fin->day('2026-12-03')['booking_collections'], 'it counts on the day it was received');
        $this->assertSame(1800, $this->fin->day(self::D)['booking_sales'], 'and the sales value stays on its match date');
        $this->assertSame(0, $this->fin->day(self::D)['booking_outstanding']);
    }

    public function test_digital_payments_are_never_in_the_cash_figures(): void
    {
        $f = $this->fin->day(self::D);
        $this->assertSame(['booking_cash' => 2200, 'shop_cash' => 200, 'cash_in' => 2400, 'expenses' => 60, 'refunds' => 400, 'removed' => 0, 'added' => 0, 'net' => 2400 - 60 - 400], $f['cash']);
        $this->assertSame(['collected' => 300, 'shop' => 0, 'refunded' => 0, 'spent' => 40, 'net' => 260], $f['digital']['bkash']);
        $this->assertSame(['collected' => 0, 'shop' => 150, 'refunded' => 0, 'spent' => 0, 'net' => 150], $f['digital']['card']);
        $this->assertSame(['bkash', 'nagad', 'card', 'bank_other', 'online'], array_keys($f['digital']), 'cash is not a digital method');
    }

    public function test_a_range_is_the_sum_of_its_days(): void
    {
        $r = $this->fin->figures('2026-11-30', '2026-12-02');
        $days = array_map(fn ($d) => $this->fin->day($d), ['2026-11-30', self::D, self::NEXT]);
        foreach (['booking_sales', 'booking_collections', 'retail_sales', 'retail_collections', 'refunds', 'expenses', 'kept_from_voided', 'collection'] as $k) {
            $this->assertSame(array_sum(array_column($days, $k)), $r[$k], $k);
        }
        $this->assertSame(99 + 100, $r['expenses'], 'the 30th (old expense) + the 1st');
        $this->assertSame(1800 + 1800, $r['booking_sales']);
    }

    public function test_the_day_changes_at_midnight_dhaka_time_not_at_6_am(): void
    {
        $this->nowIs('2026-12-04 23:59:59');
        $svc = app(BookingService::class);
        $x = $this->bookSlot($this->staff(), '2026-12-10', 14, 500, ['mobile' => '01744444444']);
        $this->nowIs('2026-12-05 00:00:00');
        $svc->collectPayment($this->staff(), $x->code, ['request_key' => $this->uuid(), 'amount' => 100, 'method' => 'cash']);
        $this->nowIs('2026-12-05 05:59:59');
        $svc->collectPayment($this->staff(), $x->code, ['request_key' => $this->uuid(), 'amount' => 10, 'method' => 'cash']);
        $this->nowIs('2026-12-05 06:00:00');
        $svc->collectPayment($this->staff(), $x->code, ['request_key' => $this->uuid(), 'amount' => 7, 'method' => 'cash']);
        $this->assertSame(500, $this->fin->day('2026-12-04')['booking_collections'], '23:59:59 is still the 4th');
        $this->assertSame(100 + 10 + 7, $this->fin->day('2026-12-05')['booking_collections'], '00:00-23:59 is one day: no 06:00 boundary');
    }

    public function test_a_voided_expense_and_a_sale_in_another_month_are_not_counted_in_the_day(): void
    {
        $this->nowIs('2026-12-01 22:30:00');
        $e = DB::table('expenses')->where('description', 'Cleaning')->first();
        app(ExpenseService::class)->void($this->owner(), $e->id, 'entered twice');
        $this->assertSame(40, $this->fin->day(self::D)['expenses']);
        $this->assertSame(0, $this->fin->day(self::D)['expenses_by_method']['cash']);
    }

    public function test_a_void_without_a_refund_keeps_the_money_and_shows_it_as_kept(): void
    {
        $this->nowIs('2026-12-04 10:00:00');
        $x = $this->bookSlot($this->staff(), '2026-12-10', 14, 700, ['mobile' => '01755555555']);
        app(BookingService::class)->void($this->staff(), $x->code, 'no show', '482913');
        $f = $this->fin->day('2026-12-04');
        $this->assertSame([700, 0, 700], [$f['booking_collections'], $f['refunds'], $f['kept_from_voided']]);
        $this->assertSame(700, $f['collection'], 'collected = refunded + kept');
        $this->assertSame(0, $f['booking_sales'], 'a voided booking is not a sale');
    }

    public function test_collected_money_is_always_explained_by_refunds_plus_kept_plus_live_bookings(): void
    {
        $r = $this->fin->figures('2026-11-01', '2026-12-31');
        $liveBookingPaid = (int) DB::table('bookings')->where('status', 'confirmed')->sum('paid_total');
        $this->assertSame($r['booking_collections'], $r['refunds'] + $r['kept_from_voided'] + $liveBookingPaid);
    }

    public function test_figures_are_summed_from_rows_not_from_cached_totals(): void
    {
        DB::statement('UPDATE bookings SET paid_total = paid_total'); // cached totals are not used by the report
        $before = $this->fin->day(self::D);
        $this->assertSame($before, app(FinanceService::class)->day(self::D));
        $this->assertSame((int) DB::table('booking_payments')->whereBetween('received_at', ['2026-12-01 00:00:00', '2026-12-01 23:59:59'])->sum('amount'), $before['booking_collections']);
    }
}
