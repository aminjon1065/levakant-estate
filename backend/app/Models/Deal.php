<?php

namespace App\Models;

use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Deal extends Model
{
    use HasFactory, LogsActivity;

    /** live_unit_id считает сама база, из PHP его не пишем. */
    protected $guarded = ['id', 'live_unit_id'];

    protected function casts(): array
    {
        return [
            'kind' => DealKind::class,
            'status' => DealStatus::class,
            'payment' => PaymentMethod::class,
            'discount_type' => DiscountType::class,
            'deal_date' => 'date',
            'lease_from' => 'date',
            'lease_to' => 'date',
            'decided_at' => 'datetime',
            'ended_at' => 'datetime',
            'area' => 'decimal:2',
            'list_price' => 'integer',
            'manual_list_price' => 'boolean',
            'full_pay_discount' => 'integer',
            'standard_discount' => 'integer',
            'discount_value' => 'integer',
            'own_discount' => 'integer',
            'final_price' => 'integer',
            'deposit' => 'integer',
            'down_payment' => 'integer',
            'installment_months' => 'integer',
            'lease_rate' => 'integer',
            'approval_reasons' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status', 'kind', 'manager_id', 'deal_date', 'area',
                'list_price', 'manual_list_price', 'payment', 'full_pay_discount', 'standard_discount', 'discount_type', 'discount_value', 'own_discount', 'final_price',
                'deposit', 'down_payment', 'installment_months', 'lease_rate', 'lease_from', 'lease_to', 'note',
                'approval_reasons', 'decided_at', 'decision_note', 'ended_at', 'end_reason',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function buyers(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'deal_buyers')->withPivot('is_primary');
    }

    public function primaryBuyer(): ?Client
    {
        return $this->buyers->first(fn (Client $client) => (bool) $client->pivot->is_primary);
    }

    /** Действующая аренда, у которой дата «по» уже прошла: руководитель её продлевает или завершает. */
    public function leaseEnded(): bool
    {
        return $this->kind === DealKind::Lease
            && $this->status === DealStatus::Active
            && $this->lease_to !== null
            && $this->lease_to->lt(today());
    }

    /** То же, что leaseEnded(), одним запросом. */
    public function scopeWhereLeaseEnded(Builder $query): Builder
    {
        return $query->where('kind', DealKind::Lease)
            ->where('status', DealStatus::Active)
            ->whereNotNull('lease_to')
            ->where('lease_to', '<', today());
    }
}
