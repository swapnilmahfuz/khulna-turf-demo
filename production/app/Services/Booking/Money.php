<?php

namespace App\Services\Booking;

use App\Exceptions\BookingException;

/** Whole-taka arithmetic. No floats are ever stored or compared. */
final class Money
{
    public const METHODS = ['cash', 'bkash', 'nagad', 'card', 'bank_other'];

    public static function format(int $taka): string
    {
        return '৳'.number_format($taka);
    }

    /** "Tk 1,800" for SMS (plain ASCII, no ৳). */
    public static function tk(int $taka): string
    {
        return 'Tk '.number_format($taka);
    }

    public static function checkMethod(string $method, ?string $reference): ?string
    {
        if (! in_array($method, self::METHODS, true)) {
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
