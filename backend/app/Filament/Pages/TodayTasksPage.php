<?php

namespace App\Filament\Pages;

use App\Services\Tasks\TodayTasks;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class TodayTasksPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Продажи';

    protected static ?string $navigationLabel = 'Задачи на сегодня';

    protected static ?string $title = 'Задачи на сегодня';

    protected static ?string $slug = 'tasks';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.today-tasks';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isDirector() || $user?->isManager());
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $count = $user ? app(TodayTasks::class)->count($user) : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        $user = auth()->user();

        return $user && app(TodayTasks::class)->hasOverdueContact($user) ? 'danger' : 'warning';
    }

    protected function getViewData(): array
    {
        return ['tasks' => app(TodayTasks::class)->for(auth()->user()), 'viewer' => auth()->user()];
    }
}
