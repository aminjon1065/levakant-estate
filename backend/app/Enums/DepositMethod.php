<?php

namespace App\Enums;

enum DepositMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Наличные',
            self::Transfer => 'Перевод',
            self::Other => 'Другое',
        };
    }
}
