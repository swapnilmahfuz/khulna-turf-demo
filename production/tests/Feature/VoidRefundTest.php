<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Booking\BookingService;
use App\Services\PermissionService;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R18: void needs the PIN for Staff and Owner; the refund is decided once, inside the void; no later refund. */
class VoidRefundTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private BookingService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        $this->setPin();
        $this->svc = app(BookingService::class);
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

    private function refund(int $amount, string $method = 'cash', ?string $ref = null): array
    {
        return ['amount' => $amount, 'method' => $method, 'reference' => $ref, 'request_key' => $this->uuid()];
    }

    public function test_staff_and_owner_can_both_void_with_the_pin_and_the_slot_is_free_again(): void
    {
        foreach ([$this->staff(), $this->owner()] as $i => $who) {
            $b = $this->bookSlot($this->staff(), '2026-12-05', 14 + $i, 500, ['mobile' => '017000000'.$i.'0']);
            $v = $this->svc->void($who, $b->code, 'customer cancelled', '482913');
            $this->assertSame('voided', $v->status);
            $this->assertSame(0, $v->due, 'a void owes nothing');
            $this->assertSame(0, DB::table('slot_occupancies')->where('booking_id', $b->id)->count(), 'the slot is free');
            $this->assertDatabaseHas('booking_voids', ['booking_id' => $b->id, 'reason' => 'customer cancelled', 'initiated_by' => $who->id]);
            $this->assertDatabaseHas('booking_status_history', ['booking_id' => $b->id, 'from_status' => 'confirmed', 'to_status' => 'voided', 'user_id' => $who->id]);
            $this->assertDatabaseHas('audit_logs', ['action' => 'booking.void', 'subject_id' => $b->id, 'user_id' => $who->id]);
            $this->assertNotNull($this->bookSlot($this->staff(), '2026-12-05', 14 + $i, 500, ['mobile' => '017111111'.$i.'1']), 'and it can be booked again');
        }
    }

    public function test_a_wrong_pin_is_refused_counted_and_locks_after_five(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        for ($i = 1; $i <= 4; $i++) {
            $this->assertSame('PIN_INVALID', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '000000')), "try {$i}");
        }
        $this->assertSame(4, $s->fresh()->pin_failed_count, 'wrong tries are saved even though the void was refused');
        $this->assertSame('PIN_INVALID', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '000000')));
        $this->assertSame('PIN_LOCKED', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '482913')), 'locked even for the right PIN');
        $this->assertSame('confirmed', $b->fresh()->status);
        $this->nowIs('2026-12-02 10:15:00');
        $this->assertSame('voided', $this->svc->void($s, $b->code, 'x', '482913')->status, 'after 15 minutes it works again');
    }

    public function test_the_login_password_is_not_the_void_pin_and_no_pin_means_no_void(): void
    {
        $s = $this->staff(['password' => '482913-xx']);
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $this->assertSame('PIN_INVALID', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '482913-xx')));
        DB::table('users')->update(['pin_hash' => null]);
        $this->assertSame('PIN_NOT_SET', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '482913')));
    }

    public function test_a_reason_is_required(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $this->assertSame('INVALID', $this->code(fn () => $this->svc->void($s, $b->code, '   ', '482913')));
        $this->assertSame(0, $s->fresh()->pin_failed_count);
        $this->assertSame('confirmed', $b->fresh()->status);
    }

    public function test_not_ticking_refund_keeps_the_paid_money(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 700);
        $v = $this->svc->void($s, $b->code, 'no show', '482913');
        $this->assertSame([700, 0], [$v->paid_total, $v->refunded_total]);
        $this->assertSame(0, DB::table('refunds')->count());
    }

    public function test_any_refund_from_one_taka_up_to_the_amount_paid_is_allowed(): void
    {
        foreach ([[1, '01800000001'], [350, '01800000002'], [700, '01800000003']] as $i => [$amount, $mobile]) {
            $s = $this->staff();
            $b = $this->bookSlot($s, '2026-12-05', 5 + $i, 700, ['mobile' => $mobile]);
            $v = $this->svc->void($s, $b->code, 'special case', '482913', $this->refund($amount));
            $this->assertSame($amount, $v->refunded_total);
            $r = DB::table('refunds')->where('source_id', $b->id)->first();
            $this->assertSame(['booking', $amount, 'cash', 'special case', $s->id], [$r->source_type, (int) $r->amount, $r->method, $r->reason, (int) $r->processed_by]);
            $this->assertSame($amount, $v->paid_total - ($v->paid_total - $v->refunded_total), 'kept = paid - refunded');
        }
    }

    public function test_a_refund_above_the_paid_amount_or_zero_is_refused_and_nothing_changes(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 700);
        foreach ([701, 5000, 0, -1] as $bad) {
            $this->assertSame('REFUND_EXCEEDS_PAID', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '482913', $this->refund($bad))), "refund {$bad}");
        }
        $this->assertSame('confirmed', $b->fresh()->status);
        $this->assertSame(0, DB::table('refunds')->count());
        $this->assertSame(1, DB::table('slot_occupancies')->count(), 'the slot is still booked');
    }

    public function test_a_non_cash_refund_needs_a_reference(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 700);
        $this->assertSame('REFERENCE_REQUIRED', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '482913', $this->refund(100, 'bkash'))));
        $this->assertSame('INVALID', $this->code(fn () => $this->svc->void($s, $b->code, 'x', '482913', $this->refund(100, 'cheque', 'r'))));
        $v = $this->svc->void($s, $b->code, 'x', '482913', $this->refund(100, 'bkash', 'TXN9'));
        $this->assertSame('TXN9', DB::table('refunds')->where('source_id', $v->id)->value('reference'));
    }

    public function test_there_is_no_second_void_no_later_refund_and_no_instalments(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 700);
        $this->svc->void($s, $b->code, 'x', '482913', $this->refund(200));
        $this->assertSame('BOOKING_VOIDED', $this->code(fn () => $this->svc->void($s, $b->code, 'again', '482913', $this->refund(100))));
        $this->assertSame(1, DB::table('refunds')->count());
        $this->assertSame(200, (int) $b->fresh()->refunded_total);
        $this->assertFalse(collect(app('router')->getRoutes()->getRoutes())->contains(fn ($r) => str_contains($r->uri(), 'refund')), 'there is no refund route at all');
    }

    public function test_a_refund_is_not_an_expense_and_changes_no_expense_rows(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 700);
        $this->svc->void($s, $b->code, 'x', '482913', $this->refund(300));
        $this->assertSame(0, DB::table('expenses')->count());
    }

    public function test_the_refund_needs_the_refund_permission(): void
    {
        $s = $this->staff();
        app(PermissionService::class)->setUserOverride($this->owner(), $s, 'booking.refund', false);
        $b = $this->bookSlot($s, '2026-12-05', 14, 700);
        $this->expectException(HttpException::class);
        $this->svc->void($s, $b->code, 'x', '482913', $this->refund(100));
    }

    public function test_pos_operators_cannot_void(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 700);
        $this->expectException(HttpException::class);
        $this->svc->void($this->pos(), $b->code, 'x', '482913');
    }

    public function test_a_void_revokes_the_watch_login_and_cancels_unsent_sms_and_sends_nothing_new(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 2600);   // fully paid: watch login issued
        $this->assertNull(DB::table('watch_credentials')->first()->revoked_at);
        DB::table('sms_outbox')->update(['status' => 'pending']);   // pretend the confirmation was not sent yet
        LogSmsGateway::$sent = [];
        $this->svc->void($s, $b->code, 'x', '482913', $this->refund(2600));
        $this->assertNotNull(DB::table('watch_credentials')->first()->revoked_at);
        $this->assertSame('failed', DB::table('sms_outbox')->value('status'), 'the unsent confirmation is cancelled');
        app(SmsOutbox::class)->process();
        $this->assertSame([], LogSmsGateway::$sent, 'a void never sends an SMS');
        $this->assertSame(1, DB::table('sms_outbox')->count());
    }

    public function test_voiding_after_a_partial_payment_with_a_full_refund_leaves_a_consistent_booking(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $this->svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 600, 'method' => 'bkash', 'reference' => 'T1']);
        $v = $this->svc->void($s, $b->code, 'x', '482913', $this->refund(1100));
        $this->assertSame([1100, 1100, 0], [$v->paid_total, $v->refunded_total, $v->due]);
    }
}
