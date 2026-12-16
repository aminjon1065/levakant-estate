<?php

namespace App\Filament\Resources\Deals\Tables;

use App\Enums\ApprovalReason;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Models\Deal;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DealsTable
{
    /** Итог продажи или «… в месяц» у аренды, без суффикса валюты. */
    public static function total(Deal $deal): ?string
    {
        return $deal->kind === DealKind::Lease
            ? ($deal->lease_rate === null ? null : Money::format($deal->lease_rate).' в месяц')
            : ($deal->final_price === null ? null : Money::format($deal->final_price));
    }

    /** @return list<string> */
    public static function reasons(Deal $deal): array
    {
        return array_values(array_filter(array_map(
            fn (string $reason): ?string => ApprovalReason::tryFrom($reason)?->label(),
            $deal->approval_reasons ?? [],
        )));
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'manager', 'buyers']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('deal_date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('deal_date')->label('Дата')->date('d.m.Y')->sortable(),
                TextColumn::make('unit.code')->label('Помещение'),
                TextColumn::make('primary_buyer')->label('Покупатель')->placeholder('—')
                    ->state(fn (Deal $record): ?string => $record->primaryBuyer()?->name),
                TextColumn::make('manager.name')->label('Менеджер'),
                TextColumn::make('total')->label('Итог или ставка, сом.')->placeholder('—')
                    ->state(fn (Deal $record): ?string => self::total($record)),
                TextColumn::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?DealStatus $state): ?string => $state?->label())
                    ->color(fn (?DealStatus $state): ?string => $state?->color()),
                TextColumn::make('approval_reasons')->label('Причины согласования')->placeholder('—')->listWithLineBreaks()
                    ->state(fn (Deal $record): array => self::reasons($record)),
            ])
            ->filters([
                SelectFilter::make('status')->label('Статус')
                    ->options(collect(DealStatus::cases())->mapWithKeys(fn (DealStatus $s) => [$s->value => $s->label()])->all()),
                Filter::make('mine')->label('Мои')->toggle()
                    ->query(fn (Builder $query) => $query->where('manager_id', auth()->id())),
            ]);
    }
}
