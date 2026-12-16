<?php

namespace App\Services\Deals;

/** Расчёт цены продажи в целых сомони. */
final readonly class DealQuote
{
    public function __construct(
        public int $listPrice,
        public int $standardDiscount,
        public int $ownDiscount,
        public int $finalPrice,
    ) {}
}
