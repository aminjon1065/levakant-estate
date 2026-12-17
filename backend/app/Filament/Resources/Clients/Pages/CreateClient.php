<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Exceptions\ActionRefused;
use App\Filament\Resources\Clients\ClientResource;
use App\Services\Clients\ClientEditor;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateClient extends CreateRecord
{
    protected static string $resource = ClientResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $data['phones'] = array_column($data['phones'] ?? [], 'phone');

        try {
            return app(ClientEditor::class)->create($data, auth()->user());
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }
    }
}
