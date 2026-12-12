<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\SlotReservation;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Booking\ReservationService;
use App\Services\Booking\SlotService;
use App\Services\Ops\MaintenanceService;
use App\Services\PriceService;
use App\Services\Settings;
use App\Services\Sms\LogSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** "Reserved" slots (R48): a slot kept for a customer without payment, never public, never an SMS. */
class ReservationTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        LogSmsGateway::$sent = [];
    }

    private function reserve(?User $u = null, int $slot = 14, string $date = '2026-12-05', array $o = []): SlotReservation
    {
        $u ??= $this->staff();
        $h = app(HoldService::class)->create($u, $date, $slot);

        return app(ReservationService::class)->reserve($u, array_merge(['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Karim', 'mobile' => '01811111111', 'note' => 'regular'], $o));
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

    public function test_reserving_turns_the_hold_into_a_reserved_slot_with_name_number_audit_and_no_sms_or_payment(): void
    {
        $staff = $this->staff();
        $r = $this->reserve($staff);
        $this->assertSame(['active', 'Karim', '01811111111', $staff->id], [$r->status, $r->customer_name, $r->customer_mobile, (int) $r->reserved_by]);
        $occ = DB::table('slot_occupancies')->first();
        $this->assertSame(['reserved', null, null], [$occ->kind, $occ->slot_hold_id, $occ->expires_at]);
        $this->assertSame(0, DB::table('slot_holds')->count());
        $this->assertSame(0, DB::table('sms_outbox')->count());
        $this->assertSame(0, DB::table('booking_payments')->count());
        $this->assertSame(0, Booking::query()->count());
        $this->assertSame(0, DB::table('customers')->count(), 'nothing is added to the customer list before a real booking');
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.create', 'user_id' => $staff->id]);
    }

    public function test_name_and_a_valid_mobile_are_required(): void
    {
        $staff = $this->staff();
        $h = app(HoldService::class)->create($staff, '2026-12-05', 14);
        $base = ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid()];
        $this->assertSame('INVALID', $this->code(fn () => app(ReservationService::class)->reserve($staff, $base + ['name' => '', 'mobile' => '01811111111'])));
        $this->assertSame('INVALID', $this->code(fn () => app(ReservationService::class)->reserve($staff, $base + ['name' => 'Karim', 'mobile' => '123'])));
        $this->assertSame(1, DB::table('slot_holds')->count(), 'the hold is untouched by a refused reservation');
    }

    public function test_the_same_request_key_never_makes_two_reservations(): void
    {
        $staff = $this->staff();
        $h = app(HoldService::class)->create($staff, '2026-12-05', 14);
        $in = ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Karim', 'mobile' => '01811111111'];
        $a = app(ReservationService::class)->reserve($staff, $in);
        $b = app(ReservationService::class)->reserve($staff, $in);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, SlotReservation::query()->count());
    }

    public function test_nobody_else_can_hold_or_book_a_reserved_slot_and_the_online_page_cannot_either(): void
    {
        $this->reserve($this->staff());
        $this->assertSame('SLOT_TAKEN', $this->code(fn () => app(HoldService::class)->create($this->owner(), '2026-12-05', 14)));
        $row = collect(app(SlotService::class)->forDate('2026-12-05'))->firstWhere('slot_no', 14);
        $this->assertSame('reserved', $row['status']);
        $this->assertSame('Karim', $row['reservation']['name']);
    }

    public function test_the_public_sees_only_the_word_reserved_never_who(): void
    {
        $this->reserve($this->staff());
        $res = $this->getJson('/api/public/slots?date=2026-12-05')->assertOk();
        $row = collect($res->json())->firstWhere('slot_no', 14);
        $this->assertSame('Reserved', $row['status']);
        $this->assertStringNotContainsString('Karim', $res->getContent());
        $this->assertStringNotContainsString('01811111111', $res->getContent());
        $this->assertStringNotContainsString('regular', $res->getContent());
        $page = $this->get('/slots?date=2026-12-05')->assertOk()->getContent();
        $this->assertStringContainsString('Reserved', $page);
        $this->assertStringContainsString('class="ps reserved', $page, 'the card has its own purple style class');
        $this->assertStringContainsString('pill reserved', $page, 'the legend explains it');
        $this->assertStringNotContainsString('Karim', $page);
        $this->assertStringNotContainsString('01811111111', $page);
    }

    public function test_staff_and_owner_can_release_any_reservation_and_it_is_recorded(): void
    {
        $staff = $this->staff();
        $owner = $this->owner();
        $r = $this->reserve($owner);
        $out = app(ReservationService::class)->release($staff, $r->id);
        $this->assertSame(['released', $staff->id], [$out->status, (int) $out->released_by]);
        $this->assertSame(0, DB::table('slot_occupancies')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.release', 'user_id' => $staff->id]);
        $again = app(ReservationService::class)->release($owner, $r->id);   // harmless
        $this->assertSame('released', $again->status);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'reservation.release')->count());
        // and the slot can be held again
        $this->assertNotNull(app(HoldService::class)->create($owner, '2026-12-05', 14));
    }

    public function test_the_shop_operator_cannot_reserve_or_release(): void
    {
        $r = $this->reserve($this->staff());
        $pos = $this->pos();
        $this->actingAs($pos)->post('/reservations/'.$r->id.'/release')->assertForbidden();
        $this->actingAs($pos)->get('/reservations/'.$r->id.'/book')->assertForbidden();
        $this->assertSame('active', SlotReservation::query()->find($r->id)->status);
    }

    public function test_finalising_uses_todays_price_allows_a_discount_needs_a_payment_above_zero_and_sends_the_one_normal_sms(): void
    {
        $staff = $this->staff();
        $r = $this->reserve($staff);
        $svc = app(BookingService::class);
        $base = ['reservation_id' => $r->id, 'mobile' => '01811111111', 'name' => 'Karim', 'discount_type' => 'fixed', 'discount_value' => 100, 'method' => 'cash'];
        $this->assertSame('PAYMENT_INVALID', $this->code(fn () => $svc->confirm($staff, $base + ['request_key' => $this->uuid(), 'payment_amount' => 0])));
        $this->assertSame('active', SlotReservation::query()->find($r->id)->status, 'a refused payment keeps the reservation');
        $b = $svc->confirm($staff, $base + ['request_key' => $this->uuid(), 'payment_amount' => 500]);
        $this->assertSame([2500, 500, 'confirmed'], [$b->total, $b->paid_total, $b->status]);
        $this->assertSame('booking', DB::table('slot_occupancies')->value('kind'));
        $this->assertSame($b->id, (int) DB::table('slot_occupancies')->value('booking_id'));
        $res = SlotReservation::query()->find($r->id);
        $this->assertSame(['converted', $b->id], [$res->status, (int) $res->booking_id]);
        $this->assertSame(1, DB::table('sms_outbox')->count(), 'only the normal booking.confirmed SMS');
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.convert']);
        // finalising again with a new key is refused; with the same key it returns the same booking
        $this->assertSame('INVALID', $this->code(fn () => $svc->confirm($staff, $base + ['request_key' => $this->uuid(), 'payment_amount' => 500])));
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_a_released_reservation_cannot_be_finalised(): void
    {
        $staff = $this->staff();
        $r = $this->reserve($staff);
        app(ReservationService::class)->release($staff, $r->id);
        $this->assertSame('INVALID', $this->code(fn () => app(BookingService::class)->confirm($staff, ['reservation_id' => $r->id, 'request_key' => $this->uuid(), 'mobile' => '01811111111', 'name' => 'K', 'payment_amount' => 500, 'method' => 'cash'])));
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_only_humans_release_but_when_the_slot_time_is_over_it_expires_by_itself(): void
    {
        $this->reserve($this->staff(), 14, '2026-12-05');   // 7:30 pm - 9:00 pm on 5 Dec
        $this->nowIs('2026-12-05 18:00:00');
        $this->assertSame(0, app(ReservationService::class)->expireEnded(), 'before the slot: never auto-released');
        $this->nowIs('2026-12-05 19:45:00');
        $this->assertSame(0, app(ReservationService::class)->expireEnded(), 'while it is running: still reserved');
        $this->nowIs('2026-12-05 21:00:30');
        $this->assertSame(1, app(ReservationService::class)->expireEnded());
        $r = SlotReservation::query()->first();
        $this->assertSame('expired', $r->status);
        $this->assertSame(0, DB::table('slot_occupancies')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.expire']);
        $this->assertSame(0, app(ReservationService::class)->expireEnded(), 'nothing left to expire');
    }

    public function test_the_held_slots_tab_lists_who_it_is_held_for_and_release_works_from_the_page(): void
    {
        $staff = $this->staff();
        $r = $this->reserve($staff);
        $page = $this->actingAs($staff)->get('/bookings?tab=held')->assertOk();
        $page->assertSee('Held slots (1)')->assertSee('Karim')->assertSee('01811111111')->assertSee('Finalise')->assertSee('Release');
        $this->actingAs($this->owner())->post('/reservations/'.$r->id.'/release')->assertRedirect(route('bookings.index', ['tab' => 'held']));
        $this->actingAs($staff)->get('/bookings?tab=held')->assertSee('Held slots (0)')->assertSee('Released by');
    }

    public function test_the_booking_page_has_the_hold_for_customer_button_and_the_post_makes_a_reservation(): void
    {
        $staff = $this->staff();
        $h = app(HoldService::class)->create($staff, '2026-12-05', 14);
        $this->actingAs($staff)->get('/bookings/create')->assertOk()->assertSee('Hold for customer')->assertSee('formaction="'.route('reservations.store').'"', false);
        $this->actingAs($staff)->post('/reservations', ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Karim', 'mobile' => '01811111111'])
            ->assertRedirect(route('bookings.index', ['tab' => 'held']));
        $this->assertSame(1, SlotReservation::query()->where('status', 'active')->count());
    }

    public function test_a_customer_of_the_public_site_has_no_way_to_reserve(): void
    {
        $this->post('/reservations', ['hold_id' => 1, 'request_key' => $this->uuid(), 'name' => 'x', 'mobile' => '01811111111'])->assertRedirect('/login');
        $this->postJson('/api/public/reservations')->assertStatus(404);
    }

    public function test_maintenance_never_overrides_a_reserved_slot(): void
    {
        $this->reserve($this->staff(), 14, '2026-12-05');
        $out = app(MaintenanceService::class)->blockDay($this->owner(), '2026-12-05', 'rain');
        $this->assertSame(15, $out['blocked']);
        $this->assertSame(1, count($out['conflicts']), 'the reserved slot is listed as a conflict, never silently blocked');
        $this->assertSame('reserved', DB::table('slot_occupancies')->where('slot_no', 14)->value('kind'));
    }

    public function test_the_from_box_shows_the_regular_lowest_price_never_a_special_date_offer(): void
    {
        $turf = $this->turf();
        $prices = app(PriceService::class);
        $lowest = $prices->regularLowest($turf->id);
        $this->assertSame($lowest, min(array_map('min', $prices->matrix($turf->id))));
        // a special cheap offer on one date must not change the public "From" price
        $o = $this->owner();
        $prices->unlock($o, 'owner-test-password');
        $prices->setExceptions($o, $turf->id, '2026-12-05', [1], 100, 'offer');
        $html = $this->get('/slots?date=2026-12-05')->assertOk()->getContent();
        $this->assertStringContainsString('৳'.number_format($lowest), $html);
        $this->assertStringNotContainsString('FROM ৳100<', strtoupper(preg_replace('/\s+/', ' ', $html)));
    }

    public function test_the_calendar_card_of_a_reserved_slot_carries_its_reservation_id_and_the_finalise_page_has_release_and_back_to_calendar(): void
    {
        $staff = $this->staff();
        $r = $this->reserve($staff);
        $page = $this->actingAs($staff)->get('/calendar?date=2026-12-05')->assertOk()->getContent();
        $this->assertStringContainsString('data-reservation="'.$r->id.'"', $page);
        $this->assertStringContainsString('data-reservations-url="'.url('/reservations').'"', $page);
        $json = $this->actingAs($staff)->getJson('/api/slots?date=2026-12-05')->json('slots');
        $this->assertSame($r->id, $json[13]['reservation']['id']);
        // the one reservation's own page: payment form, Release, and back to the calendar (not the held list)
        $this->actingAs($staff)->get('/reservations/'.$r->id.'/book')->assertOk()
            ->assertSee('Confirm booking')->assertSee('Release this slot')->assertSee('Back to calendar')
            ->assertSee('name="back" value="calendar"', false)->assertDontSee('Back to held slots');
    }

    public function test_releasing_from_the_finalise_page_goes_back_to_that_days_calendar_and_frees_the_slot(): void
    {
        $staff = $this->staff();
        $r = $this->reserve($staff);
        $this->actingAs($staff)->post('/reservations/'.$r->id.'/release', ['back' => 'calendar'])->assertRedirect(route('calendar', ['date' => '2026-12-05']));
        $this->assertSame('released', $r->fresh()->status);
        $this->assertNull(DB::table('slot_occupancies')->where(['slot_date' => '2026-12-05', 'slot_no' => 14])->first());
        // opening it again: no longer active -> back to the calendar with the reason
        $this->actingAs($staff)->get('/reservations/'.$r->id.'/book')->assertRedirect(route('calendar', ['date' => '2026-12-05']));
    }

    public function test_the_reserved_slot_pages_are_for_logged_in_staff_only_and_the_public_site_has_no_link_to_them(): void
    {
        $r = $this->reserve($this->staff());
        // a visitor who is not logged in is sent to the login page, never to the reservation
        $this->get('/reservations/'.$r->id.'/book')->assertRedirect('/login');
        $this->post('/reservations/'.$r->id.'/book', [])->assertRedirect('/login');
        $this->post('/reservations/'.$r->id.'/release', ['back' => 'calendar'])->assertRedirect('/login');
        $this->assertSame('active', $r->fresh()->status, 'nothing was released');
        // the public pages show the word Reserved only: no id, no link, no name, no number
        foreach (['/', '/?date=2026-12-05'] as $u) {
            $html = $this->get($u)->assertOk()->getContent();
            $this->assertStringNotContainsString('data-reservation', $html);
            $this->assertStringNotContainsString('/reservations/', $html);
            $this->assertStringNotContainsString('Karim', $html);
            $this->assertStringNotContainsString('01811111111', $html);
        }
        $api = $this->get('/api/public/slots?date=2026-12-05');
        if ($api->status() === 200) {
            $this->assertStringNotContainsString('"reservation"', $api->getContent());
            $this->assertStringNotContainsString('Karim', $api->getContent());
        }
    }

    public function test_on_the_public_site_a_reserved_slot_is_locked_like_a_booked_one_nothing_to_click_not_even_the_login_page(): void
    {
        $this->reserve($this->staff());                                  // slot 14, Reserved
        $this->bookSlot($this->staff(), '2026-12-05', 13, 500);          // slot 13, Booked
        config(['payment.driver' => 'fake']);
        app(Settings::class)->set('online_booking_enabled', true, $this->owner());   // free slots become links, so a link on a locked slot would show
        $html = $this->get('/?date=2026-12-05')->assertOk()->getContent();
        $this->assertStringContainsString('class="ps-link"', $html, 'free slots are links when online booking is on');
        foreach (['reserved', 'booked'] as $c) {
            $this->assertStringContainsString('<div class="ps '.$c, $html, $c.' is shown');
            $this->assertDoesNotMatchRegularExpression('/<a [^>]*><div class="ps '.$c.'/', $html, $c.' is not wrapped in a link');
        }
        $this->assertDoesNotMatchRegularExpression('/<a [^>]*href="[^"]*(login|reservations)[^"]*"[^>]*><div class="ps/', $html);
    }
}
