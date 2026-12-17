<?php

namespace App\Filament\Resources\Units\Pages;

use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\UnitStatus;
use App\Filament\Resources\Bookings\Actions\BookingActions;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Booking;
use App\Models\Deal;
use App\Models\Unit;
use App\Services\Units\StatusChanger;
use App\Support\Money;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use InvalidArgumentException;

class ViewUnit extends ViewRecord
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BookingActions::bookUnit(),
            BookingActions::sellUnit(),
            EditAction::make(),
            $this->statusAction('takeOffSale', 'Снять с продажи', UnitStatus::Free, UnitStatus::Unavailable, 'warning'),
            $this->statusAction('returnToSale', 'Вернуть в продажу', UnitStatus::Unavailable, UnitStatus::Free, 'success'),
            DeleteAction::make()->label('Удалить лот'),
        ];
    }

    /** Карточка помещения из этапа 1 и сразу за разделом «Помещение» — его активная бронь и живая сделка. */
    public function infolist(Schema $schema): Schema
    {
        $components = parent::infolist($schema)->getComponents(withHidden: true);
        array_splice($components, 1, 0, [$this->saleSection()]);

        return $schema->components($components);
    }

    private function saleSection(): Section
    {
        return Section::make('Бронь / сделка')->columns(2)->schema([
            TextEntry::make('active_booking')->label('Активная бронь')->placeholder('Нет')
                ->state(function (Unit $record): ?string {
                    $booking = $this->activeBooking($record);

                    return $booking === null ? null : implode(' · ', array_filter([
                        $booking->client->name,
                        'до '.$booking->expires_at->format('d.m.Y H:i'),
                        $booking->deposit_amount === null ? null : 'задаток '.Money::format($booking->deposit_amount).' сом.',
                    ]));
                })
                ->url(fn (Unit $record): ?string => ($booking = $this->activeBooking($record)) === null
                    ? null
                    : BookingResource::getUrl('view', ['record' => $booking])),
            TextEntry::make('live_deal')->label('Сделка')->placeholder('Нет')
                ->state(function (Unit $record): ?string {
                    $deal = $this->liveDeal($record);

                    return $deal === null ? null : implode(' · ', array_filter([
                        "№{$deal->id}",
                        $deal->status->label(),
                        $deal->primaryBuyer()?->name,
                        $deal->kind === DealKind::Lease
                            ? Money::format($deal->lease_rate).' сом. в месяц'
                            : Money::format($deal->final_price).' сом.',
                    ]));
                })
                ->url(fn (Unit $record): ?string => ($deal = $this->liveDeal($record)) === null
                    ? null
                    : DealResource::getUrl('view', ['record' => $deal])),
        ]);
    }

    private function activeBooking(Unit $unit): ?Booking
    {
        return $unit->bookings()->where('status', BookingStatus::Active->value)->with('client')->first();
    }

    /** На согласовании или действующая — у помещения она одна. */
    private function liveDeal(Unit $unit): ?Deal
    {
        return $unit->deals()->whereIn('status', [DealStatus::Pending->value, DealStatus::Active->value])
            ->with('buyers')->latest('id')->first();
    }

    private function statusAction(string $name, string $label, UnitStatus $visibleFrom, UnitStatus $to, string $color): Action
    {
        return Action::make($name)
            ->label($label)
            ->color($color)
            ->authorize('changeStatus')
            ->visible(fn (Unit $record): bool => $record->status === $visibleFrom)
            ->modalHeading($label)
            ->schema([
                Textarea::make('reason')->label('Причина')->required()->maxLength(500),
            ])
            ->action(function (array $data, Unit $record) use ($to, $label): void {
                try {
                    app(StatusChanger::class)->change($record, $to, auth()->user(), $data['reason']);
                } catch (DomainException|InvalidArgumentException $e) {
                    Notification::make()->danger()->title($label.': не удалось')->body($e->getMessage())->send();

                    return;
                }
                $this->record->refresh();
                Notification::make()->success()->title('Статус изменён')->send();
            });
    }
}
