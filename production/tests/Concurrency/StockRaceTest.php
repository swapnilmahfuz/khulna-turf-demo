<?php

namespace Tests\Concurrency;

use App\Services\Retail\ProductService;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\Concerns\RealDatabase;
use Tests\Support\ParallelRunner;
use Tests\TestCase;

/** Real parallel PHP processes against the real database: stock can never go negative and nothing is sold twice. */
class StockRaceTest extends TestCase
{
    use Fixtures, RealDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRealDatabase();
    }

    protected function tearDown(): void
    {
        $this->tearDownRealDatabase();
        parent::tearDown();
    }

    private function product(string $name, int $price, int $stock): int
    {
        return app(ProductService::class)->create($this->owner(), ['name' => $name, 'price' => $price, 'stock' => $stock]);
    }

    private function sale(int $userId, array $items, ?string $key = null): array
    {
        return ['sale', ['user_id' => $userId, 'input' => ['request_key' => $key ?? $this->uuid(), 'items' => $items, 'method' => 'cash']]];
    }

    private function ok(array $r): array
    {
        return array_values(array_filter($r, fn ($x) => $x['ok'] === true));
    }

    private function codes(array $r): array
    {
        return array_values(array_map(fn ($x) => $x['code'], array_filter($r, fn ($x) => $x['ok'] === false)));
    }

    public function test_two_checkouts_for_the_last_item_one_wins(): void
    {
        $ball = $this->product('Football', 800, 1);
        [$a, $b] = [$this->staff(), $this->pos()];
        $r = ParallelRunner::run([$this->sale($a->id, [['product_id' => $ball, 'qty' => 1]]), $this->sale($b->id, [['product_id' => $ball, 'qty' => 1]])]);
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(['OUT_OF_STOCK'], $this->codes($r));
        $this->assertSame(0, (int) DB::table('products')->find($ball)->stock_qty);
        $this->assertSame(1, DB::table('retail_sales')->count());
        $this->assertSame(1, DB::table('stock_movements')->where('reason', 'sale')->count());
        $this->assertSame(1, DB::table('retail_payments')->count());
    }

    public function test_eight_checkouts_of_one_item_when_five_are_in_stock_exactly_five_sell(): void
    {
        $ball = $this->product('Football', 800, 5);
        $users = array_map(fn () => $this->staff(), range(1, 8));
        $r = ParallelRunner::run(array_map(fn ($u) => $this->sale($u->id, [['product_id' => $ball, 'qty' => 1]]), $users));
        $this->assertCount(5, $this->ok($r), json_encode($r));
        $this->assertSame(array_fill(0, 3, 'OUT_OF_STOCK'), $this->codes($r));
        $this->assertSame(0, (int) DB::table('products')->find($ball)->stock_qty);
        $this->assertSame(5, DB::table('retail_sales')->count());
        $this->assertSame(5, (int) DB::table('stock_movements')->where('reason', 'sale')->sum(DB::raw('-`change`')));
    }

    public function test_the_same_sale_submitted_five_times_at_once_is_one_sale_and_stock_goes_down_once(): void
    {
        $ball = $this->product('Football', 800, 10);
        $u = $this->staff();
        $key = $this->uuid();
        $r = ParallelRunner::run(array_fill(0, 5, $this->sale($u->id, [['product_id' => $ball, 'qty' => 2]], $key)));
        $this->assertCount(5, $this->ok($r), json_encode($r));
        $this->assertCount(1, array_unique(array_map(fn ($x) => $x['sale']['id'], $this->ok($r))));
        $this->assertSame(1, DB::table('retail_sales')->count());
        $this->assertSame(8, (int) DB::table('products')->find($ball)->stock_qty);
    }

    public function test_carts_with_the_same_products_in_opposite_order_never_deadlock(): void
    {
        $a = $this->product('Football', 800, 20);
        $b = $this->product('Cap', 300, 20);
        $users = array_map(fn () => $this->staff(), range(1, 6));
        $jobs = [];
        foreach ($users as $i => $u) {
            $jobs[] = $this->sale($u->id, $i % 2 === 0 ? [['product_id' => $a, 'qty' => 1], ['product_id' => $b, 'qty' => 1]] : [['product_id' => $b, 'qty' => 1], ['product_id' => $a, 'qty' => 1]]);
        }
        $r = ParallelRunner::run($jobs);
        $this->assertCount(6, $this->ok($r), json_encode($r));
        $this->assertSame([14, 14], [(int) DB::table('products')->find($a)->stock_qty, (int) DB::table('products')->find($b)->stock_qty]);
    }

    public function test_a_two_product_cart_that_cannot_be_filled_takes_nothing_even_when_racing(): void
    {
        $ball = $this->product('Football', 800, 10);
        $cap = $this->product('Cap', 300, 1);
        $users = array_map(fn () => $this->staff(), range(1, 4));
        $r = ParallelRunner::run(array_map(fn ($u) => $this->sale($u->id, [['product_id' => $ball, 'qty' => 2], ['product_id' => $cap, 'qty' => 1]]), $users));
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame([8, 0], [(int) DB::table('products')->find($ball)->stock_qty, (int) DB::table('products')->find($cap)->stock_qty], 'the three that failed deducted nothing from the football either');
        $this->assertSame(1, DB::table('retail_sales')->count());
    }

    public function test_generating_the_daily_report_four_times_at_once_leaves_one_report_counted_four_times(): void
    {
        $users = array_map(fn () => $this->staff(), range(1, 4));
        $date = app(BusinessClock::class)->today();
        $r = ParallelRunner::run(array_map(fn ($u) => ['report', ['user_id' => $u->id, 'date' => $date]], $users));
        $this->assertCount(4, $this->ok($r), json_encode($r));
        $this->assertSame(1, DB::table('daily_reports')->count());
        $this->assertSame(4, (int) DB::table('daily_reports')->value('times_generated'));
        $this->assertSame([1, 2, 3, 4], collect($this->ok($r))->pluck('report')->sort()->values()->all());
    }

    public function test_two_people_setting_the_starting_cash_at_once_leave_one_row_and_both_are_audited(): void
    {
        $a = $this->staff();
        $b = $this->owner();
        $date = app(BusinessClock::class)->today();
        $r = ParallelRunner::run([['opening', ['user_id' => $a->id, 'date' => $date, 'amount' => 500]], ['opening', ['user_id' => $b->id, 'date' => $date, 'amount' => 700]]]);
        $this->assertCount(2, $this->ok($r), json_encode($r));
        $this->assertSame(1, DB::table('cash_openings')->count());
        $this->assertContains((int) DB::table('cash_openings')->value('amount'), [500, 700]);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'cash.opening')->count());
    }
}
