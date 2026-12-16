<?php

namespace App\Services\Pricing;

use App\Models\FloorRate;
use App\Models\Project;
use App\Models\Unit;

class PriceCalculator
{
    /**
     * Цена в целых сомони. Целочисленная арифметика: площади — в сотых,
     * коэффициент террасы — в тысячных, округление — половина вверх.
     */
    public function price(Unit $unit): ?int
    {
        // Ставка читается из БД: после сохранения FloorRate связи могут быть устаревшими.
        $rate = FloorRate::query()
            ->where('floor_id', $unit->floor_id)
            ->where('unit_type', $unit->type->value)
            ->value('rate_per_m2');

        return $this->compute($unit, $rate === null ? null : (int) $rate, $unit->custom_price);
    }

    /**
     * Чистый расчёт для заданных ставки и своей цены; читает только коэффициент террасы.
     * Используется и для реальной цены, и для предпросмотра.
     */
    public function compute(Unit $unit, ?int $rate, ?int $customPrice): ?int
    {
        if ($customPrice !== null) {
            return (int) $customPrice;
        }

        if ($rate === null) {
            return null;
        }

        $coef = $this->scaled(Project::whereKey($unit->project_id)->value('terrace_coef') ?? 0, 1000);
        $priceArea = $this->scaled($unit->price_area ?? 0, 100);
        $terraceArea = $this->scaled($unit->terrace_area ?? 0, 100);

        // Итог в долях 1/100000 сомони.
        $scaled = $priceArea * $rate * 1000 + $terraceArea * $rate * $coef;

        return intdiv($scaled + 50000, 100000);
    }

    private function scaled(string|int|float $value, int $factor): int
    {
        return (int) round((float) $value * $factor);
    }
}
