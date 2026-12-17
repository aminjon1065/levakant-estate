<?php

namespace App\Filament\Resources\Activities;

use App\Enums\ApprovalReason;
use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DepositMethod;
use App\Enums\DiscountType;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\LostReason;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Resources\Units\Schemas\UnitHistory;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\FloorRate;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Support\FloorName;
use App\Support\Money;
use App\Support\Phone;
use Closure;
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

    private const DEAL_LABELS = [
        'status' => 'Статус',
        'kind' => 'Вид сделки',
        'manager_id' => 'Менеджер',
        'deal_date' => 'Дата сделки',
        'area' => 'Площадь, м²',
        'list_price' => 'Цена по прайсу',
        'manual_list_price' => 'Цена введена вручную',
        'payment' => 'Способ оплаты',
        'full_pay_discount' => 'Скидка при полной оплате, %',
        'standard_discount' => 'Скидка за оплату сразу',
        'discount_type' => 'Вид своей скидки',
        'discount_value' => 'Размер своей скидки',
        'own_discount' => 'Своя скидка',
        'final_price' => 'Итоговая цена',
        'deposit' => 'Задаток',
        'down_payment' => 'Первый взнос',
        'installment_months' => 'Срок рассрочки, мес.',
        'lease_rate' => 'Ставка аренды в месяц',
        'lease_from' => 'Аренда с',
        'lease_to' => 'Аренда по',
        'note' => 'Заметка',
        'approval_reasons' => 'Причины согласования',
        'decided_at' => 'Решение руководителя',
        'decision_note' => 'Комментарий руководителя',
        'ended_at' => 'Окончание',
        'end_reason' => 'Причина окончания',
    ];

    private const DEAL_MONEY = ['list_price', 'standard_discount', 'own_discount', 'final_price', 'deposit', 'down_payment', 'lease_rate'];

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
            Deal::class => 'Сделка',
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
            // У обезличенного клиента имени нет — только номер карточки.
            return $subject->erased_at !== null ? 'Клиент №'.$subject->id : 'Клиент '.$subject->name;
        }
        if ($subject instanceof Lead) {
            return 'Заявка №'.$subject->id;
        }
        if ($subject instanceof Booking) {
            return 'Бронь №'.$subject->id.', '.($subject->unit?->code ?? '—');
        }
        if ($subject instanceof Deal) {
            return 'Сделка №'.$subject->id.', '.($subject->unit?->code ?? '—');
        }
        if ($subject instanceof Project) {
            return 'Условия рассрочки';
        }

        return (self::typeLabels()[$class] ?? 'Объект').' (удалено)';
    }

    /**
     * @param  (Closure(string): string)|null  $phone  как показать телефон; по умолчанию — полностью (журнал видит только руководитель)
     * @return list<string>
     */
    public static function changes(Activity $activity, ?Closure $phone = null): array
    {
        $class = self::subjectClass($activity);

        if ($activity->event === 'phones_changed') {
            $phone ??= fn (string $number): string => Phone::format($number);
            $list = fn (mixed $numbers): string => is_array($numbers) && $numbers !== []
                ? implode(', ', array_map(fn ($number) => $phone((string) $number), $numbers))
                : '—';

            return ['Телефоны: '.$list($activity->properties['from'] ?? []).' → '.$list($activity->properties['to'] ?? [])];
        }
        if ($activity->event === 'note') {
            return ['Заметка: '.($activity->properties['text'] ?? '')];
        }
        if ($activity->event === 'client_erased') {
            return ['Клиент удалён по просьбе'];
        }
        if ($activity->event === 'manager_released') {
            return ['Ответственный снят: доступ сотрудника закрыт'];
        }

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
        if ($activity->event === 'telegram_linked') {
            return ['Привязал Telegram'];
        }
        if ($activity->event === 'telegram_unlinked') {
            return ['Отвязал Telegram'];
        }
        if ($activity->event === 'blocked') {
            return ['Закрыл доступ'];
        }
        if ($activity->event === 'unblocked') {
            return ['Открыл доступ'];
        }
        if ($activity->event === 'buyers_changed' && $class === Deal::class) {
            return self::buyerLines($activity);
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
                Deal::class => self::DEAL_LABELS[$field] ?? null,
                default => null,
            };
            if ($label === null || ($skipStatus && $field === 'status') || ($skipExpires && $field === 'expires_at')) {
                continue;
            }
            // Пустые поля новой записи не показываем: «Заметки: — → —» ничего не говорит.
            if (in_array($class, [Client::class, Lead::class, Booking::class, Deal::class], true) && in_array($value, [null, [], false], true) && ! array_key_exists($field, $old)) {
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
            Deal::class => self::dealValue($field, $value),
            default => self::plain($value),
        };
    }

    private static function plain(mixed $value, ?string $field = null): string
    {
        if (in_array($field, ['next_contact_at', 'showing_at', 'expires_at', 'decided_at', 'ended_at'], true) && $value !== null && $value !== '') {
            return Carbon::parse($value)->timezone('Asia/Dushanbe')->format('d.m.Y H:i');
        }
        if (in_array($field, ['deposit_date', 'deal_date', 'lease_from', 'lease_to'], true) && $value !== null && $value !== '') {
            return Carbon::parse($value)->timezone('Asia/Dushanbe')->format('d.m.Y');
        }

        return $value === null || $value === '' ? '—' : (string) $value;
    }

    private static function dealValue(string $field, mixed $value): string
    {
        if (in_array($field, self::DEAL_MONEY, true)) {
            return $value === null ? '—' : Money::format((int) $value);
        }

        return match ($field) {
            'status' => DealStatus::tryFrom((string) $value)?->label() ?? '—',
            'kind' => DealKind::tryFrom((string) $value)?->label() ?? '—',
            'payment' => PaymentMethod::tryFrom((string) $value)?->label() ?? '—',
            'discount_type' => DiscountType::tryFrom((string) $value)?->label() ?? '—',
            'manager_id' => $value === null ? '—' : (User::find($value)?->name ?? '—'),
            'area' => $value === null ? '—' : str_replace('.', ',', (string) $value),
            'approval_reasons' => self::reasons($value),
            'manual_list_price' => $value ? 'да' : 'нет',
            default => self::plain($value, $field),
        };
    }

    /** @return list<string> */
    private static function buyerLines(Activity $activity): array
    {
        $from = array_map('intval', $activity->properties['from'] ?? []);
        $to = array_map('intval', $activity->properties['to'] ?? []);
        $primaryFrom = isset($activity->properties['primary_from']) ? (int) $activity->properties['primary_from'] : null;
        $primaryTo = isset($activity->properties['primary_to']) ? (int) $activity->properties['primary_to'] : null;
        $clients = Client::whereKey(array_merge($from, $to))->get(['id', 'name', 'erased_at'])->keyBy('id');
        // Имя стёртого по просьбе клиента в журнале не показываем.
        $name = fn (?int $id): string => match (true) {
            $id === null => '—',
            $clients->has($id) && $clients[$id]->erased_at === null => (string) $clients[$id]->name,
            default => 'удалённый клиент',
        };
        $list = fn (array $ids): string => $ids === [] ? '—' : implode(', ', array_map($name, $ids));

        $lines = [];
        if ($from !== $to) {
            $lines[] = 'Покупатели: '.$list($from).' → '.$list($to);
        }
        if ($primaryFrom !== $primaryTo) {
            $lines[] = 'Основной покупатель: '.$name($primaryFrom).' → '.$name($primaryTo);
        }

        return $lines;
    }

    private static function reasons(mixed $value): string
    {
        $list = is_string($value) ? json_decode($value, true) : $value;
        $labels = collect(is_array($list) ? $list : [])
            ->map(fn ($reason) => ApprovalReason::tryFrom((string) $reason)?->label())
            ->filter();

        return $labels->isEmpty() ? '—' : $labels->implode(', ');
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
