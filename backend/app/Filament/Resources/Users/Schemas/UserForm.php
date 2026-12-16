<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Role;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class UserForm
{
    /**
     * Роли, которые текущий пользователь вправе назначать.
     *
     * @return array<string, string>
     */
    public static function assignableRoles(): array
    {
        $roles = auth()->user()?->isDirector()
            ? Role::cases()
            : [Role::Manager, Role::Admin];

        return collect($roles)->mapWithKeys(fn (Role $r) => [$r->value => $r->label()])->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Имя')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Почта')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Select::make('role')
                    ->label('Роль')
                    ->options(fn (): array => self::assignableRoles())
                    ->in(fn (): array => array_keys(self::assignableRoles()))
                    ->required()
                    ->default(Role::Manager->value)
                    // Свою роль менять нельзя: иначе единственный руководитель может запереть компанию.
                    ->disabled(fn (?Model $record): bool => $record instanceof User && $record->is(auth()->user()))
                    ->dehydrated(fn (?Model $record): bool => ! ($record instanceof User && $record->is(auth()->user()))),
                TextInput::make('password')
                    ->label('Пароль')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText('При редактировании оставьте пустым, чтобы не менять.'),
            ]);
    }
}
