<?php

use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DealType;
use App\Enums\DiscountType;
use App\Enums\LeadStatus;
use App\Enums\PaymentMethod;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Activities\ActivityPresenter;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\Unit;
use App\Services\Bookings\BookingService;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealService;
use App\Support\SalesAccess;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedSales();
    // seedSales() заводит только квартиры: лот «по запросу» на 1 этаже (ставки коммерции там нет).
    Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'rooms' => null, 'area' => 80.5, 'price_area' => 80.5, 'deal_type' => DealType::SaleOrLease]);
    $this->unit = Unit::firstWhere('code', '5-07');
    $this->m = manager();
    $this->client = clientWith(manager: $this->m);
    $this->deals = app(DealService::class);
    $this->sale = fn (array $o = []) => new DealInput(...array_merge([
        'unit' => $this->unit, 'buyerIds' => [$this->client->id], 'primaryBuyerId' => $this->client->id,
        'manager' => $this->m, 'date' => today(), 'kind' => DealKind::Sale, 'payment' => PaymentMethod::Full,
    ], $o));
});

it('activates a pending deal once its author drops the discount', function () {
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $this->deals->update($deal, ($this->sale)(), $this->m);
    expect($deal->fresh()->status)->toBe(DealStatus::Active)->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('keeps other managers and the author of an active deal out of edits', function () {
    $pending = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    expect(fn () => $this->deals->update($pending, ($this->sale)(), manager()))->toThrow(ActionRefused::class);
    $this->deals->approve($pending, director());
    expect(fn () => $this->deals->update($pending->fresh(), ($this->sale)(['note' => 'x']), $this->m))->toThrow(ActionRefused::class);
});

it('lets the director correct an active deal on the record', function () {
    $deal = $this->deals->create(($this->sale)(), $this->m);
    $co = clientWith('+992900000006', $this->m, 'Мадина');
    $this->deals->update($deal, ($this->sale)(['date' => today()->subDay(), 'buyerIds' => [$this->client->id, $co->id],
        'discountType' => DiscountType::Percent, 'discountValue' => 10]), director());
    expect($deal->fresh()->status)->toBe(DealStatus::Active)
        ->and($deal->fresh()->buyers)->toHaveCount(2)
        ->and(Activity::forSubject($deal)->where('event', 'buyers_changed')->exists())->toBeTrue()
        ->and(Activity::forSubject($deal)->where('event', 'updated')->exists())->toBeTrue();
});

it('terminates with a reason, frees the unit and reopens leads', function () {
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $deal = $this->deals->create(($this->sale)(), $this->m);
    expect(fn () => $this->deals->terminate($deal, 'x', $this->m))->toThrow(ActionRefused::class);
    $this->deals->terminate($deal, 'Клиент отказался', director());
    expect($deal->fresh()->status)->toBe(DealStatus::Terminated)
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Free)
        ->and($lead->fresh()->status)->toBe(LeadStatus::InProgress);
});

it('ends a lease on the director\'s word', function () {
    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $lot->update(['deal_type' => DealType::Lease]);
    $deal = $this->deals->create(($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 12000,
        'leaseFrom' => today()->subYear(), 'leaseTo' => today()->subDay()]), director());
    expect($deal->leaseEnded())->toBeTrue();
    $this->deals->extendLease($deal, today()->addYear(), director());
    expect($deal->fresh()->leaseEnded())->toBeFalse();
    $this->deals->completeLease($deal->fresh(), director());
    expect($deal->fresh()->status)->toBe(DealStatus::Completed)->and($lot->fresh()->status)->toBe(UnitStatus::Free);
});

// Сверх брифа: решения контроллера (R11, R12), проверки из разбора задачи 6 и правила правки.

it('takes a percent discount exactly at the limit without approval', function () {
    $this->unit->project->update(['manager_discount_limit' => 2]);
    // После скидки за оплату сразу — 419 525; 2 % от неё — 8 390,5, своя скидка округляется вверх.
    $other = Unit::firstWhere('code', '5-08');
    foreach ([$this->unit, $other] as $unit) {
        $unit->update(['custom_price' => 441605]);
    }
    $at = $this->deals->create(($this->sale)(['discountType' => DiscountType::Percent, 'discountValue' => 2]), $this->m);
    $over = $this->deals->create(($this->sale)(['unit' => $other, 'discountType' => DiscountType::Percent, 'discountValue' => 3]), $this->m);
    expect($at->status)->toBe(DealStatus::Active)
        ->and($at->own_discount)->toBe(8391)
        ->and($over->status)->toBe(DealStatus::Pending)
        ->and($over->approval_reasons)->toBe(['discount_over_limit']);
});

it('approves only while the booking is active and the unit is held', function () {
    $b = app(BookingService::class)->create($this->unit, $this->client, $this->m);
    $deal = $this->deals->create(($this->sale)(['booking' => $b, 'discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    // Мимо сервисов: так проверяется сама защита одобрения.
    Booking::whereKey($b->id)->update(['status' => BookingStatus::Cancelled->value]);
    expect(fn () => $this->deals->approve($deal, director()))->toThrow(ActionRefused::class);
    Booking::whereKey($b->id)->update(['status' => BookingStatus::Active->value]);
    Unit::whereKey($this->unit->id)->update(['status' => UnitStatus::Free->value]);
    expect(fn () => $this->deals->approve($deal, director()))->toThrow(ActionRefused::class)
        ->and($deal->fresh()->status)->toBe(DealStatus::Pending);
});

it('needs a quote to judge a sale', function () {
    expect(fn () => $this->deals->approvalReasons(($this->sale)(), null, $this->unit->project))->toThrow(LogicException::class);
});

it('keeps the price, area and discounts of the deal\'s moment on edit', function () {
    $deal = $this->deals->create(($this->sale)(), director());
    $list = $deal->list_price;
    $this->unit->update(['custom_price' => $list + 100000, 'area' => 99.99]);
    $this->unit->project->update(['full_pay_discount' => 10]);
    $this->deals->update($deal, ($this->sale)(['note' => 'Опечатка в дате']), director());
    expect($deal->fresh())->list_price->toBe($list)->full_pay_discount->toBe(5)->area->toBe($deal->area);

    // Оплата сменилась на «Сразу» — скидка за оплату сразу берётся из нынешних настроек.
    $this->deals->update($deal, ($this->sale)(['payment' => PaymentMethod::Installment, 'downPayment' => 100000, 'months' => 12]), director());
    expect($deal->fresh())->full_pay_discount->toBeNull()->standard_discount->toBe(0);
    $this->deals->update($deal, ($this->sale)(), director());
    expect($deal->fresh())->list_price->toBe($list)->full_pay_discount->toBe(10)
        ->standard_discount->toBe((int) round($list * 10 / 100));
});

it('keeps a hand-entered list price for approval after the lot gets a catalog price', function () {
    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $deal = $this->deals->create(($this->sale)(['unit' => $lot, 'listPrice' => 900000]), $this->m);
    expect($deal->manual_list_price)->toBeTrue()
        ->and(ActivityPresenter::changes(Activity::forSubject($deal)->sole()))->toContain('Цена введена вручную: — → да');

    $lot->update(['custom_price' => 1000000]);
    $this->deals->update($deal, ($this->sale)(['unit' => $lot, 'note' => 'Позвонить в пятницу']), $this->m);
    expect($deal->fresh())->status->toBe(DealStatus::Pending)->approval_reasons->toBe(['no_list_price'])->list_price->toBe(900000)
        ->and($lot->fresh()->status)->toBe(UnitStatus::Reserved);

    $this->deals->update($deal, ($this->sale)(['unit' => $lot, 'listPrice' => 950000]), director());
    expect($deal->fresh())->status->toBe(DealStatus::Pending)->list_price->toBe(950000);
    $this->deals->approve($deal, director());
    $this->deals->update($deal->fresh(), ($this->sale)(['unit' => $lot, 'listPrice' => 960000]), director());
    expect($deal->fresh())->status->toBe(DealStatus::Active)->list_price->toBe(960000)->manual_list_price->toBeTrue();
});

it('prices a pending lease turned into a sale as a new sale', function () {
    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $deal = $this->deals->create(($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 12000,
        'leaseFrom' => today(), 'leaseTo' => today()->addYear()]), $this->m);
    expect($deal->manual_list_price)->toBeFalse();
    $this->deals->update($deal, ($this->sale)(['unit' => $lot, 'listPrice' => 900000]), $this->m);
    expect($deal->fresh())->kind->toBe(DealKind::Sale)->list_price->toBe(900000)->manual_list_price->toBeTrue()
        ->approval_reasons->toBe(['no_list_price']);
});

it('judges a pending deal by its author, whoever edits it', function () {
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $this->deals->update($deal, ($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 2000]), director());
    expect($deal->fresh())->status->toBe(DealStatus::Pending)->own_discount->toBe(2000)->approval_reasons->toBe(['discount_over_limit'])
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Reserved);
});

it('moves leads with the buyers of an active deal and names them in the journal', function () {
    $co = clientWith('+992900000006', $this->m, 'Мадина');
    $coLead = Lead::factory()->for($co)->create(['status' => LeadStatus::InProgress]);
    $deal = $this->deals->create(($this->sale)(['buyerIds' => [$this->client->id, $co->id]]), $this->m);
    $other = clientWith('+992900000007', name: 'Рустам');
    $otherLead = Lead::factory()->for($other)->create(['status' => LeadStatus::New]);

    $this->deals->update($deal, ($this->sale)(['buyerIds' => [$this->client->id, $other->id], 'primaryBuyerId' => $other->id]), director());
    expect($coLead->fresh()->status)->toBe(LeadStatus::InProgress)
        ->and($otherLead->fresh()->status)->toBe(LeadStatus::Deal)
        ->and($other->fresh()->manager_id)->toBe($this->m->id)
        ->and($deal->fresh()->primaryBuyer()->id)->toBe($other->id);

    $log = Activity::forSubject($deal)->where('event', 'buyers_changed')->sole();
    expect($log->properties['from'])->toBe([$this->client->id, $co->id])
        ->and($log->properties['to'])->toBe([$this->client->id, $other->id])
        ->and(ActivityPresenter::changes($log))->toBe(['Покупатели: Фарход, Мадина → Фарход, Рустам', 'Основной покупатель: Фарход → Рустам']);
    $co->update(['erased_at' => now()]);
    expect(ActivityPresenter::changes($log)[0])->toBe('Покупатели: Фарход, удалённый клиент → Фарход, Рустам');

    $this->deals->update($deal->fresh(), ($this->sale)(['buyerIds' => [$this->client->id, $other->id], 'primaryBuyerId' => $other->id, 'note' => 'x']), director());
    expect(Activity::forSubject($deal)->where('event', 'buyers_changed')->count())->toBe(1);
});

it('sends leads back to a live booking, but not while another deal holds them', function () {
    $co = clientWith('+992900000006', $this->m, 'Мадина');
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $coLead = Lead::factory()->for($co)->create(['status' => LeadStatus::InProgress]);
    $deal = $this->deals->create(($this->sale)(['buyerIds' => [$this->client->id, $co->id]]), $this->m);
    $this->deals->create(($this->sale)(['unit' => Unit::firstWhere('code', '5-08')]), $this->m);
    app(BookingService::class)->create(Unit::firstWhere('code', '5-09'), $co, $this->m);

    expect(fn () => $this->deals->terminate($deal, '   ', director()))->toThrow(ActionRefused::class);
    $this->deals->terminate($deal, 'Клиенты отказались', director());
    expect($lead->fresh()->status)->toBe(LeadStatus::Deal)
        ->and($coLead->fresh()->status)->toBe(LeadStatus::Booked)
        ->and($deal->fresh()->end_reason)->toBe('Клиенты отказались')
        ->and($deal->fresh()->ended_at)->not->toBeNull()
        ->and(fn () => $this->deals->terminate($deal->fresh(), 'Ещё раз', director()))->toThrow(ActionRefused::class);
});

it('extends and completes only an active lease, on the director\'s word', function () {
    $sale = $this->deals->create(($this->sale)(), $this->m);
    expect(fn () => $this->deals->extendLease($sale, today()->addYear(), director()))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->completeLease($sale, director()))->toThrow(ActionRefused::class);

    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $lease = $this->deals->create(($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 12000,
        'leaseFrom' => today()->subMonth(), 'leaseTo' => today()->addMonth()]), director());
    expect(fn () => $this->deals->extendLease($lease, today()->addYear(), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->extendLease($lease, today()->subMonth(), director()))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->completeLease($lease, $this->m))->toThrow(ActionRefused::class)
        ->and($lease->fresh()->lease_to->toDateString())->toBe(today()->addMonth()->toDateString())
        ->and($lot->fresh()->status)->toBe(UnitStatus::Leased);
});

it('keeps the unit and kind of a deal and closes finished deals to edits', function () {
    $deal = $this->deals->create(($this->sale)(), $this->m);
    expect(fn () => $this->deals->update($deal, ($this->sale)(['unit' => Unit::firstWhere('code', '5-08')]), director()))
        ->toThrow(ActionRefused::class, 'Помещение');

    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $lotSale = $this->deals->create(($this->sale)(['unit' => $lot, 'listPrice' => 900000]), director());
    expect(fn () => $this->deals->update($lotSale, ($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null,
        'leaseRate' => 12000, 'leaseFrom' => today(), 'leaseTo' => today()->addYear()]), director()))->toThrow(ActionRefused::class, 'Вид');

    $this->deals->terminate($deal, 'Нет', director());
    expect(fn () => $this->deals->update($deal->fresh(), ($this->sale)(['note' => 'x']), director()))->toThrow(ActionRefused::class)
        ->and(SalesAccess::canEditDeal(director(), $deal->fresh()))->toBeFalse();
});
