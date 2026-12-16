<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Enums\LeadSource;
use App\Enums\LeadType;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Leads\LeadResource;
use App\Services\Leads\LeadIntake;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLead extends CreateRecord
{
    protected static string $resource = LeadResource::class;

    protected static ?string $title = 'Новая заявка';

    protected function handleRecordCreation(array $data): Model
    {
        $by = auth()->user();

        try {
            return app(LeadIntake::class)->manual([
                'name' => $data['name'] ?? null,
                'phone' => $data['phone'],
                'type' => LeadType::from($data['type']),
                'source' => LeadSource::from($data['source']),
                'comment' => filled($data['comment'] ?? null) ? $data['comment'] : null,
                'unit_id' => $data['unit_id'] ?? null,
                'wa_click_id' => $data['wa_click_id'] ?? null,
                // Ответственного выбирает только руководитель; клиент менеджера становится его клиентом сам.
                'manager_id' => $by->isDirector() && filled($data['manager_id'] ?? null) ? (int) $data['manager_id'] : null,
            ], $by);
        } catch (ActionRefused $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Заявка заведена';
    }
}
