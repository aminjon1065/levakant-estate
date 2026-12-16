<?php

namespace App\Filament\Resources\Clients\Schemas;

use App\Filament\Resources\Activities\ActivityPresenter;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use App\Support\PhoneDisplay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Activity;

class ClientTimeline
{
    /**
     * Лента событий карточки: журнал клиента, его заявок, броней и сделок, новые сверху.
     * Телефоны в ней показываются так же, как в карточке: чужому менеджеру — со скрытой серединой.
     * Возвращает только строки (значения экранируются в шаблоне).
     *
     * @return list<array{when: string, who: string, title: string, lines: list<string>, reason: ?string}>
     */
    public static function entries(Client $client, User $viewer): array
    {
        $subjects = [
            [$client->getMorphClass(), [$client->id]],
            [(new Lead)->getMorphClass(), $client->leads()->pluck('id')->all()],
            [(new Booking)->getMorphClass(), $client->bookings()->pluck('id')->all()],
            [(new Deal)->getMorphClass(), $client->deals()->pluck('deals.id')->all()],
        ];

        $activities = Activity::query()
            ->where(function (Builder $query) use ($subjects) {
                foreach ($subjects as [$type, $ids]) {
                    if ($ids !== []) {
                        $query->orWhere(fn (Builder $q) => $q->where('subject_type', $type)->whereIn('subject_id', $ids));
                    }
                }
            })
            ->with([
                'causer',
                'subject' => fn (MorphTo $morph) => $morph->morphWith([Booking::class => ['unit'], Deal::class => ['unit']]),
            ])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get();

        $phone = fn (string $number): string => PhoneDisplay::for($viewer, $client, $number);

        $entries = [];
        foreach ($activities as $activity) {
            $lines = ActivityPresenter::changes($activity, $phone);
            if ($lines === []) {
                continue;
            }
            $entries[] = [
                'when' => $activity->created_at->timezone('Asia/Dushanbe')->format('d.m.Y H:i'),
                'who' => $activity->causer?->name ?? 'Система',
                'title' => ActivityPresenter::object($activity),
                'lines' => $lines,
                'reason' => ActivityPresenter::reason($activity),
            ];
        }

        return $entries;
    }
}
