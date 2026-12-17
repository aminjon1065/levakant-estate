<?php

namespace App\Enums;

enum DealStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Rejected = 'rejected';
    case Terminated = 'terminated';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'На согласовании',
            self::Active => 'Действует',
            self::Rejected => 'Отклонена',
            self::Terminated => 'Расторгнута',
            self::Completed => 'Завершена',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Active => 'success',
            self::Rejected => 'danger',
            self::Terminated => 'gray',
            self::Completed => 'info',
        };
    }
}
