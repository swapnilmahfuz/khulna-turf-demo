<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Finance\CashService;
use App\Services\Finance\ExpenseService;
use App\Services\Finance\ExportService;
use App\Services\Finance\ReportService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\FinanceFixtures;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R23: the daily report is saved per date; generate it as often as you like; the last one is THE report of that date. */
class ReportTest extends TestCase
{
    use FinanceFixtures, Fixtures, RefreshDatabase;

    private ReportService $rep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->buildDemoDay();
        $this->rep = app(ReportService::class);
    }

    public function test_nothing_is_saved_until_someone_generates_it(): void
    {
        $this->assertNull($this->rep->last(self::D));
        $this->assertSame(0, DB::table('daily_reports')->count());
    }

    public function test_the_report_holds_every_figure_the_cash_check_and_the_expense_list(): void
    {
        app(CashService::class)->count($this->staff(), self::D, ['1000' => 1, '500' => 1, '200' => 2, '20' => 2]);
        $saved = $this->rep->generate($this->staff(), self::D);
        $r = $saved['report'];
        $this->assertSame(self::D, $r['date']);
        $this->assertSame([1800, 1, 1], [$r['booking_sales'], $r['booking_count'], $r['voided_count']]);
        $this->assertSame([2500, 1000, 350, 350, 400, 100, 600, 2500 + 350 - 400], [$r['booking_collections'], $r['booking_outstanding'], $r['retail_sales'], $r['retail_collections'], $r['refunds'], $r['expenses'], $r['kept_from_voided'], $r['collection']]);
        $this->assertSame(1940, $r['cash']['expected']);
        $this->assertEquals(['expected' => 1940, 'counted' => 1940, 'difference' => 0, 'verdict' => 'match', 'direction' => 'none', 'by' => 'Staff', 'at' => '2026-12-01 22:00:00'], $r['check']);
        $this->assertSame(1, $r['check_count']);
        $this->assertEquals([['description' => 'Cleaning', 'category' => 'Cleaning', 'method' => 'cash', 'amount' => 60], ['description' => 'Water', 'category' => 'Cleaning', 'method' => 'bkash', 'amount' => 40]], $r['expense_list']);
        $this->assertSame(1, $saved['times_generated']);
        $this->assertSame('Staff', $saved['generated_by']);
        $this->assertFalse($saved['outdated']);
        $this->assertSame(1, DB::table('daily_reports')->count());
    }

    public function test_generating_again_replaces_the_report_and_counts_up(): void
    {
        $this->rep->generate($this->staff(), self::D);
        $this->nowIs('2026-12-01 22:30:00');
        $second = $this->rep->generate($this->owner(), self::D);
        $this->assertSame([2, 'Owner', '2026-12-01 22:30:00'], [$second['times_generated'], $second['generated_by'], $second['generated_at']]);
        $this->assertSame(1, DB::table('daily_reports')->count(), 'one row per date');
        $this->rep->generate($this->staff(), self::D);
        $this->assertSame(3, $this->rep->last(self::D)['times_generated']);
    }

    public function test_reopening_shows_exactly_what_was_generated_even_after_the_figures_changed(): void
    {
        $this->rep->generate($this->staff(), self::D);
        $this->nowIs('2026-12-01 23:00:00');
        $cat = DB::table('expense_categories')->value('id');
        app(ExpenseService::class)->add($this->staff(), ['category_id' => $cat, 'description' => 'Late', 'amount' => 500, 'method' => 'cash']);
        $saved = $this->rep->last(self::D);
        $this->assertSame(100, $saved['report']['expenses'], 'the saved report is NOT recomputed');
        $this->assertTrue($saved['outdated'], 'but it says the figures changed');
        $this->assertSame(600, $this->rep->build(self::D)['expenses']);
        $again = $this->rep->generate($this->staff(), self::D);
        $this->assertSame(600, $again['report']['expenses']);
        $this->assertFalse($again['outdated']);
    }

    public function test_a_new_cash_count_or_adjustment_after_the_report_makes_it_outdated(): void
    {
        $this->rep->generate($this->staff(), self::D);
        $this->assertFalse($this->rep->last(self::D)['outdated']);
        app(CashService::class)->count($this->staff(), self::D, ['1000' => 1]);
        $this->assertTrue($this->rep->last(self::D)['outdated']);
        $this->rep->generate($this->staff(), self::D);
        app(CashService::class)->addMovement($this->staff(), self::D, 'removed', 10, 'x');
        $this->assertTrue($this->rep->last(self::D)['outdated']);
    }

    public function test_each_date_has_its_own_report(): void
    {
        $this->rep->generate($this->staff(), self::D);
        $this->nowIs('2026-12-02 09:00:00');
        $this->rep->generate($this->staff(), self::NEXT);
        $this->assertSame(2, DB::table('daily_reports')->count());
        $this->assertSame(100, $this->rep->last(self::NEXT)['report']['booking_collections']);
        $this->assertSame(2500, $this->rep->last(self::D)['report']['booking_collections']);
        $this->assertSame(1, $this->rep->last(self::D)['times_generated']);
    }

    public function test_future_and_bad_dates_are_refused_and_pos_operators_cannot_generate(): void
    {
        foreach (['2026-12-02', 'nope'] as $bad) {
            try {
                $this->rep->generate($this->staff(), $bad);
                $this->fail("accepted {$bad}");
            } catch (BookingException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(HttpException::class);
        $this->rep->generate($this->pos(), self::D);
    }

    public function test_payment_methods_are_short_lines_that_open_to_a_breakdown(): void
    {
        $this->actingAs($this->staff())->post('/reports/daily', ['date' => self::D]);
        $day = $this->actingAs($this->staff())->get('/reports/daily?date='.self::D)->assertOk()->getContent();
        $this->assertStringContainsString('class="mlist"', $day);
        $this->assertStringContainsString('<details>', $day, 'a method with money opens to its breakdown');
        $this->assertStringContainsString('bKash', $day);
        $this->assertStringNotContainsString('<th>Refunds</th>', $day, 'the wide five-column table is gone');

        $range = $this->actingAs($this->owner())->get('/reports?from='.self::D.'&to='.self::D)->assertOk()->getContent();
        $this->assertStringContainsString('class="mlist"', $range);
        $this->assertGreaterThanOrEqual(1, substr_count($range, '<details>'));
        $this->assertStringContainsString('No activity', $range, 'a method nobody used is one quiet line');
        foreach (['Cash', 'bKash', 'Nagad', 'Card', 'Bank / other', 'Online (gateway)'] as $m) {
            $this->assertStringContainsString($m, $range);
        }
        $this->assertStringNotContainsString('<th>Expenses</th>', $range);
    }

    public function test_the_daily_report_page(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->get('/reports/daily?date=2026-12-01')->assertOk()->assertSee('No report has been generated');
        $this->actingAs($s)->post('/reports/daily', ['date' => '2026-12-01'])->assertRedirect('/reports/daily?date=2026-12-01');
        $this->actingAs($s)->get('/reports/daily?date=2026-12-01')->assertSee('Generated 1 time(s)')->assertSee('Booking sales value')->assertSee('Refunds (not an expense)')->assertSee('Kept from voided bookings')->assertSee('৳2,450')->assertSee('Cleaning');
        $this->actingAs($this->owner())->post('/reports/daily', ['date' => '2026-12-01']);
        $this->actingAs($s)->get('/reports/daily?date=2026-12-01')->assertSee('Generated 2 time(s)');
        $this->actingAs($this->pos())->get('/reports/daily')->assertForbidden();
    }

    public function test_the_reports_page_needs_reports_finance_and_shows_all_figures_separately(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->get('/reports')->assertForbidden();
        $this->actingAs($this->owner())->get('/reports?from=2026-12-01&to=2026-12-02')->assertOk()->assertSee('Booking sales value')->assertSee('Booking collections')->assertSee('Booking outstanding')->assertSee('Retail sales')->assertSee('Retail collections')->assertSee('Refunds')->assertSee('Expenses')->assertSee('Physical cash movement')->assertSee('By payment method')->assertSee('bKash');
        app(PermissionService::class)->setUserOverride($this->owner(), $s, 'reports.finance', true);
        $this->actingAs($s)->get('/reports')->assertOk();
    }

    public function test_csv_downloads_are_formula_injection_safe_and_cover_the_range(): void
    {
        $this->nowIs('2026-12-01 20:00:00');
        $this->bookSlot($this->staff(), '2026-12-08', 14, 500, ['mobile' => '01777777777', 'name' => '=HYPERLINK("http://evil","x")']);
        $o = $this->owner();
        $r = $this->actingAs($o)->get('/reports/export.csv?type=bookings&from=2026-12-01&to=2026-12-31')->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('bookings-2026-12-01-to-2026-12-31.csv', $r->headers->get('Content-Disposition'));
        $csv = $r->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);
        $this->assertStringContainsString('Code,"Match date"', $csv);
        foreach (['payments' => 'Booking,"Received at"', 'sales' => 'Sale,"Sold at"', 'expenses' => '"Spent at",Category'] as $type => $head) {
            $this->assertStringContainsString($head, $this->actingAs($o)->get("/reports/export.csv?type={$type}&from=2026-12-01&to=2026-12-31")->assertOk()->getContent(), $type);
        }
        $this->actingAs($o)->get('/reports/export.csv?type=users&from=2026-12-01&to=2026-12-31')->assertNotFound();
        $this->actingAs($this->staff())->get('/reports/export.csv?type=bookings')->assertForbidden();
    }

    public function test_the_csv_cell_guard(): void
    {
        foreach (['=1+1', '+1', '-1', '@sum', "\tx", "\rx"] as $v) {
            $this->assertSame("'{$v}", ExportService::safe($v));
        }
        $this->assertSame('plain', ExportService::safe('plain'));
        $this->assertSame('', ExportService::safe(null));
        $this->assertSame('12', ExportService::safe(12));
    }

    public function test_the_range_is_limited_to_a_year_and_swapped_if_backwards(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->get('/reports?from=2020-01-01&to=2026-12-01')->assertOk()->assertSee('value="2025-11-30"', false);
        $this->actingAs($o)->get('/reports?from=2026-12-01&to=2026-11-25')->assertOk()->assertSee('value="2026-11-25"', false);
    }

    public function test_the_dashboard_shows_todays_collection_first(): void
    {
        $this->nowIs('2026-12-01 22:00:00');
        $r = $this->actingAs($this->staff())->get('/dashboard?tab=money')->assertOk();
        $html = $r->getContent();
        $this->assertLessThan(strpos($html, 'Today’s sales value'), strpos($html, 'Today’s collection'), "today's collection is the first card (R19)");
        $r->assertSee('৳2,450')->assertSee('refunds −৳400')->assertSee('Payments due');
        $this->actingAs($this->pos())->get('/dashboard?tab=money')->assertOk()->assertDontSee('Today’s collection');
    }
}
