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
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Порядок блокировок во всех действиях: помещение → сделка → бронь → строки deal_buyers сделки → покупатели
 * по возрастанию id → заявки (так же, как в BookingService и LeadFunnel). Решения принимаются по перечитанным
 * строкам, обычные (неблокирующие) чтения идут только после блокировок. Покупателей сделки читаем блокирующим
 * чтением: обычное сложило бы снимок транзакции (REPEATABLE READ) раньше блокировки клиентов, а по этому снимку
 * LeadFunnel решает, куда вернуть заявки.
 *
 * У самой новой сделки это чтение держит и промежуток индекса deal_buyers за её строками, а create вставляет туда
 * строки уже после блокировки своих клиентов. При общем покупателе две транзакции изредка блокируют друг друга;
 * MySQL прерывает одну, и Laravel повторяет её (до ATTEMPTS раз). Повтор безопасен: каждая попытка заново читает
 * и пишет всё внутри замыкания, а при откате пропадают и её записи, и события «после фиксации».
 */
class DealService
{
    /** Попыток транзакции при взаимной блокировке. */
    private const ATTEMPTS = 3;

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
            [$listPrice, $manual] = $this->listPrice($input);
            $quote = $this->quote($input, $listPrice, $project->full_pay_discount);
            $reasons = $by->isDirector() ? [] : $this->approvalReasons($input, $quote, $project, $manual);

            try {
                $deal = Deal::create(array_merge($this->terms($input, $quote, $project->full_pay_discount, $manual), [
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
            $deal->buyers()->attach($this->buyerRows($buyerIds, $input->primaryBuyerId));
            $this->assignBuyers($buyers, $input->manager);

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
        }, self::ATTEMPTS);
    }

    public function approve(Deal $deal, User $by): void
    {
        $this->checkDirector($by);

        DB::transaction(function () use ($deal, $by) {
            [$unit, $fresh] = $this->lockPending($deal);
            $booking = $fresh->booking_id === null ? null : Booking::whereKey($fresh->booking_id)->lockForUpdate()->firstOrFail();
            $this->lockClients(array_keys($this->lockBuyers($fresh)));

            $this->activatePending($fresh, $unit, $booking, $by, ['decided_by' => $by->id, 'decided_at' => now()->startOfSecond()]);
            $deal->setRawAttributes($fresh->getAttributes(), true);
        }, self::ATTEMPTS);
    }

    public function reject(Deal $deal, string $reason, User $by): void
    {
        $this->checkDirector($by);
        $reason = $this->checkReason($reason);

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
        }, self::ATTEMPTS);
    }

    /**
     * Правка: помещение и бронь не меняются, цена и площадь — на момент сделки (см. listPrice).
     * На согласовании причины считаются заново как для автора сделки; не осталось — сделка начинает действовать.
     * Действующую правит только руководитель: статус не меняется, причины не считаются.
     */
    public function update(Deal $deal, DealInput $input, User $by): void
    {
        DB::transaction(function () use ($deal, $input, $by) {
            [$unit, $fresh] = $this->lockDeal($deal);
            if (! SalesAccess::canEditDeal($by, $fresh)) {
                throw new ActionRefused($by->isManager() && $fresh->status === DealStatus::Active
                    ? 'Действующую сделку правит только руководитель.'
                    : 'Эту сделку править нельзя.');
            }
            if ($input->unit->id !== $fresh->unit_id) {
                throw new ActionRefused('Помещение сделки менять нельзя.');
            }
            if ($input->booking !== null && $input->booking->id !== $fresh->booking_id) {
                throw new ActionRefused('Бронь сделки менять нельзя.');
            }
            $active = $fresh->status === DealStatus::Active;
            if ($active && $input->kind !== $fresh->kind) {
                throw new ActionRefused('Вид действующей сделки менять нельзя — расторгните её и оформите новую.');
            }
            $buyerIds = $this->checkInput($input, $by, $fresh->manager_id);

            $booking = $fresh->booking_id === null ? null : Booking::whereKey($fresh->booking_id)->lockForUpdate()->firstOrFail();
            $before = $this->lockBuyers($fresh);
            $oldIds = array_keys($before);
            $buyers = $this->lockClients(collect($oldIds)->merge($buyerIds)->unique()->sort()->values()->all())
                ->whereIn('id', $buyerIds);

            if ($booking !== null && ! in_array($booking->client_id, $buyerIds, true)) {
                throw new ActionRefused('Клиент брони должен быть среди покупателей.');
            }
            $this->checkKind($unit, $input->kind);
            // Права — как при оформлении, но только на добавленных: прежние покупатели уже проверены.
            $this->checkBuyers($buyers->whereNotIn('id', $oldIds), $by);

            $input = new DealInput(...array_merge(get_object_vars($input), ['unit' => $unit, 'booking' => $booking]));
            $project = $unit->project;
            $fullPay = $this->fullPayDiscount($project, $fresh);
            [$listPrice, $manual] = $this->listPrice($input, $fresh);
            $quote = $this->quote($input, $listPrice, $fullPay);
            $changes = array_merge($this->terms($input, $quote, $fullPay, $manual), [
                'manager_id' => $input->manager->id,
                'kind' => $input->kind,
            ]);

            $this->syncBuyers($fresh, $before, $buyerIds, $input->primaryBuyerId, $by);
            $this->assignBuyers($buyers, $input->manager);

            if ($active) {
                $fresh->update($changes);
                $this->funnel->onBuyersChanged($fresh, array_values(array_diff($buyerIds, $oldIds)), array_values(array_diff($oldIds, $buyerIds)));
            } else {
                $reasons = $fresh->creator->isDirector() ? [] : $this->approvalReasons($input, $quote, $project, $manual);
                $changes['approval_reasons'] = array_map(fn (ApprovalReason $r) => $r->value, $reasons);
                if ($reasons === []) {
                    $this->activatePending($fresh, $unit, $booking, $by, $changes);
                } else {
                    $fresh->update(array_merge($changes, ['deposit' => $booking !== null ? $booking->deposit_amount : $fresh->deposit]));
                }
            }

            $deal->setRawAttributes($fresh->getAttributes(), true);
            $deal->unsetRelation('buyers');
        }, self::ATTEMPTS);
    }

    /** Помещение — «Свободно», бронь остаётся «перешла в сделку»: задаток и возвраты в этапе 2 — заметкой. */
    public function terminate(Deal $deal, string $reason, User $by): void
    {
        if (! $by->isDirector()) {
            throw new ActionRefused('Расторгнуть может только руководитель.');
        }
        $reason = $this->checkReason($reason);

        DB::transaction(function () use ($deal, $reason, $by) {
            [$unit, $fresh] = $this->lockDeal($deal);
            if ($fresh->status !== DealStatus::Active) {
                throw new ActionRefused('Расторгнуть можно только действующую сделку.');
            }
            $this->lockClients(array_keys($this->lockBuyers($fresh)));

            $fresh->update(['status' => DealStatus::Terminated, 'ended_at' => now()->startOfSecond(), 'end_reason' => $reason]);
            $this->statuses->apply($unit, UnitStatus::Free, $by, "Сделка расторгнута: {$reason}");
            $this->funnel->onDealTerminated($fresh);
            $deal->setRawAttributes($fresh->getAttributes(), true);
        }, self::ATTEMPTS);
    }

    /** Новая дата «по» действующей аренды; пишется в журнал как правка сделки. */
    public function extendLease(Deal $deal, CarbonInterface $leaseTo, User $by): void
    {
        if (! $by->isDirector()) {
            throw new ActionRefused('Продлить аренду может только руководитель.');
        }

        DB::transaction(function () use ($deal, $leaseTo) {
            [, $fresh] = $this->lockActiveLease($deal);
            if ($leaseTo->toDateString() <= $fresh->lease_from->toDateString()) {
                throw new ActionRefused('Дата «по» должна быть позже даты «с».');
            }

            $fresh->update(['lease_to' => $leaseTo->toDateString()]);
            $deal->setRawAttributes($fresh->getAttributes(), true);
        }, self::ATTEMPTS);
    }

    /** Аренда завершена, лот снова «Свободно». Заявки остаются «Сделка»: сделка состоялась. */
    public function completeLease(Deal $deal, User $by): void
    {
        if (! $by->isDirector()) {
            throw new ActionRefused('Завершить аренду может только руководитель.');
        }

        DB::transaction(function () use ($deal, $by) {
            [$unit, $fresh] = $this->lockActiveLease($deal);
            $fresh->update(['status' => DealStatus::Completed, 'ended_at' => now()->startOfSecond()]);
            $this->statuses->apply($unit, UnitStatus::Free, $by, "Аренда по сделке №{$fresh->id} завершена");
            $deal->setRawAttributes($fresh->getAttributes(), true);
        }, self::ATTEMPTS);
    }

    /**
     * Почему сделку менеджера должен одобрить руководитель. Для руководителя не вызывается.
     * У аренды цены нет: $quote — null, причина одна — «аренда».
     * $manualListPrice — цена по прайсу введена вручную; не передан — как при оформлении (у брони и помещения цены нет).
     *
     * @return list<ApprovalReason>
     */
    public function approvalReasons(DealInput $input, ?DealQuote $quote, Project $project, ?bool $manualListPrice = null): array
    {
        if ($input->kind === DealKind::Lease) {
            return [ApprovalReason::Lease];
        }
        if ($quote === null) {
            throw new LogicException('Для продажи нужен расчёт цены.');
        }

        $reasons = [];
        if ($manualListPrice ?? $this->listPrice($input)[1]) {
            $reasons[] = ApprovalReason::NoListPrice;
        }
        $overLimit = match ($input->discountValue === null ? null : $input->discountType) {
            // Процент сверяется с лимитом как введён: округление суммы не должно делать скидку «сверх лимита».
            DiscountType::Percent => $input->discountValue > $project->manager_discount_limit,
            DiscountType::Amount => $quote->ownDiscount * 100 > ($quote->listPrice - $quote->standardDiscount) * $project->manager_discount_limit,
            null => false,
        };
        if ($overLimit) {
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
     * $currentManagerId — кто ведёт сделку сейчас (при правке): его можно оставить, даже если доступ ему уже закрыли.
     *
     * @return list<int> покупатели без повторов, по возрастанию id
     */
    private function checkInput(DealInput $input, User $by, ?int $currentManagerId = null): array
    {
        if (! $by->isDirector() && ! $by->isManager()) {
            throw new ActionRefused('Оформлять сделки могут только менеджеры и руководитель.');
        }
        if ($by->isManager() && $input->manager->id !== $by->id) {
            throw new ActionRefused('Менеджер оформляет сделку только на себя.');
        }
        if ($input->manager->id !== $currentManagerId) {
            SalesAccess::assertAssignable($input->manager);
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

    /** У аренды цены нет. */
    private function quote(DealInput $input, ?int $listPrice, int $fullPayDiscount): ?DealQuote
    {
        if ($input->kind === DealKind::Lease) {
            return null;
        }

        if ($listPrice === null) {
            throw new ActionRefused('У помещения нет цены по прайсу — укажите её.');
        }
        if ($listPrice < 1) {
            throw new ActionRefused('Цена по прайсу должна быть больше нуля.');
        }

        $quote = $this->pricing->quote($listPrice, $input->payment, $fullPayDiscount, $input->discountType, $input->discountValue);
        if ($quote->listPrice - $quote->standardDiscount - $quote->ownDiscount < 1) {
            throw new ActionRefused('Скидка больше цены.');
        }
        if ($input->payment === PaymentMethod::Installment && $input->downPayment > $quote->finalPrice) {
            throw new ActionRefused('Первый взнос больше итоговой цены.');
        }

        return $quote;
    }

    /** Условия сделки: поля, которые к виду сделки или способу оплаты не относятся, — пустые. */
    private function terms(DealInput $input, ?DealQuote $quote, int $fullPayDiscount, bool $manualListPrice): array
    {
        $note = trim((string) $input->note);
        $terms = [
            'deal_date' => $input->date->toDateString(),
            'note' => $note === '' ? null : $note,
            'list_price' => null, 'manual_list_price' => false, 'payment' => null, 'full_pay_discount' => null, 'standard_discount' => null,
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
            'manual_list_price' => $manualListPrice,
            'payment' => $input->payment,
            'full_pay_discount' => $input->payment === PaymentMethod::Full ? $fullPayDiscount : null,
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
     * Сделка на согласовании начинает действовать (одобрение или правка без причин) — только пока её бронь
     * активна, а помещение держится в «Бронь».
     */
    private function activatePending(Deal $deal, Unit $unit, ?Booking $booking, User $by, array $changes): void
    {
        if ($booking !== null && ! $booking->isActive()) {
            throw new ActionRefused('Бронь по сделке уже закрыта.');
        }
        if ($unit->status !== UnitStatus::Reserved) {
            throw new ActionRefused('Помещение уже не в статусе «Бронь».');
        }

        $deal->update(array_merge($changes, [
            'status' => DealStatus::Active,
            'deposit' => $booking !== null ? $booking->deposit_amount : $deal->deposit,
        ]));
        $this->activate($deal, $unit, $booking, $by);
    }

    /**
     * Цена по прайсу и введена ли она вручную.
     * Оформление (и аренда на согласовании, ставшая продажей): цена брони → цена помещения → введённая.
     * Правка продажи не перечитывает помещение: ручная цена остаётся ручной и правится вводом,
     * иначе — цена брони или сохранённая в сделке. Открыт для расчёта в форме сделки: правило одно.
     *
     * @return array{0: ?int, 1: bool}
     */
    public function listPrice(DealInput $input, ?Deal $deal = null): array
    {
        if ($deal?->list_price !== null) {
            return $deal->manual_list_price
                ? [$input->listPrice ?? $deal->list_price, true]
                : [$input->booking?->price ?? $deal->list_price, false];
        }
        $catalog = $input->booking?->price ?? $input->unit->price;

        return $catalog === null ? [$input->listPrice, true] : [$catalog, false];
    }

    /**
     * Процент скидки за оплату сразу. При правке остаётся прежним; нынешняя настройка — только если оплата стала «Сразу».
     */
    public function fullPayDiscount(Project $project, ?Deal $deal = null): int
    {
        return $deal?->payment === PaymentMethod::Full && $deal->full_pay_discount !== null
            ? $deal->full_pay_discount
            : $project->full_pay_discount;
    }

    /**
     * Меняет покупателей, если поменялся состав или основной, и пишет это в журнал.
     *
     * @param  array<int, bool>  $before  id клиента => основной
     * @param  list<int>  $buyerIds
     */
    private function syncBuyers(Deal $deal, array $before, array $buyerIds, int $primaryId, User $by): void
    {
        $oldIds = array_keys($before);
        $oldPrimary = array_search(true, $before, true);
        $oldPrimary = $oldPrimary === false ? null : $oldPrimary;
        if ($oldIds === $buyerIds && $oldPrimary === $primaryId) {
            return;
        }

        $deal->buyers()->sync($this->buyerRows($buyerIds, $primaryId));
        activity()
            ->performedOn($deal)
            ->causedBy($by)
            ->event('buyers_changed')
            ->withProperties(['from' => $oldIds, 'to' => $buyerIds, 'primary_from' => $oldPrimary, 'primary_to' => $primaryId])
            ->log('Покупатели изменены');
    }

    /**
     * @param  list<int>  $buyerIds
     * @return array<int, array{is_primary: bool}>
     */
    private function buyerRows(array $buyerIds, int $primaryId): array
    {
        return collect($buyerIds)->mapWithKeys(fn (int $id) => [$id => ['is_primary' => $id === $primaryId]])->all();
    }

    /**
     * Неназначенные покупатели становятся клиентами менеджера сделки (у руководителя своих клиентов нет).
     *
     * @param  Collection<int, Client>  $buyers
     */
    private function assignBuyers(Collection $buyers, User $manager): void
    {
        if (! $manager->isManager()) {
            return;
        }
        foreach ($buyers->whereNull('manager_id') as $buyer) {
            $buyer->update(['manager_id' => $manager->id]);
        }
    }

    /**
     * Покупатели сделки блокирующим чтением: обычное сложило бы снимок транзакции до блокировки клиентов.
     *
     * @return array<int, bool> id клиента => основной, по возрастанию id
     */
    private function lockBuyers(Deal $deal): array
    {
        return DB::table('deal_buyers')->where('deal_id', $deal->id)->orderBy('client_id')->lockForUpdate()
            ->pluck('is_primary', 'client_id')
            ->map(fn ($primary) => (bool) $primary)
            ->all();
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
    private function lockDeal(Deal $deal): array
    {
        $unit = Unit::whereKey($deal->unit_id)->lockForUpdate()->firstOrFail();
        $fresh = Deal::whereKey($deal->id)->lockForUpdate()->firstOrFail();

        return [$unit, $fresh];
    }

    /** @return array{0: Unit, 1: Deal} */
    private function lockPending(Deal $deal): array
    {
        [$unit, $fresh] = $this->lockDeal($deal);
        if ($fresh->status !== DealStatus::Pending) {
            throw new ActionRefused('Сделка не на согласовании.');
        }

        return [$unit, $fresh];
    }

    /** @return array{0: Unit, 1: Deal} */
    private function lockActiveLease(Deal $deal): array
    {
        [$unit, $fresh] = $this->lockDeal($deal);
        if ($fresh->status !== DealStatus::Active || $fresh->kind !== DealKind::Lease) {
            throw new ActionRefused('Это не действующая аренда.');
        }

        return [$unit, $fresh];
    }

    private function checkReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new ActionRefused('Укажите причину.');
        }
        if (mb_strlen($reason) > 255) {
            throw new ActionRefused('Причина — не длиннее 255 знаков.');
        }

        return $reason;
    }

    private function checkDirector(User $by): void
    {
        if (! $by->isDirector()) {
            throw new ActionRefused('Решение по сделке принимает руководитель.');
        }
    }
}
