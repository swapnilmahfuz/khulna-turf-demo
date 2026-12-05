<?php

namespace Tests\Feature;

use App\Services\Booking\BookingService;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsOutbox;
use App\Services\Sms\SmsTexts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class SmsTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        LogSmsGateway::$sent = [];
        config(['app.url' => 'https://kturf.bd']);
    }

    /** A gateway that fails $failures times and then works. */
    private function flaky(int $failures): object
    {
        $gw = new class($failures) implements SmsGateway
        {
            public int $calls = 0;

            public array $ok = [];

            public function __construct(public int $failures) {}

            public function send(string $to, string $text): string
            {
                $this->calls++;
                if ($this->failures-- > 0) {
                    throw new RuntimeException('provider down');
                }
                $this->ok[] = $text;

                return 'm'.$this->calls;
            }

            public function name(): string
            {
                return 'fake';
            }
        };
        $this->app->instance(SmsGateway::class, $gw);
        $this->app->forgetInstance(SmsOutbox::class);
        $this->app->forgetInstance(BookingService::class);

        return $gw;
    }

    public function test_the_two_texts_fit_in_160_characters_and_use_tk_not_the_taka_sign(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500, ['name' => 'A Very Long Customer Name Here']);
        $t = app(SmsTexts::class);
        $confirmed = $t->confirmed($b);
        $this->assertLessThanOrEqual(160, strlen($confirmed), $confirmed);
        $this->assertStringContainsString('Tk 500', $confirmed);
        $this->assertStringNotContainsString('৳', $confirmed);
        $this->assertTrue(mb_strlen($confirmed) === strlen($confirmed), 'plain ASCII (a Unicode SMS costs double)');
        $fully = $t->fullyPaid($b, ['watch_id' => 'KT482913', 'password' => '551902']);
        $this->assertLessThanOrEqual(160, strlen($fully), $fully);
        $this->assertSame("Khulna Turf {$b->code} fully paid. Watch live 5 Dec 7:30 pm-9:00 pm at kturf.bd/watch ID KT482913 Pass 551902", $fully);
        $this->assertStringNotContainsString('Rahim', $confirmed.$fully, 'no customer name in an SMS');
    }

    public function test_a_failed_send_is_retried_after_1_2_5_10_15_minutes_then_marked_failed(): void
    {
        $gw = $this->flaky(99);
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $row = fn () => DB::table('sms_outbox')->where('booking_id', $b->id)->first();
        $this->assertSame(['retry', 1, '2026-12-02 10:01:00'], [$row()->status, (int) $row()->attempts, $row()->next_attempt_at]);
        $steps = [['10:00:30', 0], ['10:01:00', 1]];
        $this->nowIs('2026-12-02 10:00:30');
        $this->assertSame(0, app(SmsOutbox::class)->process(), 'not due yet');
        $this->assertSame(1, $gw->calls);
        foreach ([['10:01:00', '10:03:00', 2], ['10:03:00', '10:08:00', 3], ['10:08:00', '10:18:00', 4]] as [$at, $next, $attempts]) {
            $this->nowIs("2026-12-02 {$at}");
            app(SmsOutbox::class)->process();
            $this->assertSame(['retry', $attempts, "2026-12-02 {$next}"], [$row()->status, (int) $row()->attempts, $row()->next_attempt_at], "after attempt {$attempts}");
        }
        $this->nowIs('2026-12-02 10:18:00');
        app(SmsOutbox::class)->process();
        $this->assertSame(['failed', 5], [$row()->status, (int) $row()->attempts]);
        $this->assertSame('provider down', $row()->last_error);
        $this->nowIs('2026-12-02 12:00:00');
        $this->assertSame(0, app(SmsOutbox::class)->process(), 'a failed SMS is not tried again by itself');
        $this->assertSame(5, $gw->calls);
    }

    public function test_a_retry_that_works_sends_once_and_a_sent_sms_is_never_sent_again(): void
    {
        $gw = $this->flaky(1);
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->nowIs('2026-12-02 10:01:00');
        $this->assertSame(1, app(SmsOutbox::class)->process());
        $this->assertSame('sent', DB::table('sms_outbox')->where('booking_id', $b->id)->value('status'));
        $this->nowIs('2026-12-02 11:00:00');
        $this->assertSame(0, app(SmsOutbox::class)->process());
        $this->assertSame(0, app(SmsOutbox::class)->process());
        $this->assertCount(1, $gw->ok);
        $this->assertSame(2, $gw->calls);
    }

    public function test_only_one_sender_can_claim_a_message(): void
    {
        $gw = $this->flaky(0);
        $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $id = (int) DB::table('sms_outbox')->value('id');
        $this->assertFalse(app(SmsOutbox::class)->attempt($id), 'it was already sent right after the commit');
        DB::table('sms_outbox')->where('id', $id)->update(['status' => 'sending', 'locked_until' => '2026-12-02 10:02:00']);
        $this->assertFalse(app(SmsOutbox::class)->attempt($id), 'another process holds it');
        $this->nowIs('2026-12-02 10:02:01');
        $this->assertTrue(app(SmsOutbox::class)->attempt($id), 'the lock of a dead sender runs out');
        $this->assertCount(2, $gw->ok);
    }

    public function test_the_owner_can_retry_a_failed_sms_but_staff_cannot(): void
    {
        $gw = $this->flaky(5);
        $b = $this->bookSlot($s = $this->staff(), '2026-12-05', 14, 500);
        foreach (['10:01:00', '10:03:00', '10:08:00', '10:18:00'] as $at) {
            $this->nowIs("2026-12-02 {$at}");
            app(SmsOutbox::class)->process();
        }
        $this->assertSame('failed', DB::table('sms_outbox')->value('status'));
        $id = (int) DB::table('sms_outbox')->value('id');
        $this->actingAs($s)->post("/sms/{$id}/retry")->assertForbidden();
        $gw->failures = 0;
        $this->actingAs($this->owner())->post("/sms/{$id}/retry")->assertSessionHas('status');
        $this->assertSame('sent', DB::table('sms_outbox')->value('status'));
        $this->assertCount(1, $gw->ok, 'one successful send, never two');
        $this->assertDatabaseHas('audit_logs', ['action' => 'sms.retry']);
        $this->actingAs($this->owner())->post("/sms/{$id}/retry");
        $this->assertCount(1, $gw->ok);
    }

    public function test_a_booking_gets_at_most_two_sms_in_its_whole_life(): void
    {
        $s = $this->staff();
        $svc = app(BookingService::class);
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 600, 'method' => 'cash']);
        $this->actingAs($s)->get("/bookings/{$b->code}/receipt");
        $svc->collectPayment($s, $b->code, ['request_key' => $this->uuid(), 'amount' => 1500, 'method' => 'cash']);
        $this->setPin();
        $svc->void($s, $b->code, 'x', '482913', ['amount' => 100, 'method' => 'cash', 'request_key' => $this->uuid()]);
        $this->assertSame(["booking.confirmed:{$b->id}", "booking.fully_paid:{$b->id}"], DB::table('sms_outbox')->orderBy('id')->pluck('event_key')->all());
        $this->assertCount(2, LogSmsGateway::$sent);
    }

    public function test_the_queue_refuses_the_same_event_twice(): void
    {
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->assertFalse(app(SmsOutbox::class)->queue("booking.confirmed:{$b->id}", $b, 'again'));
        $this->assertSame(1, DB::table('sms_outbox')->count());
    }

    public function test_the_scheduler_command_sends_what_is_due(): void
    {
        $gw = $this->flaky(1);
        $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->nowIs('2026-12-02 10:01:00');
        $this->artisan('sms:process')->expectsOutput('Sent 1 SMS.')->assertSuccessful();
        $this->assertCount(1, $gw->ok);
    }
}
