<?php

namespace App\Support;

/**
 * Bangladesh mobile numbers (R59). People type them many ways: 01997509956, +8801997509956, 8801997509956, 008801997509956,
 * +88 01997-509956, 1997509956, or with Bangla digits. Everything is turned into the one form the system stores: 01XXXXXXXXX.
 */
final class Phone
{
    /** @return string|null 01XXXXXXXXX, or null when it cannot be a Bangladesh mobile number */
    public static function normalize(?string $value): ?string
    {
        $v = strtr((string) $value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $d = (string) preg_replace('/\D+/', '', $v);          // spaces, dashes, dots, brackets and the + are all dropped
        if (str_starts_with($d, '00880')) {
            $d = substr($d, 2);
        }
        if (str_starts_with($d, '880')) {
            $d = substr($d, 3);
            $d = str_starts_with($d, '0') ? $d : '0'.$d;      // +880 1997... and +880 01997... both work
        } elseif (strlen($d) === 10 && str_starts_with($d, '1')) {
            $d = '0'.$d;
        }

        return preg_match('/^01[3-9]\d{8}$/', $d) === 1 ? $d : null;
    }
}
