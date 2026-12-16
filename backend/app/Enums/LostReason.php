<?php

namespace App\Enums;

enum LostReason: string
{
    case Expensive = 'expensive';
    case WrongFloor = 'wrong_floor';
    case BoughtElsewhere = 'bought_elsewhere';
    case Unreachable = 'unreachable';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Expensive => 'Дорого',
            self::WrongFloor => 'Не тот этаж',
            self::BoughtElsewhere => 'Купил в другом месте',
            self::Unreachable => 'Не дозвонились',
            self::Other => 'Другое',
        };
    }
}
