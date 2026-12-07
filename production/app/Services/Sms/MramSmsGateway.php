<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends through MRAM Technologies (msg.mram.com.bd, "Developers API"): GET or POST /smsapi with api_key, type=text, contacts (8801XXXXXXXXX),
 * senderid (the approved Sender ID), msg and label=transactional. Booking SMS are English text, so type=text (not unicode).
 *
 * What counts as sent (so a message is never sent twice by a wrong guess): a clear error code from the provider's list (1002-1019) is a failure;
 * a network error or HTTP 5xx is a failure (nothing reached the provider); anything else that came back with HTTP 2xx is accepted,
 * and its reply is kept in the outbox so the Owner can see it. The "Send test SMS" button shows the full reply.
 */
class MramSmsGateway implements SmsGateway
{
    public const ERRORS = [
        1002 => 'The Sender ID is not found or not approved.', 1003 => 'The API key is not found.', 1004 => 'The provider marked the message as spam.', 1005 => 'The provider had an internal error.',
        1006 => 'The provider had an internal error.', 1007 => 'The SMS balance is not enough. Add credit in the MRAM panel.', 1008 => 'The message is empty.', 1009 => 'The message type is not set.',
        1010 => 'Invalid user or password.', 1011 => 'Invalid user id.', 1012 => 'The mobile number is invalid.', 1013 => 'The provider API limit was reached.', 1014 => 'No matching SMS template.',
        1015 => 'The provider refused the message content.', 1016 => 'This server\'s IP address is not allowed. Add it in the MRAM panel (IP whitelist).', 1019 => 'The SMS purpose is missing.',
    ];

    /** The last reply the provider sent (the first 400 characters), for the "Send test SMS" button. */
    public static string $lastReply = '';

    public function __construct(private string $apiKey, private string $senderId, private string $base = 'https://msg.mram.com.bd') {}

    public function name(): string
    {
        return 'mram';
    }

    /** 01XXXXXXXXX -> 8801XXXXXXXXX */
    public static function number(string $mobile): string
    {
        $d = (string) preg_replace('/\D+/', '', $mobile);
        if (str_starts_with($d, '880')) {
            return $d;
        }

        return str_starts_with($d, '0') ? '88'.$d : '880'.$d;
    }

    public function send(string $to, string $text): string
    {
        $reply = $this->call('/smsapi', ['api_key' => $this->apiKey, 'type' => 'text', 'contacts' => self::number($to), 'senderid' => $this->senderId, 'msg' => $text, 'label' => 'transactional']);

        return $this->messageId($reply);
    }

    /** The credit left, as the provider words it (Health shows it). */
    public function balance(): string
    {
        $r = Http::timeout(8)->get($this->base.'/miscapi/'.rawurlencode($this->apiKey).'/getBalance');
        if (! $r->successful()) {
            throw new RuntimeException('The balance could not be read (HTTP '.$r->status().').');
        }
        $err = self::errorIn((string) $r->body());
        if ($err !== null) {
            throw new RuntimeException($err);
        }

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $r->body()))), 0, 80);
    }

    /** @return string the raw reply */
    private function call(string $path, array $form): string
    {
        $r = Http::asForm()->timeout(20)->post($this->base.$path, $form);
        $body = trim((string) $r->body());
        self::$lastReply = mb_substr($body, 0, 400);
        if ($r->serverError()) {
            throw new RuntimeException('The SMS provider is not answering (HTTP '.$r->status().').');
        }
        if ($err = self::errorIn($body)) {
            throw new RuntimeException($err);
        }
        if (! $r->successful()) {
            throw new RuntimeException('The SMS provider refused the request (HTTP '.$r->status().'). '.mb_substr($body, 0, 150));
        }

        return $body;
    }

    /** A provider error code in the reply, as a plain sentence, or null. */
    public static function errorIn(string $body): ?string
    {
        $j = json_decode($body, true);
        $code = null;
        if (is_array($j)) {
            foreach (['response_code', 'error_code', 'code', 'status'] as $k) {
                if (isset($j[$k]) && is_numeric($j[$k]) && isset(self::ERRORS[(int) $j[$k]])) {
                    $code = (int) $j[$k];
                    break;
                }
            }
        } elseif (preg_match('/^\D{0,12}(10(?:0[2-9]|1[0-6]|19))\b/', $body, $m) || preg_match('/\b(?:error|code)\D{0,6}(10(?:0[2-9]|1[0-6]|19))\b/i', $body, $m)) {
            $code = (int) $m[1];
        }

        return $code === null ? null : 'SMS provider error '.$code.': '.self::ERRORS[$code];
    }

    private function messageId(string $body): string
    {
        $j = json_decode($body, true);
        if (is_array($j)) {
            foreach (['message_id', 'sms_id', 'smsid', 'shoot_id', 'id'] as $k) {
                if (! empty($j[$k]) && is_scalar($j[$k])) {
                    return mb_substr((string) $j[$k], 0, 100);
                }
            }
            if (isset($j['response_code']) && (int) $j['response_code'] === 202) {
                return 'mram-ok';
            }
        }
        if (preg_match('/(?:id|shoot)\D{0,4}([A-Za-z0-9_-]{6,})/i', $body, $m)) {
            return mb_substr($m[1], 0, 100);
        }
        if (preg_match('/success|submitted|accepted|queued/i', $body)) {
            return 'mram-ok';
        }

        return 'unverified: '.mb_substr(preg_replace('/\s+/', ' ', $body), 0, 70);
    }
}
