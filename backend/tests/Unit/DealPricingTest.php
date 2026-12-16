<?php

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Services\Deals\DealPricing;

it('applies the full-payment discount and then the own discount', function () {
    $q = (new DealPricing)->quote(441595, PaymentMethod::Full, 5, DiscountType::Percent, 2);
    expect([$q->standardDiscount, $q->ownDiscount, $q->finalPrice])->toBe([22080, 8390, 411125]);
});

it('gives no standard discount for an installment', function () {
    $q = (new DealPricing)->quote(441595, PaymentMethod::Installment, 5, DiscountType::Amount, 1595);
    expect([$q->standardDiscount, $q->finalPrice])->toBe([0, 440000]);
});

it('never prices a deal below one somoni', function () {
    $q = (new DealPricing)->quote(1000, PaymentMethod::Full, 5, DiscountType::Amount, 5000);
    expect($q->finalPrice)->toBe(1);
});
