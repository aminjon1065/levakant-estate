<?php

namespace App\Enums;

enum ApprovalReason: string
{
    case DiscountOverLimit = 'discount_over_limit';
    case NoListPrice = 'no_list_price';
    case Lease = 'lease';
    case DownPaymentBelowMin = 'down_payment_below_min';
    case MonthsNotAllowed = 'months_not_allowed';

    public function label(): string
    {
        return match ($this) {
            self::DiscountOverLimit => 'Скидка сверх лимита',
            self::NoListPrice => 'Нет цены по прайсу',
            self::Lease => 'Аренда: ставка не из прайса',
            self::DownPaymentBelowMin => 'Первый взнос ниже минимума',
            self::MonthsNotAllowed => 'Срок рассрочки не из разрешённых',
        };
    }
}
