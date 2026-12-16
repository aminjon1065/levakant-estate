<?php

namespace App\Models;

use App\Enums\UnitType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FloorRate extends Model
{
    protected $guarded = [];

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
