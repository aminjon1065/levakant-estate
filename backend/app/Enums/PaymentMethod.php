<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Full = 'full';
    case Installment = 'installment';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Сразу',
            self::Installment => 'Рассрочка',
        };
    }
}
