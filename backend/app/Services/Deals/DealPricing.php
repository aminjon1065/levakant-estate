<?php

namespace App\Services\Deals;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;

class DealPricing
{
    /**
     * Стандартная скидка — только при оплате сразу, процент от цены по прайсу.
     * Своя скидка — от цены после стандартной: процент или сумма. Итог не меньше 1 сомони.
     */
    public function quote(int $listPrice, ?PaymentMethod $payment, int $fullPayDiscount, ?DiscountType $type, ?int $value): DealQuote
    {
        $standard = $payment === PaymentMethod::Full ? (int) round($listPrice * $fullPayDiscount / 100) : 0;
        $afterStandard = $listPrice - $standard;
        $own = match ($type) {
            DiscountType::Percent => (int) round($afterStandard * ($value ?? 0) / 100),
            DiscountType::Amount => $value ?? 0,
            null => 0,
        };

        return new DealQuote($listPrice, $standard, $own, max(1, $afterStandard - $own));
    }
}
