<?php

namespace App\Services\Online;

use App\Services\Booking\Money;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * EPS (Easy Payment System, eps.com.bd): an alternative to bKash (R60). Flow: get a token (POST /v1/Auth/GetToken) -> initialize the payment
 * (POST /v1/EPSEngine/InitializeEPS, we get RedirectURL, the customer goes there) -> EPS sends the browser back to our success/fail/cancel address ->
 * OUR SERVER asks for the status (GET /v1/EPSEngine/CheckMerchantTransactionStatus) and only "Success" for OUR transaction id and the right amount counts.
 * Every call carries x-hash = Base64(HMAC-SHA512(data, hashKey)): data is the userName for the token and the merchantTransactionId for the rest.
 *
 * Checked against the official "EPS Sandbox Merchant API Integration Guide V4" (R66): endpoints, x-hash, mandatory fields and the status reply match it.
 * Tested with faked answers only: the first real sandbox payment is still the final proof. The browser callback is never trusted by itself.
 */
class EpsGateway implements PaymentGateway
{
    private ?array $cfg;

    public function __construct(?array $cfg = null)
    {
        $this->cfg = $cfg ?? PaymentSettings::eps();
    }

    public function name(): string
    {
        return 'eps';
    }

    public function configured(): bool
    {
        return $this->cfg !== null;
    }

    private function base(): string
    {
        return $this->cfg['sandbox'] ? 'https://sandboxpgapi.eps.com.bd' : 'https://pgapi.eps.com.bd';
    }

    public static function hash(string $data, string $key): string
    {
        return base64_encode(hash_hmac('sha512', $data, $key, true));
    }

    private function cfg(): array
    {
        if ($this->cfg === null) {
            throw new \RuntimeException('EPS is not set up: fill in the EPS details in Settings.');
        }

        return $this->cfg;
    }

    /** The token. Asked again once if EPS refuses the old one. */
    public function token(bool $fresh = false): string
    {
        $c = $this->cfg();
        $ck = 'eps.token.'.md5($c['username'].$c['merchant_id'].(int) $c['sandbox']);
        if (! $fresh && ($t = Cache::get($ck))) {
            return (string) $t;
        }
        $r = Http::timeout(25)->acceptJson()->withHeaders(['x-hash' => self::hash($c['username'], $c['hash_key'])])->asJson()->post($this->base().'/v1/Auth/GetToken', ['userName' => $c['username'], 'password' => $c['password']]);
        $token = (string) $r->json('token');
        if (! $r->successful() || $token === '') {
            throw new \RuntimeException('EPS did not give a token: '.mb_substr((string) ($r->json('ErrorMessage') ?? $r->json('message') ?? 'HTTP '.$r->status()), 0, 150));
        }
        Cache::put($ck, $token, now()->addMinutes(5));

        return $token;
    }

    /** @return array{0:Response} */
    private function authed(callable $send)
    {
        $res = $send($this->token());
        if ($res->status() === 401) {
            $res = $send($this->token(true));
        }

        return $res;
    }

    public function init(array $p): array
    {
        $c = $this->cfg();
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'turf.invalid';
        $body = [
            'merchantId' => $c['merchant_id'], 'storeId' => $c['store_id'], 'CustomerOrderId' => $p['tran_id'], 'merchantTransactionId' => $p['tran_id'], 'transactionTypeId' => 1,
            'totalAmount' => (float) $p['amount'], 'successUrl' => $p['success_url'], 'failUrl' => $p['fail_url'], 'cancelUrl' => $p['cancel_url'],
            'customerName' => $p['name'], 'customerEmail' => 'booking@'.$host, 'CustomerAddress' => 'Khulna', 'CustomerAddress2' => 'Khulna', 'CustomerCity' => 'Khulna', 'CustomerState' => 'Khulna',
            'CustomerPostcode' => '9000', 'CustomerCountry' => 'BD', 'CustomerPhone' => $p['mobile'], 'productName' => 'Turf slot booking', 'productProfile' => 'general', 'productCategory' => 'general',
            'ipAddress' => (string) (request()->ip() ?: '127.0.0.1'), 'version' => '1', 'financialEntityId' => 0, 'transitionStatusId' => 0, 'ShippingMethod' => 'NO', 'NoOfItem' => '1',
            'ProductList' => [['ProductName' => 'Turf slot booking', 'NoOfItem' => '1', 'ProductProfile' => 'general', 'ProductCategory' => 'general', 'ProductPrice' => (string) $p['amount']]],
        ];
        $res = $this->authed(fn (string $t) => Http::timeout(25)->acceptJson()->asJson()->withToken($t)->withHeaders(['x-hash' => self::hash($p['tran_id'], $c['hash_key'])])->post($this->base().'/v1/EPSEngine/InitializeEPS', $body));
        $url = (string) $res->json('RedirectURL');
        if (! $res->successful() || $url === '' || (string) $res->json('ErrorMessage') !== '') {
            throw new \RuntimeException('The payment page could not be opened: '.mb_substr((string) ($res->json('ErrorMessage') ?: 'HTTP '.$res->status()), 0, 200));
        }
        $h = strtolower((string) parse_url($url, PHP_URL_HOST));
        $ok = false;
        foreach ((array) config('payment.eps.hosts') as $allowed) {
            $ok = $ok || $h === $allowed || str_ends_with($h, '.'.$allowed);
        }
        if (! str_starts_with($url, 'https://') || ! $ok) {
            throw new \RuntimeException('EPS sent a payment address that is not allowed ('.mb_substr($h, 0, 60).').');
        }

        return ['session_key' => (string) ($res->json('TransactionId') ?: $p['tran_id']), 'redirect_url' => $url];
    }

    /** @return array<string,mixed> the status reply, [] when EPS did not answer normally */
    public function status(string $tranId): array
    {
        $c = $this->cfg();
        $res = $this->authed(fn (string $t) => Http::timeout(25)->acceptJson()->withToken($t)->withHeaders(['x-hash' => self::hash($tranId, $c['hash_key'])])
            ->get($this->base().'/v1/EPSEngine/CheckMerchantTransactionStatus', ['merchantTransactionId' => $tranId]));
        $j = $res->json();

        return $res->successful() && is_array($j) ? $j : [];
    }

    private function check(array $a, string $tranId): array
    {
        $bad = fn (string $m) => ['valid' => false, 'amount' => 0, 'tran_id' => null, 'val_id' => null, 'bank_tran_id' => null, 'card_type' => null, 'message' => $m];
        if ($a === []) {
            return $bad('EPS did not answer.');
        }
        $status = strtolower(trim((string) ($a['Status'] ?? '')));
        $amount = Money::parseTaka((string) ($a['TotalAmount'] ?? ''));
        if ($status !== 'success') {
            return $bad('EPS says this payment is not complete ('.mb_substr($status !== '' ? $status : (string) ($a['ErrorMessage'] ?? 'no status'), 0, 60).').');
        }
        if ((string) ($a['MerchantTransactionId'] ?? $tranId) !== $tranId || $amount === null) {
            return $bad('EPS answered for a different payment or with an unusable amount.');
        }

        return ['valid' => true, 'amount' => $amount, 'tran_id' => $tranId, 'val_id' => (string) ($a['EPSTransactionId'] ?? $a['TransactionId'] ?? ''), 'bank_tran_id' => (string) ($a['EPSTransactionId'] ?? ''), 'card_type' => (string) ($a['FinancialEntity'] ?? ''), 'message' => 'Paid'];
    }

    public function validate(array $callback, string $tranId): array
    {
        return $this->check($this->status($tranId), $tranId);
    }

    public function lookup(string $sessionKey, string $tranId): ?array
    {
        $v = $this->check($this->status($tranId), $tranId);

        return $v['valid'] ? $v : null;
    }
}
