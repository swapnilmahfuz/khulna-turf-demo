<?php

namespace App\Services\Online;

use App\Services\Settings;
use Illuminate\Support\Facades\Crypt;

/**
 * Which online payment gateway is used and its keys (R60). The Owner chooses in Settings; if nothing is chosen the server file (.env, PAYMENT_DRIVER) decides as before.
 * EPS keys are typed in Settings and stored encrypted, so nobody edits a server file.
 */
class PaymentSettings
{
    public const CHOICES = ['none' => 'Off (no online booking)', 'bkash' => 'bKash (keys from the server file)', 'sslcommerz' => 'SSLCommerz (keys from the server file)', 'eps' => 'EPS (keys below)'];

    /** The driver in use: the Owner's choice, else .env. */
    public static function driver(): string
    {
        try {
            $c = (string) app(Settings::class)->get('payment_driver');
            if (isset(self::CHOICES[$c])) {
                return $c;
            }
        } catch (\Throwable) {
        }

        return (string) config('payment.driver');
    }

    /** @return array{sandbox:bool,merchant_id:string,store_id:string,username:string,password:string,hash_key:string}|null null when something is missing */
    public static function eps(): ?array
    {
        try {
            $s = app(Settings::class);
            $c = ['sandbox' => (bool) $s->get('eps_sandbox'), 'merchant_id' => trim((string) $s->get('eps_merchant_id')), 'store_id' => trim((string) $s->get('eps_store_id')), 'username' => trim((string) $s->get('eps_username')),
                'password' => self::dec((string) $s->get('eps_password')), 'hash_key' => self::dec((string) $s->get('eps_hash_key'))];
        } catch (\Throwable) {
            return null;
        }
        foreach (['merchant_id', 'store_id', 'username', 'password', 'hash_key'] as $k) {
            if ($c[$k] === '') {
                return null;
            }
        }

        return $c;
    }

    private static function dec(string $v): string
    {
        try {
            return $v === '' ? '' : Crypt::decryptString($v);
        } catch (\Throwable) {
            return '';
        }
    }
}
