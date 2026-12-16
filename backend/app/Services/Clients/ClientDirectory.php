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
    /** $phone уже нормализован; $source и имя нужны только для нового клиента. */
    public function findOrCreate(string $phone, string $name, ?LeadSource $source): Client
    {
        if ($found = $this->find($phone)) {
            return $found;
        }

        try {
            return DB::transaction(function () use ($phone, $name, $source) {
                $client = Client::create(['name' => $name, 'source' => $source]);
                $client->phones()->create(['phone' => $phone]);

                return $client;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->find($phone) ?? throw $e;
        }
    }

    public function assign(Client $client, ?User $manager, User $by): void
    {
        if ($by->role !== Role::Director) {
            throw new ActionRefused('Назначать менеджера может только руководитель.');
        }
        if ($manager !== null && $manager->role !== Role::Manager) {
            throw new ActionRefused('Клиента можно назначить только менеджеру.');
        }

        $client->update(['manager_id' => $manager?->id]);
    }

    private function find(string $phone): ?Client
    {
        $row = ClientPhone::where('phone', $phone)->first();

        return $row?->client;
    }
}
