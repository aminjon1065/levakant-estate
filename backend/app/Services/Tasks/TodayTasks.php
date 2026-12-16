<?php

namespace App\Services\Tasks;

use App\Enums\BookingStatus;
use App\Enums\DealStatus;
use App\Enums\LeadStatus;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Что нужно сделать сегодня: менеджеру — своё, руководителю — ещё и решения. */
class TodayTasks
{
    /** @return array{contacts: Collection, unassigned: Collection, ending: Collection, pendingDeals: Collection, toDecide: Collection, endedLeases: Collection} */
    public function for(User $user): array
    {
        $director = $user->isDirector();

        return [
            'contacts' => $this->contacts($user)->orderBy('next_contact_at')->get(),
            'unassigned' => $this->unassigned()->oldest()->with('client')->get(),
            'ending' => $this->ending($user)->orderBy('expires_at')->with(['client', 'unit'])->get(),
            'pendingDeals' => $director ? $this->pendingDeals()->oldest()->with(['unit', 'buyers'])->get() : collect(),
            'toDecide' => $director ? Booking::whereNeedsDecision()->orderBy('expires_at')->with(['client', 'unit'])->get() : collect(),
            'endedLeases' => $director ? Deal::whereLeaseEnded()->orderBy('lease_to')->with(['unit', 'buyers'])->get() : collect(),
        ];
    }

    /** Сумма всех списков тремя-шестью count-запросами, без загрузки записей. */
    public function count(User $user): int
    {
        $total = $this->contacts($user)->count() + $this->unassigned()->count() + $this->ending($user)->count();

        if ($user->isDirector()) {
            $total += $this->pendingDeals()->count() + Booking::whereNeedsDecision()->count() + Deal::whereLeaseEnded()->count();
        }

        return $total;
    }

    /** Есть ли среди контактов просроченный (время уже прошло). */
    public function hasOverdueContact(User $user): bool
    {
        return $this->contacts($user)->where('next_contact_at', '<', now())->exists();
    }

    private function contacts(User $user): Builder
    {
        return Client::query()->notErased()
            ->whereNotNull('next_contact_at')
            ->where('next_contact_at', '<=', now()->endOfDay())
            ->when(! $user->isDirector(), fn (Builder $q) => $q->where('manager_id', $user->id));
    }

    private function unassigned(): Builder
    {
        return Lead::query()->where('status', LeadStatus::New)
            ->whereHas('client', fn (Builder $q) => $q->notErased()->whereNull('manager_id'));
    }

    private function ending(User $user): Builder
    {
        return Booking::query()->where('status', BookingStatus::Active)
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDay())
            ->whereHas('client', fn (Builder $q) => $q->notErased()
                ->when(! $user->isDirector(), fn (Builder $q) => $q->where('manager_id', $user->id)));
    }

    private function pendingDeals(): Builder
    {
        return Deal::query()->where('status', DealStatus::Pending);
    }
}
