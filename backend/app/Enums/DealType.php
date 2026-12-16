<?php

namespace App\Enums;

enum DealType: string
{
    case Sale = 'sale';
    case Lease = 'lease';
    case SaleOrLease = 'sale_or_lease';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Продажа',
            self::Lease => 'Аренда',
            self::SaleOrLease => 'Продажа или аренда',
        };
    }
}
