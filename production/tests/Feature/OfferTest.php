<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Booking\SlotService;
use App\Services\OfferService;
use App\Services\Online\FakeGateway;
use App\Services\Online\OnlineBookingService;
use App\Services\PermissionService;
use App\Services\PriceService;
use App\Services\Reports\RegisterExport;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R80: Offers: a fixed taka amount off the slots of the match dates of a period. */
class OfferTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private int $turf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs('2026-12-02 10:00:00');
        $this->turf = app(PriceService::class)->mainTurfId();
    }

    private function unlocked(?User $u = null): User
    {
        $u ??= $this->owner();
        $this->actingAs($u)->post('/prices/unlock', ['password' => 'owner-test-password'])->assertSessionHas('status');

        return $u;
    }

    private function offer(string $from = '2026-12-04', string $to = '2026-12-10', int $amount = 600, string $name = 'Winter offer', bool $all = true, array $per = []): int
    {
        $this->unlocked();

        return app(OfferService::class)->create($this->owner(), $this->turf, $name, $from, $to, $all, $amount, $per);
    }

    private function list(string $date, int $slot): int
    {
        return app(PriceService::class)->forDate($this->turf, $date, $slot);
    }

    private function fresh(): void
    {
        app(OfferService::class)->flush();
    }

    public function test_an_offer_takes_the_amount_off_the_slots_of_its_match_dates_only(): void
    {
        $this->offer('2026-12-04', '2026-12-06', 600);
        $rows = collect(app(SlotService::class)->forDate('2026-12-05'))->keyBy('slot_no');
        $list = $this->list('2026-12-05', 14);
        $this->assertSame([$list, 600, $list - 600, 'Winter offer'], [$rows[14]['list_price'], $rows[14]['offer'], $rows[14]['price'], $rows[14]['offer_name']]);
        foreach (['2026-12-03', '2026-12-07'] as $out) {
            $r = collect(app(SlotService::class)->forDate($out))->keyBy('slot_no')[14];
            $this->assertSame([0, $r['list_price']], [$r['offer'], $r['price']], "$out is outside the period");
        }
        foreach (['2026-12-04', '2026-12-06'] as $edge) {
            $this->assertSame(600, collect(app(SlotService::class)->forDate($edge))->firstWhere('slot_no', 3)['offer'], "$edge is inside (both ends count)");
        }
    }

    public function test_chosen_slots_get_their_own_amounts_and_the_others_get_nothing(): void
    {
        $this->offer('2026-12-04', '2026-12-10', 0, 'Evening', false, [13 => 300, 14 => 500]);
        $rows = collect(app(SlotService::class)->forDate('2026-12-05'))->keyBy('slot_no');
        $this->assertSame([300, 500, 0, 0], [$rows[13]['offer'], $rows[14]['offer'], $rows[12]['offer'], $rows[15]['offer']]);
    }

    public function test_where_two_offers_meet_the_bigger_one_wins_and_they_never_add_up(): void
    {
        $this->offer('2026-12-04', '2026-12-10', 600, 'All slots');
        $this->offer('2026-12-04', '2026-12-10', 0, 'Night', false, [14 => 800]);
        $rows = collect(app(SlotService::class)->forDate('2026-12-05'))->keyBy('slot_no');
        $this->assertSame([800, 'Night'], [$rows[14]['offer'], $rows[14]['offer_name']]);
        $this->assertSame([600, 'All slots'], [$rows[3]['offer'], $rows[3]['offer_name']]);
    }

    public function test_an_offer_can_never_make_a_slot_free(): void
    {
        $this->offer('2026-12-04', '2026-12-10', 900000);
        $r = collect(app(SlotService::class)->forDate('2026-12-05'))->firstWhere('slot_no', 14);
        $this->assertSame(1, $r['price'], 'at least one taka is always paid');
        $this->assertSame($r['list_price'] - 1, $r['offer']);
    }

    public function test_a_switched_off_or_removed_offer_stops_at_once_and_is_never_deleted(): void
    {
        $id = $this->offer();
        $svc = app(OfferService::class);
        $svc->setActive($this->owner(), $id, false);
        $this->assertSame(0, collect(app(SlotService::class)->forDate('2026-12-05'))->firstWhere('slot_no', 14)['offer']);
        $svc->setActive($this->owner(), $id, true);
        $this->assertSame(600, collect(app(SlotService::class)->forDate('2026-12-05'))->firstWhere('slot_no', 14)['offer']);
        $svc->remove($this->owner(), $id);
        $this->assertSame(0, collect(app(SlotService::class)->forDate('2026-12-05'))->firstWhere('slot_no', 14)['offer']);
        $this->assertNotNull(DB::table('offers')->where('id', $id)->value('removed_at'), 'the row stays for the history');
        $this->assertSame(['offer.create', 'offer.on', 'offer.off', 'offer.remove'], DB::table('audit_logs')->where('action', 'like', 'offer.%')->orderBy('id')->pluck('action')->sortBy(fn ($a) => array_search($a, ['offer.create', 'offer.on', 'offer.off', 'offer.remove']))->values()->all());
    }

    public function test_the_public_site_and_the_public_list_show_the_old_and_the_new_price_and_nothing_else(): void
    {
        $this->offer('2026-12-04', '2026-12-10', 600);
        $list = $this->list('2026-12-05', 14);
        $api = collect($this->getJson('/api/public/slots?date=2026-12-05')->json())->keyBy('slot_no');
        $this->assertSame([$list - 600, $list, 600], [$api[14]['price'], $api[14]['list_price'], $api[14]['offer']]);
        $page = $this->get('/?date=2026-12-05')->assertOk()->getContent();
        $this->assertStringContainsString('class="was">৳'.number_format($list), $page);
        $this->assertStringContainsString('৳600 OFF', $page);
        $this->assertStringNotContainsString('Winter offer', $page, 'the offer name is for the turf, not the public');
        $other = $this->get('/?date=2026-12-12')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="was"', $other, 'a date without an offer looks as before');
        $this->assertStringNotContainsString('Winter offer', json_encode($api->all()));
    }

    public function test_a_staff_booking_keeps_the_list_price_the_offer_and_the_total_and_a_staff_discount_comes_off_the_net(): void
    {
        $this->offer('2026-12-04', '2026-12-10', 600);
        $list = $this->list('2026-12-05', 14);
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->assertSame([$list, 600, 'Winter offer', 0, $list - 600], [$b->base_price, $b->offer_amount, $b->offer_name, $b->discount_amount, $b->total]);
        // a staff discount on top: 10 percent of the price AFTER the offer
        $owner = $this->owner();
        $hold = app(HoldService::class)->create($owner, '2026-12-05', 15);
        $b2 = app(BookingService::class)->confirm($owner, ['hold_id' => $hold['hold_id'], 'request_key' => (string) Str::uuid(), 'mobile' => '01722222222', 'name' => 'Karim', 'discount_type' => 'percent', 'discount_value' => 10, 'payment_amount' => 500, 'method' => 'cash']);
        $net = $this->list('2026-12-05', 15) - 600;
        $this->assertSame([600, intdiv($net * 10, 100), $net - intdiv($net * 10, 100)], [$b2->offer_amount, $b2->discount_amount, $b2->total]);
        // paying more than the total is still refused
        $hold = app(HoldService::class)->create($owner, '2026-12-05', 16);
        $this->assertSame('PAYMENT_INVALID', $this->code(fn () => app(BookingService::class)->confirm($owner, ['hold_id' => $hold['hold_id'], 'request_key' => (string) Str::uuid(), 'mobile' => '01733333333', 'name' => 'X', 'discount_type' => 'none', 'discount_value' => 0, 'payment_amount' => $this->list('2026-12-05', 16), 'method' => 'cash'])));
    }

    private function code(callable $f): ?string
    {
        try {
            $f();
        } catch (BookingException $e) {
            return $e->errorCode;
        }

        return null;
    }

    public function test_a_booking_made_before_the_offer_keeps_its_price_and_the_offer_does_not_touch_it(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $before = [$b->base_price, $b->offer_amount, $b->total];
        $this->offer('2026-12-04', '2026-12-10', 600);
        $b->refresh();
        $this->assertSame($before, [$b->base_price, $b->offer_amount, $b->total]);
        $this->assertSame(0, $b->offer_amount);
    }

    public function test_the_staff_booking_screens_show_the_struck_price_and_the_net_price(): void
    {
        $this->offer('2026-12-04', '2026-12-10', 600);
        $list = $this->list('2026-12-05', 14);
        $s = $this->staff();
        $this->actingAs($s)->get('/calendar?date=2026-12-05')->assertOk()->assertSee('<s>৳'.number_format($list).'</s>', false);
        $hold = app(HoldService::class)->create($s, '2026-12-05', 14);
        $page = $this->actingAs($s)->get('/bookings/create?hold='.$hold['hold_id'])->assertOk();
        $page->assertSee('Winter offer: ৳600 off')->assertSee('data-price="'.($list - 600).'"', false);
        $json = $this->actingAs($s)->getJson('/api/slots?date=2026-12-05')->json();
        $row = collect($json['slots'] ?? $json)->firstWhere('slot_no', 14);
        $this->assertSame([$list - 600, $list, 600], [$row['price'], $row['list_price'], $row['offer']]);
    }

    public function test_online_the_customer_pays_the_net_price_and_the_booking_shows_the_offer(): void
    {
        config(['payment.driver' => 'fake']);
        app(Settings::class)->set('online_booking_enabled', true, $this->owner());
        $this->offer('2026-12-04', '2026-12-10', 600);
        $list = $this->list('2026-12-05', 14);
        $q = app(OnlineBookingService::class)->quote('2026-12-05', 14);
        $this->assertSame([$list - 600, $list, 600], [$q['price'], $q['list_price'], $q['offer']]);
        $this->assertSame('refused', $this->code(fn () => app(OnlineBookingService::class)->start(['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim', 'mobile' => '01711111111', 'amount' => $list], '203.0.113.5')) === 'INVALID' ? 'refused' : 'ok', 'paying the list price is above the new total');
        $r = app(OnlineBookingService::class)->start(['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim', 'mobile' => '01711111111', 'amount' => 500], '203.0.113.5');
        $c = DB::table('online_checkouts')->where('token', $r['token'])->first();
        $this->assertSame([$list - 600, 600], [(int) $c->total, (int) $c->offer_amount]);
        FakeGateway::press($c->tran_id, 'success');
        $this->get(route('pay.success', $c->token));
        $b = DB::table('bookings')->where('slot_no', 14)->first();
        $this->assertSame([$list, 600, 'Winter offer', $list - 600, 500], [(int) $b->base_price, (int) $b->offer_amount, $b->offer_name, (int) $b->total, (int) $b->paid_total]);
    }

    public function test_the_offers_page_needs_the_prices_permission_and_the_password_unlock(): void
    {
        $this->actingAs($this->staff())->get('/offers')->assertForbidden();
        $this->actingAs($this->staff())->post('/offers', [])->assertForbidden();
        $o = $this->owner();
        $this->actingAs($o)->get('/offers')->assertOk()->assertSee('Prices and offers are locked');
        $form = ['name' => 'January 2027 offer', 'from' => '2027-01-01', 'to' => '2027-01-31', 'all_slots' => '1', 'amount' => 600];
        $this->actingAs($o)->post('/offers', $form)->assertSessionHasErrors('offer');
        $this->assertSame(0, DB::table('offers')->count(), 'nothing saved while locked');
        $this->unlocked($o);
        $this->actingAs($o)->post('/offers', $form)->assertSessionHas('status');
        $this->assertSame(1, DB::table('offers')->count());
        $this->actingAs($o)->get('/offers')->assertOk()->assertSee('January 2027 offer')->assertSee('৳600 off every slot')->assertSee('01.01.2027');
        // a Managing partner may too
        $p = $this->partner();
        $this->actingAs($p)->get('/offers')->assertOk();
        // staff who were given prices.edit one by one may as well
        $s = $this->staff();
        app(PermissionService::class)->setUserOverride($o, $s, 'prices.edit', true);
        $this->actingAs($s)->get('/offers')->assertOk();
    }

    public function test_the_offer_form_refuses_bad_input(): void
    {
        $o = $this->unlocked();
        $ok = ['name' => 'X', 'from' => '2026-12-04', 'to' => '2026-12-10', 'all_slots' => '1', 'amount' => 600];
        $this->actingAs($o)->post('/offers', array_merge($ok, ['name' => '']))->assertSessionHasErrors();
        $this->actingAs($o)->post('/offers', array_merge($ok, ['to' => '2026-12-01']))->assertSessionHasErrors('offer');
        $this->actingAs($o)->post('/offers', array_merge($ok, ['from' => '2025-01-01', 'to' => '2025-02-01']))->assertSessionHasErrors('offer');
        $this->actingAs($o)->post('/offers', array_merge($ok, ['amount' => 0]))->assertSessionHasErrors('offer');
        $this->actingAs($o)->post('/offers', array_merge($ok, ['amount' => -5]))->assertSessionHasErrors();
        $this->actingAs($o)->post('/offers', array_merge($ok, ['amount' => '12.5']))->assertSessionHasErrors();
        $this->actingAs($o)->post('/offers', array_merge($ok, ['to' => '2028-12-10']))->assertSessionHasErrors('offer');
        $this->actingAs($o)->post('/offers', ['name' => 'Y', 'from' => '2026-12-04', 'to' => '2026-12-10', 'slot_amount' => [1 => 0, 2 => 0]])->assertSessionHasErrors('offer');
        $this->assertSame(0, DB::table('offers')->count());
        $this->actingAs($o)->post('/offers', ['name' => 'Evening', 'from' => '2026-12-04', 'to' => '2026-12-10', 'slot_amount' => [13 => 300, 14 => 500, 15 => 0]])->assertSessionHas('status');
        $this->assertSame([13 => 300, 14 => 500], DB::table('offer_slots')->orderBy('slot_no')->pluck('amount', 'slot_no')->map(fn ($v) => (int) $v)->all());
    }

    public function test_the_register_and_the_exports_show_the_offer_and_what_it_cost(): void
    {
        $this->offer('2026-12-04', '2026-12-10', 600);
        $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $path = tempnam(sys_get_temp_dir(), 'kt').'.xlsx';
        file_put_contents($path, app(RegisterExport::class)->build());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $all = '';
        for ($i = 1; $i <= 12; $i++) {
            $all .= (string) $zip->getFromName("xl/worksheets/sheet$i.xml");
        }
        $strings = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($path);
        $text = html_entity_decode($all.$strings, ENT_QUOTES | ENT_XML1);
        $this->assertStringContainsString('Offers given (confirmed bookings)', $text);
        $this->assertStringContainsString('Offer ৳600 (Winter offer)', $text);
        $this->assertStringContainsString('>Offer<', $text, 'a column of its own in the Bookings sheet');
        // the booking page and the receipt say it
        $b = DB::table('bookings')->first();
        $this->actingAs($this->staff())->get('/bookings/'.$b->code)->assertOk()->assertSee('Offer (Winter offer)')->assertSee('−৳600');
    }
}
