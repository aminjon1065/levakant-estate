<?php

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Enums\DealStatus;
use App\Enums\DepositMethod;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Unit;
use App\Models\User;
use App\Services\Leads\LeadFunnel;
use App\Services\Units\StatusChanger;
use App\Support\SalesAccess;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Порядок блокировок во всех действиях: помещение → бронь → клиент → заявки
 * (так же, как в LeadFunnel), решения принимаются по перечитанным строкам.
 */
class BookingService
{
    public function __construct(
        private StatusChanger $statuses,
        private LeadFunnel $funnel,
    ) {}

    public function create(Unit $unit, Client $client, User $by, ?CarbonInterface $expiresAt = null): Booking
    {
        return DB::transaction(function () use ($unit, $client, $by, $expiresAt) {
            $unit = Unit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $client = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();

            if ($unit->status !== UnitStatus::Free) {
                throw new ActionRefused('Помещение не свободно.');
            }
            if ($client->erased_at !== null) {
                throw new ActionRefused('Данные клиента удалены.');
            }
            if (! SalesAccess::canWorkClient($by, $client)) {
                throw new ActionRefused('Клиент закреплён за другим менеджером.');
            }

            $project = $unit->project;
            $startsAt = now()->startOfSecond();
            $expires = $expiresAt !== null
                ? Carbon::instance($expiresAt)->startOfSecond()
                : $startsAt->copy()->addDays($project->booking_days);
            if ($expires->lte($startsAt)) {
                throw new ActionRefused('Срок брони должен быть позже начала.');
            }
            $this->assertWithinLimit($by, $startsAt, $expires, $project->booking_max_days);

            $booking = Booking::create([
                'unit_id' => $unit->id,
                'client_id' => $client->id,
                'created_by' => $by->id,
                'status' => BookingStatus::Active,
                'starts_at' => $startsAt,
                'expires_at' => $expires,
                'price' => $unit->price,
            ]);

            $this->statuses->apply($unit, UnitStatus::Reserved, $by, 'Бронь');

            if ($client->manager_id === null && $by->role === Role::Manager) {
                $client->update(['manager_id' => $by->id]);
            }
            $this->funnel->onBooked($client);

            return $booking;
        });
    }

    public function extend(Booking $booking, CarbonInterface $expiresAt, string $reason, User $by): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new ActionRefused('Укажите причину.');
        }

        DB::transaction(function () use ($booking, $expiresAt, $reason, $by) {
            [$unit, $fresh] = $this->lockActive($booking, $by, true);
            $expires = Carbon::instance($expiresAt)->startOfSecond();
            if ($expires->lte(now())) {
                throw new ActionRefused('Новый срок должен быть в будущем.');
            }
            $this->assertWithinLimit($by, $fresh->starts_at, $expires, $unit->project->booking_max_days);

            $from = $fresh->expires_at;
            $fresh->update(['expires_at' => $expires, 'reminded_at' => null, 'decide_notified_at' => null]);

            activity()
                ->performedOn($fresh)
                ->causedBy($by)
                ->event('extended')
                ->withProperties(['from' => $from->toIso8601String(), 'to' => $expires->toIso8601String(), 'reason' => $reason])
                ->log('Бронь продлена');

            $booking->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    public function cancel(Booking $booking, string $reason, User $by): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new ActionRefused('Укажите причину.');
        }

        DB::transaction(function () use ($booking, $reason, $by) {
            [$unit, $fresh] = $this->lockActive($booking, $by, true);
            $this->assertNoPendingDeal($fresh);
            $this->close($fresh, $unit, BookingStatus::Cancelled, $reason, $by, 'Бронь снята');
            $booking->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /** Для планировщика: снимает только просроченные брони без задатка. */
    public function expire(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $unit = Unit::whereKey($booking->unit_id)->lockForUpdate()->firstOrFail();
            $fresh = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $fresh->isActive()) {
                throw new ActionRefused('Бронь уже закрыта.');
            }
            if ($fresh->expires_at->gt(now())) {
                throw new ActionRefused('Срок брони ещё не вышел.');
            }
            if ($fresh->deposit_amount !== null) {
                throw new ActionRefused('Бронь с задатком не снимается автоматически — решает руководитель.');
            }

            $fresh->setRelation('client', Client::whereKey($fresh->client_id)->lockForUpdate()->firstOrFail());
            $this->assertNoPendingDeal($fresh);
            $this->close($fresh, $unit, BookingStatus::Expired, 'Бронь истекла', null, 'Бронь истекла');
            $booking->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    public function recordDeposit(Booking $booking, int $amount, CarbonInterface $date, DepositMethod $method, User $by): void
    {
        if ($amount <= 0) {
            throw new ActionRefused('Сумма задатка должна быть больше нуля.');
        }

        DB::transaction(function () use ($booking, $amount, $date, $method, $by) {
            [, $fresh] = $this->lockActive($booking, $by);
            $fresh->update([
                'deposit_amount' => $amount,
                'deposit_date' => $date->toDateString(),
                'deposit_method' => $method,
            ]);
            $booking->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /**
     * Блокирует помещение, затем бронь и клиента; проверяет, что бронь активна и доступна пользователю.
     *
     * @return array{0: Unit, 1: Booking}
     */
    private function lockActive(Booking $booking, User $by, bool $decision = false): array
    {
        $unit = Unit::whereKey($booking->unit_id)->lockForUpdate()->firstOrFail();
        $fresh = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
        $fresh->setRelation('client', Client::whereKey($fresh->client_id)->lockForUpdate()->firstOrFail());

        if (! $fresh->isActive()) {
            throw new ActionRefused('Бронь уже закрыта.');
        }
        if (! SalesAccess::canManageBooking($by, $fresh)) {
            throw new ActionRefused('Эта бронь вам недоступна.');
        }
        if ($decision && $fresh->needsDecision() && $by->role !== Role::Director) {
            throw new ActionRefused('Бронь с задатком после срока решает руководитель.');
        }

        return [$unit, $fresh];
    }

    /**
     * Сделку из брони сначала одобряют или отклоняют. Обычное чтение — только после блокировки клиента:
     * onBookingClosed полагается на то, что снимок транзакции сделан не раньше неё.
     */
    private function assertNoPendingDeal(Booking $booking): void
    {
        if ($booking->deals()->where('status', DealStatus::Pending->value)->exists()) {
            throw new ActionRefused('Сначала решите сделку на согласовании.');
        }
    }

    private function close(Booking $booking, Unit $unit, BookingStatus $status, string $reason, ?User $by, string $unitReason): void
    {
        $booking->update(['status' => $status, 'closed_at' => now()->startOfSecond(), 'close_reason' => $reason]);

        if ($unit->status === UnitStatus::Reserved) {
            $this->statuses->apply($unit, UnitStatus::Free, $by, $unitReason);
        }

        $this->funnel->onBookingClosed($booking->client);
    }

    private function assertWithinLimit(User $by, CarbonInterface $startsAt, CarbonInterface $expires, int $maxDays): void
    {
        if ($by->role !== Role::Director && $expires->gt($startsAt->copy()->addDays($maxDays))) {
            throw new ActionRefused("Бронь дольше {$maxDays} дней ставит руководитель.");
        }
    }
}
