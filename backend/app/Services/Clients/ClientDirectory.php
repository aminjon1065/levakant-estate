<?php

namespace App\Services\Clients;

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Models\Client;
use App\Models\ClientPhone;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ClientDirectory
{
    /**
     * $phone уже нормализован; $source и имя нужны только для нового клиента.
     * $lock — искать блокирующим чтением (видит последние записи, а не снимок транзакции).
     */
    public function findOrCreate(string $phone, string $name, ?LeadSource $source, bool $lock = false): Client
    {
        if ($found = $this->find($phone, $lock)) {
            return $found;
        }

        try {
            return DB::transaction(function () use ($phone, $name, $source) {
                $client = Client::create(['name' => $name, 'source' => $source]);
                $client->phones()->create(['phone' => $phone]);

                return $client;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->find($phone, true) ?? throw $e;
        }
    }

    /**
     * Клиент для новой заявки, заблокированный до конца транзакции (вызывать внутри DB::transaction).
     * Удаление по просьбе могло пройти между поиском по номеру и блокировкой: тогда телефонов у найденного
     * клиента уже нет, и номер заводит нового клиента. Повторный поиск — блокирующим чтением:
     * обычное чтение в REPEATABLE READ видит снимок, где телефон ещё есть.
     */
    public function findOrCreateLocked(string $phone, string $name, ?LeadSource $source): Client
    {
        $client = $this->findOrCreate($phone, $name, $source);
        $locked = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
        if ($locked->erased_at === null) {
            return $locked;
        }

        $client = $this->findOrCreate($phone, $name, $source, lock: true);

        return Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
    }

    public function assign(Client $client, ?User $manager, User $by): void
    {
        if ($by->role !== Role::Director) {
            throw new ActionRefused('Назначать менеджера может только руководитель.');
        }
        if ($manager !== null && $manager->role !== Role::Manager) {
            throw new ActionRefused('Клиента можно назначить только менеджеру.');
        }
        if ($manager?->isBlocked()) {
            throw new ActionRefused('У сотрудника закрыт доступ — выберите другого менеджера.');
        }

        DB::transaction(function () use ($client, $manager) {
            // Под блокировкой: удаление по просьбе могло пройти, пока открыта карточка.
            $locked = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($locked->erased_at !== null) {
                throw new ActionRefused('Данные клиента удалены.');
            }

            $locked->update(['manager_id' => $manager?->id]);
            $client->setRawAttributes($locked->getAttributes(), true);
            $client->unsetRelation('manager');
        });
    }

    /** После гонки читаем с блокировкой: обычное чтение в REPEATABLE READ не видит чужую запись. */
    private function find(string $phone, bool $lock = false): ?Client
    {
        $rows = ClientPhone::where('phone', $phone);
        $row = $lock ? $rows->sharedLock()->first() : $rows->first();
        if ($row === null) {
            return null;
        }
        $clients = Client::whereKey($row->client_id);

        return $lock ? $clients->sharedLock()->first() : $clients->first();
    }
}
