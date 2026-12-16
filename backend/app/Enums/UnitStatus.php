<?php

namespace App\Enums;

enum UnitStatus: string
{
    case Free = 'free';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Leased = 'leased';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Свободно',
            self::Reserved => 'Бронь',
            self::Sold => 'Продано',
            self::Leased => 'Сдано',
            self::Unavailable => 'Не в продаже',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Free => 'success',
            self::Reserved => 'warning',
            self::Sold => 'danger',
            self::Leased => 'info',
            self::Unavailable => 'gray',
        };
    }

    /** Статус, который видит публичный сайт. */
    public function public(): string
    {
        return match ($this) {
            self::Free => 'free',
            self::Reserved => 'reserved',
            self::Sold, self::Leased => 'sold',
            self::Unavailable => 'unavailable',
        };
    }
}
