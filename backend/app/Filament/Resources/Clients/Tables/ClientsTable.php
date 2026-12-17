<?php

namespace App\Filament\Resources\Clients\Tables;

use App\Enums\LeadSource;
use App\Models\Client;
use App\Support\Phone;
use App\Support\PhoneDisplay;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['phones', 'manager']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->searchable()
            ->searchPlaceholder('Имя или телефон')
            // Телефон ищется только целиком: по части номера менеджер угадал бы скрытые цифры чужого клиента.
            ->searchUsing(function (Builder $query, string $search): void {
                $phone = Phone::normalize($search);
                $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', '%'.addcslashes(trim($search), '\\%_').'%')
                    ->when($phone !== null, fn (Builder $query) => $query
                        ->orWhereHas('phones', fn (Builder $phones) => $phones->where('phone', $phone))));
            })
            ->columns([
                TextColumn::make('name')->label('Имя'),
                TextColumn::make('phone')->label('Телефон')->placeholder('—')
                    ->state(fn (Client $record): ?string => ($phone = $record->primaryPhone()) !== null
                        ? PhoneDisplay::for(auth()->user(), $record, $phone)
                        : null),
                TextColumn::make('manager.name')->label('Ответственный')->placeholder('Не назначен'),
                TextColumn::make('next_contact_at')->label('Следующий контакт')->placeholder('—')
                    ->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('source')->label('Источник')->placeholder('—')
                    ->formatStateUsing(fn (?LeadSource $state): ?string => $state?->label()),
                TextColumn::make('created_at')->label('Дата')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                Filter::make('mine')->label('Мои')->toggle()
                    ->query(fn (Builder $query) => $query->where('manager_id', auth()->id())),
                Filter::make('unassigned')->label('Неназначенные')->toggle()
                    ->query(fn (Builder $query) => $query->whereNull('manager_id')),
                ManagerFilter::make(),
            ]);
    }
}
