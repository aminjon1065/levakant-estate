<?php

namespace App\Models;

use App\Enums\DealType;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Unit extends Model
{
    use HasFactory;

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

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }
}
