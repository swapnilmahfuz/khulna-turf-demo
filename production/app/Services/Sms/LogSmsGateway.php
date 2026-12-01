<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Writes the SMS to the log instead of sending it. */
class LogSmsGateway implements SmsGateway
{
    public static array $sent = [];

    public function send(string $to, string $text): string
    {
        $id = 'log-'.Str::random(10);
        self::$sent[] = ['to' => $to, 'text' => $text, 'id' => $id];
        Log::info('SMS (log driver) to '.$to.': '.$text);

        return $id;
    }

    public function name(): string
    {
        return 'log';
    }
}
