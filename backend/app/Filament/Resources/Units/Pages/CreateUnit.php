<?php

namespace App\Filament\Resources\Units\Pages;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Floor;
use App\Models\Unit;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateUnit extends CreateRecord
{
    protected static string $resource = UnitResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Unit {
            // Блокировка этажа сериализует создание лотов: два руководителя не получат один код.
            $floor = Floor::query()->whereKey($data['floor_id'])->lockForUpdate()->firstOrFail();
            abort_if($floor->plan_key !== null, 422);

            $position = ((int) Unit::query()->where('floor_id', $floor->id)->lockForUpdate()->max('position')) + 1;
            $code = sprintf('%s-%02d', $floor->key, $position);

            return Unit::create([
                'project_id' => $floor->project_id,
                'floor_id' => $floor->id,
                'code' => $code,
                'number' => filled($data['number'] ?? null) ? $data['number'] : $code,
                'type' => UnitType::Commercial,
                'position' => $position,
                'area' => $data['area'],
                'price_area' => $data['area'],
                'terrace_area' => 0,
                'deal_type' => $data['deal_type'] ?? 'sale_or_lease',
                'custom_price' => $data['custom_price'] ?? null,
                'plan_image' => $data['plan_image'] ?? null,
                'note' => $data['note'] ?? null,
                'status' => UnitStatus::Free,
            ]);
        });
    }
}
