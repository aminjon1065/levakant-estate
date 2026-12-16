<?php

namespace App\Services\Deals;

use App\Enums\ApprovalReason;
use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DealType;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Events\DealActivated;
use App\Events\DealSubmitted;
use App\Exceptions\ActionRefused;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Leads\LeadFunnel;
use App\Services\Units\StatusChanger;
use App\Support\SalesAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Порядок блокировок во всех действиях: помещение → сделка → бронь → покупатели по возрастанию id → заявки
 * (так же, как в BookingService и LeadFunnel). Решения принимаются по перечитанным строкам,
 * обычные (неблокирующие) чтения идут только после блокировок.
 */
class DealService
{
    public function __construct(
        private DealPricing $pricing,
        private StatusChanger $statuses,
        private LeadFunnel $funnel,
    ) {}

    public function create(DealInput $input, User $by): Deal
    {
        $buyerIds = $this->checkInput($input, $by);

        return DB::transaction(function () use ($input, $by, $buyerIds) {
            $unit = Unit::whereKey($input->unit->id)->lockForUpdate()->firstOrFail();
            $booking = $input->booking === null ? null : Booking::whereKey($input->booking->id)->lockForUpdate()->firstOrFail();
            $buyers = $this->lockClients($buyerIds);

            $this->checkPlace($unit, $booking, $buyerIds);
            $this->checkKind($unit, $input->kind);
            $this->checkBuyers($buyers, $by);

            // Дальше цена и причины считаются по перечитанным помещению и брони, а не по форме.
            $input = new DealInput(...array_merge(get_object_vars($input), ['unit' => $unit, 'booking' => $booking]));
            $project = $unit->project;
            $quote = $this->quote($input, $project);
            $reasons = $by->isDirector() ? [] : $this->approvalReasons($input, $quote, $project);

            try {
                $deal = Deal::create(array_merge($this->terms($input, $quote, $project), [
                    'unit_id' => $unit->id,
                    'booking_id' => $booking?->id,
                    'manager_id' => $input->manager->id,
                    'created_by' => $by->id,
                    'kind' => $input->kind,
                    'status' => $reasons === [] ? DealStatus::Active : DealStatus::Pending,
                    'area' => $unit->area,
                    'deposit' => $booking?->deposit_amount,
                    'approval_reasons' => array_map(fn (ApprovalReason $r) => $r->value, $reasons),
                ]));
            } catch (UniqueConstraintViolationException) {
                throw new ActionRefused('По помещению уже есть сделка.');
            }
            $deal->buyers()->attach(collect($buyerIds)
                ->mapWithKeys(fn (int $id) => [$id => ['is_primary' => $id === $input->primaryBuyerId]])->all());

            if ($input->manager->isManager()) {
                foreach ($buyers->whereNull('manager_id') as $buyer) {
                    $buyer->update(['manager_id' => $input->manager->id]);
                }
            }

            if ($reasons === []) {
                $this->activate($deal, $unit, $booking, $by);
            } else {
                // Чтобы помещение без брони не забронировал другой менеджер, пока руководитель решает.
                if ($unit->status === UnitStatus::Free) {
                    $this->statuses->apply($unit, UnitStatus::Reserved, $by, 'Сделка на согласовании');
                }
                DealSubmitted::dispatch($deal);
            }

            return $deal->refresh();
        });
    }

    public function approve(Deal $deal, User $by): void
    {
        $this->checkDirector($by);

        DB::transaction(function () use ($deal, $by) {
            [$unit, $fresh] = $this->lockPending($deal);
            $booking = $fresh->booking_id === null ? null : Booking::whereKey($fresh->booking_id)->lockForUpdate()->firstOrFail();
            // Покупателей сделки меняют только под блокировкой помещения, которую мы уже держим.
            $this->lockClients($fresh->buyers()->orderBy('clients.id')->pluck('clients.id')->all());

            $fresh->update([
                'status' => DealStatus::Active,
                'deposit' => $booking !== null ? $booking->deposit_amount : $fresh->deposit,
                'decided_by' => $by->id,
                'decided_at' => now()->startOfSecond(),
            ]);
            $this->activate($fresh, $unit, $booking, $by);
            $deal->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    public function reject(Deal $deal, string $reason, User $by): void
    {
        $this->checkDirector($by);
        $reason = trim($reason);
        if ($reason === '') {
            throw new ActionRefused('Укажите причину.');
        }
        if (mb_strlen($reason) > 255) {
            throw new ActionRefused('Причина — не длиннее 255 знаков.');
        }

        DB::transaction(function () use ($deal, $reason, $by) {
            [$unit, $fresh] = $this->lockPending($deal);
            $fresh->update([
                'status' => DealStatus::Rejected,
                'decided_by' => $by->id,
                'decided_at' => now()->startOfSecond(),
                'decision_note' => $reason,
            ]);

            // Помещение возвращается к тому, что было: к активной брони или к «Свободно».
            if ($unit->status === UnitStatus::Reserved && ! $unit->bookings()->where('status', BookingStatus::Active->value)->exists()) {
                $this->statuses->apply($unit, UnitStatus::Free, $by, 'Сделка отклонена');
            }
            $deal->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /**
     * Почему сделку менеджера должен одобрить руководитель. Для руководителя не вызывается.
     * У аренды цены нет: $quote — null, причина одна — «аренда».
     *
     * @return list<ApprovalReason>
     */
    public function approvalReasons(DealInput $input, ?DealQuote $quote, Project $project): array
    {
        if ($input->kind === DealKind::Lease) {
            return [ApprovalReason::Lease];
        }

        $reasons = [];
        if (($input->booking?->price ?? $input->unit->price) === null) {
            $reasons[] = ApprovalReason::NoListPrice;
        }
        if ($quote->ownDiscount * 100 > ($quote->listPrice - $quote->standardDiscount) * $project->manager_discount_limit) {
            $reasons[] = ApprovalReason::DiscountOverLimit;
        }
        if ($input->payment === PaymentMethod::Installment) {
            if ($input->downPayment * 100 < $quote->finalPrice * $project->installment_down_min) {
                $reasons[] = ApprovalReason::DownPaymentBelowMin;
            }
            if (! in_array($input->months, array_map('intval', $project->installment_months ?? []), true)) {
                $reasons[] = ApprovalReason::MonthsNotAllowed;
            }
        }

        return $reasons;
    }

    /**
     * Проверки, которым не нужна база.
     *
     * @return list<int> покупатели без повторов, по возрастанию id
     */
    private function checkInput(DealInput $input, User $by): array
    {
        if (! $by->isDirector() && ! $by->isManager()) {
            throw new ActionRefused('Оформлять сделки могут только менеджеры и руководитель.');
        }
        if ($by->isManager() && $input->manager->id !== $by->id) {
            throw new ActionRefused('Менеджер оформляет сделку только на себя.');
        }
        if (! $input->manager->isDirector() && ! $input->manager->isManager()) {
            throw new ActionRefused('Сделку ведёт менеджер или руководитель.');
        }

        $ids = array_values(array_unique(array_map('intval', $input->buyerIds)));
        sort($ids);
        if ($ids === []) {
            throw new ActionRefused('Укажите покупателя.');
        }
        if (! in_array($input->primaryBuyerId, $ids, true)) {
            throw new ActionRefused('Основной покупатель должен быть среди покупателей.');
        }

        if ($input->kind === DealKind::Lease) {
            if ($input->leaseRate === null || $input->leaseRate < 1) {
                throw new ActionRefused('Укажите ставку аренды.');
            }
            if ($input->leaseFrom === null || $input->leaseTo === null) {
                throw new ActionRefused('Укажите срок аренды.');
            }
            if ($input->leaseTo->toDateString() <= $input->leaseFrom->toDateString()) {
                throw new ActionRefused('Дата «по» должна быть позже даты «с».');
            }

            return $ids;
        }

        if ($input->payment === null) {
            throw new ActionRefused('Укажите способ оплаты.');
        }
        // Размер не указан — своей скидки нет, какой бы вид ни был выбран.
        if ($input->discountValue !== null) {
            if ($input->discountType === null) {
                throw new ActionRefused('Укажите вид скидки: сумма или процент.');
            }
            if ($input->discountValue < 0) {
                throw new ActionRefused('Скидка не может быть отрицательной.');
            }
            if ($input->discountType === DiscountType::Percent && $input->discountValue > 100) {
                throw new ActionRefused('Скидка не может быть больше 100 %.');
            }
        }
        if ($input->payment === PaymentMethod::Installment) {
            if ($input->downPayment === null || $input->months === null) {
                throw new ActionRefused('Укажите первый взнос и срок рассрочки.');
            }
            if ($input->downPayment < 1) {
                throw new ActionRefused('Первый взнос должен быть больше нуля.');
            }
            if ($input->months < 1 || $input->months > 255) {
                throw new ActionRefused('Срок рассрочки — от 1 до 255 месяцев.');
            }
        }

        return $ids;
    }

    /** С бронью: она активна, на это помещение и её клиент среди покупателей. Без брони: помещение свободно. */
    private function checkPlace(Unit $unit, ?Booking $booking, array $buyerIds): void
    {
        if (Deal::where('live_unit_id', $unit->id)->exists()) {
            throw new ActionRefused('По помещению уже есть сделка.');
        }

        if ($booking !== null) {
            if ($booking->unit_id !== $unit->id) {
                throw new ActionRefused('Бронь оформлена на другое помещение.');
            }
            if (! $booking->isActive()) {
                throw new ActionRefused('Бронь уже закрыта.');
            }
            if (! in_array($booking->client_id, $buyerIds, true)) {
                throw new ActionRefused('Клиент брони должен быть среди покупателей.');
            }

            return;
        }

        if ($unit->status !== UnitStatus::Free) {
            throw new ActionRefused($unit->bookings()->where('status', BookingStatus::Active->value)->exists()
                ? 'Помещение забронировано — оформите продажу из брони.'
                : 'Помещение не свободно.');
        }
    }

    /** Квартира — только продажа; у лота — по его виду сделки. */
    private function checkKind(Unit $unit, DealKind $kind): void
    {
        if ($unit->type === UnitType::Apartment) {
            if ($kind !== DealKind::Sale) {
                throw new ActionRefused('Квартиры только продаются.');
            }

            return;
        }
        if ($unit->deal_type === DealType::Sale && $kind !== DealKind::Sale) {
            throw new ActionRefused('Это помещение только продаётся.');
        }
        if ($unit->deal_type === DealType::Lease && $kind !== DealKind::Lease) {
            throw new ActionRefused('Это помещение только сдаётся в аренду.');
        }
    }

    /** @param Collection<int, Client> $buyers */
    private function checkBuyers(Collection $buyers, User $by): void
    {
        foreach ($buyers as $buyer) {
            if ($buyer->erased_at !== null) {
                throw new ActionRefused('Данные клиента удалены.');
            }
            if (! SalesAccess::canWorkClient($by, $buyer)) {
                throw new ActionRefused("Клиент {$buyer->name} закреплён за другим менеджером.");
            }
        }
    }

    /** Цена по прайсу = цена брони → цена помещения → введённая вручную. У аренды цены нет. */
    private function quote(DealInput $input, Project $project): ?DealQuote
    {
        if ($input->kind === DealKind::Lease) {
            return null;
        }

        $listPrice = $input->booking?->price ?? $input->unit->price ?? $input->listPrice;
        if ($listPrice === null) {
            throw new ActionRefused('У помещения нет цены по прайсу — укажите её.');
        }
        if ($listPrice < 1) {
            throw new ActionRefused('Цена по прайсу должна быть больше нуля.');
        }

        $quote = $this->pricing->quote($listPrice, $input->payment, $project->full_pay_discount, $input->discountType, $input->discountValue);
        if ($quote->listPrice - $quote->standardDiscount - $quote->ownDiscount < 1) {
            throw new ActionRefused('Скидка больше цены.');
        }
        if ($input->payment === PaymentMethod::Installment && $input->downPayment > $quote->finalPrice) {
            throw new ActionRefused('Первый взнос больше итоговой цены.');
        }

        return $quote;
    }

    /** Условия сделки: поля, которые к виду сделки или способу оплаты не относятся, — пустые. */
    private function terms(DealInput $input, ?DealQuote $quote, Project $project): array
    {
        $note = trim((string) $input->note);
        $terms = [
            'deal_date' => $input->date->toDateString(),
            'note' => $note === '' ? null : $note,
            'list_price' => null, 'payment' => null, 'full_pay_discount' => null, 'standard_discount' => null,
            'discount_type' => null, 'discount_value' => null, 'own_discount' => null, 'final_price' => null,
            'down_payment' => null, 'installment_months' => null,
            'lease_rate' => null, 'lease_from' => null, 'lease_to' => null,
        ];

        if ($input->kind === DealKind::Lease) {
            return array_merge($terms, [
                'lease_rate' => $input->leaseRate,
                'lease_from' => $input->leaseFrom->toDateString(),
                'lease_to' => $input->leaseTo->toDateString(),
            ]);
        }

        $installment = $input->payment === PaymentMethod::Installment;

        return array_merge($terms, [
            'list_price' => $quote->listPrice,
            'payment' => $input->payment,
            'full_pay_discount' => $input->payment === PaymentMethod::Full ? $project->full_pay_discount : null,
            'standard_discount' => $quote->standardDiscount,
            'discount_type' => $input->discountValue === null ? null : $input->discountType,
            'discount_value' => $input->discountValue,
            'own_discount' => $quote->ownDiscount,
            'final_price' => $quote->finalPrice,
            'down_payment' => $installment ? $input->downPayment : null,
            'installment_months' => $installment ? $input->months : null,
        ]);
    }

    /** Сделка уже действует: помещение «Продано» / «Сдано», бронь перешла в сделку, заявки покупателей — «Сделка». */
    private function activate(Deal $deal, Unit $unit, ?Booking $booking, User $by): void
    {
        if ($booking !== null) {
            $booking->update(['status' => BookingStatus::Converted, 'closed_at' => now()->startOfSecond()]);
        }
        $this->statuses->apply($unit, $deal->kind === DealKind::Sale ? UnitStatus::Sold : UnitStatus::Leased, $by, "Сделка №{$deal->id}");
        $this->funnel->onDealActive($deal);
        DealActivated::dispatch($deal);
    }

    /**
     * @param  list<int>  $ids  по возрастанию
     * @return Collection<int, Client>
     */
    private function lockClients(array $ids): Collection
    {
        $clients = Client::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        if ($clients->count() !== count($ids)) {
            throw new ActionRefused('Покупатель не найден.');
        }

        return $clients;
    }

    /** @return array{0: Unit, 1: Deal} */
    private function lockPending(Deal $deal): array
    {
        $unit = Unit::whereKey($deal->unit_id)->lockForUpdate()->firstOrFail();
        $fresh = Deal::whereKey($deal->id)->lockForUpdate()->firstOrFail();
        if ($fresh->status !== DealStatus::Pending) {
            throw new ActionRefused('Сделка не на согласовании.');
        }

        return [$unit, $fresh];
    }

    private function checkDirector(User $by): void
    {
        if (! $by->isDirector()) {
            throw new ActionRefused('Решение по сделке принимает руководитель.');
        }
    }
}
