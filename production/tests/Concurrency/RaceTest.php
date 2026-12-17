<?php

namespace Tests\Concurrency;

use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Settings;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\Concerns\RealDatabase;
use Tests\Support\ParallelRunner;
use Tests\TestCase;

/**
 * Real parallel PHP processes against the real database (docs/08 "Concurrency"). SQLite would prove nothing here.
 * Each race must end with exactly one winner and a clean database.
 */
class RaceTest extends TestCase
{
    use Fixtures, RealDatabase;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRealDatabase();
        $clock = app(BusinessClock::class);
        $this->date = $clock->addDays($clock->today(), 6);   // a future day, so no slot has ended
    }

    protected function tearDown(): void
    {
        $this->tearDownRealDatabase();
        parent::tearDown();
    }

    /** @return array<int,User> */
    private function staffers(int $n): array
    {
        return array_map(fn () => $this->staff(), range(1, $n));
    }

    private function ok(array $results): array
    {
        return array_values(array_filter($results, fn ($r) => $r['ok'] === true));
    }

    private function codes(array $results): array
    {
        return array_values(array_map(fn ($r) => $r['code'], array_filter($results, fn ($r) => $r['ok'] === false)));
    }

    private function confirmInput(int $holdId, ?string $key = null, array $o = []): array
    {
        return array_merge(['hold_id' => $holdId, 'request_key' => $key ?? $this->uuid(), 'mobile' => '01711111111', 'name' => 'Rahim', 'discount_type' => 'none', 'discount_value' => 0, 'payment_amount' => 500, 'method' => 'cash'], $o);
    }

    public function test_eight_users_holding_the_same_slot_at_once_exactly_one_wins(): void
    {
        $users = $this->staffers(8);
        $r = ParallelRunner::run(array_map(fn ($u) => ['hold', ['user_id' => $u->id, 'date' => $this->date, 'slot' => 14]], $users));
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(array_fill(0, 7, 'SLOT_TAKEN'), $this->codes($r), json_encode($r));
        $this->assertSame(1, DB::table('slot_occupancies')->count());
        $this->assertSame(1, DB::table('slot_holds')->count());
        $this->assertSame(1, DB::table('slot_occupancies')->where('kind', 'hold')->whereNotNull('slot_hold_id')->count());
    }

    public function test_the_same_race_on_sixteen_different_slots_gives_everyone_their_own_slot(): void
    {
        $users = $this->staffers(8);
        $jobs = [];
        foreach ($users as $i => $u) {
            $jobs[] = ['hold', ['user_id' => $u->id, 'date' => $this->date, 'slot' => 5 + $i]];
        }
        $r = ParallelRunner::run($jobs);
        $this->assertCount(8, $this->ok($r), json_encode($r));
        $this->assertSame(8, DB::table('slot_occupancies')->count());
    }

    public function test_one_user_holding_two_slots_at_the_same_moment_ends_with_at_most_one_hold_and_no_orphans(): void
    {
        $u = $this->staff();
        $r = ParallelRunner::run([['hold', ['user_id' => $u->id, 'date' => $this->date, 'slot' => 7]], ['hold', ['user_id' => $u->id, 'date' => $this->date, 'slot' => 8]]]);
        $this->assertNotEmpty($this->ok($r), json_encode($r));
        $this->assertLessThanOrEqual(1, DB::table('slot_holds')->where('user_id', $u->id)->count());
        $this->assertSame(DB::table('slot_holds')->count(), DB::table('slot_occupancies')->count(), 'every occupancy has its hold and vice versa');
    }

    public function test_the_same_confirm_sent_four_times_at_once_makes_one_booking_one_payment_one_sms(): void
    {
        $u = $this->staff();
        $h = app(HoldService::class)->create($u, $this->date, 14);
        $key = $this->uuid();
        $r = ParallelRunner::run(array_fill(0, 4, ['confirm', ['user_id' => $u->id, 'input' => $this->confirmInput($h['hold_id'], $key)]]));
        $this->assertCount(4, $this->ok($r), 'a repeated request gets the same booking back: '.json_encode($r));
        $this->assertCount(1, array_unique(array_map(fn ($x) => $x['booking']['id'], $this->ok($r))), 'the same booking every time');
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame(1, DB::table('booking_payments')->count());
        $this->assertSame(1, DB::table('sms_outbox')->count());
        $this->assertSame(1, DB::table('slot_occupancies')->where('kind', 'booking')->count());
        $this->assertSame(0, DB::table('slot_holds')->count());
    }

    public function test_two_different_confirms_of_one_hold_make_exactly_one_booking(): void
    {
        $u = $this->staff();
        $h = app(HoldService::class)->create($u, $this->date, 14);
        $r = ParallelRunner::run([
            ['confirm', ['user_id' => $u->id, 'input' => $this->confirmInput($h['hold_id'], null, ['mobile' => '01711111111'])]],
            ['confirm', ['user_id' => $u->id, 'input' => $this->confirmInput($h['hold_id'], null, ['mobile' => '01722222222'])]],
            ['confirm', ['user_id' => $u->id, 'input' => $this->confirmInput($h['hold_id'], null, ['mobile' => '01733333333'])]],
        ]);
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(['HOLD_EXPIRED', 'HOLD_EXPIRED'], $this->codes($r));
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame(1, DB::table('booking_payments')->count());
        $this->assertSame(1, DB::table('slot_occupancies')->count());
    }

    public function test_someone_trying_to_take_the_slot_while_it_is_being_booked_never_wins(): void
    {
        $a = $this->staff();
        $others = $this->staffers(4);
        $h = app(HoldService::class)->create($a, $this->date, 14);
        $jobs = [['confirm', ['user_id' => $a->id, 'input' => $this->confirmInput($h['hold_id'])]]];
        foreach ($others as $o) {
            $jobs[] = ['hold', ['user_id' => $o->id, 'date' => $this->date, 'slot' => 14]];
        }
        $r = ParallelRunner::run($jobs);
        $this->assertTrue($r[0]['ok'], json_encode($r));
        $this->assertCount(1, $this->ok($r), 'nobody else got the slot: '.json_encode($r));
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame(0, DB::table('slot_holds')->count());
    }

    public function test_parallel_payments_can_never_push_paid_above_the_total(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, $this->date, 14, 500);               // total 2200/2600, due the rest
        $due = $b->due;
        $each = intdiv($due * 6, 10);                                  // 60% of the due: two of them cannot both fit
        $r = ParallelRunner::run(array_map(fn () => ['pay', ['user_id' => $s->id, 'code' => $b->code, 'input' => ['request_key' => $this->uuid(), 'amount' => $each, 'method' => 'cash']]], range(1, 5)));
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(array_fill(0, 4, 'EXCEEDS_DUE'), $this->codes($r));
        $fresh = $b->fresh();
        $this->assertSame(500 + $each, $fresh->paid_total);
        $this->assertLessThanOrEqual($fresh->total, $fresh->paid_total);
        $this->assertSame($fresh->paid_total, (int) DB::table('booking_payments')->where('booking_id', $b->id)->sum('amount'), 'cached total = sum of payment rows');
    }

    public function test_the_same_payment_sent_five_times_at_once_is_recorded_once(): void
    {
        $s = $this->staff();
        $b = $this->bookSlot($s, $this->date, 14, 500);
        $key = $this->uuid();
        $r = ParallelRunner::run(array_fill(0, 5, ['pay', ['user_id' => $s->id, 'code' => $b->code, 'input' => ['request_key' => $key, 'amount' => 700, 'method' => 'cash']]]));
        $this->assertCount(5, $this->ok($r), json_encode($r));
        $this->assertSame(2, DB::table('booking_payments')->where('booking_id', $b->id)->count(), 'the advance + one more');
        $this->assertSame(1200, $b->fresh()->paid_total);
    }

    public function test_two_people_paying_the_whole_balance_at_once_one_wins_one_fully_paid_sms_one_login(): void
    {
        $users = $this->staffers(3);
        $b = $this->bookSlot($users[0], $this->date, 14, 500);
        $r = ParallelRunner::run(array_map(fn ($u) => ['pay', ['user_id' => $u->id, 'code' => $b->code, 'input' => ['request_key' => $this->uuid(), 'amount' => $b->due, 'method' => 'cash']]], $users));
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(['EXCEEDS_DUE', 'EXCEEDS_DUE'], $this->codes($r));
        $this->assertSame(0, $b->fresh()->due);
        $this->assertSame(1, DB::table('sms_outbox')->where('event_key', "booking.fully_paid:{$b->id}")->count());
        $this->assertSame(2, DB::table('sms_outbox')->count(), 'never more than two SMS');
        $this->assertSame(1, DB::table('watch_credentials')->count());
    }

    public function test_four_voids_at_once_one_void_one_refund_and_a_free_slot(): void
    {
        $users = $this->staffers(4);
        $this->setPin();
        $b = $this->bookSlot($users[0], $this->date, 14, 700);
        $r = ParallelRunner::run(array_map(fn ($u) => ['void', ['user_id' => $u->id, 'code' => $b->code, 'pin' => '482913', 'refund' => ['amount' => 300, 'method' => 'cash', 'request_key' => $this->uuid()]]], $users));
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(array_fill(0, 3, 'BOOKING_VOIDED'), $this->codes($r));
        $this->assertSame(1, DB::table('booking_voids')->count());
        $this->assertSame(1, DB::table('refunds')->count());
        $this->assertSame(300, (int) $b->fresh()->refunded_total);
        $this->assertSame(0, DB::table('slot_occupancies')->count());
    }

    public function test_a_payment_racing_a_void_leaves_a_consistent_booking(): void
    {
        $s = $this->staff();
        $this->setPin();
        $b = $this->bookSlot($s, $this->date, 14, 700);
        $r = ParallelRunner::run([
            ['void', ['user_id' => $s->id, 'code' => $b->code, 'pin' => '482913', 'refund' => ['amount' => 700, 'method' => 'cash', 'request_key' => $this->uuid()]]],
            ['pay', ['user_id' => $s->id, 'code' => $b->code, 'input' => ['request_key' => $this->uuid(), 'amount' => 300, 'method' => 'cash']]],
        ]);
        $this->assertTrue($r[0]['ok'], json_encode($r));
        $fresh = $b->fresh();
        $this->assertSame('voided', $fresh->status);
        $this->assertSame((int) DB::table('booking_payments')->where('booking_id', $b->id)->sum('amount'), $fresh->paid_total, 'cached paid = payment rows, whichever came first');
        $this->assertSame(700, $fresh->refunded_total, 'the refund was decided against what was paid when the void ran');
        $this->assertGreaterThanOrEqual(0, $fresh->paid_total - $fresh->refunded_total);
        $this->assertLessThanOrEqual($fresh->total, $fresh->paid_total);
    }

    public function test_entry_authorized_by_two_people_at_once_happens_once(): void
    {
        $users = $this->staffers(3);
        $b = $this->bookSlot($users[0], $this->date, 14, 100);
        $b = app(BookingService::class)->collectPayment($users[0], $b->code, ['request_key' => $this->uuid(), 'amount' => $b->due, 'method' => 'cash']);
        $this->assertSame(0, $b->due);
        $r = ParallelRunner::run(array_map(fn ($u) => ['entry', ['user_id' => $u->id, 'code' => $b->code]], $users));
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(['ALREADY_ENTERED', 'ALREADY_ENTERED'], $this->codes($r));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'booking.entry')->count());
    }

    public function test_a_voided_slot_can_be_taken_by_exactly_one_of_several_people_at_once(): void
    {
        $users = $this->staffers(5);
        $this->setPin();
        $b = $this->bookSlot($users[0], $this->date, 14, 700);
        app(BookingService::class)->void($users[0], $b->code, 'x', '482913');
        $r = ParallelRunner::run(array_map(fn ($u) => ['hold', ['user_id' => $u->id, 'date' => $this->date, 'slot' => 14]], $users));
        $this->assertCount(1, $this->ok($r), json_encode($r));
        $this->assertSame(array_fill(0, 4, 'SLOT_TAKEN'), $this->codes($r));
    }

    // ---------------- online booking (R37) ----------------

    private function onlineOn(): void
    {
        app(Settings::class)->set('online_booking_enabled', true, $this->owner());
    }

    public function test_eight_customers_pressing_pay_for_the_same_slot_at_once_exactly_one_gets_the_hold(): void
    {
        $this->onlineOn();
        $jobs = [];
        for ($i = 1; $i <= 8; $i++) {
            $jobs[] = ['online_start', ['date' => $this->date, 'slot' => 14, 'mobile' => '0171111111'.$i, 'amount' => 500, 'ip' => "203.0.113.{$i}"]];
        }
        $r = ParallelRunner::run($jobs);
        $this->assertCount(1, $this->ok($r), json_encode($r));
        // the seven others are refused cleanly: "taken" if they lost the race itself, "held" (somebody is paying right now, R77) if they came a moment after the winner
        $codes = $this->codes($r);
        $this->assertCount(7, $codes, json_encode($r));
        $this->assertSame([], array_values(array_diff($codes, ['SLOT_TAKEN', 'SLOT_HELD'])), json_encode($r));
        $this->assertSame([1, 1, 1], [DB::table('slot_holds')->count(), DB::table('slot_occupancies')->count(), DB::table('online_checkouts')->where('status', 'pending')->count()]);
        $this->assertSame(1, DB::table('slot_holds')->whereNull('user_id')->count());
    }

    public function test_the_return_page_and_the_ipn_and_refreshes_at_the_same_instant_make_one_booking_one_payment_one_sms(): void
    {
        $this->onlineOn();
        $q = ParallelRunner::run([['online_start', ['date' => $this->date, 'slot' => 14, 'mobile' => '01711111111', 'amount' => 500, 'ip' => '203.0.113.1']]]);
        $this->assertTrue($q[0]['ok'], json_encode($q));
        $id = DB::table('online_checkouts')->value('id');
        $r = ParallelRunner::run(array_map(fn () => ['online_finalize', ['checkout_id' => $id]], range(1, 6)));
        $this->assertCount(6, $this->ok($r), json_encode($r));
        $this->assertSame(['paid'], array_values(array_unique(array_column($r, 'state'))), json_encode($r));
        $this->assertCount(1, array_unique(array_column($r, 'booking')), json_encode($r));
        $this->assertSame([1, 1, 1, 1], [DB::table('bookings')->count(), DB::table('booking_payments')->count(), DB::table('sms_outbox')->count(), DB::table('slot_occupancies')->where('kind', 'booking')->count()]);
        $this->assertSame(0, DB::table('online_refund_dues')->count());
        $this->assertSame(500, (int) DB::table('bookings')->value('paid_total'));
    }

    public function test_a_late_payment_racing_staff_holds_never_double_books_and_never_loses_money(): void
    {
        $this->onlineOn();
        ParallelRunner::run([['online_start', ['date' => $this->date, 'slot' => 14, 'mobile' => '01711111111', 'amount' => 500, 'ip' => '203.0.113.1']]]);
        $id = DB::table('online_checkouts')->value('id');
        // the payment page timed out: hold removed, the slot is free, then the money arrives while three staff try to hold it
        DB::table('slot_occupancies')->delete();
        DB::table('slot_holds')->delete();
        $users = $this->staffers(3);
        $jobs = [['online_finalize', ['checkout_id' => $id]]];
        foreach ($users as $u) {
            $jobs[] = ['hold', ['user_id' => $u->id, 'date' => $this->date, 'slot' => 14]];
        }
        $r = ParallelRunner::run($jobs);
        $this->assertSame(1, DB::table('slot_occupancies')->count(), json_encode($r));
        $bookings = DB::table('bookings')->count();
        $dues = DB::table('online_refund_dues')->count();
        $this->assertSame(1, $bookings + $dues, 'the money is either a booking or a refund due, never both and never nothing: '.json_encode($r));
        if ($bookings === 1) {
            $this->assertSame('booking', DB::table('slot_occupancies')->value('kind'));
            $this->assertCount(0, $this->ok(array_slice($r, 1)), 'no staff hold can exist on a booked slot: '.json_encode($r));
        } else {
            $this->assertSame('hold', DB::table('slot_occupancies')->value('kind'));
            $this->assertSame('refund_due', DB::table('online_checkouts')->value('status'));
        }
    }
}
