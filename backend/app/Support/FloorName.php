<?php

namespace App\Support;

class FloorName
{
    /** Название этажа в середине фразы: «мансарда», «−1 этаж», «9 этаж». */
    public static function of(string $key): string
    {
        return match ($key) {
            'M' => 'мансарда',
            'B' => '−1 этаж',
            default => $key.' этаж',
        };
    }
}
