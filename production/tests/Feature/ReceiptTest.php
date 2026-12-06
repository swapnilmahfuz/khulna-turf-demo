<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Retail\ProductService;
use App\Services\Retail\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The receipt page: one good-looking card, a JPG made from it in the browser, and the 80 mm print. */
class ReceiptTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
    }

    /** Reads the data the JPG is drawn from, exactly as the browser does. */
    private function card(string $html): array
    {
        $this->assertSame(1, preg_match('/id="rc"[^>]*data-card="([^"]*)"/', $html, $m), 'the card data is on the page');

        return json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_receipt_has_share_download_and_print_buttons_and_a_card(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'Rahim Uddin']);
        $html = $this->actingAs($s)->get("/bookings/{$b->code}/receipt")->assertOk()->getContent();
        foreach (['id="share"', 'id="download"', 'id="print"', 'Share image (JPG)', 'Download JPG', 'class="rc-head"', 'Confirmed'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $card = $this->card($html);
        $this->assertSame($b->code, $card['code']);
        $this->assertSame('Rahim Uddin', $card['name']);
        $this->assertTrue($card['qr'], 'the picture knows to draw the QR, which it takes from the page image');
        $this->assertFalse($card['voided']);
        $labels = array_column($card['rows'], 0);
        $this->assertSame(['Price', 'Total', 'Paid (cash)', 'Due'], $labels);
        $this->assertStringContainsString('৳', $card['rows'][1][1]);
        $this->assertStringContainsString($b->code, $card['text'], 'the text that goes with a shared picture names the booking');
        $this->assertStringNotContainsString('01711111111', $card['text'], 'the mobile number is not in the share text');
    }

    public function test_the_card_data_never_repeats_the_qr_picture_and_survives_odd_names(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'O"Neil <b>&</b> Co']);
        $html = $this->actingAs($s)->get("/bookings/{$b->code}/receipt")->assertOk()->getContent();
        $card = $this->card($html);
        $this->assertSame('O"Neil <b>&</b> Co', $card['name']);
        $this->assertStringNotContainsString('<b>&</b>', $html, 'the name is escaped on the page');
        preg_match('/data-card="([^"]*)"/', $html, $m);
        $this->assertStringNotContainsString('base64', $m[1], 'the big QR picture is not copied into the data');
    }

    public function test_a_voided_receipt_says_voided_and_the_picture_gets_the_stamp(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        DB::table('bookings')->where('id', $b->id)->update(['status' => 'voided']);
        $html = $this->actingAs($s)->get('/bookings/'.Booking::find($b->id)->code.'/receipt')->assertOk()->getContent();
        $this->assertStringContainsString('class="rc void"', $html);
        $card = $this->card($html);
        $this->assertTrue($card['voided']);
        $this->assertSame('Voided', $card['status']);
    }

    public function test_the_shop_receipt_uses_the_same_card_without_a_qr(): void
    {
        $ball = app(ProductService::class)->create($this->owner(), ['name' => 'Football', 'price' => 800, 'stock' => 10, 'category' => 'Balls']);
        $sale = app(SaleService::class)->checkout($this->staff(), ['request_key' => $this->uuid(), 'items' => [['product_id' => $ball, 'qty' => 2]], 'method' => 'cash', 'discount' => 100]);
        $html = $this->actingAs($this->staff())->get("/pos/sales/{$sale['code']}/receipt")->assertOk()->getContent();
        foreach (['id="share"', 'id="download"', 'Shop receipt'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('id="rc-qr"', $html);
        $card = $this->card($html);
        $this->assertFalse($card['qr']);
        $this->assertSame('Football', $card['rows'][0][0]);
        $this->assertSame('2 × 800', $card['rows'][0][3]);
        $this->assertContains('Discount', array_column($card['rows'], 0));
    }

    public function test_receipt_pages_load_nothing_from_other_sites(): void
    {
        $css = file_get_contents(public_path('css/receipt.css'));
        $this->assertStringNotContainsString('http', $css);
        $js = file_get_contents(public_path('js/receipt.js'));
        $this->assertDoesNotMatchRegularExpression('#https?://#', $js);
        foreach (['dm-sans-latin-400-normal', 'manrope-latin-800-normal'] as $f) {
            $this->assertFileExists(public_path("fonts/$f.woff2"));
        }
    }
}
