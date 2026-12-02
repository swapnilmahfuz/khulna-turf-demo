<?php

namespace App\Services\Online;

use App\Services\Booking\Money;
use Illuminate\Support\Facades\Http;

/** SSLCommerz (all mobile banking, cards and net banking). Sandbox or live from the .env. Not yet run against the real service (no sandbox account at build time). */
class SslCommerzGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'sslcommerz';
    }

    private function base(): string
    {
        return config('payment.sslcommerz.sandbox') ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    public function configured(): bool
    {
        return (string) config('payment.sslcommerz.store_id') !== '' && (string) config('payment.sslcommerz.store_password') !== '';
    }

    public function init(array $p): array
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'turf.invalid';
        $res = Http::asForm()->timeout(25)->post($this->base().'/gwprocess/v4/api.php', [
            'store_id' => config('payment.sslcommerz.store_id'), 'store_passwd' => config('payment.sslcommerz.store_password'),
            'total_amount' => $p['amount'].'.00', 'currency' => config('payment.currency'), 'tran_id' => $p['tran_id'],
            'success_url' => $p['success_url'], 'fail_url' => $p['fail_url'], 'cancel_url' => $p['cancel_url'], 'ipn_url' => $p['ipn_url'],
            'cus_name' => $p['name'], 'cus_email' => 'booking@'.$host, 'cus_add1' => 'Khulna', 'cus_city' => 'Khulna', 'cus_country' => 'Bangladesh', 'cus_phone' => $p['mobile'],
            'shipping_method' => 'NO', 'num_of_item' => 1, 'product_name' => 'Turf slot booking', 'product_category' => 'Booking', 'product_profile' => 'non-physical-goods',
            'value_a' => $p['token'],
        ]);
        if (! $res->successful() || strtoupper((string) $res->json('status')) !== 'SUCCESS') {
            throw new \RuntimeException('The payment page could not be opened: '.mb_substr((string) ($res->json('failedreason') ?? $res->status()), 0, 200));
        }
        $url = (string) $res->json('GatewayPageURL');
        $h = parse_url($url, PHP_URL_HOST);
        if (! str_starts_with($url, 'https://') || ! in_array($h, config('payment.sslcommerz.hosts'), true)) {
            throw new \RuntimeException('The gateway sent an address that is not allowed.');
        }

        return ['session_key' => (string) $res->json('sessionkey'), 'redirect_url' => $url];
    }

    public function lookup(string $sessionKey, string $tranId): ?array
    {
        return null;   // SSLCommerz tells us by IPN; the minute job does not ask it
    }

    public function validate(array $callback, string $tranId): array
    {
        $bad = fn (string $m) => ['valid' => false, 'amount' => 0, 'tran_id' => null, 'val_id' => null, 'bank_tran_id' => null, 'card_type' => null, 'message' => $m];
        $valId = (string) ($callback['val_id'] ?? '');
        if ($valId === '' || strlen($valId) > 80) {
            return $bad('No validation id.');
        }
        $res = Http::timeout(25)->get($this->base().'/validator/api/validationserverAPI.php', [
            'val_id' => $valId, 'store_id' => config('payment.sslcommerz.store_id'), 'store_passwd' => config('payment.sslcommerz.store_password'), 'format' => 'json',
        ]);
        if (! $res->successful()) {
            return $bad('The gateway did not answer ('.$res->status().').');
        }
        $status = strtoupper((string) $res->json('status'));
        $amount = Money::parseTaka((string) $res->json('amount'));
        if (! in_array($status, ['VALID', 'VALIDATED'], true) || $amount === null || (string) $res->json('tran_id') !== $tranId || strtoupper((string) $res->json('currency_type')) !== config('payment.currency')) {
            return $bad('The gateway says this payment is not valid ('.$status.').');
        }

        return ['valid' => true, 'amount' => $amount, 'tran_id' => (string) $res->json('tran_id'), 'val_id' => $valId, 'bank_tran_id' => (string) $res->json('bank_tran_id'), 'card_type' => (string) $res->json('card_type'), 'message' => 'ok'];
    }
}
