<?php

namespace App\Filament\Resources\Users\Actions;

use App\Models\User;
use App\Services\UserBlocker;
use Filament\Actions\Action;

/** «Закрыть доступ» / «Открыть доступ» — одни и те же для таблицы и страницы правки. */
class UserAccessActions
{
    public static function block(): Action
    {
        return Action::make('block')
            ->label('Закрыть доступ')
            ->icon('heroicon-o-lock-closed')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Закрыть доступ сотруднику?')
            ->modalDescription('Он больше не сможет войти, а привязка Telegram будет снята. Его клиенты станут неназначенными — их возьмут другие менеджеры. Сделки и журнал сохранятся.')
            ->visible(fn (User $record): bool => ! $record->isBlocked() && (auth()->user()?->can('block', $record) ?? false))
            ->authorize('block')
            ->action(fn (User $record) => app(UserBlocker::class)->block($record));
    }

    public static function unblock(): Action
    {
        return Action::make('unblock')
            ->label('Открыть доступ')
            ->icon('heroicon-o-lock-open')
            ->requiresConfirmation()
            ->modalHeading('Открыть доступ сотруднику?')
            ->visible(fn (User $record): bool => $record->isBlocked() && (auth()->user()?->can('unblock', $record) ?? false))
            ->authorize('unblock')
            ->action(fn (User $record) => app(UserBlocker::class)->unblock($record));
    }
}
