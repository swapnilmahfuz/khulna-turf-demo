<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Sms\LogSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The whole flow through the real routes, as a logged-in Staff member. */
class BookingHttpTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        LogSmsGateway::$sent = [];
    }

    public function test_guests_cannot_reach_any_booking_route(): void
    {
        foreach (['/calendar', '/bookings/KT-000001', '/bookings/KT-000001/receipt', '/verify', '/bookings/create'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->getJson('/api/slots')->assertUnauthorized();
        $this->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 14])->assertUnauthorized();
        $this->postJson('/bookings/KT-000001/void', [])->assertUnauthorized();
    }

    public function test_the_calendar_shows_16_slots_prices_counts_and_hides_ended_slots_behind_a_button(): void
    {
        $s = $this->staff();
        $this->nowIs('2026-12-02 15:00:00');
        $r = $this->actingAs($s)->get('/calendar')->assertOk();
        $r->assertSee('Slots booked')->assertSee('Slots available')->assertSee('Show ended slots (10)');
        $html = $r->getContent();
        $this->assertSame(16, substr_count($html, 'data-slot="'));
        $this->assertSame(10, preg_match_all('/data-status="ended"\s+hidden/', $html), 'the 10 ended slots are hidden');
        $this->assertStringContainsString('max="2027-01-31"', $html, 'Staff see the 60-day limit in the date picker');
        $this->actingAs($this->owner())->get('/calendar')->assertOk()->assertDontSee('max="2027');
    }

    public function test_the_calendar_date_is_clamped_to_today_and_the_staff_limit(): void
    {
        $this->actingAs($this->staff())->get('/calendar?date=2026-11-01')->assertSee('value="2026-12-02"', false);
        $this->actingAs($this->staff())->get('/calendar?date=2027-05-05')->assertSee('value="2027-01-31"', false);
        $this->actingAs($this->owner())->get('/calendar?date=2027-05-05')->assertSee('value="2027-05-05"', false);
        $this->actingAs($this->staff())->get('/calendar?date=garbage')->assertOk()->assertSee('value="2026-12-02"', false);
    }

    public function test_the_slots_api_and_holds_api_speak_json_with_stable_error_codes(): void
    {
        $a = $this->staff();
        $b = $this->staff();
        $r = $this->actingAs($a)->getJson('/api/slots?date=2026-12-05')->assertOk();
        $this->assertCount(16, $r->json('slots'));
        $this->assertSame(['slot_no', 'start', 'end', 'next_day', 'price', 'list_price', 'offer', 'offer_name', 'hot', 'status', 'hold', 'booking', 'reservation', 'ended'], array_keys($r->json('slots.0')));
        $hold = $this->actingAs($a)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 14])->assertCreated();
        $this->assertSame(2600, $hold->json('price'));
        $this->assertSame('2026-12-02 10:05:00', $hold->json('expires_at'));
        $this->actingAs($b)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 14])->assertStatus(409)->assertJsonPath('error.code', 'SLOT_TAKEN');
        $this->actingAs($b)->postJson('/api/holds', ['date' => '2026-12-01', 'slot_no' => 14])->assertStatus(422)->assertJsonPath('error.code', 'PAST_SLOT');
        $this->actingAs($b)->postJson('/api/holds', ['date' => '2027-03-01', 'slot_no' => 14])->assertStatus(403)->assertJsonPath('error.code', 'BEYOND_LIMIT');
        $this->actingAs($b)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 17])->assertStatus(422);
        $this->actingAs($a)->deleteJson('/api/holds/'.$hold->json('hold_id'))->assertOk();
        $this->actingAs($b)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 14])->assertCreated();
    }

    public function test_customer_lookup_fills_the_name_by_mobile(): void
    {
        $s = $this->staff();
        $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'Karim']);
        $this->actingAs($s)->getJson('/api/customers/lookup?mobile=01711111111')->assertOk()->assertJson(['name' => 'Karim']);
        $this->actingAs($s)->getJson('/api/customers/lookup?mobile=01799999999')->assertOk()->assertJson(['name' => null]);
        $this->actingAs($s)->getJson('/api/customers/lookup?mobile=123')->assertStatus(422);
    }

    public function test_the_full_booking_flow_through_the_pages(): void
    {
        $s = $this->staff();
        $this->setPin();
        $this->actingAs($s)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 14])->assertCreated();
        $page = $this->actingAs($s)->get('/bookings/create')->assertOk()->assertSee('New booking')->assertSee('2026-12-05')->assertSee('7:30 pm');
        preg_match('/name="request_key" value="([0-9a-f-]{36})"/', $page->getContent(), $m);
        preg_match('/name="hold_id" value="(\d+)"/', $page->getContent(), $h);
        $form = ['hold_id' => $h[1], 'request_key' => $m[1], 'mobile' => '01711111111', 'name' => 'Rahim', 'discount_type' => 'none', 'discount_value' => '0', 'payment_amount' => '500', 'method' => 'cash'];
        $res = $this->actingAs($s)->post('/bookings', $form);
        $code = Booking::query()->firstOrFail()->code;
        $res->assertRedirect("/bookings/{$code}/receipt");
        // double submit of the same form: same booking
        $this->actingAs($s)->post('/bookings', $form)->assertRedirect("/bookings/{$code}/receipt");
        $this->assertSame(1, Booking::query()->count());

        $this->actingAs($s)->get("/bookings/{$code}")->assertOk()->assertSee('Balance due')->assertSee('Collect payment')->assertSee('Void booking')->assertDontSee('Authorize entry');
        $this->actingAs($s)->post("/bookings/{$code}/entry")->assertSessionHasErrors('booking');
        $this->actingAs($s)->post("/bookings/{$code}/payments", ['request_key' => $this->uuid(), 'amount' => '2100', 'method' => 'cash'])->assertRedirect("/bookings/{$code}");
        $this->actingAs($s)->get("/bookings/{$code}")->assertSee('Fully paid')->assertSee('Authorize entry')->assertSee('Watch login');
        $this->actingAs($s)->post("/bookings/{$code}/entry")->assertSessionHas('status', 'Entry authorized.');
        $this->actingAs($s)->post("/bookings/{$code}/entry")->assertSessionHasErrors('booking');
        $this->actingAs($s)->post("/bookings/{$code}/payments", ['request_key' => $this->uuid(), 'amount' => '1', 'method' => 'cash'])->assertSessionHasErrors('booking');
    }

    public function test_voiding_through_the_page_with_a_refund(): void
    {
        $s = $this->staff();
        $this->setPin();
        $b = $this->bookSlot($s, '2026-12-05', 14, 800);
        $this->actingAs($s)->post("/bookings/{$b->code}/void", ['reason' => 'rain', 'pin' => '111111'])->assertSessionHasErrors('booking');
        $this->actingAs($s)->post("/bookings/{$b->code}/void", ['reason' => 'rain', 'pin' => '482913', 'refund' => '1', 'refund_amount' => '300', 'refund_method' => 'cash', 'refund_key' => $this->uuid()])->assertSessionHas('status');
        $this->actingAs($s)->get("/bookings/{$b->code}")->assertSee('Void')->assertSee('Voided: rain')->assertSee('Refund ৳300')->assertDontSee('Collect payment');
        $this->assertSame(0, DB::table('slot_occupancies')->count());
    }

    public function test_the_receipt_shows_name_mobile_totals_and_a_qr_and_counts_the_print(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'Rahim Uddin']);
        $r = $this->actingAs($s)->get("/bookings/{$b->code}/receipt")->assertOk();
        $r->assertSee('Rahim Uddin')->assertSee('01711111111')->assertSee($b->code)->assertSee('7:30 pm – 9:00 pm')->assertSee('2,600')->assertSee('2,100')->assertSee('Printed 1×');
        $this->assertMatchesRegularExpression('#<img id="rc-qr" src="data:image/svg\+xml;base64,[A-Za-z0-9+/=]{200,}"#', $r->getContent());
        $this->assertStringNotContainsString('Watch live', $r->getContent(), 'no login before full payment');
    }

    public function test_the_receipt_of_a_fully_paid_booking_carries_the_watch_login_for_staff(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 2600);
        $w = DB::table('watch_credentials')->first();
        $this->actingAs($s)->get("/bookings/{$b->code}/receipt")->assertSee('Watch live')->assertSee($w->watch_id);
    }

    public function test_pos_operators_cannot_use_any_booking_page_or_api(): void
    {
        $pos = $this->pos();
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        foreach (['/calendar', '/api/slots', "/bookings/{$b->code}", "/bookings/{$b->code}/receipt", '/verify', '/bookings/create'] as $url) {
            $this->actingAs($pos)->get($url)->assertForbidden();
        }
        $this->actingAs($pos)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 15])->assertForbidden();
        $this->actingAs($pos)->post("/bookings/{$b->code}/payments", ['request_key' => $this->uuid(), 'amount' => '1', 'method' => 'cash'])->assertForbidden();
        $this->actingAs($pos)->post("/bookings/{$b->code}/void", ['reason' => 'x', 'pin' => '482913'])->assertForbidden();
        $this->actingAs($pos)->post("/bookings/{$b->code}/entry")->assertForbidden();
    }

    public function test_unknown_booking_codes_are_404(): void
    {
        $this->actingAs($this->staff())->get('/bookings/KT-999999')->assertNotFound();
        $this->actingAs($this->staff())->get('/bookings/KT-999999/receipt')->assertNotFound();
    }

    public function test_an_expired_hold_sends_the_user_back_to_the_calendar(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->get('/bookings/create')->assertRedirect('/calendar');
        $this->actingAs($s)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 14])->assertCreated();
        $this->nowIs('2026-12-02 10:05:00');
        $this->actingAs($s)->get('/bookings/create')->assertRedirect('/calendar');
    }

    public function test_refreshing_the_form_resumes_the_users_own_hold(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->postJson('/api/holds', ['date' => '2026-12-05', 'slot_no' => 14])->assertCreated();
        $this->nowIs('2026-12-02 10:02:00');
        $this->actingAs($s)->get('/bookings/create')->assertOk()->assertSee('data-seconds="180"', false);
    }
}
