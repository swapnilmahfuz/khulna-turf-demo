<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\PermissionService;
use App\Services\Retail\ProductService;
use App\Services\Retail\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class RetailTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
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

    private function product(string $name = 'Football', int $price = 800, int $stock = 10, ?string $category = 'Balls'): int
    {
        return app(ProductService::class)->create($this->owner(), ['name' => $name, 'price' => $price, 'stock' => $stock, 'category' => $category]);
    }

    private function sell(array $items, array $o = [], $user = null): array
    {
        return app(SaleService::class)->checkout($user ?? $this->staff(), array_merge(['request_key' => $this->uuid(), 'items' => $items, 'method' => 'cash'], $o));
    }

    public function test_the_owner_adds_a_product_with_category_sku_and_an_opening_stock_movement(): void
    {
        $id = $this->product('Football', 800, 10, 'Balls');
        $p = DB::table('products')->find($id);
        $this->assertSame(['Football', 800, 10, 'P-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT), 1], [$p->name, (int) $p->price, (int) $p->stock_qty, $p->sku, (int) $p->is_active]);
        $this->assertSame('Balls', DB::table('product_categories')->where('id', $p->category_id)->value('name'));
        $m = DB::table('stock_movements')->where('product_id', $id)->first();
        $this->assertSame([10, 10, 'restock', $this->owner()->id], [(int) $m->change, (int) $m->balance_after, $m->reason, (int) $m->user_id]);
        $this->assertSame('Other', DB::table('product_categories')->where('id', DB::table('products')->find($this->product('Cap', 300, 0, null))->category_id)->value('name'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.create', 'subject_id' => $id]);
    }

    public function test_product_validation_and_permissions(): void
    {
        $svc = app(ProductService::class);
        $o = $this->owner();
        foreach ([['name' => ' ', 'price' => 5], ['name' => 'X', 'price' => 0], ['name' => 'X', 'price' => '1.5'], ['name' => 'X', 'price' => -3], ['name' => 'X', 'price' => 5, 'stock' => -1], ['name' => 'X', 'price' => 5, 'stock' => 'abc']] as $bad) {
            $this->assertSame('INVALID', $this->code(fn () => $svc->create($o, $bad)), json_encode($bad));
        }
        $first = $this->product('Football');
        $this->assertSame('INVALID', $this->code(fn () => $svc->create($o, ['name' => 'football', 'price' => 5])), 'no duplicate names (any letter case)');
        $this->assertSame('INVALID', $this->code(fn () => $svc->create($o, ['name' => 'Other', 'price' => 5, 'sku' => DB::table('products')->find($first)->sku])), 'no duplicate SKU');
        $this->expectException(HttpException::class);
        $svc->create($this->staff(), ['name' => 'Jersey', 'price' => 900]);
    }

    public function test_staff_can_manage_products_only_after_the_owner_grants_inventory_manage(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->get('/products')->assertForbidden();
        app(PermissionService::class)->setUserOverride($this->owner(), $staff, 'inventory.manage', true);
        $this->actingAs($staff)->get('/products')->assertOk();
    }

    public function test_stock_changes_are_movements_and_stock_never_goes_below_zero(): void
    {
        $svc = app(ProductService::class);
        $id = $this->product('Football', 800, 3);
        $this->assertSame(8, $svc->adjust($this->owner(), $id, 5, 'restock'));
        $this->assertSame(6, $svc->adjust($this->owner(), $id, '-2', 'adjustment', 'two were damaged'));
        $this->assertSame('INVALID', $this->code(fn () => $svc->adjust($this->owner(), $id, -7, 'adjustment', 'x')), 'would be -1');
        $this->assertSame('INVALID', $this->code(fn () => $svc->adjust($this->owner(), $id, -2, 'adjustment', '')), 'a reason is needed for an adjustment');
        $this->assertSame('INVALID', $this->code(fn () => $svc->adjust($this->owner(), $id, 0, 'restock')));
        $this->assertSame('INVALID', $this->code(fn () => $svc->adjust($this->owner(), $id, 'abc', 'restock')));
        $this->assertSame(6, (int) DB::table('products')->find($id)->stock_qty);
        $this->assertSame([3, 5, -2], DB::table('stock_movements')->where('product_id', $id)->orderBy('id')->pluck('change')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([3, 8, 6], DB::table('stock_movements')->where('product_id', $id)->orderBy('id')->pluck('balance_after')->map(fn ($v) => (int) $v)->all());
    }

    public function test_price_can_be_changed_and_old_sales_keep_their_price(): void
    {
        $id = $this->product('Football', 800, 10);
        $sale = $this->sell([['product_id' => $id, 'qty' => 1]]);
        app(ProductService::class)->updatePrice($this->owner(), $id, 900);
        $this->assertSame(800, (int) DB::table('retail_sale_items')->where('retail_sale_id', $sale['id'])->value('unit_price'));
        $this->assertSame(900, (int) DB::table('products')->find($id)->price);
        $this->assertSame('INVALID', $this->code(fn () => app(ProductService::class)->updatePrice($this->owner(), $id, 0)));
    }

    public function test_a_sale_deducts_stock_records_items_payment_movements_and_audit(): void
    {
        $ball = $this->product('Football', 800, 10);
        $cap = $this->product('Cap', 300, 5, 'Wear');
        $staff = $this->staff();
        $r = $this->sell([['product_id' => $ball, 'qty' => 2], ['product_id' => $cap, 'qty' => 1]], ['method' => 'bkash', 'reference' => 'TX55'], $staff);
        $this->assertTrue($r['created']);
        $this->assertSame(1900, $r['total']);
        $this->assertMatchesRegularExpression('/^RS-\d{6}$/', $r['code']);
        $s = DB::table('retail_sales')->find($r['id']);
        $this->assertSame([1900, 1900, 'completed', $staff->id, '2026-12-02 10:00:00'], [(int) $s->subtotal, (int) $s->total, $s->status, (int) $s->sold_by, $s->sold_at]);
        $this->assertSame([8, 4], [(int) DB::table('products')->find($ball)->stock_qty, (int) DB::table('products')->find($cap)->stock_qty]);
        $items = DB::table('retail_sale_items')->where('retail_sale_id', $r['id'])->orderBy('id')->get();
        $this->assertSame(['Football', DB::table('products')->find($ball)->sku, 800, 2, 1600], [$items[0]->name_snapshot, $items[0]->sku_snapshot, (int) $items[0]->unit_price, (int) $items[0]->qty, (int) $items[0]->line_total]);
        $pay = DB::table('retail_payments')->where('retail_sale_id', $r['id'])->first();
        $this->assertSame([1900, 'bkash', 'TX55'], [(int) $pay->amount, $pay->method, $pay->reference]);
        $mv = DB::table('stock_movements')->where('reference_type', 'retail_sale')->where('reference_id', $r['id'])->orderBy('id')->get();
        $this->assertSame([-2, 8, 'sale'], [(int) $mv[0]->change, (int) $mv[0]->balance_after, $mv[0]->reason]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'retail.sale', 'user_id' => $staff->id]);
    }

    public function test_the_price_comes_from_the_database_not_from_the_browser(): void
    {
        $id = $this->product('Football', 800, 10);
        $r = $this->sell([['product_id' => $id, 'qty' => 1, 'price' => 1, 'unit_price' => 1]]);
        $this->assertSame(800, $r['total']);
    }

    public function test_a_discount_in_whole_taka_and_the_total_stays_above_zero(): void
    {
        $id = $this->product('Football', 800, 10);
        $this->assertSame(700, $this->sell([['product_id' => $id, 'qty' => 1]], ['discount' => 100])['total']);
        $this->assertSame(1, $this->sell([['product_id' => $id, 'qty' => 1]], ['discount' => 799])['total']);
        foreach ([800, 900] as $d) {
            $this->assertSame('INVALID', $this->code(fn () => $this->sell([['product_id' => $id, 'qty' => 1]], ['discount' => $d])), "discount {$d}");
        }
        $this->assertSame(800, $this->sell([['product_id' => $id, 'qty' => 1]], ['discount' => '-5'])['total'], 'a negative discount is ignored as 0');
    }

    public function test_a_failed_sale_deducts_nothing_and_not_even_for_the_products_that_were_in_stock(): void
    {
        $ball = $this->product('Football', 800, 10);
        $cap = $this->product('Cap', 300, 1, 'Wear');
        $before = DB::table('stock_movements')->count();
        $this->assertSame('OUT_OF_STOCK', $this->code(fn () => $this->sell([['product_id' => $ball, 'qty' => 2], ['product_id' => $cap, 'qty' => 2]])));
        $this->assertSame([10, 1], [(int) DB::table('products')->find($ball)->stock_qty, (int) DB::table('products')->find($cap)->stock_qty]);
        $this->assertSame(0, DB::table('retail_sales')->count());
        $this->assertSame($before, DB::table('stock_movements')->count());
    }

    public function test_the_error_lists_which_products_are_short(): void
    {
        $cap = $this->product('Cap', 300, 1, 'Wear');
        try {
            $this->sell([['product_id' => $cap, 'qty' => 5]]);
            $this->fail('sold');
        } catch (BookingException $e) {
            $this->assertStringContainsString('Cap (only 1 left)', $e->getMessage());
            $this->assertSame(409, $e->status);
        }
    }

    public function test_cart_validation(): void
    {
        $id = $this->product('Football', 800, 10);
        $this->assertSame('INVALID', $this->code(fn () => $this->sell([])), 'empty cart');
        $this->assertSame('INVALID', $this->code(fn () => $this->sell([['product_id' => $id, 'qty' => 0]])), 'quantity 0 only');
        $this->assertSame('INVALID', $this->code(fn () => $this->sell([['product_id' => 999, 'qty' => 1]])), 'no such product');
        $this->assertSame('INVALID', $this->code(fn () => $this->sell([['product_id' => $id, 'qty' => 1]], ['request_key' => 'nope'])));
        $this->assertSame('REFERENCE_REQUIRED', $this->code(fn () => $this->sell([['product_id' => $id, 'qty' => 1]], ['method' => 'card'])));
        $this->assertSame('INVALID', $this->code(fn () => $this->sell([['product_id' => $id, 'qty' => 1]], ['method' => 'gold'])));
        $this->assertSame(0, DB::table('retail_sales')->count());
        $r = $this->sell([['product_id' => $id, 'qty' => '-2'], ['product_id' => $id, 'qty' => 2], ['product_id' => $id, 'qty' => 1], ['product_id' => '', 'qty' => '']]);
        $this->assertSame(2400, $r['total'], 'empty rows are skipped and the same product is added together');
    }

    public function test_a_hidden_product_cannot_be_sold(): void
    {
        $id = $this->product('Football', 800, 10);
        app(ProductService::class)->setActive($this->owner(), $id, false);
        $this->assertSame('INVALID', $this->code(fn () => $this->sell([['product_id' => $id, 'qty' => 1]])));
        app(ProductService::class)->setActive($this->owner(), $id, true);
        $this->assertTrue($this->sell([['product_id' => $id, 'qty' => 1]])['created']);
    }

    public function test_double_submit_with_the_same_request_key_makes_one_sale(): void
    {
        $id = $this->product('Football', 800, 10);
        $key = $this->uuid();
        $staff = $this->staff();
        $a = $this->sell([['product_id' => $id, 'qty' => 2]], ['request_key' => $key], $staff);
        $b = $this->sell([['product_id' => $id, 'qty' => 2]], ['request_key' => $key], $staff);
        $this->assertSame([$a['id'], false], [$b['id'], $b['created']]);
        $this->assertSame(1, DB::table('retail_sales')->count());
        $this->assertSame(8, (int) DB::table('products')->find($id)->stock_qty, 'stock was deducted once');
    }

    public function test_pos_operators_can_sell_but_not_manage_products(): void
    {
        $id = $this->product('Football', 800, 10);
        $pos = $this->pos();
        $this->assertTrue($this->sell([['product_id' => $id, 'qty' => 1]], [], $pos)['created']);
        $this->actingAs($pos)->get('/pos')->assertOk()->assertSee('Football');
        $this->actingAs($pos)->get('/products')->assertForbidden();
        $this->actingAs($pos)->get('/expenses')->assertForbidden();
        $this->actingAs($pos)->get('/cash')->assertForbidden();
        $this->actingAs($pos)->get('/reports')->assertForbidden();
    }

    public function test_the_sales_history_and_receipt_pages(): void
    {
        $ball = $this->product('Football', 800, 10);
        $staff = $this->staff();
        $pos = $this->pos();
        $mine = $this->sell([['product_id' => $ball, 'qty' => 1]], [], $pos);
        $other = $this->sell([['product_id' => $ball, 'qty' => 2]], ['discount' => 100], $staff);
        $this->actingAs($staff)->get('/pos/sales')->assertOk()->assertSee($mine['code'])->assertSee($other['code']);
        $this->actingAs($pos)->get('/pos/sales')->assertOk()->assertSee($mine['code'])->assertDontSee($other['code']);
        $this->actingAs($staff)->get("/pos/sales/{$other['code']}/receipt")->assertOk()->assertSee('Football')->assertSee('2 × 800')->assertSee('Discount')->assertSee('1,500');
        $this->actingAs($pos)->get("/pos/sales/{$other['code']}/receipt")->assertNotFound();
        $this->actingAs($pos)->get("/pos/sales/{$mine['code']}/receipt")->assertOk();
    }

    public function test_the_shop_screen_has_steppers_search_a_sticky_total_and_a_friendly_empty_state(): void
    {
        $staff = $this->staff();
        $empty = $this->actingAs($staff)->get('/pos')->assertOk()->getContent();
        $this->assertStringContainsString('No products yet', $empty);
        $this->assertStringNotContainsString('id="psearch"', $empty, 'nothing to search yet');
        $this->assertStringContainsString('id="complete" disabled', $empty, 'nothing to sell yet');

        $this->product('Football', 800, 10);
        $this->product('Cap', 300, 0, 'Wear');
        $html = $this->actingAs($staff)->get('/pos')->assertOk()->getContent();
        foreach (['id="psearch"', 'class="posbar"', 'data-step="-1"', 'data-step="1"', 'id="p-total"', 'id="p-sub"', 'id="p-disc"', '10 in stock', 'Out of stock', 'name="items[0][product_id]"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertSame(2, substr_count($html, 'class="prow'), 'one row per product');
        $this->assertStringContainsString('name="items[1][qty]"', $html);
        $this->assertSame(1, preg_match('#<div class="prow out".*?data-step="-1"[^>]*disabled#s', $html), 'the sold-out one cannot be stepped');
    }

    public function test_the_pos_page_checkout_through_the_form(): void
    {
        $ball = $this->product('Football', 800, 10);
        $cap = $this->product('Cap', 300, 5, 'Wear');
        $staff = $this->staff();
        $page = $this->actingAs($staff)->get('/pos')->assertOk()->assertSee('Football')->assertSee('Cap');
        preg_match('/name="request_key" value="([0-9a-f-]{36})"/', $page->getContent(), $m);
        $form = ['request_key' => $m[1], 'items' => [['product_id' => $ball, 'qty' => '2'], ['product_id' => $cap, 'qty' => '0']], 'method' => 'cash', 'discount' => '0'];
        $r = $this->actingAs($staff)->post('/pos/sales', $form);
        $code = DB::table('retail_sales')->value('code');
        $r->assertRedirect("/pos/sales/{$code}/receipt");
        $this->actingAs($staff)->post('/pos/sales', $form)->assertRedirect("/pos/sales/{$code}/receipt");
        $this->assertSame(1, DB::table('retail_sales')->count());
        $this->actingAs($staff)->post('/pos/sales', ['request_key' => $this->uuid(), 'items' => [['product_id' => $cap, 'qty' => '9']], 'method' => 'cash'])->assertSessionHasErrors('booking');
    }

    public function test_the_products_page_adds_changes_stock_and_hides(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->get('/products')->assertOk()->assertSee('Add a product');
        $this->actingAs($o)->post('/products', ['name' => 'Jersey', 'price' => '900', 'stock' => '12', 'category' => 'Wear', 'sku' => 'JRS-1'])->assertSessionHas('status', 'Product added.');
        $id = (int) DB::table('products')->where('sku', 'JRS-1')->value('id');
        $this->actingAs($o)->get('/products')->assertSee('Jersey')->assertSee('JRS-1')->assertSee('Wear');
        $this->actingAs($o)->post("/products/{$id}", ['price' => '950'])->assertSessionHas('status');
        $this->assertSame(950, (int) DB::table('products')->find($id)->price);
        $this->actingAs($o)->post("/products/{$id}/adjust", ['change' => '-2', 'reason' => 'adjustment', 'note' => 'damaged'])->assertSessionHas('status', 'Stock is now 10.');
        $this->actingAs($o)->post("/products/{$id}/adjust", ['change' => '-50', 'reason' => 'adjustment', 'note' => 'x'])->assertSessionHasErrors('booking');
        $this->actingAs($o)->post("/products/{$id}/active", ['active' => '0'])->assertSessionHas('status');
        $this->actingAs($this->staff())->get('/pos')->assertOk()->assertDontSee('Jersey');
        $this->actingAs($this->staff())->post("/products/{$id}", ['price' => '1'])->assertForbidden();
    }
}
