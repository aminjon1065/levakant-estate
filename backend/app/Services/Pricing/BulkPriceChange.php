<?php

namespace App\Services\Pricing;

use App\Models\Floor;
use App\Models\FloorRate;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\CauserResolver;
use Spatie\Activitylog\Facades\LogBatch;

class BulkPriceChange
{
    public function __construct(private PriceCalculator $calculator) {}

    /** Считает результат, ничего не записывая. */
    public function preview(BulkPriceInput $in): BulkPricePreview
    {
        return $this->build($in, $this->currentRates($in));
    }

    public function apply(BulkPriceInput $in, User $by): BulkPricePreview
    {
        $resolver = app(CauserResolver::class);
        $resolver->setCauser($by);

        try {
            return DB::transaction(function () use ($in) {
                LogBatch::startBatch();

                try {
                    // Всегда от текущих ставок под блокировкой, а не от предпросмотра.
                    $rows = FloorRate::query()
                        ->whereIn('floor_id', $in->floorIds)
                        ->where('unit_type', $in->type->value)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $result = $this->build($in, $this->ratesFrom($rows));

                    foreach ($rows as $row) {
                        $new = $this->newRate($in, $row->rate_per_m2);
                        if ($new !== null) {
                            $row->rate_per_m2 = $new;
                            $row->save(); // хук пересчитывает цены этажа
                        }
                    }

                    if ($in->mode === 'percent' && $in->includeCustom) {
                        $this->units($in)->whereNotNull('custom_price')->orderBy('id')->each(
                            function (Unit $unit) use ($in) {
                                $unit->custom_price = $this->scale($in, (int) $unit->custom_price);
                                $unit->save();
                            }
                        );
                    }

                    return $result;
                } finally {
                    LogBatch::endBatch();
                }
            });
        } finally {
            $resolver->setCauser(null);
        }
    }

    /** @return Builder<Unit> */
    private function units(BulkPriceInput $in)
    {
        return Unit::query()
            ->whereIn('floor_id', $in->floorIds)
            ->where('type', $in->type->value);
    }

    /** @return array<int, ?int> floor_id => ставка */
    private function currentRates(BulkPriceInput $in): array
    {
        return $this->ratesFrom(
            FloorRate::query()
                ->whereIn('floor_id', $in->floorIds)
                ->where('unit_type', $in->type->value)
                ->get()
        );
    }

    /** @return array<int, ?int> */
    private function ratesFrom(iterable $rows): array
    {
        $rates = [];
        foreach ($rows as $row) {
            $rates[$row->floor_id] = $row->rate_per_m2 === null ? null : (int) $row->rate_per_m2;
        }

        return $rates;
    }

    private function newRate(BulkPriceInput $in, ?int $old): ?int
    {
        if ($in->mode === 'rate') {
            return (int) round($in->value);
        }

        return $old === null ? null : $this->scale($in, $old);
    }

    private function scale(BulkPriceInput $in, int $amount): int
    {
        return (int) round($amount * (100 + $in->value) / 100);
    }

    /** @param array<int, ?int> $rates floor_id => текущая ставка (только этажи со строкой ставки) */
    private function build(BulkPriceInput $in, array $rates): BulkPricePreview
    {
        $keys = Floor::query()->whereIn('id', $in->floorIds)->pluck('key', 'id');
        $newRates = [];
        $ratePairs = [];
        foreach ($rates as $floorId => $old) {
            $new = $this->newRate($in, $old);
            $newRates[$floorId] = $new;
            $ratePairs[$keys[$floorId]] = [$old, $new];
        }

        $units = [];
        $count = $oldTotal = $newTotal = 0;
        $changeCustom = $in->mode === 'percent' && $in->includeCustom;

        $this->units($in)->orderBy('id')->each(function (Unit $unit) use (
            $in, $rates, $newRates, $changeCustom, &$units, &$count, &$oldTotal, &$newTotal
        ) {
            $hasRow = array_key_exists($unit->floor_id, $rates);
            $old = $unit->price === null ? null : (int) $unit->price;
            $custom = $unit->custom_price === null ? null : (int) $unit->custom_price;
            $newCustom = $custom !== null && $changeCustom ? $this->scale($in, $custom) : $custom;
            // Без строки ставки ставку не трогаем (null), но свои цены меняются, как в apply().
            $new = $this->calculator->compute($unit, $hasRow ? $newRates[$unit->floor_id] : null, $newCustom);

            $units[$unit->code] = [$old, $new];
            $count++;
            $oldTotal += $old ?? 0;
            $newTotal += $new ?? 0;
        });

        return new BulkPricePreview($ratePairs, $units, $count, $oldTotal, $newTotal);
    }
}
