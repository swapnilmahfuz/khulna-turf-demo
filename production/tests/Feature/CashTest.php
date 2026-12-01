<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Booking\BookingService;
use App\Services\Finance\CashService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\FinanceFixtures;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R21-R23: daily cash check by date, no sessions; Staff and Owner do exactly the same. */
class CashTest extends TestCase
{
    use FinanceFixtures, Fixtures, RefreshDatabase;

    private CashService $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->buildDemoDay();
        $this->cash = app(CashService::class);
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

    public function test_expected_cash_is_opening_plus_cash_in_minus_cash_expenses_and_refunds_minus_removed_plus_added(): void
    {
        $e = $this->cash->expected(self::D);
        $this->assertSame(0 + 2400 - 60 - 400, $e['expected'], 'only cash counts: bKash and card are not in the drawer');
        $this->cash->addMovement($this->owner(), self::D, 'removed', 1000, 'Owner transfer');
        $this->cash->addMovement($this->staff(), self::D, 'added', 200, 'Float');
        $this->cash->setOpening($this->owner(), self::D, 1460);
        $e = $this->cash->expected(self::D);
        $this->assertSame([1460, 2400, 60, 400, 1000, 200], [$e['opening'], $e['cash_in'], $e['expenses'], $e['refunds'], $e['removed'], $e['added']]);
        $this->assertSame(1460 + 2400 - 60 - 400 - 1000 + 200, $e['expected']);
    }

    public function test_the_opening_is_the_override_else_the_last_counted_cash_before_the_date_else_zero(): void
    {
        $this->assertSame(['amount' => 0, 'source' => 'No earlier count'], $this->cash->opening(self::D));
        $this->nowIs('2026-12-01 22:00:00');
        // counts of earlier days (backdated saves are allowed; future dates are not)
        $this->cash->count($this->staff(), '2026-11-29', ['1000' => 1], 50);
        $this->cash->count($this->staff(), '2026-11-30', ['500' => 2]);
        $this->assertSame(1000, $this->cash->opening(self::D)['amount']);
        $this->assertStringContainsString('2026-11-30', $this->cash->opening(self::D)['source']);
        $this->assertSame(1050, $this->cash->opening('2026-11-30')['amount'], "29 Nov's count");
        $this->cash->setOpening($this->owner(), self::D, 777);
        $this->assertSame(['amount' => 777, 'source' => 'Set by Owner'], $this->cash->opening(self::D));
        $this->cash->setOpening($this->staff(), self::D, 780);
        $this->assertSame(['amount' => 780, 'source' => 'Set by Staff'], $this->cash->opening(self::D), 'the latest override wins and says who');
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'cash.opening')->count());
    }

    public function test_counting_is_note_value_times_quantity_plus_others_in_whole_numbers(): void
    {
        $this->assertSame(2000 + 500 + 600 + 400 + 250 + 120 + 70 + 40 + 35, CashService::total(['1000' => 2, '500' => 1, '200' => 3, '100' => 4, '50' => 5, '20' => 6, '10' => 7, '5' => 8], 35));
        $this->assertSame(0, CashService::total([], 0));
        $this->assertSame(1500, CashService::total(['1000' => '1', '500' => '1', '200' => ''], ''));
        $this->assertCount(8, CashService::DENOMS);
        foreach ([['1000' => -1], ['500' => 1.5], ['100' => 'x'], ['50' => '1.5']] as $bad) {
            $this->assertSame('INVALID', $this->code(fn () => CashService::total($bad, 0)), json_encode($bad));
        }
        $this->assertSame('INVALID', $this->code(fn () => CashService::total([], -5)));
        $this->assertSame('INVALID', $this->code(fn () => CashService::total([], '2.5')));
    }

    public function test_difference_levels_match_tolerance_and_mismatch_with_the_direction(): void
    {
        $this->assertSame(100, (int) app(Settings::class)->get('cash_tolerance'));
        foreach ([[0, 'match', 'none'], [1, 'tolerance', 'over'], [-1, 'tolerance', 'short'], [100, 'tolerance', 'over'], [-100, 'tolerance', 'short'], [101, 'mismatch', 'over'], [-101, 'mismatch', 'short'], [-3580, 'mismatch', 'short']] as [$d, $v, $dir]) {
            $this->assertSame($v, $this->cash->verdict($d), (string) $d);
            $this->assertSame($dir, $this->cash->direction($d), (string) $d);
        }
    }

    public function test_the_tolerance_comes_from_the_setting(): void
    {
        app(Settings::class)->set('cash_tolerance', 50, $this->owner());
        $this->assertSame('tolerance', $this->cash->verdict(-50));
        $this->assertSame('mismatch', $this->cash->verdict(51));
    }

    public function test_saving_a_count_records_everything_and_every_save_is_kept(): void
    {
        $staff = $this->staff();
        $owner = $this->owner();
        $e = $this->cash->expected(self::D)['expected'];
        $this->assertSame(1940, $e);
        $id = $this->cash->count($staff, self::D, ['1000' => 1, '500' => 1, '200' => 2, '20' => 2], 0, 'evening count');
        $r = DB::table('cash_reconciliations')->find($id);
        $this->assertSame([1940, 1940, 0, 'match', 'none', $staff->id, '2026-12-01 22:00:00', 'evening count'], [(int) $r->expected_cash, (int) $r->counted_cash, (int) $r->difference, $r->verdict, $r->direction, (int) $r->performed_by, $r->performed_at, $r->note]);
        $this->assertEquals(['1000' => 1, '500' => 1, '200' => 2, '100' => 0, '50' => 0, '20' => 2, '10' => 0, '5' => 0], json_decode($r->denominations, true), 'JSON key order is not guaranteed (MySQL sorts it)');
        $this->assertEquals(['opening' => 0, 'booking_cash' => 2200, 'shop_cash' => 200, 'expenses' => 60, 'refunds' => 400, 'removed' => 0, 'added' => 0], json_decode($r->breakdown, true));
        $short = DB::table('cash_reconciliations')->find($this->cash->count($owner, self::D, ['1000' => 1]));
        $this->assertSame([-940, 'mismatch', 'short', $owner->id], [(int) $short->difference, $short->verdict, $short->direction, (int) $short->performed_by]);
        $over = DB::table('cash_reconciliations')->find($this->cash->count($staff, self::D, ['1000' => 2]));
        $this->assertSame([60, 'tolerance', 'over'], [(int) $over->difference, $over->verdict, $over->direction]);
        $edge = DB::table('cash_reconciliations')->find($this->cash->count($staff, self::D, ['1000' => 2, '100' => 1]));
        $this->assertSame([160, 'mismatch'], [(int) $edge->difference, $edge->verdict], '160 over is beyond ±100');
        $this->assertCount(4, $this->cash->checks(self::D));
        $this->assertSame('Owner', $this->cash->checks(self::D)[1]['by']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'cash.count', 'subject_id' => $id]);
    }

    public function test_a_negative_expected_amount_can_be_stored(): void
    {
        $this->nowIs('2026-12-05 10:00:00');
        $x = $this->bookSlot($this->staff(), '2026-12-09', 14, 800, ['mobile' => '01766666666']);
        app(BookingService::class)->void($this->staff(), $x->code, 'x', '482913', ['amount' => 800, 'method' => 'cash', 'request_key' => $this->uuid()]);
        $this->cash->setOpening($this->owner(), '2026-12-05', 0);
        $this->assertSame(0, $this->cash->expected('2026-12-05')['expected']);
        $this->cash->addMovement($this->owner(), '2026-12-05', 'removed', 500, 'deposit');
        $this->assertSame(-500, $this->cash->expected('2026-12-05')['expected']);
        $id = $this->cash->count($this->staff(), '2026-12-05', [], 0);
        $this->assertSame([-500, 0, 500, 'over'], [(int) DB::table('cash_reconciliations')->find($id)->expected_cash, 0, (int) DB::table('cash_reconciliations')->find($id)->difference, DB::table('cash_reconciliations')->find($id)->direction]);
    }

    public function test_a_bad_count_saves_nothing_and_future_dates_are_refused(): void
    {
        $this->assertSame('INVALID', $this->code(fn () => $this->cash->count($this->staff(), self::D, ['500' => -2])));
        $this->assertSame('FUTURE_DATE', $this->code(fn () => $this->cash->count($this->staff(), '2026-12-02', [])));
        $this->assertSame('INVALID', $this->code(fn () => $this->cash->count($this->staff(), 'nope', [])));
        $this->assertSame('INVALID', $this->code(fn () => $this->cash->count($this->staff(), '2026-02-30', [])));
        $this->assertSame(0, DB::table('cash_reconciliations')->count());
    }

    public function test_manual_adjustments_and_the_opening_override_work_for_staff_and_owner_and_are_validated(): void
    {
        foreach ([0, -1, '2.5', 'abc', ''] as $bad) {
            $this->assertSame('INVALID', $this->code(fn () => $this->cash->addMovement($this->staff(), self::D, 'removed', $bad, 'x')), json_encode($bad));
        }
        $this->assertSame('INVALID', $this->code(fn () => $this->cash->addMovement($this->staff(), self::D, 'removed', 100, '  ')));
        $this->assertSame('INVALID', $this->code(fn () => $this->cash->addMovement($this->owner(), self::D, 'oops', 100, 'x')));
        $this->assertSame('FUTURE_DATE', $this->code(fn () => $this->cash->addMovement($this->staff(), '2026-12-02', 'removed', 100, 'x')));
        $this->assertSame('INVALID', $this->code(fn () => $this->cash->setOpening($this->staff(), self::D, -5)));
        $this->assertSame('FUTURE_DATE', $this->code(fn () => $this->cash->setOpening($this->staff(), '2026-12-03', 5)));
        $this->assertSame(0, DB::table('cash_movements')->count());
        $a = $this->cash->addMovement($this->staff(), self::D, 'removed', 100, 'Savings');
        $b = $this->cash->addMovement($this->owner(), self::D, 'added', 50, 'Float');
        $this->assertNotSame($a, $b);
        $m = $this->cash->movements(self::D);
        $this->assertSame(['Staff', 'Owner'], [$m[0]['by'], $m[1]['by']]);
        $this->assertSame(0 + 2400 - 60 - 400 - 100 + 50, $this->cash->expected(self::D)['expected']);
    }

    public function test_pos_operators_cannot_touch_the_cash_screen(): void
    {
        $pos = $this->pos();
        $this->expectException(HttpException::class);
        $this->cash->count($pos, self::D, []);
    }

    public function test_adjustments_cannot_be_edited_or_deleted_through_the_app(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'cash'))->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri())->all();
        foreach ($routes as $r) {
            $this->assertStringNotContainsString('DELETE', $r);
            $this->assertStringNotContainsString('PUT', $r);
            $this->assertStringNotContainsString('PATCH', $r);
        }
    }

    public function test_the_cash_screen_works_end_to_end_for_staff(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->get('/cash?date=2026-12-01')->assertOk()->assertSee('Expected cash in the drawer')->assertSee('৳1,940')->assertSee('No earlier count');
        $this->actingAs($s)->post('/cash/counts', ['date' => '2026-12-01', 'n' => ['1000' => '1', '500' => '1', '200' => '2', '20' => '2'], 'others' => '0'])->assertRedirect('/cash?date=2026-12-01');
        $this->actingAs($s)->get('/cash?date=2026-12-01')->assertSee('Match')->assertSee('counted ৳1,940');
        $this->actingAs($s)->post('/cash/movements', ['date' => '2026-12-01', 'type' => 'removed', 'amount' => '500', 'reason' => 'Bank deposit'])->assertSessionHas('status');
        $this->actingAs($s)->post('/cash/openings', ['date' => '2026-12-01', 'amount' => '300'])->assertSessionHas('status');
        $this->actingAs($s)->get('/cash?date=2026-12-01')->assertSee('Bank deposit')->assertSee('Set by Staff')->assertSee('৳1,740');
        $this->actingAs($s)->post('/cash/counts', ['date' => '2026-12-09', 'n' => []])->assertSessionHasErrors('booking');
        $this->actingAs($s)->get('/cash?date=2030-01-01')->assertOk()->assertSee('value="2026-12-01"', false);
        $this->actingAs($this->pos())->get('/cash')->assertForbidden();
    }
}
