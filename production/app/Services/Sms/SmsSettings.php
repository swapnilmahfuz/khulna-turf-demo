<?php

namespace App\Services\Sms;

use App\Services\Settings;
use Illuminate\Support\Facades\Crypt;

/** Which SMS gateway is used: the one the Owner set in Settings (MRAM), else the .env driver (log). The API key is stored encrypted. */
class SmsSettings
{
    public static function mram(): ?array
    {
        try {
            $s = app(Settings::class);
            if ($s->get('sms_driver') !== 'mram') {
                return null;
            }
            $enc = (string) $s->get('sms_api_key');
            $sender = trim((string) $s->get('sms_sender_id'));
            if ($enc === '' || $sender === '') {
                return null;
            }

            return ['key' => Crypt::decryptString($enc), 'sender' => $sender];
        } catch (\Throwable) {
            return null;
        }
    }

    public static function gateway(): SmsGateway
    {
        $m = self::mram();
        if ($m !== null) {
            return new MramSmsGateway($m['key'], $m['sender']);
        }

        return match (config('sms.driver')) {
            'log' => new LogSmsGateway,
            default => throw new \RuntimeException('Unknown SMS driver: '.config('sms.driver')),
        };
    }
}
