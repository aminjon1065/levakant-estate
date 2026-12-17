<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Exceptions\ActionRefused;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Deal;
use App\Services\Deals\DealService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Carbon;

/**
 * Решения по сделке. Каждое действие закрыто политикой через authorize(): скрытое действие не вызвать и прямым
 * запросом Livewire. DealService вызывается вне внешней транзакции (иначе его повтор при взаимной блокировке не сработает).
 */
class ViewDeal extends ViewRecord
{
    protected static string $resource = DealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('approve')
                ->label('Одобрить')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->authorize('approve')
                ->requiresConfirmation()
                ->modalHeading('Одобрить сделку?')
                ->modalDescription('Сделка начнёт действовать, помещение станет «Продано» или «Сдано».')
                ->modalSubmitActionLabel('Одобрить')
                ->action(function (Deal $record) {
                    if ($this->attempt(fn () => app(DealService::class)->approve($record, auth()->user()))) {
                        Notification::make()->success()->title('Сделка одобрена')->send();
                    }
                }),
            Action::make('reject')
                ->label('Отклонить')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->authorize('reject')
                ->modalHeading('Отклонить сделку')
                ->modalDescription('Помещение вернётся к брони или станет «Свободно».')
                ->modalSubmitActionLabel('Отклонить')
                ->schema([
                    Textarea::make('reason')->label('Причина')->required()->rows(2)->maxLength(255),
                ])
                ->action(function (array $data, Deal $record) {
                    if ($this->attempt(fn () => app(DealService::class)->reject($record, $data['reason'], auth()->user()))) {
                        Notification::make()->success()->title('Сделка отклонена')->send();
                    }
                }),
            Action::make('extendLease')
                ->label('Продлить аренду')
                ->icon('heroicon-o-calendar')
                ->authorize('manageLease')
                ->modalHeading('Продлить аренду')
                ->fillForm(fn (Deal $record): array => ['lease_to' => $record->lease_to?->toDateString()])
                ->schema([
                    DatePicker::make('lease_to')->label('Новая дата «по»')->required(),
                ])
                ->action(function (array $data, Deal $record) {
                    if ($this->attempt(fn () => app(DealService::class)->extendLease($record, Carbon::parse($data['lease_to']), auth()->user()))) {
                        Notification::make()->success()->title('Аренда продлена')->send();
                    }
                }),
            Action::make('completeLease')
                ->label('Завершить аренду')
                ->icon('heroicon-o-flag')
                ->authorize('manageLease')
                ->requiresConfirmation()
                ->modalHeading('Завершить аренду?')
                ->modalDescription('Сделка станет «Завершена», лот — «Свободно».')
                ->modalSubmitActionLabel('Завершить')
                ->action(function (Deal $record) {
                    if ($this->attempt(fn () => app(DealService::class)->completeLease($record, auth()->user()))) {
                        Notification::make()->success()->title('Аренда завершена')->send();
                    }
                }),
            Action::make('terminate')
                ->label('Расторгнуть')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->authorize('terminate')
                ->modalHeading('Расторгнуть сделку')
                ->modalDescription('Помещение станет «Свободно». Задаток и возвраты в этапе 2 не учитываются — опишите их в причине.')
                ->modalSubmitActionLabel('Расторгнуть')
                ->schema([
                    Textarea::make('reason')->label('Причина')->required()->rows(2)->maxLength(255),
                ])
                ->action(function (array $data, Deal $record) {
                    if ($this->attempt(fn () => app(DealService::class)->terminate($record, $data['reason'], auth()->user()))) {
                        Notification::make()->success()->title('Сделка расторгнута')->send();
                    }
                }),
        ];
    }

    /** Отказ по правилу продаж — уведомление `danger` с его текстом; ничего не сохраняется. */
    private function attempt(Closure $work): bool
    {
        try {
            $work();
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return false;
        }
        $this->record->refresh();

        return true;
    }
}
