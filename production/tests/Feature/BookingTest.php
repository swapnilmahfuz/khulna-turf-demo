<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\PermissionService;
use App\Services\PriceService;
use App\Services\Settings;
use App\Services\Sms\LogSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        LogSmsGateway::$sent = [];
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

    private function input(int $holdId, array $o = []): array
    {
        return array_merge(['hold_id' => $holdId, 'request_key' => $this->uuid(), 'mobile' => '01711111111', 'name' => 'Rahim', 'discount_type' => 'none', 'discount_value' => 0, 'payment_amount' => 500, 'method' => 'cash'], $o);
    }

    private function hold(?User $u = null, int $slot = 14, string $date = '2026-12-05'): array
    {
        return app(HoldService::class)->create($u ?? $this->staff(), $date, $slot);
    }

    public function test_confirming_a_hold_creates_the_booking_payment_history_sms_and_audit_in_one_go(): void
    {
        $staff = $this->staff();
        $b = $this->bookSlot($staff, '2026-12-05', 14, 500);
        $this->assertSame('KT-26120514', $b->code, 'KT-<yy><mm><dd><slot>: 5 Dec 2026, slot 14');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $b->verify_token);
        $this->assertSame(['confirmed', 2600, 500, 2100, 'weekend'], [$b->status, $b->total, $b->paid_total, $b->due, $b->day_type]);
        $this->assertSame('2026-12-05 19:30:00', $b->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-05 21:00:00', $b->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(['Rahim', '01711111111'], [$b->customer_name_snapshot, $b->customer_mobile_snapshot]);
        $occ = DB::table('slot_occupancies')->first();
        $this->assertSame(['booking', $b->id, null], [$occ->kind, (int) $occ->booking_id, $occ->slot_hold_id]);
        $this->assertSame(0, DB::table('slot_holds')->count(), 'the hold is gone');
        $pay = DB::table('booking_payments')->first();
        $this->assertSame(['advance', 500, 'cash'], [$pay->kind, (int) $pay->amount, $pay->method]);
        $this->assertDatabaseHas('booking_status_history', ['booking_id' => $b->id, 'from_status' => null, 'to_status' => 'confirmed', 'user_id' => $staff->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking.create', 'subject_id' => $b->id, 'user_id' => $staff->id]);
        $this->assertSame(1, DB::table('customers')->count());
        $sms = DB::table('sms_outbox')->first();
        $this->assertSame("booking.confirmed:{$b->id}", $sms->event_key);
        $this->assertSame('sent', $sms->status, 'it is sent right after the commit');
        $this->assertSame("Khulna Turf: {$b->code} confirmed. 5 Dec 7:30 pm-9:00 pm. Paid Tk 500. Due Tk 2,100. Thank you.", LogSmsGateway::$sent[0]['text']);
    }

    public function test_the_price_is_taken_from_the_current_settings_when_confirming(): void
    {
        $owner = $this->owner();
        $h = $this->hold($owner);
        app(PriceService::class)->set($owner, $this->turf()->id, 'weekend', 14, 3000);
        $b = app(BookingService::class)->confirm($owner, $this->input($h['hold_id']));
        $this->assertSame(3000, $b->base_price);
        // and later price changes never touch an existing booking
        app(PriceService::class)->set($owner, $this->turf()->id, 'weekend', 14, 3500);
        $this->assertSame(3000, $b->fresh()->total);
    }

    public function test_discounts_fixed_and_percent_and_the_total_stays_above_zero(): void
    {
        $o = $this->owner();
        $b = app(BookingService::class)->confirm($o, $this->input($this->hold($o, 14)['hold_id'], ['discount_type' => 'fixed', 'discount_value' => 600]));
        $this->assertSame([2600, 600, 2000, 'fixed'], [$b->base_price, $b->discount_amount, $b->total, $b->discount_type]);
        $b2 = app(BookingService::class)->confirm($o, $this->input($this->hold($o, 15)['hold_id'], ['discount_type' => 'percent', 'discount_value' => 15, 'mobile' => '01722222222']));
        $this->assertSame([390, 2210], [$b2->discount_amount, $b2->total], '15% of 2600 = 390');
        $b3 = app(BookingService::class)->confirm($o, $this->input($this->hold($o, 16)['hold_id'], ['discount_type' => 'percent', 'discount_value' => 33, 'mobile' => '01733333333']));
        $this->assertSame(858, $b3->discount_amount, 'rounded down to whole taka: 33% of 2600 = 858');
        foreach ([['fixed', 2600, 'TOTAL_NOT_POSITIVE'], ['fixed', 3000, 'TOTAL_NOT_POSITIVE'], ['percent', 100, 'TOTAL_NOT_POSITIVE'], ['percent', 150, 'INVALID']] as $i => [$type, $val, $why]) {
            $h = $this->hold($o, 5 + $i);
            $this->assertSame($why, $this->code(fn () => app(BookingService::class)->confirm($o, $this->input($h['hold_id'], ['discount_type' => $type, 'discount_value' => $val]))), "{$type} {$val}");
        }
        $h = $this->hold($o, 10);
        $b4 = app(BookingService::class)->confirm($o, $this->input($h['hold_id'], ['discount_type' => 'fixed', 'discount_value' => 2199, 'payment_amount' => 1, 'mobile' => '01744444444']));
        $this->assertSame(1, $b4->total, 'a total of ৳1 is allowed');
    }

    public function test_staff_with_the_booking_discount_permission_only(): void
    {
        $staff = $this->staff();
        app(PermissionService::class)->setUserOverride($this->owner(), $staff, 'booking.discount', false);
        $h = $this->hold($staff);
        $this->expectException(HttpException::class);
        app(BookingService::class)->confirm($staff, $this->input($h['hold_id'], ['discount_type' => 'fixed', 'discount_value' => 100]));
    }

    public function test_the_first_payment_must_be_more_than_zero_and_not_more_than_the_total(): void
    {
        $s = $this->staff();
        $h = $this->hold($s);
        foreach ([0, '0', -5, 2601, 99999, 'abc', '12.5', '', null] as $bad) {
            $this->assertSame('PAYMENT_INVALID', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['payment_amount' => $bad]))), 'payment '.var_export($bad, true));
        }
        $this->assertSame(0, DB::table('bookings')->count());
        $this->assertSame(1, DB::table('slot_holds')->count(), 'the hold survives a refused payment');
        $b = app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['payment_amount' => 2600]));
        $this->assertSame(0, $b->due);
    }

    public function test_non_cash_needs_a_reference_and_the_method_must_be_known(): void
    {
        $s = $this->staff();
        $h = $this->hold($s);
        $this->assertSame('REFERENCE_REQUIRED', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['method' => 'bkash']))));
        $this->assertSame('REFERENCE_REQUIRED', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['method' => 'card', 'reference' => '  ']))));
        $this->assertSame('INVALID', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['method' => 'cheque', 'reference' => 'x']))));
        $b = app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['method' => 'bkash', 'reference' => 'TX123ABC']));
        $this->assertSame('TX123ABC', DB::table('booking_payments')->where('booking_id', $b->id)->value('reference'));
    }

    public function test_customer_name_and_mobile_are_checked(): void
    {
        $s = $this->staff();
        $h = $this->hold($s);
        foreach (['01234567890', '0171111111', '017111111111', '01211111111', 'abcdefghijk', ''] as $m) {
            $this->assertSame('INVALID', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['mobile' => $m]))), "mobile {$m}");
        }
        $this->assertSame('INVALID', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['name' => '   ']))));
        $this->assertSame('INVALID', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['name' => str_repeat('a', 101)]))));
        $this->assertSame('INVALID', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h['hold_id'], ['request_key' => 'not-a-uuid']))));
    }

    public function test_the_same_customer_mobile_reuses_one_customer_row(): void
    {
        $s = $this->staff();
        $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'Rahim']);
        $this->bookSlot($s, '2026-12-05', 15, 500, ['name' => 'Rahim Uddin']);
        $this->assertSame(1, DB::table('customers')->count());
        $this->assertSame('Rahim Uddin', DB::table('customers')->value('name'));
        $this->assertSame(['Rahim', 'Rahim Uddin'], Booking::query()->orderBy('id')->pluck('customer_name_snapshot')->all(), 'each booking keeps the name as printed');
    }

    public function test_pressing_confirm_twice_gives_the_same_booking_one_payment_and_one_sms(): void
    {
        $s = $this->staff();
        $h = $this->hold($s);
        $in = $this->input($h['hold_id']);
        $a = app(BookingService::class)->confirm($s, $in);
        $b = app(BookingService::class)->confirm($s, $in);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame(1, DB::table('booking_payments')->count());
        $this->assertSame(1, DB::table('sms_outbox')->count());
        $this->assertCount(1, LogSmsGateway::$sent);
    }

    public function test_a_hold_that_expired_or_belongs_to_someone_else_cannot_be_confirmed(): void
    {
        $a = $this->staff();
        $b = $this->staff();
        $h = $this->hold($a);
        $this->assertSame('HOLD_EXPIRED', $this->code(fn () => app(BookingService::class)->confirm($b, $this->input($h['hold_id']))), "someone else's hold");
        $this->nowIs('2026-12-02 10:05:00');
        $this->assertSame('HOLD_EXPIRED', $this->code(fn () => app(BookingService::class)->confirm($a, $this->input($h['hold_id']))), 'exactly at expiry');
        $this->assertSame(0, DB::table('bookings')->count());
        $this->assertSame('HOLD_EXPIRED', $this->code(fn () => app(BookingService::class)->confirm($a, $this->input(999999))), 'no such hold');
        // the slot is free for anybody now and can be booked
        $this->assertNotNull($this->bookSlot($b, '2026-12-05', 14));
    }

    public function test_confirming_after_the_slot_ended_is_refused(): void
    {
        $s = $this->staff();
        $this->nowIs('2026-12-02 11:00:00');
        $h = $this->hold($s, 8, '2026-12-02');            // 10:30-12:00 running
        app(Settings::class)->set('hold_minutes', 30, $this->owner());
        $this->nowIs('2026-12-02 11:59:00');
        $h2 = app(HoldService::class)->create($s, '2026-12-02', 8);
        $this->nowIs('2026-12-02 12:00:01');
        $this->assertSame('PAST_SLOT', $this->code(fn () => app(BookingService::class)->confirm($s, $this->input($h2['hold_id']))));
    }

    public function test_paid_in_full_at_confirmation_issues_the_watch_login_in_the_one_and_only_sms(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 2600);
        $w = DB::table('watch_credentials')->first();
        $this->assertMatchesRegularExpression('/^KT\d{6}$/', $w->watch_id);
        $this->assertSame('2026-12-05 19:20:00', $w->valid_from, '10 minutes before the slot');
        $this->assertSame('2026-12-05 21:10:00', $w->valid_until, '10 minutes after the slot');
        $this->assertDoesNotMatchRegularExpression('/^\d{6}$/', $w->password_encrypted, 'the password is stored encrypted');
        $this->assertMatchesRegularExpression('/^\d{6}$/', Crypt::decryptString($w->password_encrypted));
        $text = LogSmsGateway::$sent[0]['text'];
        $this->assertStringContainsString($w->watch_id, $text);
        $this->assertMatchesRegularExpression('/Pass \d{6}/', $text);
        $this->assertSame(1, DB::table('sms_outbox')->count(), 'no second SMS later');
        $this->assertSame(0, $b->due);
        $this->assertFalse(DB::table('sms_outbox')->where('event_key', "booking.fully_paid:{$b->id}")->exists());
    }

    public function test_collecting_the_balance_in_two_steps_sends_exactly_one_fully_paid_sms(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $svc = app(BookingService::class);
        $b = $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 1000, 'method' => 'bkash', 'reference' => 'TX1']);
        $this->assertSame([1500, 1100], [$b->paid_total, $b->due]);
        $this->assertSame(0, DB::table('watch_credentials')->count(), 'no login while money is due');
        $this->assertSame(1, DB::table('sms_outbox')->count(), 'a partial payment sends nothing');
        $b = $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 1100, 'method' => 'cash']);
        $this->assertSame(0, $b->due);
        $this->assertSame(1, DB::table('watch_credentials')->count());
        $this->assertSame(2, DB::table('sms_outbox')->count());
        $this->assertDatabaseHas('sms_outbox', ['event_key' => "booking.fully_paid:{$b->id}", 'status' => 'sent']);
        $this->assertSame('additional', DB::table('booking_payments')->orderByDesc('id')->value('kind'));
        $this->assertSame('EXCEEDS_DUE', $this->code(fn () => $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 1, 'method' => 'cash'])), 'nothing is due any more');
        $this->assertSame(2, DB::table('sms_outbox')->count(), 'never a third SMS');
    }

    public function test_a_payment_cannot_exceed_the_due_amount_or_be_zero(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);   // due 2100
        $svc = app(BookingService::class);
        $this->assertSame('EXCEEDS_DUE', $this->code(fn () => $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 2101, 'method' => 'cash'])));
        foreach ([0, -1, 'x', '1.5'] as $bad) {
            $this->assertSame('PAYMENT_INVALID', $this->code(fn () => $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => $bad, 'method' => 'cash'])), "amount {$bad}");
        }
        $this->assertSame(500, $b->fresh()->paid_total);
        $this->assertSame('REFERENCE_REQUIRED', $this->code(fn () => $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 100, 'method' => 'nagad'])));
    }

    public function test_sending_the_same_payment_twice_records_it_once(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $in = ['request_key' => $this->uuid(), 'amount' => 700, 'method' => 'cash'];
        $svc = app(BookingService::class);
        $svc->collectPayment($s, $b->code, $in);
        $again = $svc->collectPayment($s, $b->code, $in);
        $this->assertSame(1200, $again->paid_total);
        $this->assertSame(2, DB::table('booking_payments')->count());
    }

    public function test_entry_needs_full_payment_and_works_once_and_never_for_a_void(): void
    {
        $s = $this->staff();
        $svc = app(BookingService::class);
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $this->assertSame('NOT_FULLY_PAID', $this->code(fn () => $svc->authorizeEntry($s, $b->code)));
        $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 2100, 'method' => 'cash']);
        $e = $svc->authorizeEntry($s, $b->code);
        $this->assertNotNull($e->entry_authorized_at);
        $this->assertSame($s->id, (int) $e->entry_authorized_by);
        $this->assertSame('ALREADY_ENTERED', $this->code(fn () => $svc->authorizeEntry($s, $b->code)));
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking.entry', 'subject_id' => $b->id]);
        $v = $this->bookSlot($s, '2026-12-05', 15, 2600, ['mobile' => '01722222222']);
        $this->setPin();
        $svc->void($s, $v->code, 'x', '482913');
        $this->assertSame('BOOKING_VOIDED', $this->code(fn () => $svc->authorizeEntry($s, $v->code)));
    }

    public function test_a_payment_on_a_voided_booking_is_refused(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $this->setPin();
        app(BookingService::class)->void($s, $b->code, 'customer cancelled', '482913');
        $this->assertSame('BOOKING_VOIDED', $this->code(fn () => app(BookingService::class)->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 100, 'method' => 'cash'])));
    }

    public function test_reprinting_counts_prints_but_sends_no_sms_and_records_no_payment(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $sms = DB::table('sms_outbox')->count();
        $pay = DB::table('booking_payments')->count();
        $this->actingAs($s)->get("/bookings/{$b->code}/receipt")->assertOk();
        $this->actingAs($s)->get("/bookings/{$b->code}/receipt")->assertOk();
        $this->assertSame(2, (int) $b->fresh()->receipt_print_count);
        $this->assertSame([$sms, $pay], [DB::table('sms_outbox')->count(), DB::table('booking_payments')->count()]);
    }

    public function test_a_booking_never_disappears_because_of_an_unpaid_balance(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 1);
        $this->nowIs('2026-12-06 12:00:00');
        $this->assertSame('confirmed', $b->fresh()->status);
        $this->assertSame(2599, $b->fresh()->due);
    }

    public function test_every_confirmed_booking_keeps_paid_minus_refunded_between_zero_and_total(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->assertTrue($b->paid_total - $b->refunded_total >= 0 && $b->paid_total - $b->refunded_total <= $b->total);
        $this->assertSame(1, AuditLog::query()->where('action', 'booking.create')->count());
    }
}
