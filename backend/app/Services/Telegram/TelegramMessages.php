<?php

namespace App\Services\Telegram;

use App\Enums\ApprovalReason;
use App\Enums\DealKind;
use App\Enums\LeadType;
use App\Enums\UnitType;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Unit;
use App\Support\FloorName;
use App\Support\Money;
use App\Support\Phone;

/** HTML для Telegram: весь текст, который вводили люди, проходит через e(). */
class TelegramMessages
{
    public static function newLead(Lead $lead, bool $maskPhone): string
    {
        $phone = $maskPhone ? Phone::mask($lead->phone) : Phone::format($lead->phone);
        $lines = ['🟢 Новая заявка · '.($lead->type instanceof LeadType ? $lead->type->label() : e($lead->type))];

        if ($line = self::leadUnitLine($lead)) {
            $lines[] = $line;
        }
        if ($lead->type === LeadType::Visit && $lead->visit_at) {
            $lines[] = 'Показ: '.$lead->visit_at->timezone(config('app.timezone'))->format('d.m.Y H:i');
        }

        $lines[] = 'Имя: '.e($lead->name).' · '.e($phone);

        // В группе комментарий чужого клиента не показываем: в нём бывают телефоны и личные данные.
        if (! $maskPhone && filled($lead->comment)) {
            $lines[] = 'Комментарий: '.e($lead->comment);
        }

        $utm = array_filter([$lead->utm_source, $lead->utm_medium, $lead->utm_campaign], filled(...));
        $lines[] = 'Источник: '.($utm ? e(implode(' / ', $utm)) : 'сайт, '.e($lead->page ?? '—'));

        if ($maskPhone) {
            $lines[] = '→ ответственный: '.e($lead->client?->manager?->name ?? '—');
        }

        $lines[] = self::link("/admin/leads/{$lead->id}");

        return implode("\n", $lines);
    }

    public static function bookingExpired(Booking $b): string
    {
        return implode("\n", [
            '⚪️ Бронь истекла и снята',
            self::unitLine($b->unit).' · клиент '.e($b->client?->name),
            'Менеджер: '.e($b->creator?->name ?? '—'),
            self::link("/admin/bookings/{$b->id}"),
        ]);
    }

    public static function dealActivated(Deal $d): string
    {
        $lease = $d->kind === DealKind::Lease;

        return implode("\n", [
            $lease ? '✅ Аренда оформлена' : '✅ Продажа оформлена',
            self::unitLine($d->unit).' · '.($lease ? Money::format($d->lease_rate).' смн в месяц' : Money::format($d->final_price).' смн'),
            'Менеджер: '.e($d->manager?->name ?? '—'),
            self::link("/admin/deals/{$d->id}"),
        ]);
    }

    public static function dealNeedsApproval(Deal $d): string
    {
        $price = match (true) {
            $d->kind === DealKind::Lease => 'ставка '.Money::format($d->lease_rate).' смн в месяц',
            $d->list_price !== null && $d->final_price !== null => 'по прайсу '.Money::format($d->list_price).' → итог '.Money::format($d->final_price).' смн',
            default => 'цена '.Money::format($d->final_price).' смн',
        };

        $reasons = collect($d->approval_reasons ?? [])
            ->map(fn (string $r) => ApprovalReason::tryFrom($r)?->label() ?? $r)
            ->implode(', ');

        return implode("\n", [
            '🟡 Нужно одобрение сделки',
            self::unitLine($d->unit).' · '.$price,
            'Причины: '.e($reasons),
            'Менеджер: '.e($d->manager?->name ?? '—'),
            self::link("/admin/deals/{$d->id}"),
        ]);
    }

    public static function bookingNeedsDecision(Booking $b): string
    {
        return implode("\n", [
            '🟠 Бронь с задатком истекла — решите',
            self::unitLine($b->unit).' · задаток '.Money::format($b->deposit_amount).' смн',
            'Клиент: '.e($b->client?->name).' · менеджер: '.e($b->client?->manager?->name ?? $b->creator?->name ?? '—'),
            self::link("/admin/bookings/{$b->id}"),
        ]);
    }

    public static function bookingEndingSoon(Booking $b): string
    {
        return implode("\n", [
            '⏳ Бронь кончается '.$b->expires_at->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            self::unitLine($b->unit).' · клиент '.e($b->client?->name),
            self::link("/admin/bookings/{$b->id}"),
        ]);
    }

    public static function contactDue(Client $c, bool $maskPhone = false): string
    {
        $phone = $c->primaryPhone();

        return implode("\n", array_filter([
            '⏰ Пора связаться: '.e($c->name),
            $phone ? e($maskPhone ? Phone::mask($phone) : Phone::format($phone)) : null,
            self::link("/admin/clients/{$c->id}"),
        ]));
    }

    private static function leadUnitLine(Lead $lead): ?string
    {
        if ($lead->unit) {
            return self::unitLine($lead->unit);
        }

        return filled($lead->unit_code) ? 'Помещение '.e($lead->unit_code) : null;
    }

    /** Помещение одной строкой; у квартиры — комнаты, у лота — только площадь. */
    private static function unitLine(?Unit $unit): string
    {
        if (! $unit) {
            return 'Помещение';
        }

        $area = str_replace('.', ',', (string) $unit->area).' м²';
        $floor = $unit->floor ? FloorName::of($unit->floor->key) : null;
        $price = $unit->price === null ? 'по запросу' : Money::format($unit->price).' смн';

        $parts = $unit->type === UnitType::Apartment
            ? ['Квартира '.e($unit->code), "{$unit->rooms}-комн., {$area}", $floor, $price]
            : ['Лот '.e($unit->code), $area, $floor, $price];

        return implode(' · ', array_filter($parts, filled(...)));
    }

    private static function link(string $path): string
    {
        return '→ <a href="'.url($path).'">открыть в админке</a>';
    }
}
