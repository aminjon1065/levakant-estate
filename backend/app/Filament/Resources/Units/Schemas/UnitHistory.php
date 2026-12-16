<?php

namespace App\Filament\Resources\Units\Schemas;

use App\Enums\DealType;
use App\Enums\UnitStatus;
use App\Models\Unit;
use App\Support\Money;
use Spatie\Activitylog\Models\Activity;

class UnitHistory
{
    private const LABELS = [
        'number' => 'Номер',
        'status' => 'Статус',
        'custom_price' => 'Своя цена',
        'price' => 'Цена',
        'price_area' => 'Площадь для цены',
        'terrace_area' => 'Терраса',
        'area' => 'Площадь',
        'deal_type' => 'Вид сделки',
        'note' => 'Заметка',
    ];

    /**
     * Записи журнала по помещению, новые сверху.
     * Возвращает только строки (значения экранируются в шаблоне).
     *
     * @return list<array{when: string, who: string, title: string, changes: list<array{label: string, from: string, to: string}>, reason: ?string}>
     */
    public static function entries(Unit $unit): array
    {
        $activities = Activity::query()
            ->where('subject_type', $unit->getMorphClass())
            ->where('subject_id', $unit->getKey())
            ->with('causer')
            ->latest('created_at')->latest('id')
            ->get();

        // Смена статуса пишется и как изменение поля, и как событие с причиной — поле не дублируем.
        $statusMoments = $activities->where('event', 'status_changed')
            ->map(fn (Activity $a) => $a->created_at->timestamp)->all();

        $entries = [];
        foreach ($activities as $activity) {
            $changes = $activity->event === 'status_changed' ? [] : self::changes($activity, $statusMoments);
            $reason = $activity->event === 'status_changed' ? ($activity->properties['reason'] ?? null) : null;

            if ($activity->event === 'status_changed') {
                $from = UnitStatus::tryFrom((string) $activity->properties['from'])?->label();
                $to = UnitStatus::tryFrom((string) $activity->properties['to'])?->label();
                $changes = [['label' => 'Статус', 'from' => $from ?? '—', 'to' => $to ?? '—']];
            }

            if ($changes === [] && $activity->event !== 'created') {
                continue;
            }

            $entries[] = [
                'when' => $activity->created_at->timezone('Asia/Dushanbe')->format('d.m.Y H:i'),
                'who' => $activity->causer?->name ?? 'Система',
                'title' => $activity->event === 'created' ? 'Создано' : 'Изменено',
                'changes' => $changes,
                'reason' => $reason,
            ];
        }

        return $entries;
    }

    private static function changes(Activity $activity, array $statusMoments): array
    {
        $new = $activity->properties['attributes'] ?? [];
        $old = $activity->properties['old'] ?? [];
        $skipStatus = in_array($activity->created_at->timestamp, $statusMoments, true);

        $changes = [];
        foreach ($new as $field => $value) {
            if (! isset(self::LABELS[$field]) || ($field === 'status' && $skipStatus)) {
                continue;
            }
            $changes[] = [
                'label' => self::LABELS[$field],
                'from' => array_key_exists($field, $old) ? self::value($field, $old[$field]) : '—',
                'to' => self::value($field, $value),
            ];
        }

        return $changes;
    }

    private static function value(string $field, mixed $value): string
    {
        return match ($field) {
            'price' => Money::format($value === null ? null : (int) $value),
            'custom_price' => $value === null ? '—' : Money::format((int) $value),
            'status' => UnitStatus::tryFrom((string) $value)?->label() ?? '—',
            'deal_type' => DealType::tryFrom((string) $value)?->label() ?? '—',
            default => $value === null || $value === '' ? '—' : (string) $value,
        };
    }
}
