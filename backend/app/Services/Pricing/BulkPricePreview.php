<?php

namespace App\Services\Pricing;

final readonly class BulkPricePreview
{
    /**
     * @param  array<string, array{0: ?int, 1: ?int}>  $rates  ключ этажа => [старая, новая]
     * @param  array<string, array{0: ?int, 1: ?int}>  $units  код => [старая цена, новая цена]
     */
    public function __construct(
        public array $rates,
        public array $units,
        public int $count,
        public int $oldTotal,
        public int $newTotal,
    ) {}
}
