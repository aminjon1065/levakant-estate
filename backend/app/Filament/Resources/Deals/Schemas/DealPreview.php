<?php

namespace App\Filament\Resources\Deals\Schemas;

use App\Enums\ApprovalReason;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Deal;
use App\Models\Unit;
use App\Models\User;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealPricing;
use App\Services\Deals\DealQuote;
use App\Services\Deals\DealService;
use WeakMap;

/**
 * Расчёт для блока «Расчёт» в форме сделки — по тем же правилам, что и DealService (цена по прайсу, скидка за оплату
 * сразу, причины согласования), но без проверок и записи: это подсказка, решает сервис при сохранении.
 * Причины — как для автора сделки: у руководителя их нет, действующая сделка статус не меняет.
 */
final class DealPreview
{
    /** Расчёт на один запрос: блок читают несколько строк формы. @var WeakMap<object, array<string, ?self>>|null */
    private static ?WeakMap $memo = null;

    /** @param list<ApprovalReason> $reasons */
    private function __construct(
        public readonly ?int $listPrice = null,
        public readonly ?DealQuote $quote = null,
        public readonly ?int $fullPayDiscount = null,
        public readonly ?int $deposit = null,
        public readonly ?int $leaseRate = null,
        public readonly array $reasons = [],
    ) {}

    /**
     * @param  array{kind: ?string, payment: ?string, down_payment: ?int, installment_months: ?int, discount_type: ?string,
     *     discount_value: ?int, list_price: ?int, lease_rate: ?int}  $state
     */
    public static function for(object $livewire, ?Unit $unit, ?Booking $booking, ?Deal $deal, array $state): ?self
    {
        $key = serialize([$state, $unit?->id, $booking?->getAttributes(), $deal?->getAttributes()]);
        self::$memo ??= new WeakMap;
        $cached = self::$memo[$livewire] ?? [];
        if (! array_key_exists($key, $cached)) {
            $cached[$key] = self::compute($unit, $booking, $deal, $state, auth()->user());
            self::$memo[$livewire] = $cached;
        }

        return $cached[$key];
    }

    /** @param array<string, mixed> $state */
    public static function compute(?Unit $unit, ?Booking $booking, ?Deal $deal, array $state, User $by): ?self
    {
        $kind = DealKind::tryFrom((string) $state['kind']);
        if ($unit === null || $kind === null) {
            return null;
        }

        $service = app(DealService::class);
        $project = $unit->project;
        $judged = ($deal === null || $deal->status === DealStatus::Pending) && ! ($deal?->creator ?? $by)->isDirector();
        $input = new DealInput(
            unit: $unit,
            buyerIds: [],
            primaryBuyerId: 0,
            manager: $by,
            date: today(),
            kind: $kind,
            payment: PaymentMethod::tryFrom((string) $state['payment']),
            downPayment: $state['down_payment'],
            months: $state['installment_months'],
            discountType: DiscountType::tryFrom((string) $state['discount_type']),
            discountValue: $state['discount_value'],
            listPrice: $state['list_price'],
            leaseRate: $state['lease_rate'],
            booking: $booking,
        );

        if ($kind === DealKind::Lease) {
            return new self(leaseRate: $input->leaseRate, reasons: $judged ? $service->approvalReasons($input, null, $project) : []);
        }

        // Задаток сделки из брони — задаток брони; у правки без брони — записанный в сделке.
        $deposit = $booking !== null ? $booking->deposit_amount : $deal?->deposit;
        [$listPrice, $manual] = $service->listPrice($input, $deal);
        if ($listPrice === null || $listPrice < 1 || $input->payment === null) {
            return new self(listPrice: $listPrice, deposit: $deposit);
        }

        $fullPay = $service->fullPayDiscount($project, $deal);
        $quote = app(DealPricing::class)->quote($listPrice, $input->payment, $fullPay,
            $input->discountValue === null ? null : $input->discountType, $input->discountValue);

        return new self(
            listPrice: $listPrice,
            quote: $quote,
            fullPayDiscount: $input->payment === PaymentMethod::Full ? $fullPay : null,
            deposit: $deposit,
            // Ручная цена — по сделке (R12a): иначе после появления цены у лота подсказка потеряла бы «Нет цены по прайсу».
            reasons: $judged ? $service->approvalReasons($input, $quote, $project, $manual) : [],
        );
    }
}
