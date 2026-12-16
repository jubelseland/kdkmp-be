<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Menyeragamkan nomor HP Indonesia ke bentuk 62…, atau null bila bukan nomor HP.
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || ! preg_match('/^\+?[0-9\s\-().]+$/', trim($phone))) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone);

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^628\d{7,12}$/', $digits) ? $digits : null;
    }
}
