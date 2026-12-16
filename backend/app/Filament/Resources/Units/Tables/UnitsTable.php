<?php

namespace App\Filament\Resources\Units\Tables;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UnitsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('floor'))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByDesc(Floor::query()->select('level')->whereColumn('floors.id', 'units.floor_id'))
                ->orderBy('position'))
            ->paginationPageOptions([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('code')->label('Код')->searchable(),
                TextColumn::make('number')->label('Номер')->searchable(),
                TextColumn::make('floor.key')->label('Этаж'),
                TextColumn::make('type')->label('Тип')
                    ->formatStateUsing(fn (?UnitType $state): ?string => $state?->label()),
                TextColumn::make('rooms')->label('Комнат')->placeholder('—'),
                TextColumn::make('area')->label('Площадь, м²'),
                TextColumn::make('price')->label('Цена, сом.')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state))
                    ->sortable(),
                IconColumn::make('custom_price')->label('Своя цена')
                    ->boolean()
                    ->state(fn (Unit $record): bool => $record->custom_price !== null)
                    ->trueIcon('heroicon-o-tag')
                    ->falseIcon('')
                    ->tooltip('Цена задана вручную'),
                TextColumn::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (?UnitStatus $state): ?string => $state?->label())
                    ->color(fn (?UnitStatus $state): ?string => $state?->color()),
            ])
            ->filters([
                SelectFilter::make('floor_id')->label('Этаж')
                    ->options(fn () => Floor::query()->where('project_id', Project::current()->id)
                        ->orderByDesc('level')->pluck('key', 'id')->all()),
                SelectFilter::make('type')->label('Тип')
                    ->options(collect(UnitType::cases())->mapWithKeys(fn (UnitType $t) => [$t->value => $t->label()])->all()),
                SelectFilter::make('rooms')->label('Комнаты')
                    ->options(Unit::query()->whereNotNull('rooms')->distinct()->orderBy('rooms')->pluck('rooms', 'rooms')->all()),
                SelectFilter::make('status')->label('Статус')
                    ->options(collect(UnitStatus::cases())->mapWithKeys(fn (UnitStatus $s) => [$s->value => $s->label()])->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
