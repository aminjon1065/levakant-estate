<?php

namespace App\Policies;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    /** Администратор ведёт только пользователей — «без продаж». */
    public function viewAny(User $user): bool
    {
        return $user->isDirector() || $user->isManager();
    }

    public function view(User $user, Unit $unit): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->isDirector();
    }

    public function update(User $user, Unit $unit): bool
    {
        return $user->isDirector();
    }

    public function changeStatus(User $user, Unit $unit): bool
    {
        return $user->isDirector();
    }

    /**
     * Квартиры не удаляются. Лот — только руководителем, пока он свободен или снят с продажи
     * и у него нет истории: ни броней, ни сделок.
     */
    public function delete(User $user, Unit $unit): bool
    {
        return $user->isDirector()
            && $unit->type === UnitType::Commercial
            && in_array($unit->status, [UnitStatus::Free, UnitStatus::Unavailable], true)
            && ! $unit->bookings()->exists()
            && ! $unit->deals()->exists();
    }

    /** Массового удаления нет: оно обходит проверку по каждой записи. */
    public function deleteAny(User $user): bool
    {
        return false;
    }
}
