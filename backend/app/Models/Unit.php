<?php

namespace App\Models;

use App\Services\Inventory\InventorySnapshot;
use App\Enums\DealType;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Services\Pricing\PriceCalculator;

class Unit extends Model
{
    use HasFactory, LogsActivity;

    protected $guarded = [];

    protected $attributes = [
        'status' => 'free',
        'terrace_area' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => UnitType::class,
            'status' => UnitStatus::class,
            'deal_type' => DealType::class,
            'position' => 'integer',
            'zone_index' => 'integer',
            'rooms' => 'integer',
            'area' => 'decimal:2',
            'price_area' => 'decimal:2',
            'terrace_area' => 'decimal:2',
            'custom_price' => 'integer',
            'price' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (Unit $unit) => InventorySnapshot::forget($unit->project));
        static::deleted(fn (Unit $unit) => InventorySnapshot::forget($unit->project));
        static::saving(function (Unit $unit) {
            // Площадь для расчёта цены по умолчанию равна общей площади: ноль никогда не сохраняется.
            if ((float) ($unit->price_area ?? 0) <= 0 && (float) ($unit->area ?? 0) > 0) {
                $unit->price_area = $unit->area;
            }
            $unit->price = app(PriceCalculator::class)->price($unit);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['number', 'status', 'custom_price', 'price', 'price_area', 'terrace_area', 'area', 'deal_type', 'note'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }
}
