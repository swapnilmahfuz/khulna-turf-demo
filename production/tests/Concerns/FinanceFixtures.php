<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Services\Booking\BookingService;
use App\Services\Finance\ExpenseService;
use App\Services\Retail\ProductService;
use App\Services\Retail\SaleService;
use Illuminate\Support\Facades\DB;

/** The same day as the demo's daily-cash tests: 1 Dec (Tue) and 2 Dec 2026, built through the real services at real clock times. */
trait FinanceFixtures
{
    protected const D = '2026-12-01';

    protected const NEXT = '2026-12-02';

    /** @var array<string,Booking> */
    protected array $b = [];

    protected function buildDemoDay(): void
    {
        $staff = $this->staff();
        $svc = app(BookingService::class);
        $this->setPin();
        // A: match today (slot 12, ৳1,800): ৳500 cash in the morning, ৳300 bKash in the afternoon
        $this->nowIs('2026-12-01 10:00:00');
        $this->b['A'] = $this->bookSlot($staff, self::D, 12, 500, ['mobile' => '01711111111']);
        $this->nowIs('2026-12-01 11:00:00');
        $this->b['B'] = $this->bookSlot($staff, self::D, 13, 1000, ['mobile' => '01722222222']);     // ৳2,200, will be voided
        $this->nowIs('2026-12-01 12:00:00');
        $svc->void($staff, $this->b['B']->code, 'customer cancelled', '482913', ['amount' => 400, 'method' => 'cash', 'request_key' => $this->uuid()]);
        $this->nowIs('2026-12-01 15:00:00');
        $svc->collectPayment($staff, $this->b['A']->code, ['request_key' => $this->uuid(), 'amount' => 300, 'method' => 'bkash', 'reference' => 'TX1']);
        // C: match tomorrow: ৳700 cash at 23:30 today, ৳100 cash at 00:30 tomorrow
        $this->nowIs('2026-12-01 23:30:00');
        $this->b['C'] = $this->bookSlot($staff, self::NEXT, 12, 700, ['mobile' => '01733333333']);
        $this->nowIs('2026-12-02 00:30:00');
        $svc->collectPayment($staff, $this->b['C']->code, ['request_key' => $this->uuid(), 'amount' => 100, 'method' => 'cash']);
        // shop: two sales on the 1st
        $this->nowIs('2026-12-01 09:00:00');
        $w = app(ProductService::class)->create($this->owner(), ['name' => 'Water', 'price' => 200, 'stock' => 50, 'category' => 'Drinks']);
        $s = app(ProductService::class)->create($this->owner(), ['name' => 'Snack', 'price' => 150, 'stock' => 50, 'category' => 'Food']);
        $this->nowIs('2026-12-01 13:00:00');
        app(SaleService::class)->checkout($staff, ['request_key' => $this->uuid(), 'items' => [['product_id' => $w, 'qty' => 1]], 'method' => 'cash']);
        $this->nowIs('2026-12-01 14:00:00');
        app(SaleService::class)->checkout($staff, ['request_key' => $this->uuid(), 'items' => [['product_id' => $s, 'qty' => 1]], 'method' => 'card', 'reference' => 'C1']);
        // expenses
        $cat = DB::table('expense_categories')->where('name', 'Cleaning')->value('id');
        $this->nowIs('2026-12-01 16:00:00');
        $e = app(ExpenseService::class);
        $e->add($staff, ['category_id' => $cat, 'description' => 'Cleaning', 'amount' => 60, 'method' => 'cash']);
        $e->add($staff, ['category_id' => $cat, 'description' => 'Water', 'amount' => 40, 'method' => 'bkash', 'reference' => 'TX9']);
        $e->add($staff, ['category_id' => $cat, 'description' => 'Old', 'amount' => 99, 'method' => 'cash', 'date' => '2026-11-30']);
        $this->nowIs('2026-12-01 22:00:00');   // the end of day 1 (so a count / report of the 1st is allowed)
    }
}
