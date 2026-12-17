<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Clients\Tables\ManagerFilter;
use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Models\Lead;
use App\Support\PhoneDisplay;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeadsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client.manager']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('created_at')->label('Дата')->dateTime('d.m.Y H:i'),
                TextColumn::make('type')->label('Тип')
                    ->formatStateUsing(fn (?LeadType $state): ?string => $state?->label()),
                TextColumn::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?LeadStatus $state): ?string => $state?->label())
                    ->color(fn (?LeadStatus $state): ?string => $state?->color()),
                TextColumn::make('client.name')->label('Клиент')
                    ->url(fn (Lead $record): ?string => $record->client->erased_at === null
                        ? ClientResource::getUrl('view', ['record' => $record->client_id])
                        : null),
                // После удаления по просьбе телефона в заявке нет.
                TextColumn::make('phone')->label('Телефон')->placeholder('—')
                    ->formatStateUsing(fn (Lead $record, string $state): string => PhoneDisplay::for(auth()->user(), $record->client, $state)),
                TextColumn::make('client.manager.name')->label('Ответственный')->placeholder('Не назначен'),
                TextColumn::make('source')->label('Источник')
                    ->formatStateUsing(fn (?LeadSource $state): ?string => $state?->label()),
                TextColumn::make('unit_code')->label('Помещение')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Статус')
                    ->options(collect(LeadStatus::cases())->mapWithKeys(fn (LeadStatus $s) => [$s->value => $s->label()])->all()),
                SelectFilter::make('type')->label('Тип')
                    ->options(collect(LeadType::cases())->mapWithKeys(fn (LeadType $t) => [$t->value => $t->label()])->all()),
                SelectFilter::make('source')->label('Источник')
                    ->options(collect(LeadSource::cases())->mapWithKeys(fn (LeadSource $s) => [$s->value => $s->label()])->all()),
                Filter::make('mine')->label('Мои')->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('client', fn (Builder $c) => $c->where('manager_id', auth()->id()))),
                Filter::make('unassigned')->label('Неназначенные')->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('client', fn (Builder $c) => $c->whereNull('manager_id')->whereNull('erased_at'))),
                ManagerFilter::make(viaClient: true),
            ])
            ->recordActions([
                LeadActions::take(),
                LeadActions::status(),
            ]);
    }
}
