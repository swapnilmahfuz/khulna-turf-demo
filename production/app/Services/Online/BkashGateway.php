<?php

namespace App\Services\Online;

use App\Services\Booking\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * bKash Payment Gateway (PGW), Tokenized Checkout API, WITHOUT binding the customer's account (R41): every payment is separate.
 *
 * Flow: grant token -> create payment (we get paymentID + bkashURL, the customer goes there) -> bKash sends the browser back to our
 * callback with ?status=success|failure|cancel -> on success OUR SERVER calls "execute" and checks the answer (completed, amount, our invoice number).
 * If execute does not say completed we ask "query payment" before refusing. The browser's callback is never trusted by itself.
 *
 * Written from bKash's public documentation without a sandbox account: the field names and addresses below must be checked against
 * the sandbox on the first real run (docs/11 R41). Everything is tested here with faked answers.
 */
class BkashGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'bkash';
    }

    public function configured(): bool
    {
        foreach (['app_key', 'app_secret', 'username', 'password'] as $k) {
            if ((string) config("payment.bkash.{$k}") === '') {
                return false;
            }
        }

        return true;
    }

    private function base(): string
    {
        return rtrim((string) (config('payment.bkash.sandbox') ? config('payment.bkash.sandbox_url') : config('payment.bkash.live_url')), '/');
    }

    /** One place that talks to bKash: adds the token headers, asks for a new token once if bKash refuses the old one, and writes a redacted log when BKASH_LOG=true. @return array<string,mixed> */
    public function call(string $path, array $body, bool $withToken = true): array
    {
        for ($attempt = 1; ; $attempt++) {
            $req = Http::timeout(25)->acceptJson();
            $req = $withToken
                ? $req->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => (string) config('payment.bkash.app_key')])
                : $req->withHeaders(['username' => (string) config('payment.bkash.username'), 'password' => (string) config('payment.bkash.password')]);
            $res = $req->post($this->base().$path, $body);
            $json = $res->json();
            $json = is_array($json) ? $json : [];
            $this->log($path, $body, $res->status(), $json);
            $badToken = $withToken && ($res->status() === 401 || in_array((string) ($json['statusCode'] ?? ''), ['9001', '9002', '9003', '2001'], true) && str_contains(strtolower((string) ($json['statusMessage'] ?? '')), 'token'));
            if ($badToken && $attempt === 1) {
                Cache::forget('bkash.id_token');

                continue;
            }

            return $json + ['_http' => $res->status()];
        }
    }

    private function log(string $path, array $body, int $status, array $json): void
    {
        if (! config('payment.bkash.log')) {
            return;
        }
        $clean = fn (array $a) => collect($a)->map(fn ($v, $k) => in_array(strtolower((string) $k), ['app_secret', 'password', 'id_token', 'refresh_token', 'authorization', 'username'], true) ? '***' : $v)->all();
        Log::build(['driver' => 'single', 'path' => storage_path('logs/bkash.log')])->info($path, ['http' => $status, 'request' => $clean($body), 'response' => $clean($json)]);
    }

    public function token(): string
    {
        return Cache::remember('bkash.id_token', now()->addMinutes(45), function () {
            $r = $this->call('/tokenized/checkout/token/grant', ['app_key' => config('payment.bkash.app_key'), 'app_secret' => config('payment.bkash.app_secret')], false);
            $t = (string) ($r['id_token'] ?? '');
            if ($t === '') {
                throw new \RuntimeException('bKash did not give a token: '.mb_substr((string) ($r['statusMessage'] ?? $r['_http'] ?? ''), 0, 160));
            }

            return $t;
        });
    }

    /** The amount as bKash wants it in the request. */
    private function amount(int $taka): string
    {
        return config('payment.bkash.amount_decimals') ? $taka.'.00' : (string) $taka;
    }

    public function init(array $p): array
    {
        $r = $this->call('/tokenized/checkout/create', [
            'mode' => (string) config('payment.bkash.mode'),   // 0011 = a payment without an agreement: the customer's account is not bound to us
            'payerReference' => $p['mobile'], 'callbackURL' => route('pay.bkash', $p['token']), 'amount' => $this->amount($p['amount']), 'currency' => config('payment.currency'),
            'intent' => 'sale', 'merchantInvoiceNumber' => $p['tran_id'],
        ]);
        $url = (string) ($r['bkashURL'] ?? '');
        if ((string) ($r['statusCode'] ?? '') !== '0000' || $url === '' || (string) ($r['paymentID'] ?? '') === '') {
            Cache::forget('bkash.id_token');   // a bad token is the usual reason: get a new one next time

            throw new \RuntimeException('The payment page could not be opened: '.mb_substr((string) ($r['statusMessage'] ?? $r['_http'] ?? ''), 0, 200));
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (! str_starts_with($url, 'https://') || ! preg_match('/(^|\.)(bkash\.com|bka\.sh)$/i', $host)) {
            throw new \RuntimeException('The gateway sent an address that is not allowed.');
        }

        return ['session_key' => (string) $r['paymentID'], 'redirect_url' => $url];
    }

    /** Execute (finish) the payment. If bKash refuses (for example "already executed" on a second callback), ask for its state instead. */
    public function validate(array $callback, string $tranId): array
    {
        $id = (string) ($callback['session_key'] ?? '');
        if ($id === '' || strlen($id) > 80) {
            return $this->bad('No payment id.');
        }
        $v = $this->check($this->execute($id), $tranId);
        if (! $v['valid']) {
            $q = $this->query($id);
            $v = $this->check($q, $tranId);
            if (! $v['valid'] && $q === []) {
                return $this->bad('bKash did not answer.');
            }
        }

        return $v;
    }

    public function lookup(string $sessionKey, string $tranId): ?array
    {
        $v = $this->check($this->query($sessionKey), $tranId);

        return $v['valid'] ? $v : null;
    }

    /** @return array<string,mixed> */
    public function execute(string $paymentId): array
    {
        return $this->call('/tokenized/checkout/execute', ['paymentID' => $paymentId]);
    }

    /** @return array<string,mixed> empty when bKash did not answer with a normal reply */
    public function query(string $paymentId): array
    {
        $r = $this->call('/tokenized/checkout/payment/status', ['paymentID' => $paymentId]);

        return ($r['_http'] ?? 0) >= 200 && ($r['_http'] ?? 0) < 300 ? $r : [];
    }

    /** Look a finished payment up by its bKash transaction number (for the sandbox check and for support questions). @return array<string,mixed> */
    public function search(string $trxId): array
    {
        return $this->call('/tokenized/checkout/general/searchTransaction', ['trxID' => $trxId]);
    }

    /** The money is real only when bKash says Completed, for OUR invoice number, in taka, as a whole-taka amount. */
    private function check(array $a, string $tranId): array
    {
        $amount = Money::parseTaka((string) ($a['amount'] ?? ''));
        if (($a['statusCode'] ?? '0000') !== '0000' && ! isset($a['transactionStatus'])) {
            return $this->bad('bKash says: '.mb_substr((string) ($a['statusMessage'] ?? 'not completed'), 0, 120));
        }
        if (($a['transactionStatus'] ?? '') !== 'Completed' || $amount === null || (string) ($a['merchantInvoiceNumber'] ?? '') !== $tranId || strtoupper((string) ($a['currency'] ?? '')) !== config('payment.currency') || (string) ($a['trxID'] ?? '') === '') {
            return $this->bad('bKash says this payment is not completed ('.(string) ($a['transactionStatus'] ?? 'unknown').').');
        }

        return ['valid' => true, 'amount' => $amount, 'tran_id' => $tranId, 'val_id' => (string) ($a['paymentID'] ?? ''), 'bank_tran_id' => (string) $a['trxID'], 'card_type' => 'bKash', 'message' => 'ok'];
    }

    private function bad(string $m): array
    {
        return ['valid' => false, 'amount' => 0, 'tran_id' => null, 'val_id' => null, 'bank_tran_id' => null, 'card_type' => null, 'message' => $m];
    }
}
