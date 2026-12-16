<?php

namespace App\Support;

class Phone
{
    /** Приводит телефон к виду «+» и 8–15 цифр; номер Таджикистана — +992 и ровно 9 цифр. */
    public static function normalize(string $raw): ?string
    {
        $raw = trim($raw);
        $plus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (! $plus && strlen($digits) === 9) {
            $digits = '992'.$digits;
        }

        if (str_starts_with($digits, '0')) {
            return null;
        }

        if (str_starts_with($digits, '992') && strlen($digits) !== 12) {
            return null;
        }

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        return '+'.$digits;
    }

    /** «+992 93 123 45 67»; остальные номера — как есть. */
    public static function format(string $phone): string
    {
        if (preg_match('/^\+992(\d{2})(\d{3})(\d{2})(\d{2})$/', $phone, $m)) {
            return "+992 {$m[1]} {$m[2]} {$m[3]} {$m[4]}";
        }

        return $phone;
    }

    /** Скрывает середину номера для списков и уведомлений. */
    public static function mask(string $phone): string
    {
        if (preg_match('/^\+992(\d{2})\d{3}\d{2}(\d{2})$/', $phone, $m)) {
            return "+992 {$m[1]} ••• •• {$m[2]}";
        }

        $digits = preg_replace('/\D+/', '', $phone);

        return '+'.substr($digits, 0, 4).' ••• '.substr($digits, -2);
    }
}
