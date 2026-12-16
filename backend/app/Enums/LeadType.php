<?php

namespace App\Enums;

enum LeadType: string
{
    case Callback = 'callback';
    case Visit = 'visit';
    case Booking = 'booking';
    case Prices = 'prices';
    case Commercial = 'commercial';

    public function label(): string
    {
        return match ($this) {
            self::Callback => 'Перезвонить',
            self::Visit => 'Записаться на показ',
            self::Booking => 'Забронировать',
            self::Prices => 'Прислать цены и планировки',
            self::Commercial => 'Коммерческое помещение',
        };
    }
}
