<?php

namespace App\Models;

use App\Services\Inventory\InventorySnapshot;
use App\Enums\UnitType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Services\Pricing\Repricer;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class FloorRate extends Model
{
    use LogsActivity;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn (FloorRate $rate) => InventorySnapshot::forget($rate->floor->project));
        static::deleted(fn (FloorRate $rate) => InventorySnapshot::forget($rate->floor->project));
        static::saved(function (FloorRate $rate) {
            if ($rate->wasChanged('rate_per_m2')) {
                app(Repricer::class)->forFloor($rate->floor, $rate->unit_type);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['rate_per_m2'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'unit_type' => UnitType::class,
            'rate_per_m2' => 'integer',
        ];
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }
}
