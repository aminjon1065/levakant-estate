<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;
use App\Support\SalesAccess;

class LeadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDirector() || $user->isManager();
    }

    public function view(User $user, Lead $lead): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Lead $lead): bool
    {
        return SalesAccess::canWorkClient($user, $lead->client);
    }

    /** Взять в работу заявку неназначенного клиента; у обезличенного клиента брать нечего. */
    public function take(User $user, Lead $lead): bool
    {
        return $user->isManager() && $lead->client->manager_id === null && $lead->client->erased_at === null;
    }

    public function delete(User $user, Lead $lead): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
