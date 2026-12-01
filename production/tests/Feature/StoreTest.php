<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Feed\FeedService;
use App\Services\PermissionService;
use App\Services\Retail\ProductService;
use App\Services\Retail\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->root = sys_get_temp_dir().'/kt-store-'.bin2hex(random_bytes(4));
        mkdir($this->root);
        config(['feed.root' => $this->root]);
        $this->nowIs('2026-12-02 10:00:00');
    }

    protected function tearDown(): void
    {
        shell_exec('rm -rf '.escapeshellarg($this->root));
        parent::tearDown();
    }

    private function product(string $name = 'Football', int $price = 800, int $stock = 10, string $category = 'Balls', bool $show = true, bool $photo = true): int
    {
        return app(ProductService::class)->create($this->owner(), ['name' => $name, 'price' => $price, 'stock' => $stock, 'category' => $category], $photo ? UploadedFile::fake()->image('p.jpg', 600, 600) : null, $show);
    }

    private function files(): array
    {
        $out = [];
        if (is_dir($this->root.'/store')) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root.'/store', \FilesystemIterator::SKIP_DOTS)) as $f) {
                $out[] = $f->getPathname();
            }
        }

        return $out;
    }

    public function test_a_product_is_hidden_from_the_website_until_the_owner_ticks_it(): void
    {
        $this->product('Hidden cap', 300, 5, 'Caps', false, false);
        $this->product('Shown ball', 800, 5, 'Balls', true, true);
        $this->get('/store')->assertOk()->assertSee('Shown ball')->assertDontSee('Hidden cap');
        $id = (int) DB::table('products')->where('name', 'Hidden cap')->value('id');
        app(ProductService::class)->setSite($this->owner(), $id, true);
        $this->get('/store')->assertSee('Hidden cap');
        app(ProductService::class)->setActive($this->owner(), $id, false);   // hidden from the POS too: gone from the website
        $this->get('/store')->assertDontSee('Hidden cap');
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.site']);
    }

    public function test_the_public_sees_name_price_photo_and_available_or_sold_out_only(): void
    {
        $a = $this->product('Football', 800, 10, 'Balls');
        $this->product('Water bottle', 40, 0, 'Drinks', true, false);
        $path = DB::table('products')->where('id', $a)->value('photo_path');
        $this->assertMatchesRegularExpression('#^store/2026/12/[0-9a-f]{32}\.jpg$#', $path);
        $html = $this->get('/store')->assertOk()->assertSee('Football')->assertSee('৳800')->assertSee('Available')->assertSee('Water bottle')->assertSee('Sold out')->assertSee('uploads/'.$path, false)->getContent();
        $sku = DB::table('products')->where('id', $a)->value('sku');
        $this->assertStringNotContainsString($sku, $html, 'no SKU');
        $this->assertDoesNotMatchRegularExpression('/\b10\b.{0,40}(in stock|left|pcs)/i', $html);
        $this->assertStringNotContainsString('stock_qty', $html);
        $this->assertStringContainsString('Store', $this->get('/')->getContent(), 'a Store tab in the public menu');
    }

    public function test_the_website_shares_the_stock_of_the_shop_register(): void
    {
        $id = $this->product('Football', 800, 2);
        $this->get('/store')->assertSee('Available');
        app(SaleService::class)->checkout($this->staff(), ['request_key' => $this->uuid(), 'items' => [['product_id' => $id, 'qty' => 2]], 'method' => 'cash']);
        $this->get('/store')->assertSee('Sold out')->assertDontSee('Available');
        app(ProductService::class)->adjust($this->owner(), $id, 5, 'restock');
        $this->get('/store')->assertSee('Available');
    }

    public function test_the_category_filter_and_empty_store(): void
    {
        $this->get('/store')->assertOk()->assertSee('getting ready');
        $this->product('Football', 800, 3, 'Balls');
        $this->product('Cola', 40, 3, 'Drinks', true, false);
        $this->get('/store')->assertSee('Football')->assertSee('Cola');
        $this->get('/store?category=Drinks')->assertSee('Cola')->assertDontSee('Football');
        $this->get('/store?category=Nope')->assertSee('Football')->assertSee('Cola');
    }

    public function test_a_product_name_cannot_inject_html_into_the_website(): void
    {
        $this->product('<script>alert(1)</script>', 100, 1, 'Balls', true, false);
        $html = $this->get('/store')->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_photos_are_replaced_and_removed_and_the_old_file_is_deleted(): void
    {
        $id = $this->product('Football');
        $first = DB::table('products')->where('id', $id)->value('photo_path');
        $this->assertCount(1, $this->files());
        app(ProductService::class)->setSite($this->owner(), $id, true, UploadedFile::fake()->image('b.png', 400, 400));
        $second = DB::table('products')->where('id', $id)->value('photo_path');
        $this->assertNotSame($first, $second);
        $this->assertSame([$this->root.'/'.$second], $this->files());
        app(ProductService::class)->setSite($this->owner(), $id, true, null, true);
        $this->assertSame([null, []], [DB::table('products')->where('id', $id)->value('photo_path'), $this->files()]);
        $this->get('/store')->assertSee('Football');   // shows with the placeholder ball
    }

    public function test_a_bad_photo_is_refused_and_leaves_nothing_behind(): void
    {
        $id = $this->product('Football', 800, 1, 'Balls', true, false);
        foreach ([UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;'), UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')] as $bad) {
            try {
                app(ProductService::class)->setSite($this->owner(), $id, true, $bad);
                $this->fail('accepted');
            } catch (BookingException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([null, []], [DB::table('products')->where('id', $id)->value('photo_path'), $this->files()]);
        // a duplicate name after a photo upload leaves no stray file either
        try {
            app(ProductService::class)->create($this->owner(), ['name' => 'Football', 'price' => 1], UploadedFile::fake()->image('d.jpg', 100, 100));
            $this->fail('duplicate accepted');
        } catch (BookingException) {
            $this->assertSame([], $this->files());
        }
    }

    public function test_the_owner_screen_saves_website_settings_and_staff_need_the_inventory_permission(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->post('/products', ['name' => 'Cap', 'price' => '250', 'stock' => '4', 'category' => 'Caps', 'photo' => UploadedFile::fake()->image('c.jpg', 300, 300), 'show_on_site' => '1'])->assertSessionHas('status');
        $id = (int) DB::table('products')->value('id');
        $this->assertSame([1, 1], [(int) DB::table('products')->where('id', $id)->value('show_on_site'), count($this->files())]);
        $this->actingAs($o)->get('/products')->assertOk()->assertSee('Show on website');
        $this->actingAs($o)->post("/products/{$id}/site", [])->assertSessionHas('status');   // the box was empty: hidden again
        $this->assertSame(0, (int) DB::table('products')->where('id', $id)->value('show_on_site'));
        $this->get('/store')->assertDontSee('Cap');
        $staff = $this->staff();
        $this->actingAs($staff)->post("/products/{$id}/site", ['show_on_site' => '1'])->assertForbidden();
        app(PermissionService::class)->setUserOverride($o, $staff, 'inventory.manage', true);
        $this->actingAs($staff)->post("/products/{$id}/site", ['show_on_site' => '1'])->assertSessionHas('status');
        $this->actingAs($this->pos())->post("/products/{$id}/site", ['show_on_site' => '1'])->assertForbidden();
    }

    public function test_the_picture_sweep_does_not_delete_a_product_photo(): void
    {
        $id = $this->product('Football');
        $path = DB::table('products')->where('id', $id)->value('photo_path');
        touch($this->root.'/'.$path, time() - 5 * 86400);
        $this->nowIs('2026-12-02 11:00:00');
        $this->assertSame(0, app(FeedService::class)->purgeExpired()['orphans']);
        $this->assertFileExists($this->root.'/'.$path);
        $stray = $this->root.'/store/2026/12/'.str_repeat('c', 32).'.jpg';
        file_put_contents($stray, 'x');
        touch($stray, time() - 5 * 86400);
        $this->assertSame(1, app(FeedService::class)->purgeExpired()['orphans']);
        $this->assertFileDoesNotExist($stray);
    }
}
