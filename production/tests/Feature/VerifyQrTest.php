<?php

namespace Tests\Feature;

use App\Services\Booking\BookingService;
use App\Support\Qr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R30: strangers see only code, date, slot, status. Staff and Owner see everything and get a Verify QR option. */
class VerifyQrTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        RateLimiter::clear('verify');
    }

    public function test_a_stranger_sees_only_code_date_slot_and_status(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500, ['name' => 'Secret Customer']);
        $r = $this->get("/v/{$b->verify_token}")->assertOk();
        $page = preg_replace('/\?v=[0-9a-f]+/', '', $r->getContent());   // the file fingerprints are random hex and could contain digits like 2600
        $r->assertSee($b->code)->assertSee('Sat 5 Dec 2026')->assertSee('7:30 pm – 9:00 pm')->assertSee('Balance due');
        foreach (['Secret Customer', '01711111111', '2,600', '2600', '2,100', '500', 'Authorize entry', 'Total'] as $private) {
            $this->assertStringNotContainsString($private, strip_tags($page), $private);
        }
    }

    public function test_the_four_statuses(): void
    {
        $s = $this->staff();
        $due = $this->bookSlot($s, '2026-12-05', 14, 500);
        $paid = $this->bookSlot($s, '2026-12-05', 15, 2600, ['mobile' => '01722222222']);
        $void = $this->bookSlot($s, '2026-12-05', 16, 500, ['mobile' => '01733333333']);
        $this->setPin();
        app(BookingService::class)->void($s, $void->code, 'x', '482913');
        $this->get("/v/{$due->verify_token}")->assertSee('Balance due');
        $this->get("/v/{$paid->verify_token}")->assertSee('Fully paid');
        $this->get("/v/{$void->verify_token}")->assertSee('Void');
    }

    public function test_a_bad_token_is_404_and_the_token_is_not_the_booking_id(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->get('/v/'.str_repeat('a', 32))->assertNotFound();
        $this->get('/v/short')->assertNotFound();
        $this->get("/v/{$b->id}")->assertNotFound();
        $this->get('/v/'.str_repeat('a', 31).'!')->assertNotFound();
    }

    public function test_staff_see_the_full_details_and_the_entry_button_only_when_paid(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'Rahim Uddin']);
        $r = $this->actingAs($s)->get("/v/{$b->verify_token}")->assertOk();
        $r->assertSee('Rahim Uddin')->assertSee('01711111111')->assertSee('Total ৳2,600')->assertSee('Due ৳2,100')->assertSee('Collect ৳2,100 first.')->assertDontSee('Authorize entry');
        app(BookingService::class)->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 2100, 'method' => 'cash']);
        $this->actingAs($s)->get("/v/{$b->verify_token}")->assertSee('Authorize entry');
        $this->actingAs($this->owner())->get("/v/{$b->verify_token}")->assertSee('Authorize entry');
    }

    public function test_a_pos_operator_logged_in_still_gets_only_the_limited_view(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500, ['name' => 'Secret Customer']);
        $this->actingAs($this->pos())->get("/v/{$b->verify_token}")->assertOk()->assertDontSee('Secret Customer')->assertDontSee('01711111111');
    }

    public function test_the_public_page_is_rate_limited_to_30_per_minute_per_address(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        for ($i = 0; $i < 30; $i++) {
            $this->get("/v/{$b->verify_token}")->assertOk();
        }
        $this->get("/v/{$b->verify_token}")->assertStatus(429);
    }

    public function test_verify_qr_finds_a_booking_by_code_by_token_and_by_the_whole_qr_address(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $this->actingAs($s)->get('/verify')->assertOk()->assertSee('Scan with the camera');
        $this->actingAs($s)->post('/verify', ['q' => $b->code])->assertRedirect("/v/{$b->verify_token}");
        $this->actingAs($s)->post('/verify', ['q' => strtolower($b->code)])->assertRedirect("/v/{$b->verify_token}");
        $this->actingAs($s)->post('/verify', ['q' => $b->verify_token])->assertRedirect("/v/{$b->verify_token}");
        $this->actingAs($s)->post('/verify', ['q' => "https://kturf.bd/v/{$b->verify_token}"])->assertRedirect("/v/{$b->verify_token}");
        $this->actingAs($s)->from('/verify')->post('/verify', ['q' => 'KT-424242'])->assertSessionHasErrors('q');
        $this->actingAs($this->owner())->get('/verify')->assertOk();
    }

    public function test_the_verify_page_is_for_staff_and_owner_only(): void
    {
        $this->actingAs($this->pos())->get('/verify')->assertForbidden();
        $this->actingAs($this->pos())->post('/verify', ['q' => 'KT-000001'])->assertForbidden();
    }

    public function test_the_qr_on_the_receipt_encodes_the_public_page_address(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $uri = Qr::dataUri(route('verify.public', $b->verify_token));
        $this->assertStringContainsString($uri, $this->actingAs($s)->get("/bookings/{$b->code}/receipt")->getContent());
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        $this->assertNotSame($uri, Qr::dataUri(route('verify.public', str_repeat('b', 32))), 'every booking has its own QR');
    }
}
