<?php

namespace App\Filament\Resources\Bookings\Tables;

use App\Enums\BookingStatus;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Booking;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookingsTable
{
    /** Срок активной брони красный, когда до конца меньше суток (и когда он уже прошёл). */
    public static function termColor(Booking $booking): ?string
    {
        return $booking->isActive() && $booking->expires_at->lt(now()->addDay()) ? 'danger' : null;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'client.manager']))
            ->defaultSort(fn (Builder $query) => $query->orderBy('expires_at')->orderBy('id'))
            ->columns([
                TextColumn::make('unit.code')->label('Помещение'),
                TextColumn::make('client.name')->label('Клиент')
                    ->url(fn (Booking $record): string => ClientResource::getUrl('view', ['record' => $record->client_id])),
                TextColumn::make('client.manager.name')->label('Ответственный')->placeholder('Не назначен'),
                TextColumn::make('expires_at')->label('Срок')->dateTime('d.m.Y H:i')->sortable()
                    ->color(fn (Booking $record): ?string => self::termColor($record)),
                TextColumn::make('deposit_amount')->label('Задаток, сом.')->placeholder('—')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                TextColumn::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?BookingStatus $state): ?string => $state?->label())
                    ->color(fn (?BookingStatus $state): ?string => $state?->color()),
            ])
            ->filters([
                Filter::make('active')->label('Активные')->toggle()->default()
                    ->query(fn (Builder $query) => $query->where('status', BookingStatus::Active->value)),
                Filter::make('mine')->label('Мои')->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('client', fn (Builder $c) => $c->where('manager_id', auth()->id()))),
                // То же, что Booking::needsDecision(): активна, задаток внесён, срок вышел.
                Filter::make('needs_decision')->label('Нужно решить')->toggle()
                    ->query(fn (Builder $query) => $query->where('status', BookingStatus::Active->value)
                        ->whereNotNull('deposit_amount')
                        ->where('expires_at', '<=', now())),
            ]);
    }
}
