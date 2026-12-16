<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Exceptions\ActionRefused;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Client;
use App\Services\Clients\ClientEditor;
use App\Support\Phone;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditClient extends EditRecord
{
    protected static string $resource = ClientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Client $client */
        $client = $this->getRecord();
        $data['phones'] = $client->phones()->orderBy('id')->pluck('phone')
            ->map(fn (string $phone) => ['phone' => Phone::format($phone)])
            ->all();

        return $data;
    }

    /** @param Client $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $data['phones'] = array_column($data['phones'] ?? [], 'phone');

        try {
            app(ClientEditor::class)->update($record, $data, auth()->user());
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }

        return $record;
    }
}
