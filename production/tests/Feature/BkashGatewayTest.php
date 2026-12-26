<?php

namespace Tests\Feature;

use App\Services\Booking\HoldService;
use App\Services\Online\BkashGateway;
use App\Services\Online\OnlineBookingService;
use App\Services\Settings;
use App\Support\Preflight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The bKash adapter with faked bKash answers (no sandbox account yet): request shapes, money checks, the browser callback and the minute job. */
class BkashGatewayTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private const BASE = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['payment.driver' => 'bkash', 'payment.bkash.app_key' => 'APPKEY', 'payment.bkash.app_secret' => 'APPSECRET', 'payment.bkash.username' => 'merchant-user', 'payment.bkash.password' => 'merchant-pass', 'payment.bkash.sandbox' => true]);
        app(Settings::class)->set('online_booking_enabled', true, $this->owner());
        $this->nowIs('2026-12-02 10:00:00');
        Cache::flush();
    }

    /**
     * Fakes bKash. $pay = how execute and query answer for the payment of the newest checkout: 'completed', 'initiated', 'amount' (wrong amount), 'refused' (error), 'wrong_invoice'.
     */
    private function fakeBkash(string $execute = 'completed', string $query = 'completed'): void
    {
        $answer = function (string $how, string $paymentId) {
            $c = DB::table('online_checkouts')->where('gateway_session_key', $paymentId)->first();
            $inv = $c->tran_id ?? 'X';
            $base = ['statusCode' => '0000', 'statusMessage' => 'Successful', 'paymentID' => $paymentId, 'currency' => 'BDT', 'merchantInvoiceNumber' => $inv, 'amount' => (string) ($c->amount ?? 0), 'trxID' => 'TRX'.substr(sha1($paymentId), 0, 8), 'transactionStatus' => 'Completed'];

            return match ($how) {
                'completed' => $base,
                'initiated' => ['transactionStatus' => 'Initiated'] + $base,
                'amount' => ['amount' => (string) ($c->amount + 1)] + $base,
                'wrong_invoice' => ['merchantInvoiceNumber' => 'SOMEONE-ELSE'] + $base,
                'decimals' => ['amount' => ($c->amount).'.50'] + $base,
                default => ['statusCode' => '2062', 'statusMessage' => 'The payment has already been completed'],   // refused
            };
        };
        Http::swap(new Factory);   // a fresh fake each time: an old fake would still win
        Http::fake(function (Request $r) use ($execute, $query, $answer) {
            $url = $r->url();
            if (str_ends_with($url, '/token/grant')) {
                return Http::response(['statusCode' => '0000', 'id_token' => 'TOK', 'refresh_token' => 'REF', 'expires_in' => 3600]);
            }
            if (str_ends_with($url, '/checkout/create')) {
                $id = 'TR'.str_pad((string) DB::table('online_checkouts')->count(), 4, '0', STR_PAD_LEFT);

                return Http::response(['statusCode' => '0000', 'statusMessage' => 'Successful', 'paymentID' => $id, 'bkashURL' => 'https://sandbox.payment.bkash.com/redirect/tokenized/?paymentID='.$id, 'merchantInvoiceNumber' => $r['merchantInvoiceNumber']]);
            }
            if (str_ends_with($url, '/checkout/execute')) {
                return Http::response($answer($execute, (string) $r['paymentID']));
            }
            if (str_ends_with($url, '/payment/status')) {
                return Http::response($answer($query, (string) $r['paymentID']));
            }

            return Http::response([], 404);
        });
    }

    private function start(array $o = []): object
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/book', array_merge(['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim Uddin', 'mobile' => '01711111111', 'amount' => 800, 'website' => ''], $o))->assertRedirect();

        return DB::table('online_checkouts')->orderByDesc('id')->first();
    }

    // ---------------- requests ----------------

    public function test_the_payment_is_created_with_the_agreed_request_and_the_customer_goes_to_bkash(): void
    {
        $this->fakeBkash();
        $res = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim Uddin', 'mobile' => '01711111111', 'amount' => 800, 'website' => '']);
        $c = DB::table('online_checkouts')->first();
        $res->assertRedirect('https://sandbox.payment.bkash.com/redirect/tokenized/?paymentID=TR0001');
        $this->assertSame(['bkash', 'TR0001', 'pending'], [$c->gateway, $c->gateway_session_key, $c->status]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), self::BASE.'/tokenized/checkout/token/grant') && $r->hasHeader('username', 'merchant-user') && $r->hasHeader('password', 'merchant-pass') && $r['app_key'] === 'APPKEY' && $r['app_secret'] === 'APPSECRET');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), self::BASE.'/tokenized/checkout/create') && $r->hasHeader('Authorization', 'TOK') && $r->hasHeader('X-APP-Key', 'APPKEY')
            && $r['mode'] === '0011' && $r['amount'] === '800' && $r['currency'] === 'BDT' && $r['intent'] === 'sale' && $r['merchantInvoiceNumber'] === $c->tran_id
            && $r['callbackURL'] === route('pay.bkash', $c->token) && $r['payerReference'] === '01711111111');
        $this->assertSame('hold', DB::table('slot_occupancies')->value('kind'), 'the slot is held from here on');
    }

    public function test_the_token_is_asked_once_and_reused(): void
    {
        $this->fakeBkash();
        $g = new BkashGateway;
        foreach (['KT1', 'KT2'] as $t) {
            $g->init(['tran_id' => $t, 'amount' => 500, 'name' => 'A', 'mobile' => '01711111111', 'token' => str_repeat('a', 40), 'success_url' => '', 'fail_url' => '', 'cancel_url' => '', 'ipn_url' => '']);
        }
        $grants = collect(Http::recorded())->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/token/grant'))->count();
        $this->assertSame(1, $grants);
    }

    public function test_a_refused_create_leaves_no_hold_and_forgets_the_token(): void
    {
        Http::swap(new Factory);
        Http::fake(['*/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'TOK']), '*/checkout/create' => Http::response(['statusCode' => '2001', 'statusMessage' => 'Invalid App Key'])]);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'A', 'mobile' => '01733333333', 'amount' => 800, 'website' => ''])->assertSessionHasErrors('online');
        $this->assertSame([0, 0, 'failed'], [DB::table('slot_holds')->count(), DB::table('slot_occupancies')->count(), DB::table('online_checkouts')->value('status')]);
        $this->assertFalse(Cache::has('bkash.id_token'));
    }

    public function test_a_payment_page_on_a_strange_site_is_refused(): void
    {
        Http::swap(new Factory);
        Http::fake(['*/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'TOK']), '*/checkout/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'X1', 'bkashURL' => 'https://evil.example/pay'])]);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'A', 'mobile' => '01744444444', 'amount' => 800, 'website' => ''])->assertSessionHasErrors('online');
        $this->assertSame([0, 0], [DB::table('slot_holds')->count(), DB::table('slot_occupancies')->count()]);
    }

    public function test_the_gateway_needs_all_four_keys(): void
    {
        $this->assertTrue((new BkashGateway)->configured());
        foreach (['app_key', 'app_secret', 'username', 'password'] as $k) {
            config(["payment.bkash.{$k}" => '']);
            $this->assertFalse((new BkashGateway)->configured(), $k);
            config(["payment.bkash.{$k}" => 'x']);
        }
        config(['payment.bkash.password' => '']);
        $this->get('/book/2026-12-05/14')->assertSee('Online booking is paused');
        $this->assertSame('fail', collect(app(Preflight::class)->checks())->firstWhere('label', 'Online payment')['level']);
        config(['payment.bkash.password' => 'x']);
        $this->assertSame('warn', collect(app(Preflight::class)->checks())->firstWhere('label', 'Online payment')['level'], 'sandbox = test money');
        config(['payment.bkash.sandbox' => false]);
        $this->assertSame('ok', collect(app(Preflight::class)->checks())->firstWhere('label', 'Online payment')['level']);
    }

    // ---------------- the money checks ----------------

    public function test_only_a_completed_payment_for_our_invoice_in_whole_taka_counts(): void
    {
        $g = new BkashGateway;
        foreach (['completed' => true, 'initiated' => false, 'amount' => true, 'wrong_invoice' => false, 'decimals' => false, 'refused' => false] as $how => $valid) {
            $this->fakeBkash($how, $how);
            DB::table('online_checkouts')->delete();
            $c = $this->start(['mobile' => '017'.random_int(10000000, 99999999)]);
            $v = $g->validate(['session_key' => $c->gateway_session_key], $c->tran_id);
            $this->assertSame($valid, $v['valid'], $how.': '.$v['message']);
            if ($valid) {
                $this->assertSame($how === 'amount' ? $c->amount + 1 : (int) $c->amount, $v['amount']);
                $this->assertStringStartsWith('TRX', $v['bank_tran_id']);
            }
            DB::table('slot_occupancies')->delete();
            DB::table('slot_holds')->delete();
            Cache::flush();
            RateLimiter::clear('x');
            DB::table('online_checkouts')->delete();
        }
        $this->assertFalse($g->validate([], 'KT1')['valid'], 'no payment id');
    }

    public function test_when_execute_is_refused_the_state_is_asked_before_giving_up(): void
    {
        $this->fakeBkash('refused', 'completed');   // the second callback: "already completed" on execute, Completed on query
        $c = $this->start();
        $this->assertTrue((new BkashGateway)->validate(['session_key' => $c->gateway_session_key], $c->tran_id)['valid']);
        $this->fakeBkash('refused', 'initiated');
        $this->assertFalse((new BkashGateway)->validate(['session_key' => $c->gateway_session_key], $c->tran_id)['valid']);
    }

    // ---------------- the browser comes back ----------------

    public function test_success_is_confirmed_by_our_server_and_makes_one_booking(): void
    {
        $this->fakeBkash();
        $c = $this->start();
        $this->get(route('pay.bkash', $c->token).'?status=success')->assertRedirect(route('pay.result', $c->token));
        $this->get(route('pay.bkash', $c->token).'?status=success');   // a refresh
        $b = DB::table('bookings')->first();
        $this->assertSame([1, 'online', 800, 2600, 'confirmed'], [DB::table('bookings')->count(), $b->source, $b->paid_total, $b->total, $b->status]);
        $p = DB::table('booking_payments')->first();
        $this->assertSame(['online', 'advance'], [$p->method, $p->kind]);
        $this->assertStringStartsWith('TRX', $p->reference);
        $this->assertSame('paid', DB::table('online_checkouts')->value('status'));
        $this->get(route('pay.result', $c->token))->assertRedirect(route('ticket', DB::table('online_checkouts')->value('ticket_token')));
        $this->assertSame(1, DB::table('sms_outbox')->count());
    }

    public function test_failure_and_cancel_free_the_slot(): void
    {
        $this->fakeBkash();
        foreach (['failure' => 'failed', 'cancel' => 'cancelled'] as $word => $status) {
            DB::table('online_checkouts')->delete();
            DB::table('slot_occupancies')->delete();
            DB::table('slot_holds')->delete();
            $c = $this->start(['mobile' => '017'.random_int(10000000, 99999999)]);
            $this->get(route('pay.bkash', $c->token).'?status='.$word)->assertRedirect(route('pay.result', $c->token));
            $this->assertSame([$status, 0, 0], [DB::table('online_checkouts')->where('id', $c->id)->value('status'), DB::table('slot_holds')->count(), DB::table('bookings')->count()]);
        }
    }

    public function test_a_forged_success_word_does_not_book_when_bkash_does_not_confirm(): void
    {
        $this->fakeBkash('initiated', 'initiated');
        $c = $this->start();
        $this->get(route('pay.bkash', $c->token).'?status=success')->assertRedirect(route('pay.result', $c->token));
        $this->assertSame([0, 'pending'], [DB::table('bookings')->count(), DB::table('online_checkouts')->value('status')]);
        $this->get(route('pay.result', $c->token))->assertOk()->assertSee('Checking your');
        // no status at all, a strange one, and a made-up token
        $this->get(route('pay.bkash', $c->token))->assertRedirect();
        $this->assertSame(0, DB::table('bookings')->count());
        $this->get(route('pay.bkash', str_repeat('a', 40)).'?status=success')->assertNotFound();
    }

    public function test_a_different_amount_is_never_booked_it_becomes_a_refund_due(): void
    {
        $this->fakeBkash('amount', 'amount');
        $c = $this->start();
        $this->get(route('pay.bkash', $c->token).'?status=success');
        $this->assertSame([0, 'refund_due'], [DB::table('bookings')->count(), DB::table('online_checkouts')->value('status')]);
        $d = DB::table('online_refund_dues')->first();
        $this->assertSame([801, 'amount_mismatch'], [$d->amount, $d->reason]);
    }

    // ---------------- the minute job ----------------

    public function test_a_customer_who_paid_but_never_came_back_still_gets_the_booking(): void
    {
        $this->fakeBkash('initiated', 'completed');
        $c = $this->start();
        $this->nowIs('2026-12-02 10:07:00');
        Carbon::setTestNow(now());
        app(HoldService::class)->cleanupExpired();
        app(OnlineBookingService::class)->expirePending();
        $this->assertSame('expired', DB::table('online_checkouts')->value('status'));
        $this->assertSame(1, app(OnlineBookingService::class)->reconcile());
        $this->assertSame(['paid', 1], [DB::table('online_checkouts')->where('id', $c->id)->value('status'), DB::table('bookings')->count()]);
        $this->assertSame(0, app(OnlineBookingService::class)->reconcile(), 'nothing is done twice');
        $this->assertSame(1, DB::table('booking_payments')->count());
    }

    public function test_the_minute_job_ignores_unpaid_old_and_other_gateway_payments_and_a_lost_slot_becomes_a_refund(): void
    {
        $this->fakeBkash('initiated', 'initiated');
        $c = $this->start();
        $this->assertSame(0, app(OnlineBookingService::class)->reconcile(), 'bKash says it is not completed');
        $this->assertSame('pending', DB::table('online_checkouts')->value('status'));

        $this->fakeBkash('initiated', 'completed');
        DB::table('online_checkouts')->where('id', $c->id)->update(['created_at' => now()->subHours(4)]);
        $this->assertSame(0, app(OnlineBookingService::class)->reconcile(), 'older than 3 hours: left for a human');
        DB::table('online_checkouts')->where('id', $c->id)->update(['created_at' => now(), 'gateway' => 'sslcommerz']);
        $this->assertSame(0, app(OnlineBookingService::class)->reconcile(), 'another gateway');

        // paid, but somebody else took the slot meanwhile
        DB::table('online_checkouts')->where('id', $c->id)->update(['gateway' => 'bkash']);
        DB::table('slot_occupancies')->delete();
        DB::table('slot_holds')->delete();
        $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->assertSame(1, app(OnlineBookingService::class)->reconcile());
        $this->assertSame([1, 'refund_due'], [DB::table('bookings')->count(), DB::table('online_checkouts')->where('id', $c->id)->value('status')]);
        $this->assertSame(800, (int) DB::table('online_refund_dues')->value('amount'));
    }

    public function test_the_minute_jobs_are_on_the_schedule(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description)->implode('|');
        $this->assertStringContainsString('online-reconcile', $events);
    }

    // ---------------- ready for the sandbox ----------------

    public function test_the_check_command_walks_through_the_steps_and_never_prints_a_secret(): void
    {
        $this->fakeBkash();
        $this->artisan('bkash:check --amount=10')->expectsOutputToContain('SANDBOX')->expectsOutputToContain('paymentID:')->expectsOutputToContain('https://sandbox.payment.bkash.com/')->assertSuccessful();
        $this->artisan('bkash:check --payment=TR0001')->expectsOutputToContain('Payment status')->assertSuccessful();
        $out = new BufferedOutput;
        Artisan::call('bkash:check', ['--payment' => 'TR0001', '--execute' => true], $out);
        $text = Artisan::output();
        $this->assertStringContainsString('Execute', $text);
        foreach (['APPSECRET', 'merchant-pass', 'TOK'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
        $this->artisan('bkash:check --trx=TRX123')->expectsOutputToContain('Search transaction');
    }

    public function test_the_check_command_refuses_live_keys_without_the_live_flag_and_missing_keys(): void
    {
        $this->fakeBkash();
        config(['payment.bkash.sandbox' => false]);
        $this->artisan('bkash:check')->expectsOutputToContain('LIVE keys')->assertFailed();
        config(['payment.bkash.sandbox' => true, 'payment.bkash.app_key' => '']);
        $this->artisan('bkash:check')->expectsOutputToContain('Set BKASH_APP_KEY')->assertFailed();
    }

    public function test_the_log_hides_the_secrets_and_is_off_unless_asked_for(): void
    {
        $file = storage_path('logs/bkash.log');
        @unlink($file);
        $this->fakeBkash();
        $this->start();
        $this->assertFileDoesNotExist($file, 'off by default');
        config(['payment.bkash.log' => true]);
        Cache::flush();
        DB::table('online_checkouts')->delete();
        DB::table('slot_occupancies')->delete();
        DB::table('slot_holds')->delete();
        $this->start(['mobile' => '01822222222']);
        $log = (string) file_get_contents($file);
        $this->assertStringContainsString('/tokenized/checkout/create', $log);
        $this->assertStringContainsString('merchantInvoiceNumber', $log);
        foreach (['APPSECRET', 'merchant-pass', 'merchant-user', '"id_token":"TOK"'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        @unlink($file);
    }

    public function test_an_old_token_is_replaced_once_and_the_amount_format_can_be_switched(): void
    {
        Http::swap(new Factory);
        $n = 0;
        Http::fake(function (Request $r) use (&$n) {
            if (str_ends_with($r->url(), '/token/grant')) {
                return Http::response(['statusCode' => '0000', 'id_token' => 'TOK'.(++$n)]);
            }

            // the first token is refused, the second works
            return $r->hasHeader('Authorization', 'TOK1')
                ? Http::response(['statusCode' => '9001', 'statusMessage' => 'Invalid token'], 401)
                : Http::response(['statusCode' => '0000', 'paymentID' => 'P1', 'bkashURL' => 'https://sandbox.payment.bkash.com/x?p=P1', 'amountSent' => $r['amount']]);
        });
        config(['payment.bkash.amount_decimals' => true]);
        $r = (new BkashGateway)->init(['tran_id' => 'KT1', 'amount' => 800, 'name' => 'A', 'mobile' => '01711111111', 'token' => str_repeat('a', 40), 'success_url' => '', 'fail_url' => '', 'cancel_url' => '', 'ipn_url' => '']);
        $this->assertSame('P1', $r['session_key']);
        $this->assertSame(2, $n, 'a new token was asked for once');
        Http::assertSent(fn (Request $q) => str_ends_with($q->url(), '/checkout/create') && $q->hasHeader('Authorization', 'TOK2') && $q['amount'] === '800.00');
    }

    public function test_the_owner_can_run_the_sandbox_check_from_a_page_and_nobody_else_can(): void
    {
        $this->fakeBkash();
        $o = $this->owner();
        $this->actingAs($o)->get('/admin/bkash')->assertOk()->assertSee('SANDBOX')->assertSee('all four set');
        $this->actingAs($o)->post('/admin/bkash/token')->assertSessionHas('bkash_result.data', ['token received' => true]);
        $this->actingAs($o)->post('/admin/bkash/create', ['amount' => 25])->assertSessionHas('bkash_result');
        $this->actingAs($o)->post('/admin/bkash/query', ['payment_id' => 'TR0001'])->assertSessionHas('bkash_result.step', 'query');
        $this->actingAs($o)->post('/admin/bkash/execute', ['payment_id' => 'TR0001'])->assertSessionHas('bkash_result.step', 'execute');
        $this->actingAs($o)->post('/admin/bkash/search', ['trx_id' => 'TRX1'])->assertSessionHas('bkash_result.step', 'search');
        $page = $this->actingAs($o)->followingRedirects()->post('/admin/bkash/token')->getContent();
        foreach (['APPSECRET', 'merchant-pass', 'TOK'] as $secret) {
            $this->assertStringNotContainsString($secret, $page);
        }
        $this->actingAs($o)->post('/admin/bkash/create', ['amount' => 5000])->assertSessionHasErrors('amount');
        $this->actingAs($o)->post('/admin/bkash/query', ['payment_id' => '../x'])->assertSessionHasErrors('payment_id');
        $this->actingAs($o)->post('/admin/bkash/nonsense')->assertNotFound();
        foreach ([$this->staff(), $this->pos()] as $u) {
            $this->actingAs($u)->get('/admin/bkash')->assertForbidden();
            $this->actingAs($u)->post('/admin/bkash/token')->assertForbidden();
        }
        config(['payment.bkash.sandbox' => false]);
        $this->actingAs($o)->post('/admin/bkash/token')->assertSessionHasErrors('bkash');
        $this->actingAs($o)->get('/admin/health')->assertSee('bKash sandbox check');
    }
}
