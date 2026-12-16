<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Actions\UserAccessActions;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return $this->getRecord()->isBlocked() ? 'Доступ закрыт' : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            UserAccessActions::block(),
            UserAccessActions::unblock(),
            // Удалить нельзя — вместо кнопки подсказка.
            Action::make('hasDeals')
                ->label('У сотрудника есть сделки — закройте доступ вместо удаления')
                ->color('gray')
                ->disabled()
                ->visible(fn (User $record): bool => $record->hasDeals() && ! auth()->user()?->is($record) && (auth()->user()?->can('update', $record) ?? false)),
            DeleteAction::make(),
        ];
    }
}
