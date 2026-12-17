<?php

namespace App\Filament\Resources\Clients\Schemas;

use App\Enums\Role;
use App\Models\Client;
use App\Models\User;
use App\Services\Clients\ClientEditor;
use App\Support\Phone;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ClientForm
{
    /**
     * Кого можно сделать ответственным: менеджеры с открытым доступом (у руководителя своих клиентов нет).
     * $keep — уже выбранный: его оставляем в списке, даже если доступ ему закрыли, чтобы форма сохранялась.
     *
     * @return array<int, string>
     */
    public static function managerOptions(?int $keep = null): array
    {
        return User::query()
            ->where(fn ($query) => $query
                ->where(fn ($active) => $active->where('role', Role::Manager->value)->whereNull('blocked_at'))
                ->when($keep !== null, fn ($query) => $query->orWhere('id', $keep)))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->isBlocked() ? $user->name.' (доступ закрыт)' : $user->name])
            ->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Имя')->required()->maxLength(100),
            DateTimePicker::make('next_contact_at')->label('Следующий контакт')->seconds(false),
            Repeater::make('phones')->label('Телефоны')
                ->schema([
                    TextInput::make('phone')->label('Номер')->hiddenLabel()
                        ->tel()->required()->maxLength(30)
                        ->placeholder('+992 93 123 45 67')
                        ->rule(fn (?Client $record) => self::phoneRule($record)),
                ])
                ->minItems(1)
                ->defaultItems(1)
                ->reorderableWithButtons()
                ->addActionLabel('Добавить номер')
                ->helperText('Первый номер — основной. Номер Таджикистана можно вводить без +992, остальные — с кодом страны.')
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    $phones = collect(is_array($value) ? $value : [])
                        ->map(fn ($item) => Phone::normalize((string) ($item['phone'] ?? '')))
                        ->filter();
                    if ($phones->count() !== $phones->unique()->count()) {
                        $fail('Один и тот же номер указан дважды.');
                    }
                }),
            Select::make('manager_id')->label('Ответственный')
                ->options(fn (?Client $record) => self::managerOptions($record?->manager_id))
                ->placeholder('Не назначен')
                ->visible(fn (): bool => (bool) auth()->user()?->isDirector()),
            Textarea::make('notes')->label('Заметки')->rows(4)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    /** Номер нормализуется; чужой номер — ошибка с именем клиента, у которого он есть. */
    private static function phoneRule(?Client $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record) {
            $phone = Phone::normalize((string) $value);
            if ($phone === null) {
                $fail(Phone::HINT);

                return;
            }
            if ($owner = app(ClientEditor::class)->phoneOwner($phone, $record?->id)) {
                $fail(ClientEditor::takenMessage($owner));
            }
        };
    }
}
