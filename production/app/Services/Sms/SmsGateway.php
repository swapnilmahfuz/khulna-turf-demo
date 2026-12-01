<?php

namespace App\Services\Sms;

interface SmsGateway
{
    /** Send one SMS. Returns the provider's message id. Throws on failure (the outbox retries). */
    public function send(string $to, string $text): string;

    public function name(): string;
}
