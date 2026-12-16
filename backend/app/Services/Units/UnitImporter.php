<?php

namespace App\Services\Units;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UnitImporter
{
    /** @param array<int, array<string, mixed>> $rows */
    public function import(Project $project, array $rows): ImportReport
    {
        $floors = $project->floors()->pluck('id', 'key');

        foreach ($rows as $row) {
            if (! isset($floors[(string) $row['floor']])) {
                throw new InvalidArgumentException(
                    "Неизвестный этаж «{$row['floor']}» у помещения {$row['code']}."
                );
            }
        }

        return DB::transaction(function () use ($project, $rows, $floors) {
            $report = new ImportReport;
            $existing = $project->units()->get()->keyBy('code');

            foreach ($rows as $row) {
                $fields = [
                    'area' => $row['area'],
                    'layout_id' => $row['layout'],
                    'rooms' => $row['rooms'],
                    'side' => $row['side'],
                    'zone_index' => $row['zone'],
                    'position' => $row['zone'] + 1,
                ];

                $unit = $existing->get($row['code']);

                if ($unit === null) {
                    Unit::create($fields + [
                        'project_id' => $project->id,
                        'floor_id' => $floors[(string) $row['floor']],
                        'code' => $row['code'],
                        'number' => $row['code'],
                        'type' => UnitType::Apartment,
                        'status' => UnitStatus::Free,
                        'price_area' => $row['area'],
                        'terrace_area' => 0,
                    ]);
                    $report->created++;

                    continue;
                }

                $unit->fill($fields);

                // Код не меняется никогда, а планировка за ним может уехать: сообщаем, чтобы заметили.
                if ($unit->isDirty('layout_id')) {
                    $report->layoutChanges[$unit->code] = [$unit->getOriginal('layout_id'), $unit->layout_id];
                }

                if ($unit->isDirty(array_keys($fields))) {
                    $unit->save();
                    $report->updated++;
                } else {
                    $report->unchanged++;
                }
            }

            $inFile = array_flip(array_column($rows, 'code'));
            $report->missing = $existing
                ->filter(fn (Unit $u) => $u->type === UnitType::Apartment && ! isset($inFile[$u->code]))
                ->keys()->sort()->values()->all();

            return $report;
        });
    }
}
