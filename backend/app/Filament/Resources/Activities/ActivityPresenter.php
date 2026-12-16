<?php

namespace App\Filament\Resources\Activities;

use App\Enums\BookingStatus;
use App\Enums\DepositMethod;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\LostReason;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Resources\Units\Schemas\UnitHistory;
use App\Models\Booking;
use App\Models\Client;
use App\Models\FloorRate;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Enums\Role;
use App\Support\FloorName;
use App\Support\Money;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

/** Превращает запись журнала в строки; HTML не формирует — экранирует шаблон. */
class ActivityPresenter
{
    private const PROJECT_LABELS = [
        'installment_down_min' => 'Первый взнос, %',
        'installment_months' => 'Сроки рассрочки, мес.',
        'full_pay_discount' => 'Скидка при полной оплате, %',
        'terrace_coef' => 'Коэффициент террасы',
        'booking_days' => 'Срок брони по умолчанию, дней',
        'booking_max_days' => 'Максимальный срок брони менеджера, дней',
        'manager_discount_limit' => 'Лимит своей скидки менеджера, %',
    ];

    private const USER_LABELS = [
        'name' => 'Имя',
        'email' => 'Электронная почта',
        'role' => 'Роль',
    ];

    private const CLIENT_LABELS = [
        'name' => 'Имя',
        'notes' => 'Заметки',
        'manager_id' => 'Менеджер',
        'next_contact_at' => 'Следующий контакт',
    ];

    private const LEAD_LABELS = [
        'type' => 'Тип заявки',
        'status' => 'Статус',
        'lost_reason' => 'Причина отказа',
        'lost_note' => 'Пояснение к отказу',
        'showing_at' => 'Показ',
    ];

    private const BOOKING_LABELS = [
        'status' => 'Статус',
        'expires_at' => 'Срок брони',
        'deposit_amount' => 'Задаток',
        'deposit_date' => 'Дата задатка',
        'deposit_method' => 'Способ задатка',
        'close_reason' => 'Причина закрытия',
    ];

    /** @return array<class-string, string> */
    public static function typeLabels(): array
    {
        return [
            Unit::class => 'Помещение',
            FloorRate::class => 'Ставка',
            Project::class => 'Условия рассрочки',
            User::class => 'Пользователь',
            Client::class => 'Клиент',
            Lead::class => 'Заявка',
            Booking::class => 'Бронь',
        ];
    }

    private static function subjectClass(Activity $activity): ?string
    {
        $type = $activity->subject_type;

        return $type === null ? null : (Relation::getMorphedModel($type) ?? $type);
    }

    public static function object(Activity $activity): string
    {
        $class = self::subjectClass($activity);
        $subject = $activity->subject;

        if ($subject instanceof User) {
            return 'Пользователь '.$subject->name;
        }

        if ($subject instanceof Unit) {
            return ($subject->type === UnitType::Commercial ? 'Помещение' : 'Квартира').' '.$subject->code;
        }
        if ($subject instanceof FloorRate) {
            $type = $subject->unit_type === UnitType::Commercial ? 'коммерция' : 'квартиры';

            return 'Ставка: '.FloorName::of($subject->floor->key).', '.$type;
        }
        if ($subject instanceof Client) {
            return 'Клиент '.$subject->name;
        }
        if ($subject instanceof Lead) {
            return 'Заявка №'.$subject->id;
        }
        if ($subject instanceof Booking) {
            return 'Бронь №'.$subject->id.', '.($subject->unit?->code ?? '—');
        }
        if ($subject instanceof Project) {
            return 'Условия рассрочки';
        }

        return (self::typeLabels()[$class] ?? 'Объект').' (удалено)';
    }

    /** @return list<string> */
    public static function changes(Activity $activity): array
    {
        $class = self::subjectClass($activity);

        if ($activity->event === 'status_changed') {
            $from = UnitStatus::tryFrom((string) ($activity->properties['from'] ?? ''))?->label() ?? '—';
            $to = UnitStatus::tryFrom((string) ($activity->properties['to'] ?? ''))?->label() ?? '—';

            return ["Статус: {$from} → {$to}"];
        }
        if ($activity->event === 'extended') {
            $from = self::plain($activity->properties['from'] ?? null, 'expires_at');
            $to = self::plain($activity->properties['to'] ?? null, 'expires_at');

            return ["Срок брони: {$from} → {$to}"];
        }
        if ($activity->event === 'password_changed') {
            return ['Пароль изменён'];
        }
        if ($activity->event === 'created' && $class === Unit::class) {
            return ['Создано'];
        }

        $new = $activity->properties['attributes'] ?? [];
        $old = $activity->properties['old'] ?? [];
        $skipStatus = $class === Unit::class && self::hasCompanionEvent($activity, 'status', 'status_changed');
        $skipExpires = $class === Booking::class && self::hasCompanionEvent($activity, 'expires_at', 'extended');

        $lines = [];
        foreach ($new as $field => $value) {
            $label = match ($class) {
                Unit::class => UnitHistory::LABELS[$field] ?? null,
                FloorRate::class => $field === 'rate_per_m2' ? 'Ставка, сом./м²' : null,
                Project::class => self::PROJECT_LABELS[$field] ?? null,
                User::class => self::USER_LABELS[$field] ?? null,
                Client::class => self::CLIENT_LABELS[$field] ?? null,
                Lead::class => self::LEAD_LABELS[$field] ?? null,
                Booking::class => self::BOOKING_LABELS[$field] ?? null,
                default => null,
            };
            if ($label === null || ($skipStatus && $field === 'status') || ($skipExpires && $field === 'expires_at')) {
                continue;
            }
            if ($class === Booking::class && $value === null && ! array_key_exists($field, $old)) {
                continue;
            }
            $from = array_key_exists($field, $old) ? self::value($class, $field, $old[$field]) : '—';
            $lines[] = "{$label}: {$from} → ".self::value($class, $field, $value);
        }

        return $lines;
    }

    public static function reason(Activity $activity): ?string
    {
        $reason = in_array($activity->event, ['status_changed', 'extended'], true) ? ($activity->properties['reason'] ?? null) : null;

        return $reason === null || $reason === '' ? null : (string) $reason;
    }

    private static function value(?string $class, string $field, mixed $value): string
    {
        return match ($class) {
            Unit::class => UnitHistory::value($field, $value),
            FloorRate::class => Money::format($value === null ? null : (int) $value),
            Project::class => self::projectValue($field, $value),
            User::class => $field === 'role' ? (Role::tryFrom((string) $value)?->label() ?? '—') : (string) ($value ?? '—'),
            Client::class => $field === 'manager_id'
                ? ($value === null ? '—' : (User::find($value)?->name ?? '—'))
                : self::plain($value, $field),
            Lead::class => match ($field) {
                'type' => LeadType::tryFrom((string) $value)?->label() ?? '—',
                'status' => LeadStatus::tryFrom((string) $value)?->label() ?? '—',
                'lost_reason' => LostReason::tryFrom((string) $value)?->label() ?? '—',
                default => self::plain($value, $field),
            },
            Booking::class => match ($field) {
                'status' => BookingStatus::tryFrom((string) $value)?->label() ?? '—',
                'deposit_method' => DepositMethod::tryFrom((string) $value)?->label() ?? '—',
                'deposit_amount' => $value === null ? '—' : Money::format((int) $value),
                default => self::plain($value, $field),
            },
            default => self::plain($value),
        };
    }

    private static function plain(mixed $value, ?string $field = null): string
    {
        if (in_array($field, ['next_contact_at', 'showing_at', 'expires_at'], true) && $value !== null && $value !== '') {
            return Carbon::parse($value)->timezone('Asia/Dushanbe')->format('d.m.Y H:i');
        }
        if ($field === 'deposit_date' && $value !== null && $value !== '') {
            return Carbon::parse($value)->timezone('Asia/Dushanbe')->format('d.m.Y');
        }
        return $value === null || $value === '' ? '—' : (string) $value;
    }

    private static function projectValue(string $field, mixed $value): string
    {
        if ($field === 'installment_months') {
            $list = is_string($value) ? json_decode($value, true) : $value;

            return is_array($list) ? implode(', ', $list) : '—';
        }

        return $value === null || $value === '' ? '—' : (string) $value;
    }

    /** Поле пишется и как поле, и как событие с причиной — в поле его не дублируем. */
    private static function hasCompanionEvent(Activity $activity, string $field, string $event): bool
    {
        if ($activity->event !== 'updated' || ! isset(($activity->properties['attributes'] ?? [])[$field])) {
            return false;
        }

        return Activity::query()
            ->where('event', $event)
            ->where('subject_type', $activity->subject_type)
            ->where('subject_id', $activity->subject_id)
            ->where('created_at', $activity->created_at)
            ->exists();
    }
}
