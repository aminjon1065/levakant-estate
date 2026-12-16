<?php

namespace App\Enums;

enum LeadStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case Showing = 'showing';
    case Booked = 'booked';
    case Deal = 'deal';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Новая',
            self::InProgress => 'В работе',
            self::Showing => 'Показ назначен',
            self::Booked => 'Бронь',
            self::Deal => 'Сделка',
            self::Lost => 'Отказ',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::InProgress => 'warning',
            self::Showing => 'warning',
            self::Booked => 'success',
            self::Deal => 'success',
            self::Lost => 'gray',
        };
    }

    /** Заявка ещё в работе: новая, в работе или показ назначен. */
    public function isOpen(): bool
    {
        return in_array($this, [self::New, self::InProgress, self::Showing], true);
    }
}
