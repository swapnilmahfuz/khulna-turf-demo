<?php

namespace App\Services\Online;

use Illuminate\Support\Facades\Cache;

/** A pretend gateway for building and demos: its page lets you press Success / Fail / Cancel. It must never run on the live site. */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function configured(): bool
    {
        return config('app.env') !== 'production' || (bool) config('payment.allow_fake_in_production');
    }

    public function init(array $p): array
    {
        Cache::put('fakepay:'.$p['tran_id'], ['amount' => $p['amount'], 'outcome' => 'open'], now()->addHours(2));

        return ['session_key' => 'FAKE'.substr(sha1($p['tran_id']), 0, 12), 'redirect_url' => route('pay.fake', $p['token'])];
    }

    /** Called by the fake page when a button is pressed. $outcome: success | fail | cancel | wrong_amount */
    public static function press(string $tranId, string $outcome, ?int $amount = null): void
    {
        $s = Cache::get('fakepay:'.$tranId, ['amount' => $amount ?? 0]);
        Cache::put('fakepay:'.$tranId, ['outcome' => $outcome] + $s, now()->addHours(2));
    }

    public function lookup(string $sessionKey, string $tranId): ?array
    {
        $v = $this->validate([], $tranId);

        return $v['valid'] ? $v : null;
    }

    public function validate(array $callback, string $tranId): array
    {
        $s = Cache::get('fakepay:'.$tranId);
        $ok = is_array($s) && in_array($s['outcome'] ?? '', ['success', 'wrong_amount'], true);

        return [
            'valid' => $ok, 'amount' => $ok ? (int) $s['amount'] + (($s['outcome'] ?? '') === 'wrong_amount' ? 1 : 0) : 0, 'tran_id' => $ok ? $tranId : null,
            'val_id' => $ok ? 'FAKEVAL'.substr(sha1($tranId), 0, 10) : null, 'bank_tran_id' => $ok ? 'FAKEBANK'.substr(sha1('b'.$tranId), 0, 10) : null, 'card_type' => $ok ? 'FAKE-WALLET' : null,
            'message' => $ok ? 'ok' : 'The fake gateway has no successful payment for this transaction.',
        ];
    }
}
