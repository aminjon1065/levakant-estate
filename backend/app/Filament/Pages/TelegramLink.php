<?php

namespace App\Filament\Pages;

use App\Services\Telegram\TelegramLinker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class TelegramLink extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?string $navigationLabel = 'Telegram';

    protected static ?string $title = 'Telegram';

    protected static ?string $slug = 'telegram';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.telegram-link';

    public ?string $link = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isDirector() || $user?->isManager());
    }

    public function botConfigured(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.bot_username'));
    }

    public function isLinked(): bool
    {
        return filled(auth()->user()?->telegram_chat_id);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('link')->label('Привязать')
                ->visible(fn () => $this->botConfigured())
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    $this->link = app(TelegramLinker::class)->start(auth()->user());
                }),
            Action::make('unlink')->label('Отвязать')->color('danger')->requiresConfirmation()
                ->visible(fn () => $this->isLinked())
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    app(TelegramLinker::class)->unlink(auth()->user());
                    $this->link = null;
                }),
        ];
    }
}
