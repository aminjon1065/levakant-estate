<?php

namespace App\Filament\Resources\Bookings\Actions;

use App\Enums\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Clients\Schemas\ClientPicker;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Project;
use App\Models\Unit;
use App\Services\Bookings\BookingService;
use App\Support\SalesAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * «Забронировать» и «Оформить продажу» на карточках помещения и клиента.
 * Сервис вызывается вне внешней транзакции: иначе его повтор при взаимной блокировке не сработает.
 */
class BookingActions
{
    /** На карточке свободного помещения: выбор клиента. */
    public static function bookUnit(): Action
    {
        return self::book()
            ->visible(fn (Unit $record): bool => $record->status === UnitStatus::Free)
            ->fillForm(fn (Unit $record): array => ['expires_at' => self::defaultExpiry($record->project)])
            ->schema([
                Select::make('client_id')->label('Клиент')->required()
                    ->searchable()
                    ->searchPrompt('Имя или телефон')
                    ->getSearchResultsUsing(fn (string $search): array => ClientPicker::search(auth()->user(), $search))
                    ->getOptionLabelUsing(fn ($value): ?string => ClientPicker::labels(auth()->user(), [$value])[(int) $value] ?? null),
                self::expiryField(),
            ])
            ->action(function (array $data, Unit $record, ViewRecord $livewire): void {
                self::run($livewire, $record, Client::findOrFail($data['client_id']), $data['expires_at']);
            });
    }

    /** На карточке клиента, которого пользователь вправе вести: выбор свободного помещения по коду. */
    public static function bookClient(): Action
    {
        return self::book()
            ->visible(fn (Client $record): bool => SalesAccess::canWorkClient(auth()->user(), $record))
            ->fillForm(fn (): array => ['expires_at' => self::defaultExpiry(Project::current())])
            ->schema([
                Select::make('unit_id')->label('Помещение')->required()
                    ->searchable()
                    ->searchPrompt('Код помещения, например 5-07')
                    ->getSearchResultsUsing(fn (string $search): array => self::freeUnits()
                        ->where('code', 'like', addcslashes(trim($search), '\\%_').'%')
                        ->orderBy('code')->limit(20)->pluck('code', 'id')->all())
                    ->getOptionLabelUsing(fn ($value): ?string => self::freeUnits()->whereKey($value)->value('code')),
                self::expiryField(),
            ])
            ->action(function (array $data, Client $record, ViewRecord $livewire): void {
                self::run($livewire, Unit::findOrFail($data['unit_id']), $record, $data['expires_at']);
            });
    }

    public static function sellUnit(): Action
    {
        return self::sell()
            ->visible(fn (Unit $record): bool => $record->status === UnitStatus::Free)
            ->url(fn (Unit $record): string => DealResource::getUrl('create', ['unit' => $record->id]));
    }

    public static function sellClient(): Action
    {
        return self::sell()
            ->visible(fn (Client $record): bool => SalesAccess::canWorkClient(auth()->user(), $record))
            ->url(fn (Client $record): string => DealResource::getUrl('create', ['client' => $record->id]));
    }

    private static function book(): Action
    {
        return Action::make('book')
            ->label('Забронировать')
            ->icon('heroicon-o-bookmark')
            ->color('warning')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('create', Booking::class))
            ->modalHeading('Забронировать')
            ->modalSubmitActionLabel('Забронировать');
    }

    private static function sell(): Action
    {
        return Action::make('sell')
            ->label('Оформить продажу')
            ->icon('heroicon-o-document-check')
            ->color('success')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('create', Deal::class));
    }

    private static function expiryField(): DateTimePicker
    {
        return DateTimePicker::make('expires_at')->label('Срок брони')->required()->seconds(false)
            ->helperText('По умолчанию — срок брони из настроек.');
    }

    private static function defaultExpiry(Project $project): string
    {
        return now()->addDays($project->booking_days)->format('Y-m-d H:i');
    }

    private static function freeUnits(): Builder
    {
        return Unit::query()->where('status', UnitStatus::Free->value);
    }

    /** Отказ сервиса — уведомление `danger` с его текстом; ничего не сохраняется. */
    private static function run(ViewRecord $livewire, Unit $unit, Client $client, string $expiresAt): void
    {
        try {
            app(BookingService::class)->create($unit, $client, auth()->user(), Carbon::parse($expiresAt));
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        $livewire->getRecord()->refresh();
        Notification::make()->success()->title('Помещение забронировано')->send();
    }
}
