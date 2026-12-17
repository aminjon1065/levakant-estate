<?php

namespace App\Services\Clients;

use App\Exceptions\ActionRefused;
use App\Models\Client;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Удаление данных по просьбе клиента (закон РТ): клиент обезличивается, а не удаляется —
 * его заявки остаются в воронке. Записи журнала заявок имени, телефона и комментария не содержат,
 * поэтому стираются только записи с объектом «этот клиент».
 */
class ClientEraser
{
    public const NAME = 'Удалён по просьбе';

    public function erase(Client $client, User $by): void
    {
        DB::transaction(function () use ($client, $by) {
            $locked = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();

            // Условия политики erase — по заблокированной строке: бронь или сделка могли появиться после открытия карточки.
            if (! $by->isDirector()) {
                throw new ActionRefused('Удалять данные клиента может только руководитель.');
            }
            if ($locked->erased_at !== null) {
                throw new ActionRefused('Данные клиента уже удалены.');
            }
            if ($locked->bookings()->exists()) {
                throw new ActionRefused('У клиента есть брони — его данные удалить нельзя.');
            }
            if ($locked->deals()->exists()) {
                throw new ActionRefused('У клиента есть сделки — его данные удалить нельзя.');
            }

            $locked->phones()->delete();
            // Причина отказа остаётся для воронки, а пояснение к ней пишет менеджер — в нём бывают имя и телефоны.
            Lead::where('client_id', $locked->id)
                ->update(['name' => null, 'phone' => null, 'comment' => null, 'ym_uid' => null, 'ga_cid' => null, 'lost_note' => null]);
            $this->scrubLostNotes(Lead::where('client_id', $locked->id)->pluck('id')->all());
            $locked->update([
                'name' => self::NAME,
                'notes' => null,
                'next_contact_at' => null,
                'contact_reminded_at' => null,
                'manager_id' => null,
                'erased_at' => now(),
            ]);

            // Вместе с прежними записями уходит и запись о только что сделанном обезличивании (в ней старые имя и заметки).
            Activity::query()
                ->where('subject_type', $locked->getMorphClass())
                ->where('subject_id', $locked->id)
                ->delete();
            activity()->performedOn($locked)->causedBy($by)->event('client_erased')->log('Данные клиента удалены по просьбе');

            $client->setRawAttributes($locked->getAttributes(), true);
            $client->unsetRelation('phones');
        });
    }

    /**
     * Из журнала заявок клиента убирается только пояснение к отказу; остальные поля
     * (тип, статус, причина, показ) нужны воронке и персональных данных не содержат.
     *
     * @param  list<int>  $leadIds
     */
    private function scrubLostNotes(array $leadIds): void
    {
        if ($leadIds === []) {
            return;
        }

        $activities = Activity::query()
            ->where('subject_type', (new Lead)->getMorphClass())
            ->whereIn('subject_id', $leadIds)
            ->get();
        foreach ($activities as $activity) {
            $properties = $activity->properties->toArray();
            $found = false;
            foreach (['attributes', 'old'] as $key) {
                if (is_array($properties[$key] ?? null) && array_key_exists('lost_note', $properties[$key])) {
                    unset($properties[$key]['lost_note']);
                    $found = true;
                }
            }
            if ($found) {
                $activity->properties = collect($properties);
                $activity->save();
            }
        }
    }
}
