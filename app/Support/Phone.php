<?php

namespace App\Support;

final class Phone
{
    /** Returns "+998901234567" or null. Local nine-digit numbers are treated as Uzbek. */
    public static function normalize(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if (strlen($digits) === 9) {
            $digits = '998'.$digits;
        }
        if (strlen($digits) < 10 || strlen($digits) > 15 || (str_starts_with($digits, '998') && strlen($digits) !== 12)) {
            return null;
        }

        return '+'.$digits;
    }
}
