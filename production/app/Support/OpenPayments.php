<?php

namespace App\Support;

use App\Services\Online\OnlineBookingService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

/**
 * R77: the open online payments of one browser. The browser's cookie holds the secret tokens of up to 6 recent payments; the database says which of them are still open.
 * The tokens are the customer's own secrets (like the ticket link): they let this browser Continue or Cancel ITS payments, nothing else.
 */
class OpenPayments
{
    public const COOKIE = 'kt_open';

    /** @return array<int,string> */
    public static function tokens(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $list = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($list)) {
            return [];
        }

        return array_slice(array_values(array_unique(array_filter($list, fn ($t) => is_string($t) && preg_match('/^[A-Za-z0-9]{40}$/', $t) === 1))), 0, 6);
    }

    /** The open payments of this browser (empty at once when it has no cookie, so ordinary visitors cost no query). @return array<int,object> */
    public static function list(Request $request): array
    {
        $tokens = self::tokens($request);

        return $tokens === [] ? [] : app(OnlineBookingService::class)->openList($tokens);
    }

    /** @param array<int,string> $tokens newest first */
    public static function cookie(array $tokens): HttpCookie
    {
        return cookie(self::COOKIE, json_encode(array_slice(array_values(array_unique($tokens)), 0, 6)), 60);
    }
}
