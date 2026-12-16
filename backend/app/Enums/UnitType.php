<?php

namespace App\Enums;

enum UnitType: string
{
    case Apartment = 'apartment';
    case Commercial = 'commercial';

    public function label(): string
    {
        return match ($this) {
            self::Apartment => 'Квартира',
            self::Commercial => 'Коммерческое помещение',
        };
    }
}
