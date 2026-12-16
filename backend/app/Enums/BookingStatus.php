<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Converted = 'converted';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Активна',
            self::Expired => 'Истекла',
            self::Cancelled => 'Снята',
            self::Converted => 'Перешла в сделку',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'warning',
            self::Expired => 'gray',
            self::Cancelled => 'danger',
            self::Converted => 'success',
        };
    }
}
