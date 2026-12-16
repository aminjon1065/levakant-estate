<?php

namespace App\Services\Units;

use App\Enums\UnitStatus;
use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StatusChanger
{
    /**
     * Ручные переходы: из статуса => допустимые целевые статусы.
     * Этапы 2–3 (бронь, продажа, аренда) расширяют таблицу через свои сервисы.
     *
     * @var array<string, list<UnitStatus>>
     */
    private const ALLOWED = [
        'free' => [UnitStatus::Unavailable],
        'unavailable' => [UnitStatus::Free],
    ];

    public function change(Unit $unit, UnitStatus $to, User $by, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Укажите причину смены статуса');
        }

        DB::transaction(function () use ($unit, $to, $by, $reason) {
            $locked = Unit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            if (! in_array($to, self::ALLOWED[$from->value] ?? [], true)) {
                throw StatusTransitionNotAllowed::between($from, $to);
            }

            $this->apply($locked, $to, $by, $reason);
            $unit->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** Без таблицы ручных переходов: вызывают сервисы броней и сделок, которые сами проверили право. */
    public function apply(Unit $unit, UnitStatus $to, ?User $by, string $reason): void
    {
        $from = $unit->status;
        $unit->status = $to;
        $unit->save();

        $log = activity()->performedOn($unit);
        // causedBy(null) ничего не делает, и Spatie подставил бы вошедшего пользователя; системное действие — без автора.
        $by === null ? $log->causedByAnonymous() : $log->causedBy($by);
        $log
            ->event('status_changed')
            ->withProperties(['from' => $from->value, 'to' => $to->value, 'reason' => $reason])
            ->log("Статус: {$from->label()} → {$to->label()}");
    }
}
