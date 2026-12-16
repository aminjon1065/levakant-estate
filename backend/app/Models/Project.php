<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'installment_down_min' => 'integer',
            'installment_months' => 'array',
            'full_pay_discount' => 'integer',
            'terrace_coef' => 'decimal:3',
        ];
    }

    public static function current(): self
    {
        return static::where('slug', config('crm.project'))->firstOrFail();
    }

    public function floors(): HasMany
    {
        return $this->hasMany(Floor::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }
}
