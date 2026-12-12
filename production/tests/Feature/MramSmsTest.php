<?php

namespace Tests\Feature;

use App\Services\Booking\BookingService;
use App\Services\Settings;
use App\Services\Sms\MramSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsOutbox;
use App\Support\Preflight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** SMS through MRAM Technologies (R58): the request, how replies are read, the Settings form, the outbox and Health. */
class MramSmsTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
    }

    private function gw(): MramSmsGateway
    {
        return new MramSmsGateway('KEY123', 'KhulnaTurf');
    }

    /** A fresh fake each time (Laravel keeps the first matching stub otherwise). */
    private function reply(mixed $body, int $status = 200, string $url = 'msg.mram.com.bd/*'): void
    {
        Http::swap(new Factory);
        Http::fake([$url => Http::response($body, $status)]);
    }

    private function configure(): void
    {
        $s = app(Settings::class);
        $s->set('sms_driver', 'mram');
        $s->set('sms_sender_id', 'KhulnaTurf');
        $s->set('sms_api_key', Crypt::encryptString('KEY123'));
    }

    public function test_numbers_are_sent_in_the_88_format(): void
    {
        $this->assertSame('8801711111111', MramSmsGateway::number('01711111111'));
        $this->assertSame('8801711111111', MramSmsGateway::number('+8801711111111'));
        $this->assertSame('8801711111111', MramSmsGateway::number('1711111111'));
    }

    public function test_it_sends_the_documented_request_and_reads_the_message_id(): void
    {
        $this->reply(['response_code' => 202, 'message_id' => 987654, 'success_message' => 'SMS Submitted Successfully 1'], 200, 'msg.mram.com.bd/*');
        $id = $this->gw()->send('01711111111', 'Khulna Turf: KT-000001 confirmed.');
        $this->assertSame('987654', $id);
        Http::assertSent(function (Request $r) {
            $d = $r->data();

            return str_starts_with($r->url(), 'https://msg.mram.com.bd/smsapi') && $r->method() === 'POST'
                && $d['api_key'] === 'KEY123' && $d['type'] === 'text' && $d['contacts'] === '8801711111111' && $d['senderid'] === 'KhulnaTurf'
                && $d['msg'] === 'Khulna Turf: KT-000001 confirmed.' && $d['label'] === 'transactional';
        });
    }

    public function test_a_provider_error_code_is_a_failure_with_plain_words_in_json_or_text(): void
    {
        foreach ([[json_encode(['response_code' => 1007, 'error_message' => 'x']), 'balance is not enough'], ['1002', 'Sender ID'], ['{"response_code":1016}', 'IP address'], ['Error 1003: API not found', 'API key']] as [$body, $words]) {
            $this->reply($body, 200, 'msg.mram.com.bd/*');
            try {
                $this->gw()->send('01711111111', 'hi');
                $this->fail("accepted: $body");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($words, $e->getMessage(), $body);
                $this->assertStringContainsString('SMS provider error', $e->getMessage());
            }
        }
    }

    public function test_server_errors_fail_but_an_unrecognised_ok_reply_is_accepted_and_kept_for_the_owner(): void
    {
        $this->reply('oops', 503, 'msg.mram.com.bd/*');
        $this->expectException(\RuntimeException::class);
        try {
            $this->gw()->send('01711111111', 'hi');
        } finally {
            $this->reply('SMS-ACCEPTED-FOR-DELIVERY', 200, 'msg.mram.com.bd/*');
            $this->assertSame('mram-ok', $this->gw()->send('01711111111', 'hi'));     // "ACCEPTED" counts
            $this->reply('some new format', 200, 'msg.mram.com.bd/*');
            $this->assertStringStartsWith('unverified: some new format', $this->gw()->send('01711111111', 'hi'));
        }
    }

    public function test_the_owner_saves_sms_settings_the_key_is_scrambled_and_never_shown_again(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->post('/settings/sms', ['sms_driver' => 'mram', 'sms_sender_id' => '', 'sms_api_key' => 'KEY123'])->assertSessionHasErrors('sms_driver');
        $this->actingAs($o)->post('/settings/sms', ['sms_driver' => 'mram', 'sms_sender_id' => 'KhulnaTurf', 'sms_api_key' => ''])->assertSessionHasErrors('sms_driver');
        $this->actingAs($o)->post('/settings/sms', ['sms_driver' => 'mram', 'sms_sender_id' => 'Bad<script>', 'sms_api_key' => 'KEY123'])->assertSessionHasErrors('sms_sender_id');
        $this->actingAs($o)->post('/settings/sms', ['sms_driver' => 'mram', 'sms_sender_id' => 'KhulnaTurf', 'sms_api_key' => 'KEY123'])->assertSessionHas('status');
        $s = app(Settings::class);
        $this->assertNotSame('KEY123', $s->get('sms_api_key'));
        $this->assertSame('KEY123', Crypt::decryptString($s->get('sms_api_key')));
        $page = $this->actingAs($o)->get('/settings')->assertOk()->assertSee('SMS to customers')->assertSee('Saved. Leave empty to keep it.');
        $this->assertStringNotContainsString('KEY123', $page->getContent());
        $this->assertStringNotContainsString('KEY123', DB::table('audit_logs')->pluck('after')->implode(' '));
        // a blank key keeps the old one; OFF keeps the data but sends nothing
        $this->actingAs($o)->post('/settings/sms', ['sms_driver' => 'log', 'sms_sender_id' => 'KhulnaTurf', 'sms_api_key' => ''])->assertSessionHas('status');
        $this->assertSame('KEY123', Crypt::decryptString(app(Settings::class)->get('sms_api_key')));
        $this->assertSame('log', app(SmsGateway::class)->name());
        $this->actingAs($this->staff())->post('/settings/sms', ['sms_driver' => 'log'])->assertForbidden();
    }

    public function test_the_test_button_sends_one_message_and_shows_the_provider_reply_or_the_reason(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->post('/settings/sms/test', ['test_mobile' => '01711111111'])->assertSessionHasErrors('sms_test');   // not set up yet
        $this->configure();
        $this->reply(['response_code' => 202, 'message_id' => 55], 200, 'msg.mram.com.bd/*');
        $r = $this->actingAs($o)->post('/settings/sms/test', ['test_mobile' => '01711111111'])->assertSessionHas('status');
        $this->assertStringContainsString('"response_code":202', (string) session('status'));
        Http::assertSentCount(1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'sms.test')->count());
        $this->assertStringNotContainsString('01711111111', (string) DB::table('audit_logs')->where('action', 'sms.test')->value('after'), 'the number is masked in the audit');
        $this->reply(['response_code' => 1007], 200, 'msg.mram.com.bd/*');
        $this->actingAs($o)->post('/settings/sms/test', ['test_mobile' => '01711111111'])->assertSessionHasErrors('sms_test');
        $this->actingAs($o)->post('/settings/sms/test', ['test_mobile' => '12345'])->assertSessionHasErrors('test_mobile');
        $this->actingAs($this->staff())->post('/settings/sms/test', ['test_mobile' => '01711111111'])->assertForbidden();
    }

    public function test_a_booking_sms_goes_out_through_mram_once_and_the_row_is_never_sent_again(): void
    {
        $this->configure();
        $this->reply(['response_code' => 202, 'message_id' => 4242], 200, 'msg.mram.com.bd/*');
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->assertSame('mram', app(SmsGateway::class)->name());
        app(SmsOutbox::class)->process();
        app(SmsOutbox::class)->process();
        $row = DB::table('sms_outbox')->where('booking_id', $b->id)->first();
        $this->assertSame(['sent', 'mram', '4242'], [$row->status, $row->provider, $row->provider_message_id]);
        Http::assertSentCount(1);
        // a provider failure is retried later, not lost
        $this->reply(['response_code' => 1007], 200, 'msg.mram.com.bd/*');
        $this->bookSlot($this->staff(), '2026-12-05', 13, 500, ['mobile' => '01722222222']);
        app(SmsOutbox::class)->process();
        $retry = DB::table('sms_outbox')->where('to_mobile', '01722222222')->first();
        $this->assertSame('retry', $retry->status);
        $this->assertStringContainsString('balance', (string) $retry->last_error);
    }

    public function test_health_shows_sms_off_or_the_credit_left(): void
    {
        $find = fn () => collect(app(Preflight::class)->checks())->firstWhere('label', 'SMS sending');
        $this->assertSame('warn', $find()['level']);
        $this->configure();
        $this->reply('Balance: 120.50', 200, 'msg.mram.com.bd/miscapi/*');
        $c = $find();
        $this->assertSame('ok', $c['level']);
        $this->assertStringContainsString('120.50', $c['detail']);
        $this->reply('', 500, 'msg.mram.com.bd/miscapi/*');
        $this->assertSame('warn', $find()['level']);
    }

    public function test_the_result_of_a_button_is_shown_inside_its_own_card_not_only_at_the_top_of_the_page(): void
    {
        $this->configure();
        $this->reply(['response_code' => 202, 'message_id' => 7]);
        $o = $this->owner();
        $res = $this->actingAs($o)->post('/settings/sms/test', ['test_mobile' => '01711111111']);
        $res->assertRedirect(route('settings').'#sms-test');
        $page = $this->actingAs($o)->withSession(['status' => 'Test SMS sent to 01711111111. The provider answered: {"response_code":202}', 'where' => 'sms-test'])->get('/settings')->getContent();
        $card = substr($page, (int) strpos($page, 'id="sms-test"'), 700);
        $this->assertStringContainsString('Test SMS sent to 01711111111', $card, 'the message is inside the test card');
        $this->reply(['response_code' => 1007]);
        $this->actingAs($o)->post('/settings/sms/test', ['test_mobile' => '01711111111'])->assertRedirect(route('settings').'#sms-test')->assertSessionHasErrors('sms_test');
    }

    public function test_the_owner_decides_in_settings_whether_the_fully_paid_sms_carries_the_watch_login(): void
    {
        $o = $this->owner();
        $staff = $this->staff();
        // ticked (the default): the link, ID and password are in the SMS
        $b = $this->bookSlot($staff, '2026-12-05', 14, 2600);   // paid in full at once -> the "confirmed" SMS carries the login
        $on = DB::table('sms_outbox')->where('booking_id', $b->id)->where('event_key', 'like', 'booking.confirmed%')->value('body');
        $this->assertStringContainsString('Pass ', $on);
        $this->assertStringContainsString('/watch', $on);
        // unticked: one setting for every booking
        $this->actingAs($o)->post('/settings/sms', ['sms_driver' => 'log', 'sms_sender_id' => '']);   // no tick sent = off
        $this->assertFalse((bool) app(Settings::class)->get('sms_send_watch'));
        $b2 = $this->bookSlot($staff, '2026-12-05', 13, 2600);
        $off = DB::table('sms_outbox')->where('booking_id', $b2->id)->where('event_key', 'like', 'booking.confirmed%')->value('body');
        $this->assertStringContainsString('fully paid', $off);
        $this->assertStringNotContainsString('Pass ', $off);
        $this->assertStringNotContainsString(' ID ', $off);
        $this->assertStringNotContainsString('/watch', $off, 'no login page, no password');
        $this->assertStringContainsString('Watch live: ', $off, 'the customer still gets the public live link (R67)');
        $this->assertStringContainsString('/live', $off);
        $this->assertLessThanOrEqual(160, strlen($off));
        // a part payment then the rest: the "fully paid" SMS is still sent, without the login
        $b3 = $this->bookSlot($staff, '2026-12-05', 12, 500);
        app(BookingService::class)->collectPayment($staff, $b3->code, ['request_key' => $this->uuid(), 'amount' => (string) ($b3->total - 500), 'method' => 'cash']);
        $fp = DB::table('sms_outbox')->where('booking_id', $b3->id)->where('event_key', 'like', 'booking.fully_paid%')->value('body');
        $this->assertStringContainsString('fully paid', (string) $fp);
        $this->assertStringNotContainsString('Pass ', (string) $fp);
        $this->assertStringContainsString('/live', (string) $fp);
        $this->assertLessThanOrEqual(160, strlen((string) $fp));
        $this->assertSame(2, DB::table('sms_outbox')->where('booking_id', $b3->id)->count(), 'still at most two SMS per booking');
        // tick it again
        $this->actingAs($o)->post('/settings/sms', ['sms_driver' => 'log', 'sms_sender_id' => '', 'sms_send_watch' => '1']);
        $this->assertTrue((bool) app(Settings::class)->get('sms_send_watch'));
        $page = $this->actingAs($o)->get('/settings')->assertOk()->assertSee('live-watch link, ID and password')->getContent();
        $this->assertMatchesRegularExpression('/name="sms_send_watch"[^>]*checked/', $page);
        $this->actingAs($this->staff())->post('/settings/sms', ['sms_driver' => 'log'])->assertForbidden();
    }
}
