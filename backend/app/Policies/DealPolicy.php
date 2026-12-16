<?php

namespace App\Policies;

use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\User;
use App\Support\SalesAccess;

class DealPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDirector() || $user->isManager();
    }

    public function view(User $user, Deal $deal): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Deal $deal): bool
    {
        return SalesAccess::canEditDeal($user, $deal);
    }

    public function approve(User $user, Deal $deal): bool
    {
        return $user->isDirector() && $deal->status === DealStatus::Pending;
    }

    public function reject(User $user, Deal $deal): bool
    {
        return $this->approve($user, $deal);
    }

    public function terminate(User $user, Deal $deal): bool
    {
        return $user->isDirector() && $deal->status === DealStatus::Active;
    }

    public function manageLease(User $user, Deal $deal): bool
    {
        return $this->terminate($user, $deal) && $deal->kind === DealKind::Lease;
    }

    public function delete(User $user, Deal $deal): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
