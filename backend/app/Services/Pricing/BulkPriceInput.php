<?php

namespace App\Services\Pricing;

use App\Enums\UnitType;
use App\Models\Project;
use InvalidArgumentException;

final readonly class BulkPriceInput
{
    /** @param list<int> $floorIds */
    public function __construct(
        public Project $project,
        public array $floorIds,
        public UnitType $type,
        public string $mode,
        public float $value,
        public bool $includeCustom = false,
    ) {
        if ($floorIds === []) {
            throw new InvalidArgumentException('Выберите хотя бы один этаж');
        }
        if (! in_array($mode, ['percent', 'rate'], true)) {
            throw new InvalidArgumentException('Неизвестный режим изменения цен');
        }
        if ($mode === 'percent' && ($value < -50 || $value > 100)) {
            throw new InvalidArgumentException('Процент должен быть от −50 до +100');
        }
        if ($mode === 'rate' && $value <= 0) {
            throw new InvalidArgumentException('Ставка должна быть больше нуля');
        }
    }
}
