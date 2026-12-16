<?php

namespace App\Services\Leads;

use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Enums\BookingStatus;
use App\Enums\DealStatus;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use App\Support\SalesAccess;
use Illuminate\Support\Facades\DB;

class LeadFunnel
{
    private const MANUAL = [LeadStatus::InProgress, LeadStatus::Showing, LeadStatus::Lost];

    public function take(Lead $lead, User $manager): void
    {
        if ($manager->role !== Role::Manager) {
            throw new ActionRefused('Брать заявки в работу могут только менеджеры.');
        }

        DB::transaction(function () use ($lead, $manager) {
            $client = Client::whereKey($lead->client_id)->lockForUpdate()->firstOrFail();
            $fresh = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();

            if ($client->erased_at !== null) {
                throw new ActionRefused('Данные клиента удалены.');
            }
            if ($client->manager_id !== null && $client->manager_id !== $manager->id) {
                throw new ActionRefused('Заявку уже ведёт '.($client->manager?->name ?? 'другой менеджер').'.');
            }

            $client->update(['manager_id' => $manager->id]);
            if ($fresh->status === LeadStatus::New) {
                $fresh->update(['status' => LeadStatus::InProgress]);
            }
            $lead->setRawAttributes($fresh->getAttributes(), true);
            $lead->unsetRelation('client');
        });
    }

    public function move(Lead $lead, LeadStatus $to, User $by, array $details = []): void
    {
        if (! in_array($to, self::MANUAL, true)) {
            throw new ActionRefused('Этот статус выставляется автоматически.');
        }
        $changes = ['status' => $to];
        if ($to === LeadStatus::Showing) {
            $changes['showing_at'] = $details['showing_at'] ?? throw new ActionRefused('Укажите дату и время показа.');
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

        DB::transaction(function () use ($lead, $to, $by, $changes) {
            $client = Client::whereKey($lead->client_id)->lockForUpdate()->firstOrFail();
            $fresh = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();

            if (! SalesAccess::canWorkClient($by, $client)) {
                throw new ActionRefused('Эта заявка вам недоступна.');
            }
            if ($fresh->status === LeadStatus::Deal) {
                throw new ActionRefused('Заявка по сделке закрыта.');
            }
            if ($fresh->status === LeadStatus::Booked && $to !== LeadStatus::Lost) {
                throw new ActionRefused('Заявку с бронью можно только отклонить.');
            }

            $fresh->update($changes);
            if ($to === LeadStatus::Showing) {
                $client->update(['next_contact_at' => $changes['showing_at']]);
            }
            $lead->setRawAttributes($fresh->getAttributes(), true);
            $lead->unsetRelation('client');
        });
    }

    /** Вызывается внутри транзакции брони: открытые заявки клиента становятся «Бронь». */
    public function onBooked(Client $client): void
    {
        $leads = Lead::where('client_id', $client->id)->lockForUpdate()->get();
        foreach ($leads as $lead) {
            if ($lead->status->isOpen()) {
                $lead->update(['status' => LeadStatus::Booked]);
            }
        }
    }

    /**
     * Вызывается внутри транзакции сделки, под блокировкой покупателей:
     * у каждого покупателя открытые заявки и заявки «Бронь» становятся «Сделка».
     */
    public function onDealActive(Deal $deal): void
    {
        $this->enterDeal($deal->buyers()->orderBy('clients.id')->pluck('clients.id')->all());
    }

    /**
     * Вызывается внутри транзакции расторжения, под блокировкой покупателей: у покупателя без другой
     * действующей сделки заявки «Сделка» возвращаются в «Бронь», если у него есть активная бронь, иначе в «В работе».
     */
    public function onDealTerminated(Deal $deal): void
    {
        $this->leaveDeal($deal, $deal->buyers()->orderBy('clients.id')->pluck('clients.id')->all());
    }

    /**
     * Покупателей действующей сделки поправили (под блокировкой всех прежних и новых покупателей):
     * у добавленных заявки идут в «Сделка», у убранных — обратно, как при расторжении.
     *
     * @param  list<int>  $added
     * @param  list<int>  $removed
     */
    public function onBuyersChanged(Deal $deal, array $added, array $removed): void
    {
        $this->enterDeal($added);
        $this->leaveDeal($deal, $removed);
    }

    /** @param list<int> $clientIds */
    private function enterDeal(array $clientIds): void
    {
        foreach ($clientIds as $clientId) {
            $leads = Lead::where('client_id', $clientId)->lockForUpdate()->get();
            foreach ($leads as $lead) {
                if ($lead->status->isOpen() || $lead->status === LeadStatus::Booked) {
                    $lead->update(['status' => LeadStatus::Deal]);
                }
            }
        }
    }

    /**
     * Обычные чтения сделок и броней — только после блокировки клиентов вызывающим:
     * брони и сделки клиента меняются только под его блокировкой.
     *
     * @param  list<int>  $clientIds
     */
    private function leaveDeal(Deal $deal, array $clientIds): void
    {
        foreach ($clientIds as $clientId) {
            $inOtherDeal = Deal::whereKeyNot($deal->id)
                ->where('status', DealStatus::Active->value)
                ->whereHas('buyers', fn ($query) => $query->where('clients.id', $clientId))
                ->exists();
            if ($inOtherDeal) {
                continue;
            }

            $booked = Booking::where('client_id', $clientId)->where('status', BookingStatus::Active->value)->exists();
            $leads = Lead::where('client_id', $clientId)->where('status', LeadStatus::Deal->value)->lockForUpdate()->get();
            foreach ($leads as $lead) {
                $lead->update(['status' => $booked ? LeadStatus::Booked : LeadStatus::InProgress]);
            }
        }
    }

    /** Вызывается внутри транзакции после закрытия брони; если других активных броней нет, заявки возвращаются в работу. */
    public function onBookingClosed(Client $client): void
    {
        $hasActive = Booking::where('client_id', $client->id)->where('status', BookingStatus::Active->value)->exists();
        if ($hasActive) {
            return;
        }

        $leads = Lead::where('client_id', $client->id)->where('status', LeadStatus::Booked->value)->lockForUpdate()->get();
        foreach ($leads as $lead) {
            $lead->update(['status' => LeadStatus::InProgress]);
        }
    }
}
