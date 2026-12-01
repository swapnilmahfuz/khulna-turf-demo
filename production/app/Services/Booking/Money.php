<?php

namespace App\Services\Booking;

use App\Exceptions\BookingException;

/** Whole-taka arithmetic. No floats are ever stored or compared. */
final class Money
{
    /** 'online' is only ever written by the system (a gateway payment); staff cannot pick it. */
    public const METHODS = ['cash', 'bkash', 'nagad', 'card', 'bank_other', 'online'];

    public const STAFF_METHODS = ['cash', 'bkash', 'nagad', 'card', 'bank_other'];

    /** "500" or "500.00" -> 500; anything with real paisa ("500.50"), signs or text -> null. No floats. */
    public static function parseTaka(string $v): ?int
    {
        return preg_match('/^(\d{1,9})(?:\.0{1,4})?$/', trim($v), $m) ? (int) $m[1] : null;
    }

    public static function format(int $taka): string
    {
        return '৳'.number_format($taka);
    }

    /** "Tk 1,800" for SMS (plain ASCII, no ৳). */
    public static function tk(int $taka): string
    {
        return 'Tk '.number_format($taka);
    }

    public static function checkMethod(string $method, ?string $reference, bool $system = false): ?string
    {
        if (! in_array($method, $system ? self::METHODS : self::STAFF_METHODS, true)) {
            throw BookingException::invalid('Choose a payment method.');
        }
        $reference = $reference === null ? null : trim($reference);
        if ($method !== 'cash' && ($reference === null || $reference === '')) {
            throw BookingException::referenceRequired();
        }

        return ($reference === null || $reference === '') ? null : mb_substr($reference, 0, 100);
    }

    /**
     * @return array{type:string,value:int,amount:int,total:int}
     */
    public static function discount(int $base, string $type, int $value): array
    {
        if ($type === 'none' || $value === 0) {
            return ['type' => 'none', 'value' => 0, 'amount' => 0, 'total' => $base];
        }
        if ($value < 0) {
            throw BookingException::invalid('The discount cannot be negative.');
        }
        $amount = match ($type) {
            'fixed' => $value,
            'percent' => intdiv($base * $value, 100),     // whole taka, rounded down
            default => throw BookingException::invalid('Choose a fixed or percent discount.'),
        };
        if ($type === 'percent' && $value > 100) {
            throw BookingException::invalid('A percent discount cannot be more than 100.');
        }
        if ($amount >= $base) {
            throw BookingException::totalNotPositive();
        }

        return ['type' => $type, 'value' => $value, 'amount' => $amount, 'total' => $base - $amount];
    }
}
