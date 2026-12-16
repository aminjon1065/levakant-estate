<?php

namespace App\Services\Clients;

use App\Exceptions\ActionRefused;
use App\Models\Client;
use App\Models\ClientPhone;
use App\Models\User;
use App\Support\Phone;
use App\Support\SalesAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Правка карточки клиента в админке. Решения — по строке клиента под блокировкой:
 * так правка не проходит мимо передачи другому менеджеру или удаления по просьбе.
 * Телефоны хранятся в порядке формы: первый (с меньшим id) — основной.
 */
class ClientEditor
{
    /**
     * Телефоны в $data — как их ввёл человек, по порядку.
     *
     * @param  array{name: string, phones: list<string>, notes?: ?string, next_contact_at?: mixed, manager_id?: int|string|null}  $data
     */
    public function create(array $data, User $by): Client
    {
        if (! $by->isDirector() && ! $by->isManager()) {
            throw new ActionRefused('Заводить клиентов могут руководитель и менеджеры.');
        }
        $name = $this->name($data['name'] ?? '');
        $phones = $this->phones($data['phones'] ?? []);
        // Клиент, которого завёл менеджер, — его клиент; руководитель выбирает ответственного сам.
        $managerId = $by->isManager() ? $by->id : $this->managerId($data['manager_id'] ?? null, null);

        return DB::transaction(function () use ($data, $by, $name, $phones, $managerId) {
            $client = Client::create([
                'name' => $name,
                'notes' => $this->notes($data['notes'] ?? null),
                'next_contact_at' => $data['next_contact_at'] ?? null,
                'manager_id' => $managerId,
            ]);
            $this->syncPhones($client, $phones, $by);

            return $client;
        });
    }

    /** @param  array{name: string, phones: list<string>, notes?: ?string, next_contact_at?: mixed, manager_id?: int|string|null}  $data */
    public function update(Client $client, array $data, User $by): void
    {
        $name = $this->name($data['name'] ?? '');
        $phones = $this->phones($data['phones'] ?? []);

        DB::transaction(function () use ($client, $data, $by, $name, $phones) {
            $locked = $this->lockWorkable($client, $by);

            $changes = [
                'name' => $name,
                'notes' => $this->notes($data['notes'] ?? null),
                'next_contact_at' => $data['next_contact_at'] ?? null,
            ];
            // Ответственного меняет только руководитель.
            if ($by->isDirector() && array_key_exists('manager_id', $data)) {
                $changes['manager_id'] = $this->managerId($data['manager_id'], $locked->manager_id);
            }
            $locked->update($changes);
            $this->syncPhones($locked, $phones, $by);

            $this->refresh($client, $locked);
        });
    }

    /** Заметка — событие журнала клиента; при удалении по просьбе она стирается вместе с ним. */
    public function note(Client $client, string $text, User $by): void
    {
        $text = trim($text);
        if ($text === '') {
            throw new ActionRefused('Напишите текст заметки.');
        }

        DB::transaction(function () use ($client, $text, $by) {
            $locked = $this->lockWorkable($client, $by);
            activity()->performedOn($locked)->causedBy($by)->event('note')
                ->withProperties(['text' => $text])->log('заметка');
        });
    }

    public function scheduleContact(Client $client, ?CarbonInterface $at, User $by): void
    {
        DB::transaction(function () use ($client, $at, $by) {
            $locked = $this->lockWorkable($client, $by);
            $locked->update(['next_contact_at' => $at]);
            $this->refresh($client, $locked);
        });
    }

    /** Клиент, у которого уже есть этот (нормализованный) телефон, кроме $exceptId. */
    public function phoneOwner(string $phone, ?int $exceptId = null): ?Client
    {
        return ClientPhone::query()
            ->where('phone', $phone)
            ->when($exceptId !== null, fn ($query) => $query->where('client_id', '!=', $exceptId))
            ->first()?->client;
    }

    public static function takenMessage(Client $owner): string
    {
        return 'Этот телефон уже есть у клиента '.$owner->name;
    }

    /** @param  list<string>  $phones */
    private function syncPhones(Client $client, array $phones, User $by): void
    {
        $current = $client->phones()->orderBy('id')->pluck('phone')->all();
        if ($current === $phones) {
            return;
        }
        foreach ($phones as $phone) {
            if ($owner = $this->phoneOwner($phone, $client->id)) {
                throw new ActionRefused(self::takenMessage($owner));
            }
        }

        // Порядок хранения задаёт основной номер, поэтому список переписывается целиком.
        $client->phones()->delete();
        try {
            foreach ($phones as $phone) {
                $client->phones()->create(['phone' => $phone]);
            }
        } catch (UniqueConstraintViolationException) {
            throw new ActionRefused('Этот телефон только что появился у другого клиента.');
        }

        activity()->performedOn($client)->causedBy($by)->event('phones_changed')
            ->withProperties(['from' => $current, 'to' => $phones])->log('телефоны изменены');
    }

    private function lockWorkable(Client $client, User $by): Client
    {
        $locked = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
        if ($locked->erased_at !== null) {
            throw new ActionRefused('Данные клиента удалены.');
        }
        if (! SalesAccess::canWorkClient($by, $locked)) {
            throw new ActionRefused('Клиент закреплён за другим менеджером.');
        }

        return $locked;
    }

    /** Нового ответственного — только из менеджеров с открытым доступом; прежнего можно оставить. */
    private function managerId(int|string|null $id, ?int $current): ?int
    {
        if ($id === null || $id === '') {
            return null;
        }
        $id = (int) $id;
        if ($id === $current) {
            return $id;
        }
        $manager = User::find($id);
        if ($manager === null || ! $manager->isManager()) {
            throw new ActionRefused('Клиента можно назначить только менеджеру.');
        }
        if ($manager->isBlocked()) {
            throw new ActionRefused('У сотрудника закрыт доступ — выберите другого менеджера.');
        }

        return $id;
    }

    private function name(string $name): string
    {
        $name = trim($name);

        return $name !== '' ? $name : throw new ActionRefused('Укажите имя клиента.');
    }

    private function notes(?string $notes): ?string
    {
        $notes = trim((string) $notes);

        return $notes === '' ? null : $notes;
    }

    /**
     * @param  list<?string>  $raw
     * @return list<string>
     */
    private function phones(array $raw): array
    {
        $phones = [];
        foreach ($raw as $value) {
            $phone = Phone::normalize((string) $value) ?? throw new ActionRefused('Укажите корректный номер телефона.');
            if (in_array($phone, $phones, true)) {
                throw new ActionRefused('Номер '.Phone::format($phone).' указан дважды.');
            }
            $phones[] = $phone;
        }

        return $phones !== [] ? $phones : throw new ActionRefused('Укажите хотя бы один телефон.');
    }

    private function refresh(Client $client, Client $locked): void
    {
        $client->setRawAttributes($locked->getAttributes(), true);
        $client->unsetRelation('phones');
        $client->unsetRelation('manager');
    }
}
