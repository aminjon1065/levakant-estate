<?php

namespace App\Models;

use App\Enums\LeadSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Client extends Model
{
    use HasFactory, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source' => LeadSource::class,
            'next_contact_at' => 'datetime',
            'contact_reminded_at' => 'datetime',
            'erased_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Новая дата контакта — новое напоминание.
        static::saving(function (Client $client) {
            if ($client->isDirty('next_contact_at') && ! $client->isDirty('contact_reminded_at')) {
                $client->contact_reminded_at = null;
            }
        });
        // Модель могла устареть: в памяти отметки нет, а в базе её уже поставил планировщик. Тогда saving её не запишет.
        static::saved(function (Client $client) {
            if ($client->wasChanged('next_contact_at') && ! $client->wasChanged('contact_reminded_at')) {
                static::whereKey($client->getKey())->whereNotNull('contact_reminded_at')->update(['contact_reminded_at' => null]);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'notes', 'manager_id', 'next_contact_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function phones(): HasMany
    {
        return $this->hasMany(ClientPhone::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Сделки, где клиент — один из покупателей. */
    public function deals(): BelongsToMany
    {
        return $this->belongsToMany(Deal::class, 'deal_buyers')->withPivot('is_primary');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function scopeNotErased(Builder $query): Builder
    {
        return $query->whereNull('erased_at');
    }

    public function primaryPhone(): ?string
    {
        return $this->phones->sortBy('id')->first()?->phone;
    }
}
