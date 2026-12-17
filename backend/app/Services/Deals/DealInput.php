<?php

namespace App\Services\Deals;

use App\Enums\DealKind;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonInterface;

/** Данные формы сделки. $listPrice учитывается, только если у брони и помещения нет цены. */
final readonly class DealInput
{
    /** @param list<int> $buyerIds */
    public function __construct(
        public Unit $unit,
        public array $buyerIds,
        public int $primaryBuyerId,
        public User $manager,
        public CarbonInterface $date,
        public DealKind $kind,
        public ?PaymentMethod $payment = null,
        public ?int $downPayment = null,
        public ?int $months = null,
        public ?DiscountType $discountType = null,
        public ?int $discountValue = null,
        public ?int $listPrice = null,
        public ?int $leaseRate = null,
        public ?CarbonInterface $leaseFrom = null,
        public ?CarbonInterface $leaseTo = null,
        public ?string $note = null,
        public ?Booking $booking = null,
    ) {}
}
