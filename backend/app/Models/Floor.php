<?php

namespace App\Models;

use App\Enums\UnitType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Floor extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['level' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(FloorRate::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function rate(UnitType $type): ?int
    {
        $value = $this->rates()->where('unit_type', $type->value)->value('rate_per_m2');

        return $value === null ? null : (int) $value;
    }
}
