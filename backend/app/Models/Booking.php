<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\DepositMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Booking extends Model
{
    use HasFactory, LogsActivity;

    /** active_unit_id считает сама база, из PHP его не пишем. */
    protected $guarded = ['id', 'active_unit_id'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'deposit_method' => DepositMethod::class,
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'deposit_date' => 'date',
            'reminded_at' => 'datetime',
            'decide_notified_at' => 'datetime',
            'closed_at' => 'datetime',
            'price' => 'integer',
            'deposit_amount' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'expires_at', 'deposit_amount', 'deposit_date', 'deposit_method', 'close_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function isActive(): bool
    {
        return $this->status === BookingStatus::Active;
    }

    /** Срок вышел, а задаток внесён: автоматически бронь не снимается, решает руководитель. */
    public function needsDecision(): bool
    {
        return $this->isActive() && $this->deposit_amount !== null && $this->expires_at->lte(now());
    }

    /** То же, что needsDecision(), одним запросом. */
    public function scopeWhereNeedsDecision(Builder $query): Builder
    {
        return $query->where('status', BookingStatus::Active)
            ->whereNotNull('deposit_amount')
            ->where('expires_at', '<=', now());
    }
}
