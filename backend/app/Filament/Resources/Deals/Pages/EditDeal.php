<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Enums\DealStatus;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Deals\Schemas\DealForm;
use App\Models\Client;
use App\Models\Deal;
use App\Services\Deals\DealService;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Правка — та же форма, помещение закрыто; доступ по политике update. Сохраняет DealService вне внешней транзакции. */
class EditDeal extends EditRecord
{
    protected static string $resource = DealResource::class;

    protected bool $wasActive = false;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Deal $deal */
        $deal = $this->getRecord();
        $buyers = $deal->buyers->sortBy('id');

        return array_merge($data, [
            'buyer_ids' => $buyers->pluck('id')->values()->all(),
            'primary_buyer_id' => $buyers->first(fn (Client $client) => (bool) $client->pivot->is_primary)?->id,
            // Цену по прайсу правят только у введённой вручную.
            'list_price' => $deal->manual_list_price ? $deal->list_price : null,
            'deal_date' => $deal->deal_date->toDateString(),
            'lease_from' => $deal->lease_from?->toDateString(),
            'lease_to' => $deal->lease_to?->toDateString(),
        ]);
    }

    /** @param Deal $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $by = auth()->user();
        $this->wasActive = $record->status === DealStatus::Active;

        try {
            app(DealService::class)->update($record, DealForm::input($data, $record->unit, $record->booking, $by, $record), $by);
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }

        return $record;
    }

    protected function getSavedNotification(): ?Notification
    {
        /** @var Deal $deal */
        $deal = $this->getRecord();

        return $this->wasActive
            ? Notification::make()->success()->title('Сделка сохранена')
            : DealForm::savedNotification($deal);
    }
}
