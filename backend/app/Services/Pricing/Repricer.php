<?php

namespace App\Services\Pricing;

use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;

class Repricer
{
    public function forFloor(Floor $floor, UnitType $type): int
    {
        return $this->resave(
            Unit::query()->where('floor_id', $floor->id)->where('type', $type->value)
        );
    }

    public function forProject(Project $project): int
    {
        return $this->resave(Unit::query()->where('project_id', $project->id));
    }

    /** Пересохраняет через Eloquent, чтобы сработали хук цены и журнал. */
    private function resave(Builder $query): int
    {
        $changed = 0;

        $query->orderBy('id')->each(function (Unit $unit) use (&$changed) {
            $unit->save();
            if ($unit->wasChanged('price')) {
                $changed++;
            }
        });

        return $changed;
    }
}
