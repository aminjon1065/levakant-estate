<?php

namespace App\Support;

class Phone
{
    /** Подсказка, когда номер не принят: без «+» принимаются только номера Таджикистана и России/Казахстана. */
    public const HINT = 'Проверьте номер и укажите его с кодом страны, например +7 916 123 45 67.';

    /**
     * Приводит телефон к виду «+» и 8–15 цифр; номер Таджикистана — +992 и ровно 9 цифр.
     * Без «+» или «00» код страны не угадывается: 9 цифр — Таджикистан, 12 цифр с 992 — тоже,
     * 11 цифр с 7 — Россия или Казахстан, 11 цифр с 89 — российский номер через 8. Остальное — null.
     */
    public static function normalize(string $raw): ?string
    {
        $raw = trim($raw);
        $digits = preg_replace('/\D+/', '', $raw);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (! str_starts_with($raw, '+')) {
            $digits = self::national($digits);
            if ($digits === null) {
                return null;
            }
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

    /** Номер, набранный без «+» и «00», с кодом страны; null — код не угадать. */
    private static function national(string $digits): ?string
    {
        return match (true) {
            strlen($digits) === 9 => '992'.$digits,
            strlen($digits) === 12 && str_starts_with($digits, '992') => $digits,
            strlen($digits) === 11 && str_starts_with($digits, '7') => $digits,
            strlen($digits) === 11 && str_starts_with($digits, '89') => '7'.substr($digits, 1),
            default => null,
        };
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
