<?php

namespace App\Services\Online;

use App\Services\Booking\Money;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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

    private function token(): string
    {
        return Cache::remember('bkash.id_token', now()->addMinutes(45), function () {
            $res = Http::timeout(25)->acceptJson()->withHeaders(['username' => (string) config('payment.bkash.username'), 'password' => (string) config('payment.bkash.password')])
                ->post($this->base().'/tokenized/checkout/token/grant', ['app_key' => config('payment.bkash.app_key'), 'app_secret' => config('payment.bkash.app_secret')]);
            $t = (string) $res->json('id_token');
            if (! $res->successful() || $t === '') {
                throw new \RuntimeException('bKash did not give a token: '.mb_substr((string) ($res->json('statusMessage') ?? $res->status()), 0, 160));
            }

            return $t;
        });
    }

    private function api(): PendingRequest
    {
        return Http::timeout(25)->acceptJson()->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => (string) config('payment.bkash.app_key')]);
    }

    public function init(array $p): array
    {
        $res = $this->api()->post($this->base().'/tokenized/checkout/create', [
            'mode' => '0011',   // a payment without an agreement: the customer's account is not bound to us
            'payerReference' => $p['mobile'], 'callbackURL' => route('pay.bkash', $p['token']), 'amount' => (string) $p['amount'], 'currency' => config('payment.currency'),
            'intent' => 'sale', 'merchantInvoiceNumber' => $p['tran_id'],
        ]);
        $url = (string) $res->json('bkashURL');
        if (! $res->successful() || (string) $res->json('statusCode') !== '0000' || $url === '' || (string) $res->json('paymentID') === '') {
            Cache::forget('bkash.id_token');   // a bad token is the usual reason: get a new one next time

            throw new \RuntimeException('The payment page could not be opened: '.mb_substr((string) ($res->json('statusMessage') ?? $res->status()), 0, 200));
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (! str_starts_with($url, 'https://') || ! preg_match('/(^|\.)(bkash\.com|bka\.sh)$/i', $host)) {
            throw new \RuntimeException('The gateway sent an address that is not allowed.');
        }

        return ['session_key' => (string) $res->json('paymentID'), 'redirect_url' => $url];
    }

    /** Execute (finish) the payment. If bKash refuses (for example "already executed" on a second callback), ask for its state instead. */
    public function validate(array $callback, string $tranId): array
    {
        $id = (string) ($callback['session_key'] ?? '');
        if ($id === '' || strlen($id) > 80) {
            return $this->bad('No payment id.');
        }
        $res = $this->api()->post($this->base().'/tokenized/checkout/execute', ['paymentID' => $id]);
        $v = $this->check($res->json() ?: [], $tranId);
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
    private function query(string $paymentId): array
    {
        $res = $this->api()->post($this->base().'/tokenized/checkout/payment/status', ['paymentID' => $paymentId]);

        return $res->successful() ? ($res->json() ?: []) : [];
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
