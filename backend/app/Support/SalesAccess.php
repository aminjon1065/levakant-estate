<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Client;
use App\Models\User;

class SalesAccess
{
    public static function canWorkClient(User $user, Client $client): bool
    {
        if ($client->erased_at !== null) {
            return false;
        }

        return match ($user->role) {
            Role::Director => true,
            Role::Manager => $client->manager_id === null || $client->manager_id === $user->id,
            default => false,
        };
    }
}
