<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Enums\DealStatus;
use App\Enums\DepositMethod;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Booking;
use App\Models\Deal;
use App\Services\Bookings\BookingService;
use App\Support\SalesAccess;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Carbon;

/** Решения по брони — через BookingService вне внешней транзакции (иначе его повтор при взаимной блокировке не сработает). */
class ViewBooking extends ViewRecord
{
    protected static string $resource = BookingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sell')
                ->label('Оформить продажу')
                ->icon('heroicon-o-document-check')
                ->color('success')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('create', Deal::class))
                ->visible(fn (Booking $record): bool => $record->isActive()
                    && SalesAccess::canWorkClient(auth()->user(), $record->client)
                    && ! $record->deals()->where('status', DealStatus::Pending->value)->exists())
                ->url(fn (Booking $record): string => DealResource::getUrl('create', ['booking' => $record->id])),
            Action::make('extend')
                ->label('Продлить')
                ->icon('heroicon-o-clock')
                ->authorize('extend')
                ->modalHeading('Продлить бронь')
                ->fillForm(fn (Booking $record): array => ['expires_at' => $record->expires_at->format('Y-m-d H:i')])
                ->schema([
                    DateTimePicker::make('expires_at')->label('Новый срок')->required()->seconds(false),
                    Textarea::make('reason')->label('Причина')->required()->rows(2)->maxLength(255),
                ])
                ->action(function (array $data, Booking $record) {
                    if ($this->attempt(fn () => app(BookingService::class)
                        ->extend($record, Carbon::parse($data['expires_at']), $data['reason'], auth()->user()))) {
                        Notification::make()->success()->title('Бронь продлена')->send();
                    }
                }),
            Action::make('deposit')
                ->label('Задаток')
                ->icon('heroicon-o-banknotes')
                ->authorize('deposit')
                ->modalHeading('Задаток по брони')
                ->fillForm(fn (Booking $record): array => [
                    'deposit_amount' => $record->deposit_amount,
                    'deposit_date' => ($record->deposit_date ?? today())->toDateString(),
                    'deposit_method' => $record->deposit_method?->value,
                ])
                ->schema([
                    TextInput::make('deposit_amount')->label('Сумма, сом.')->required()->integer()->minValue(1),
                    DatePicker::make('deposit_date')->label('Дата')->required(),
                    Select::make('deposit_method')->label('Способ')->required()
                        ->options(collect(DepositMethod::cases())->mapWithKeys(fn (DepositMethod $m) => [$m->value => $m->label()])->all()),
                ])
                ->action(function (array $data, Booking $record) {
                    if ($this->attempt(fn () => app(BookingService::class)->recordDeposit($record, (int) $data['deposit_amount'],
                        Carbon::parse($data['deposit_date']), DepositMethod::from($data['deposit_method']), auth()->user()))) {
                        Notification::make()->success()->title('Задаток записан')->send();
                    }
                }),
            Action::make('cancel')
                ->label('Снять')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->authorize('cancel')
                ->modalHeading('Снять бронь')
                ->modalDescription('Помещение снова станет «Свободно».')
                ->modalSubmitActionLabel('Снять')
                ->schema([
                    Textarea::make('reason')->label('Причина')->required()->rows(2)->maxLength(255),
                ])
                ->action(function (array $data, Booking $record) {
                    if ($this->attempt(fn () => app(BookingService::class)->cancel($record, $data['reason'], auth()->user()))) {
                        Notification::make()->success()->title('Бронь снята')->send();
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
