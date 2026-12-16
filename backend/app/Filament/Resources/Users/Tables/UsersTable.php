<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\Actions\UserAccessActions;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use App\Enums\Role;
use App\Models\User;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Имя')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Почта')
                    ->searchable(),
                TextColumn::make('role')
                    ->label('Роль')
                    ->formatStateUsing(fn (?Role $state): ?string => $state?->label())
                    ->badge(),
                TextColumn::make('blocked_at')
                    ->label('Доступ')
                    ->state(fn (User $record): ?string => $record->isBlocked() ? 'Доступ закрыт' : null)
                    ->badge()
                    ->color('danger'),
                IconColumn::make('mfa')
                    ->label('2FA')
                    ->boolean()
                    ->state(fn (User $record): bool => $record->hasMfaEnabled()),
                TextColumn::make('created_at')
                    ->label('Создан')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->checkIfRecordIsSelectableUsing(fn (User $record): bool => auth()->user()?->can('delete', $record) ?? false)
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
                UserAccessActions::block(),
                UserAccessActions::unblock(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
