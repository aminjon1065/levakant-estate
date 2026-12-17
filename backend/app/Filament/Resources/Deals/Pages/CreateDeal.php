<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Exceptions\ActionRefused;
use App\Filament\Resources\Clients\Schemas\ClientForm;
use App\Filament\Resources\Clients\Schemas\ClientPicker;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Deals\Schemas\DealForm;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Unit;
use App\Services\Deals\DealService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

/**
 * Оформление: из брони (?booking=), с карточки помещения (?unit=) или клиента (?client=).
 * Сохраняет DealService вне внешней транзакции — иначе его повтор при взаимной блокировке не сработает.
 */
class CreateDeal extends CreateRecord
{
    protected static string $resource = DealResource::class;

    protected static ?string $title = 'Оформить сделку';

    #[Url]
    public int|string|null $booking = null;

    #[Url]
    public int|string|null $unit = null;

    #[Url]
    public int|string|null $client = null;

    protected ?Booking $bookingModel = null;

    public function bookingRecord(): ?Booking
    {
        if (! is_numeric($this->booking)) {
            return null;
        }

        return $this->bookingModel ??= Booking::with(['unit', 'client'])->find((int) $this->booking);
    }

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');
        $this->form->fill($this->prefill());
        $this->callHook('afterFill');
    }

    /** Из брони — помещение, её клиент основным покупателем, его менеджер, сегодняшняя дата. */
    private function prefill(): array
    {
        $by = auth()->user();
        $booking = $this->bookingRecord();
        $unit = $booking?->unit ?? (is_numeric($this->unit) ? Unit::find((int) $this->unit) : null);
        $client = $booking?->client ?? (is_numeric($this->client) ? Client::find((int) $this->client) : null);
        // Чужого клиента в форму не подставляем: выбрать его пользователь всё равно не сможет.
        if ($client !== null && ClientPicker::labels($by, [$client->id]) === []) {
            $client = null;
        }
        $manager = $client?->manager_id ?? $booking?->created_by;

        return [
            'unit_id' => $unit?->id,
            'buyer_ids' => $client === null ? [] : [$client->id],
            'primary_buyer_id' => $client?->id,
            'manager_id' => $by->isManager()
                ? $by->id
                : (array_key_exists((int) $manager, ClientForm::managerOptions()) ? $manager : null),
            'deal_date' => today()->toDateString(),
            'kind' => DealForm::defaultKind($unit),
        ];
    }

    protected function handleRecordCreation(array $data): Model
    {
        $by = auth()->user();
        $booking = $this->bookingRecord();

        try {
            $unit = $booking?->unit ?? Unit::findOrFail($data['unit_id']);

            return app(DealService::class)->create(DealForm::input($data, $unit, $booking, $by), $by);
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        /** @var Deal $deal */
        $deal = $this->getRecord();

        return DealForm::savedNotification($deal);
    }
}
