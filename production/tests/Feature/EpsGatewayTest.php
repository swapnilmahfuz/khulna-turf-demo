<?php

namespace Tests\Feature;

use App\Services\Online\EpsGateway;
use App\Services\Online\PaymentSettings;
use App\Services\Settings;
use App\Support\Preflight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** EPS (an alternative to bKash, R60) with faked EPS answers: the signed requests, the money checks, the return to our site and the Settings card. */
class EpsGatewayTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private const BASE = 'https://sandboxpgapi.eps.com.bd';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $s = app(Settings::class);
        $s->set('payment_driver', 'eps');
        $s->set('eps_sandbox', true);
        $s->set('eps_merchant_id', 'MERCH1');
        $s->set('eps_store_id', 'STORE1');
        $s->set('eps_username', 'merchant@example.com');
        $s->set('eps_password', Crypt::encryptString('PASS-1'));
        $s->set('eps_hash_key', Crypt::encryptString('HASHKEY-1'));
        $s->set('online_booking_enabled', true);
        $this->nowIs('2026-12-02 10:00:00');
        Cache::flush();
    }

    /** $status = what the status call answers: success | pending | failed | amount | other | down */
    private function fakeEps(string $status = 'success', string $redirect = 'https://sandboxpg.eps.com.bd/pay/ABC'): void
    {
        Http::swap(new Factory);
        Http::fake(function (Request $r) use ($status, $redirect) {
            $u = $r->url();
            if (str_ends_with($u, '/v1/Auth/GetToken')) {
                return Http::response(['token' => 'JWT-TOKEN', 'expireDate' => '2026-12-02T11:00:00']);
            }
            if (str_ends_with($u, '/v1/EPSEngine/InitializeEPS')) {
                return Http::response(['RedirectURL' => $redirect, 'TransactionId' => 'EPS-TX-9', 'ErrorMessage' => null, 'ErrorCode' => null]);
            }
            if (str_contains($u, '/v1/EPSEngine/CheckMerchantTransactionStatus')) {
                if ($status === 'down') {
                    return Http::response('', 503);
                }
                $c = DB::table('online_checkouts')->orderByDesc('id')->first();
                $tran = $r['merchantTransactionId'];
                $base = ['MerchantTransactionId' => $tran, 'EPSTransactionId' => 'EPS-TX-9', 'TotalAmount' => (string) ($c->amount ?? 0).'.00', 'FinancialEntity' => 'bKash', 'Status' => 'Success'];

                return Http::response(match ($status) {
                    'pending' => ['Status' => 'Pending'] + $base, 'failed' => ['Status' => 'Failed'] + $base, 'amount' => ['TotalAmount' => (string) (($c->amount ?? 0) + 5).'.00'] + $base,
                    'other' => ['MerchantTransactionId' => 'SOMEONE-ELSE'] + $base, 'decimals' => ['TotalAmount' => ($c->amount ?? 0).'.50'] + $base, default => $base,
                });
            }

            return Http::response([], 404);
        });
    }

    private function start(): object
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim Uddin', 'mobile' => '01711111111', 'amount' => 800, 'website' => '']);

        return DB::table('online_checkouts')->orderByDesc('id')->first();
    }

    public function test_every_call_is_signed_and_the_payment_is_started_with_the_agreed_body(): void
    {
        $this->fakeEps();
        $res = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim Uddin', 'mobile' => '01711111111', 'amount' => 800, 'website' => '']);
        $c = DB::table('online_checkouts')->first();
        $res->assertRedirect('https://sandboxpg.eps.com.bd/pay/ABC');
        $this->assertSame(['eps', 'EPS-TX-9', 'pending'], [$c->gateway, $c->gateway_session_key, $c->status]);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/v1/Auth/GetToken' && $r->hasHeader('x-hash', EpsGateway::hash('merchant@example.com', 'HASHKEY-1')) && $r['userName'] === 'merchant@example.com' && $r['password'] === 'PASS-1');
        Http::assertSent(function (Request $r) use ($c) {
            return $r->url() === self::BASE.'/v1/EPSEngine/InitializeEPS' && $r->hasHeader('Authorization', 'Bearer JWT-TOKEN') && $r->hasHeader('x-hash', EpsGateway::hash($c->tran_id, 'HASHKEY-1'))
                && $r['merchantId'] === 'MERCH1' && $r['storeId'] === 'STORE1' && $r['merchantTransactionId'] === $c->tran_id && $r['CustomerOrderId'] === $c->tran_id && (float) $r['totalAmount'] === 800.0
                && $r['successUrl'] === route('pay.success', $c->token) && $r['failUrl'] === route('pay.fail', $c->token) && $r['cancelUrl'] === route('pay.cancel', $c->token) && $r['customerName'] === 'Rahim Uddin' && $r['CustomerPhone'] === '01711111111'
                && $r['CustomerCountry'] === 'BD' && $r['ProductList'][0]['ProductPrice'] === '800';
        });
        $this->assertSame('hold', DB::table('slot_occupancies')->value('kind'));
        $this->assertSame(base64_encode(hash_hmac('sha512', 'abc', 'key', true)), EpsGateway::hash('abc', 'key'));
        // the EPS guide: the transaction id is unique and at least 10 digits; every field it marks mandatory is sent
        $this->assertMatchesRegularExpression('/^\d{12,20}$/', $c->tran_id);
        Http::assertSent(function (Request $r) {
            if (! str_ends_with($r->url(), '/v1/EPSEngine/InitializeEPS')) {
                return false;
            }
            foreach (['merchantId', 'storeId', 'CustomerOrderId', 'merchantTransactionId', 'transactionTypeId', 'totalAmount', 'successUrl', 'failUrl', 'cancelUrl', 'customerName', 'customerEmail', 'CustomerAddress', 'CustomerCity', 'CustomerState', 'CustomerPostcode', 'CustomerCountry', 'CustomerPhone', 'productName'] as $k) {
                if (! isset($r[$k]) || $r[$k] === '') {
                    return false;
                }
            }

            return true;
        });
    }

    public function test_the_return_to_our_site_is_checked_with_eps_and_a_good_payment_becomes_a_booking_once(): void
    {
        $this->fakeEps('success');
        $c = $this->start();
        $this->get('/pay/success/'.$c->token)->assertRedirect();
        $this->assertSame(1, DB::table('bookings')->where('source', 'online')->count());
        $this->assertSame(800, (int) DB::table('booking_payments')->value('amount'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/CheckMerchantTransactionStatus') && $r->hasHeader('x-hash', EpsGateway::hash($c->tran_id, 'HASHKEY-1')) && $r->hasHeader('Authorization', 'Bearer JWT-TOKEN'));
        $this->get('/pay/success/'.$c->token);   // the page reloaded
        $this->assertSame(1, DB::table('bookings')->where('source', 'online')->count(), 'never twice');
        $this->assertSame(1, DB::table('booking_payments')->count());
    }

    public function test_a_payment_that_eps_does_not_confirm_never_becomes_a_booking(): void
    {
        foreach (['pending', 'failed', 'amount', 'other', 'down'] as $i => $how) {
            $this->fakeEps($how);
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.(20 + $i)])->post('/book', ['date' => '2026-12-05', 'slot' => 14 - $i, 'name' => 'A', 'mobile' => '0172222222'.$i, 'amount' => 800, 'website' => '']);
            $c = DB::table('online_checkouts')->orderByDesc('id')->first();
            $this->get('/pay/success/'.$c->token);
            $this->assertSame(0, DB::table('bookings')->where('source', 'online')->count(), $how);
        }
        $this->assertSame(0, DB::table('booking_payments')->count());
    }

    public function test_a_browser_that_says_success_without_paying_gets_nothing_and_cancel_frees_the_slot(): void
    {
        $this->fakeEps('failed');
        $c = $this->start();
        $this->get('/pay/success/'.$c->token);                       // the customer typed the address by hand
        $this->assertSame(0, DB::table('bookings')->count());
        $this->fakeEps('success');
        $c2 = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])->post('/book', ['date' => '2026-12-05', 'slot' => 13, 'name' => 'B', 'mobile' => '01733333333', 'amount' => 800, 'website' => '']);
        $c2 = DB::table('online_checkouts')->orderByDesc('id')->first();
        $this->get('/pay/cancel/'.$c2->token);
        $this->assertSame(0, DB::table('slot_occupancies')->where('slot_no', 13)->count(), 'the slot is free again');
    }

    public function test_a_payment_page_outside_eps_is_refused_and_a_refused_start_leaves_no_hold(): void
    {
        $this->fakeEps('success', 'https://evil.example/pay');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.60'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'A', 'mobile' => '01744444444', 'amount' => 800, 'website' => ''])->assertSessionHasErrors('online');
        $this->assertSame([0, 0], [DB::table('slot_holds')->count(), DB::table('slot_occupancies')->count()]);
        Http::swap(new Factory);
        Http::fake(['*/GetToken' => Http::response(['token' => 'T']), '*/InitializeEPS' => Http::response(['ErrorMessage' => 'Invalid merchant', 'ErrorCode' => '101'], 200)]);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.61'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'A', 'mobile' => '01755555555', 'amount' => 800, 'website' => ''])->assertSessionHasErrors('online');
        $this->assertSame([0, 0], [DB::table('slot_holds')->count(), DB::table('slot_occupancies')->count()]);
    }

    public function test_the_minute_job_finds_a_paid_payment_whose_customer_never_came_back(): void
    {
        $this->fakeEps('success');
        $c = $this->start();
        $r = (new EpsGateway)->lookup((string) $c->gateway_session_key, $c->tran_id);
        $this->assertTrue($r['valid']);
        $this->assertSame(800, $r['amount']);
        $this->fakeEps('pending');
        $this->assertNull((new EpsGateway)->lookup((string) $c->gateway_session_key, $c->tran_id));
    }

    public function test_the_token_is_reused_and_asked_again_when_eps_refuses_it(): void
    {
        $this->fakeEps();
        $g = new EpsGateway;
        $g->status('A1');
        $g->status('A2');
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/GetToken'))->count());
        $n = 0;
        Http::swap(new Factory);
        Http::fake(function (Request $r) use (&$n) {
            if (str_ends_with($r->url(), '/GetToken')) {
                return Http::response(['token' => 'NEW']);
            }
            $n++;

            return $n === 1 ? Http::response('', 401) : Http::response(['Status' => 'Success', 'MerchantTransactionId' => 'A3', 'TotalAmount' => '10']);
        });
        $this->assertSame('Success', $g->status('A3')['Status']);
    }

    public function test_keys_come_from_settings_encrypted_and_all_five_are_needed(): void
    {
        $this->assertTrue((new EpsGateway)->configured());
        $this->assertNotSame('PASS-1', app(Settings::class)->get('eps_password'));
        foreach (['eps_merchant_id', 'eps_store_id', 'eps_username'] as $k) {
            $old = app(Settings::class)->get($k);
            app(Settings::class)->set($k, '');
            $this->assertFalse((new EpsGateway)->configured(), $k);
            app(Settings::class)->set($k, $old);
        }
        foreach (['eps_password', 'eps_hash_key'] as $k) {
            $old = app(Settings::class)->get($k);
            app(Settings::class)->set($k, '');
            $this->assertNull(PaymentSettings::eps(), $k);
            app(Settings::class)->set($k, $old);
        }
        app(Settings::class)->set('eps_sandbox', false);
        $this->assertSame('https://pgapi.eps.com.bd', (function () {
            $g = new EpsGateway;
            $m = new \ReflectionMethod($g, 'base');

            return $m->invoke($g);
        })());
    }

    public function test_the_owner_picks_eps_and_types_the_details_in_settings_and_tests_the_connection(): void
    {
        $o = $this->owner();
        $s = app(Settings::class);
        $s->set('payment_driver', '');
        $s->set('eps_password', '');
        $s->set('eps_hash_key', '');
        $this->actingAs($o)->get('/settings')->assertOk()->assertSee('Online payment')->assertSee('EPS Merchant ID')->assertSee('Test EPS connection');
        $this->actingAs($o)->post('/settings/payment', ['payment_driver' => 'eps', 'eps_sandbox' => '1', 'eps_merchant_id' => 'M9', 'eps_store_id' => 'S9', 'eps_username' => 'u@x.com', 'eps_password' => '', 'eps_hash_key' => ''])->assertSessionHasErrors('payment_driver');
        $this->actingAs($o)->post('/settings/payment', ['payment_driver' => 'eps', 'eps_sandbox' => '1', 'eps_merchant_id' => 'M9', 'eps_store_id' => 'S9', 'eps_username' => 'u@x.com', 'eps_password' => 'pw-secret', 'eps_hash_key' => 'hk-secret'])->assertSessionHas('status')->assertRedirect(route('settings').'#payment-gateway');
        $this->assertSame('eps', PaymentSettings::driver());
        $this->assertSame('pw-secret', Crypt::decryptString(app(Settings::class)->get('eps_password')));
        $page = $this->actingAs($o)->get('/settings')->getContent();
        $this->assertStringNotContainsString('pw-secret', $page);
        $this->assertStringNotContainsString('hk-secret', $page);
        $this->assertStringNotContainsString('pw-secret', DB::table('audit_logs')->pluck('after')->implode(' '));
        $this->fakeEps();
        $this->actingAs($o)->post('/settings/payment/eps-test')->assertSessionHas('status')->assertRedirect(route('settings').'#payment-gateway');
        Http::swap(new Factory);
        Http::fake(['*/GetToken' => Http::response(['ErrorMessage' => 'Invalid credentials'], 400)]);
        Cache::flush();
        $this->actingAs($o)->post('/settings/payment/eps-test')->assertSessionHasErrors('eps_test');
        // blank secrets keep the saved ones; "as set on the server" goes back to the .env choice
        $this->actingAs($o)->post('/settings/payment', ['payment_driver' => '', 'eps_sandbox' => '1', 'eps_merchant_id' => 'M9', 'eps_store_id' => 'S9', 'eps_username' => 'u@x.com'])->assertSessionHas('status');
        $this->assertSame('pw-secret', Crypt::decryptString(app(Settings::class)->get('eps_password')));
        $this->assertSame((string) config('payment.driver'), PaymentSettings::driver());
        $this->actingAs($this->staff())->post('/settings/payment', ['payment_driver' => 'none'])->assertForbidden();
        $this->actingAs($this->staff())->post('/settings/payment/eps-test')->assertForbidden();
        $this->actingAs($o)->post('/settings/payment', ['payment_driver' => 'paypal'])->assertSessionHasErrors('payment_driver');
    }

    public function test_health_says_eps_sandbox_or_missing_details(): void
    {
        $find = fn () => collect(app(Preflight::class)->checks())->firstWhere('label', 'Online payment');
        $c = $find();
        $this->assertSame('warn', $c['level']);
        $this->assertStringContainsString('EPS SANDBOX', $c['detail']);
        app(Settings::class)->set('eps_hash_key', '');
        $this->assertSame('fail', $find()['level']);
        app(Settings::class)->set('eps_hash_key', Crypt::encryptString('k'));
        app(Settings::class)->set('eps_sandbox', false);
        $this->assertSame('ok', $find()['level']);
    }
}
