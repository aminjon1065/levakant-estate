<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use App\Support\SalesAccess;

class ClientPolicy
{
    /** Администратор ведёт только пользователей — «без продаж». */
    public function viewAny(User $user): bool
    {
        return $user->isDirector() || $user->isManager();
    }

    public function view(User $user, Client $client): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Client $client): bool
    {
        return SalesAccess::canWorkClient($user, $client);
    }

    public function transfer(User $user, Client $client): bool
    {
        return $user->isDirector();
    }

    /** Стирание по просьбе клиента — только пока за ним нет истории. */
    public function erase(User $user, Client $client): bool
    {
        return $user->isDirector()
            && $client->erased_at === null
            && ! $client->bookings()->exists()
            && ! $client->deals()->exists();
    }

    public function delete(User $user, Client $client): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
