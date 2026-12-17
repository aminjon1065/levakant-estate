<?php

namespace App\Filament\Resources\Clients\Schemas;

use App\Enums\Role;
use App\Models\Client;
use App\Models\User;
use App\Support\Phone;
use App\Support\PhoneDisplay;
use Illuminate\Database\Eloquent\Builder;

/**
 * Выбор клиента для брони и сделки: менеджеру — свои и неназначенные, руководителю — все; обезличенных нет
 * (как SalesAccess::canWorkClient). Подписи выбранных тоже только из этого круга — по ним Filament и проверяет выбор.
 */
class ClientPicker
{
    public static function query(User $user): Builder
    {
        return Client::query()->whereNull('erased_at')->where(fn (Builder $query) => match ($user->role) {
            Role::Director => $query,
            Role::Manager => $query->whereNull('manager_id')->orWhere('manager_id', $user->id),
            default => $query->whereRaw('1 = 0'),
        });
    }

    /**
     * Поиск по имени или по телефону целиком (как в списке клиентов).
     *
     * @return array<int, string>
     */
    public static function search(User $user, string $search): array
    {
        $phone = Phone::normalize($search);

        return self::query($user)->with('phones')
            ->where(fn (Builder $query) => $query
                ->where('name', 'like', '%'.addcslashes(trim($search), '\\%_').'%')
                ->when($phone !== null, fn (Builder $query) => $query
                    ->orWhereHas('phones', fn (Builder $phones) => $phones->where('phone', $phone))))
            ->orderBy('name')->orderBy('id')->limit(20)->get()
            ->mapWithKeys(fn (Client $client) => [$client->id => self::label($user, $client)])
            ->all();
    }

    /**
     * Подписи выбранных клиентов. $keep — уже стоящие в сделке: их оставляем, даже если вести их пользователь не вправе.
     *
     * @param  array<int|string>  $ids
     * @param  array<int>  $keep
     * @return array<int, string>
     */
    public static function labels(User $user, array $ids, array $keep = []): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $kept = array_values(array_intersect($ids, array_map('intval', $keep)));

        return Client::query()->whereKey($ids)->with('phones')
            ->where(fn (Builder $query) => $query
                ->whereIn('id', self::query($user)->whereKey($ids)->select('id'))
                ->orWhereIn('id', $kept))
            ->get()
            ->sortBy(fn (Client $client) => array_search($client->id, $ids, true))
            ->mapWithKeys(fn (Client $client) => [$client->id => self::label($user, $client)])
            ->all();
    }

    /** «Фарход · +992 93 123 45 67»; чужой номер — со скрытой серединой. */
    public static function label(User $user, Client $client): string
    {
        $phone = $client->primaryPhone();

        return $phone === null ? $client->name : $client->name.' · '.PhoneDisplay::for($user, $client, $phone);
    }
}
