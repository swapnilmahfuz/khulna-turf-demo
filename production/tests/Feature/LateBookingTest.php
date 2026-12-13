<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Booking\ReservationService;
use App\Services\Ops\MaintenanceService;
use App\Services\PermissionService;
use App\Services\Reports\RegisterExport;
use App\Services\Sms\LogSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R71: "Paid later" = a booking written for a slot that has already ended (last 7 days), no SMS, no watch login, Staff must give a reason. */
class LateBookingTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs('2026-12-10 10:00:00');
        LogSmsGateway::$sent = [];
    }

    private function late(?User $u = null, array $o = []): Booking
    {
        $u ??= $this->staff();

        return app(BookingService::class)->confirmLate($u, array_merge([
            'date' => '2026-12-09', 'slot' => 14, 'request_key' => $this->uuid(), 'mobile' => '01711111111', 'name' => 'Rahim', 'payment_amount' => 500, 'method' => 'cash', 'reason' => 'paid after the match',
        ], $o));
    }

    private function refused(callable $fn, string $contains): void
    {
        try {
            $fn();
            $this->fail('expected a refusal: '.$contains);
        } catch (BookingException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
        }
    }

    public function test_staff_with_a_reason_writes_a_booking_for_an_ended_slot_and_nothing_goes_to_the_customer(): void
    {
        $b = $this->late(null, ['name' => 'Karim Uddin', 'note' => 'with pool']);
        $this->assertSame('KT-26120914', $b->code, 'the code is the match day and slot');
        $this->assertTrue($b->late_entry);
        $this->assertSame('paid after the match', $b->late_reason);
        $this->assertSame('with pool', $b->note);
        $this->assertSame('confirmed', $b->status);
        $this->assertSame(500, (int) $b->paid_total);
        $this->assertNotNull($b->entry_authorized_at, 'the match is over: no Entry button');
        // the slot is the booking's now (the database key stays the guard against double booking)
        $this->assertSame(['booking', $b->id], [DB::table('slot_occupancies')->where(['slot_date' => '2026-12-09', 'slot_no' => 14])->value('kind'), (int) DB::table('slot_occupancies')->where(['slot_date' => '2026-12-09', 'slot_no' => 14])->value('booking_id')]);
        // the money is received NOW (today's cash); the match day stays the old day
        $p = DB::table('booking_payments')->where('booking_id', $b->id)->first();
        $this->assertSame('2026-12-10 10:00:00', $p->received_at);
        $this->assertSame('2026-12-09', $b->slot_date->format('Y-m-d'));
        // no SMS, no watch login
        $this->assertSame(0, DB::table('sms_outbox')->where('booking_id', $b->id)->count());
        $this->assertSame([], LogSmsGateway::$sent);
        $this->assertSame(0, DB::table('watch_credentials')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'booking.late')->count());
    }

    public function test_staff_must_give_a_reason_the_owner_need_not(): void
    {
        $this->refused(fn () => $this->late($this->staff(), ['reason' => '']), 'Write why this is entered late');
        $this->refused(fn () => $this->late($this->staff(), ['reason' => 'x']), 'Write why this is entered late');
        $this->assertSame(0, Booking::query()->count());
        $b = $this->late($this->owner(), ['reason' => '']);
        $this->assertNull($b->late_reason);
        $this->assertTrue($b->late_entry);
    }

    public function test_only_an_ended_slot_of_the_last_seven_days_can_be_written(): void
    {
        $this->refused(fn () => $this->late(null, ['date' => '2026-12-10', 'slot' => 8]), 'has not ended yet');          // ends 12:00, now 10:00
        $this->refused(fn () => $this->late(null, ['date' => '2026-12-11', 'slot' => 2]), 'last 7 days');                 // tomorrow
        $this->refused(fn () => $this->late(null, ['date' => '2026-12-02', 'slot' => 14]), 'last 7 days');                // 8 days ago
        $ok = $this->late(null, ['date' => '2026-12-03', 'slot' => 14]);                                                  // exactly 7 days ago
        $this->assertSame('2026-12-03', $ok->slot_date->format('Y-m-d'));
        $today = $this->late(null, ['date' => '2026-12-10', 'slot' => 3]);                                                // today, already over
        $this->assertSame('KT-2612103', $today->code, 'yymmdd then the slot number, as every code');
    }

    public function test_a_slot_that_already_has_a_booking_or_is_blocked_is_refused_and_nothing_is_written(): void
    {
        $staff = $this->staff();
        $first = $this->late($staff);
        $this->refused(fn () => $this->late($staff, ['name' => 'Another']), 'already has a booking');
        $this->nowIs('2026-12-05 10:00:00');
        app(MaintenanceService::class)->blockDay($this->owner(), '2026-12-08', 'Lights');   // a day can only be blocked ahead of time
        $this->nowIs('2026-12-10 10:00:00');
        $this->refused(fn () => $this->late($staff, ['date' => '2026-12-08', 'slot' => 5]), 'blocked');
        $this->assertSame(1, Booking::query()->count());
        $this->assertSame($first->id, (int) Booking::query()->value('id'));
    }

    public function test_a_hold_or_reserved_slot_left_behind_when_the_time_passed_is_taken_over(): void
    {
        $staff = $this->staff();
        $this->nowIs('2026-12-09 20:00:00');
        $h = app(HoldService::class)->create($staff, '2026-12-09', 14);
        $res = app(ReservationService::class)->reserve($staff, ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Karim', 'mobile' => '01811111111', 'note' => 'regular customer']);
        $h2 = app(HoldService::class)->create($this->owner(), '2026-12-09', 15);
        $this->nowIs('2026-12-10 10:00:00');   // the cron has not cleaned them yet
        $b = $this->late($staff, ['mobile' => '01811111111', 'name' => 'Karim']);
        $this->assertSame('regular customer', $b->note, 'the reservation note travels');
        $this->assertSame('converted', $res->fresh()->status);
        $this->assertSame($b->id, (int) $res->fresh()->booking_id);
        $b2 = $this->late($staff, ['slot' => 15, 'name' => 'Holdy']);
        $this->assertSame('booking', DB::table('slot_occupancies')->where(['slot_date' => '2026-12-09', 'slot_no' => 15])->value('kind'));
        $this->assertSame(0, DB::table('slot_holds')->where('id', $h2['hold_id'])->count(), 'the stale hold is gone');
        $this->assertNotSame($b->id, $b2->id);
    }

    public function test_the_same_request_twice_makes_one_booking(): void
    {
        $key = $this->uuid();
        $a = $this->late(null, ['request_key' => $key]);
        $b = $this->late(null, ['request_key' => $key]);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Booking::query()->count());
        $this->assertSame(1, DB::table('booking_payments')->count());
    }

    public function test_the_rest_of_the_money_can_be_collected_later_with_no_watch_login_and_no_sms(): void
    {
        $staff = $this->staff();
        $b = $this->late($staff, ['payment_amount' => 500]);
        app(BookingService::class)->collectPayment($staff, $b->code, ['request_key' => $this->uuid(), 'amount' => (string) ($b->total - 500), 'method' => 'cash']);
        $this->assertSame(0, $b->fresh()->due);
        $this->assertSame(0, DB::table('watch_credentials')->count(), 'a finished match gets no live login');
        $this->assertSame(0, DB::table('sms_outbox')->where('booking_id', $b->id)->count());
    }

    public function test_payment_rules_are_the_same_as_any_booking(): void
    {
        $this->refused(fn () => $this->late(null, ['payment_amount' => 0]), 'more than');
        $this->refused(fn () => $this->late(null, ['payment_amount' => 99999]), 'more than');
        $this->refused(fn () => $this->late(null, ['mobile' => '12345']), 'valid mobile');
        $this->refused(fn () => $this->late(null, ['name' => '']), 'customer name');
        $b = $this->late(null, ['discount_type' => 'fixed', 'discount_value' => 100, 'payment_amount' => 100]);
        $this->assertSame((int) $b->base_price - 100, (int) $b->total);
    }

    public function test_the_pages_are_for_staff_and_owner_only(): void
    {
        $this->get('/bookings/late')->assertRedirect('/login');
        $this->get('/bookings/late/2026-12-09/14')->assertRedirect('/login');
        $this->post('/bookings/late', [])->assertRedirect('/login');
        $this->actingAs($this->pos())->get('/bookings/late')->assertForbidden();
        // the Owner can take the permission away from one person
        $staff = $this->staff();
        app(PermissionService::class)->setUserOverride($this->owner(), $staff, 'booking.late', false);
        $this->actingAs($staff)->get('/bookings/late')->assertForbidden();
        $this->actingAs($staff)->get('/calendar?date=2026-12-10')->assertOk()->assertDontSee('data-late-url', false)->assertDontSee('Tap an ended slot');
    }

    public function test_the_chooser_lists_ended_slots_and_the_form_asks_the_staff_for_a_reason(): void
    {
        $staff = $this->staff();
        $this->late($staff, ['date' => '2026-12-09', 'slot' => 14, 'name' => 'Booked Person', 'mobile' => '01922334455']);
        $page = $this->actingAs($staff)->get('/bookings/late?date=2026-12-09')->assertOk();
        $page->assertSee('Paid later for')->assertSee('9th December 2026, Wednesday')->assertSee('Booked Person')->assertSee('Open booking')->assertSee('Enter payment')->assertSee('No SMS is sent');
        $this->actingAs($staff)->get('/bookings/late?date=2026-11-01')->assertOk()->assertSee('10th December 2026, Thursday');   // too old: today instead
        $form = $this->actingAs($staff)->get('/bookings/late/2026-12-09/13')->assertOk();
        $form->assertSee('The match was on')->assertSee('9th December 2026, Wednesday')->assertSee('Why is this entered late?')->assertSee('required', false);
        $this->actingAs($this->owner())->get('/bookings/late/2026-12-09/13')->assertOk()->assertSee('Why is this entered late? (optional)');
        // a booked slot and a slot that has not ended go back to the chooser with the reason
        $this->actingAs($staff)->get('/bookings/late/2026-12-09/14')->assertRedirect()->assertSessionHasErrors('booking');
        $this->actingAs($staff)->get('/bookings/late/2026-12-10/9')->assertRedirect()->assertSessionHasErrors('booking');
    }

    public function test_saving_from_the_form_goes_to_the_receipt_and_shows_in_the_register_and_the_excel(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->post('/bookings/late', [
            'date' => '2026-12-09', 'slot' => 13, 'request_key' => $this->uuid(), 'mobile' => '01733445566', 'name' => 'Form Person', 'payment_amount' => '700', 'method' => 'bkash', 'reference' => 'TX9', 'reason' => 'came to pay the next day',
        ])->assertRedirect('/bookings/KT-26120913/receipt');
        $b = Booking::query()->where('code', 'KT-26120913')->firstOrFail();
        $this->actingAs($staff)->get('/bookings/'.$b->code)->assertOk()->assertSee('Paid later')->assertSee('came to pay the next day');
        $this->actingAs($staff)->get('/bookings')->assertOk()->assertSee('Paid later');
        // a missing reason is refused on the page, nothing is saved
        $this->actingAs($staff)->post('/bookings/late', ['date' => '2026-12-09', 'slot' => 12, 'request_key' => $this->uuid(), 'mobile' => '01733445566', 'name' => 'No Reason', 'payment_amount' => '700', 'method' => 'cash'])->assertSessionHasErrors();
        $this->assertSame(1, Booking::query()->count());
        // the Excel register carries it in Remarks
        $path = tempnam(sys_get_temp_dir(), 'kt').'.xlsx';
        file_put_contents($path, app(RegisterExport::class)->build());
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = html_entity_decode((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('Paid later: came to pay the next day', $sheet);
        $this->assertStringContainsString('Form Person', $sheet);
    }

    public function test_the_calendar_leads_an_ended_slot_to_the_form_for_people_who_may(): void
    {
        $page = $this->actingAs($this->staff())->get('/calendar?date=2026-12-10')->assertOk();
        $page->assertSee('data-late-url="'.url('/bookings/late').'"', false)->assertSee('Tap an ended slot');
        $js = file_get_contents(public_path('js/calendar.js'));
        $this->assertStringContainsString("st === 'ended' && grid.dataset.lateUrl", $js);
    }

    public function test_the_public_site_never_sees_any_of_it(): void
    {
        $this->late(null, ['name' => 'Secret Late Person', 'mobile' => '01955667788']);
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['Paid later', 'Secret Late Person', '01955667788', '/bookings/late'] as $t) {
            $this->assertStringNotContainsString($t, $html);
        }
    }
}
