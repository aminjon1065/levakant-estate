<?php

namespace App\Filament\Resources\Clients\Tables;

use App\Enums\Role;
use App\Models\User;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/** Фильтр «Ответственный» для клиентов и заявок (у заявки — по её клиенту). */
class ManagerFilter
{
    public const NONE = 'none';

    public static function make(bool $viaClient = false): SelectFilter
    {
        return SelectFilter::make('manager')->label('Ответственный')
            ->options(fn (): array => self::options())
            ->query(function (Builder $query, array $data) use ($viaClient): Builder {
                $value = $data['value'] ?? null;
                if (blank($value)) {
                    return $query;
                }
                $scope = fn (Builder $clients) => $value === self::NONE
                    ? $clients->notErased()->whereNull('manager_id')
                    : $clients->where('manager_id', (int) $value);

                return $viaClient ? $query->whereHas('client', $scope) : $scope($query);
            });
    }

    /**
     * Менеджеры с доступом, затем с закрытым доступом (их клиентов ещё можно найти), затем «Без ответственного».
     *
     * @return array<int|string, string>
     */
    public static function options(): array
    {
        [$blocked, $active] = User::where('role', Role::Manager->value)->orderBy('name')->orderBy('id')->get()
            ->partition(fn (User $user): bool => $user->isBlocked());

        return $active->mapWithKeys(fn (User $user) => [$user->id => $user->name])->all()
            + $blocked->mapWithKeys(fn (User $user) => [$user->id => $user->name.' (доступ закрыт)'])->all()
            + [self::NONE => 'Без ответственного'];
    }
}
