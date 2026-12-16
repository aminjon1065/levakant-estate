<?php

namespace App\Services\Leads;

use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Models\Lead;
use App\Models\User;
use App\Support\SalesAccess;
use Illuminate\Support\Facades\DB;

class LeadFunnel
{
    private const MANUAL = [LeadStatus::InProgress, LeadStatus::Showing, LeadStatus::Lost];

    public function take(Lead $lead, User $manager): void
    {
        $client = $lead->client;

        if ($manager->role !== Role::Manager) {
            throw new ActionRefused('Брать заявки в работу могут только менеджеры.');
        }
        if ($client->erased_at !== null) {
            throw new ActionRefused('Данные клиента удалены.');
        }
        if ($client->manager_id !== null && $client->manager_id !== $manager->id) {
            throw new ActionRefused('Заявку уже ведёт '.($client->manager?->name ?? 'другой менеджер').'.');
        }

        DB::transaction(function () use ($lead, $client, $manager) {
            $client->update(['manager_id' => $manager->id]);
            if ($lead->status === LeadStatus::New) {
                $lead->update(['status' => LeadStatus::InProgress]);
            }
        });
    }

    public function move(Lead $lead, LeadStatus $to, User $by, array $details = []): void
    {
        if (! SalesAccess::canWorkClient($by, $lead->client)) {
            throw new ActionRefused('Эта заявка вам недоступна.');
        }
        if (! in_array($to, self::MANUAL, true)) {
            throw new ActionRefused('Этот статус выставляется автоматически.');
        }
        if ($lead->status === LeadStatus::Deal) {
            throw new ActionRefused('Заявка по сделке закрыта.');
        }
        if ($lead->status === LeadStatus::Booked && $to !== LeadStatus::Lost) {
            throw new ActionRefused('Заявку с бронью можно только отклонить.');
        }

        $changes = ['status' => $to];
        if ($to === LeadStatus::Showing) {
            $at = $details['showing_at'] ?? throw new ActionRefused('Укажите дату и время показа.');
            $changes['showing_at'] = $at;
        }
        if ($to === LeadStatus::Lost) {
            $reason = $details['lost_reason'] ?? throw new ActionRefused('Укажите причину отказа.');
            $reason = $reason instanceof LostReason ? $reason : LostReason::from($reason);
            $note = trim((string) ($details['lost_note'] ?? ''));
            if ($reason === LostReason::Other && $note === '') {
                throw new ActionRefused('Опишите причину отказа.');
            }
            $changes['lost_reason'] = $reason;
            $changes['lost_note'] = $note === '' ? null : $note;
        }

        DB::transaction(function () use ($lead, $to, $changes) {
            $lead->update($changes);
            if ($to === LeadStatus::Showing) {
                $lead->client->update(['next_contact_at' => $changes['showing_at']]);
            }
        });
    }
}
