<?php

namespace App\Models;

use App\Services\Inventory\InventorySnapshot;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Services\Pricing\Repricer;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Project extends Model
{
    use HasFactory, LogsActivity;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn (Project $project) => InventorySnapshot::forget($project));
        static::deleted(fn (Project $project) => InventorySnapshot::forget($project));
        static::saved(function (Project $project) {
            if ($project->wasChanged('terrace_coef')) {
                app(Repricer::class)->forProject($project);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['installment_down_min', 'installment_months', 'full_pay_discount', 'terrace_coef', 'booking_days', 'booking_max_days', 'manager_discount_limit'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'installment_down_min' => 'integer',
            'installment_months' => 'array',
            'full_pay_discount' => 'integer',
            'terrace_coef' => 'decimal:3',
            'booking_days' => 'integer',
            'booking_max_days' => 'integer',
            'manager_discount_limit' => 'integer',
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
