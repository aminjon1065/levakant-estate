<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    private function manages(User $user): bool
    {
        return $user->isDirector() || $user->isAdmin();
    }

    public function viewAny(User $user): bool
    {
        return $this->manages($user);
    }

    public function view(User $user, User $model): bool
    {
        return $this->update($user, $model);
    }

    public function create(User $user): bool
    {
        return $this->manages($user);
    }

    public function update(User $user, User $model): bool
    {
        // Администратор не трогает руководителей — иначе мог бы сменить пароль и войти под ним.
        return $this->manages($user) && ! ($user->isAdmin() && $model->isDirector());
    }

    public function delete(User $user, User $model): bool
    {
        return $this->update($user, $model) && ! $user->is($model) && ! $model->hasDeals();
    }

    /** Закрыть доступ вместо удаления: правила как при правке, себя — нельзя. */
    public function block(User $user, User $model): bool
    {
        return $this->update($user, $model) && ! $user->is($model);
    }

    public function unblock(User $user, User $model): bool
    {
        return $this->block($user, $model);
    }

    public function deleteAny(User $user): bool
    {
        return $this->manages($user);
    }
}
