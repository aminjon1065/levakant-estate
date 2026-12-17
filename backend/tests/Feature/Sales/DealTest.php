<?php

use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DealType;
use App\Enums\DepositMethod;
use App\Enums\DiscountType;
use App\Enums\LeadStatus;
use App\Enums\PaymentMethod;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Events\DealActivated;
use App\Events\DealSubmitted;
use App\Exceptions\ActionRefused;
use App\Filament\Resources\Activities\ActivityPresenter;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Unit;
use App\Services\Bookings\BookingService;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealService;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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

it('sells from a booking at the booking price and closes everything', function () {
    Event::fake([DealActivated::class]);
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $b = app(BookingService::class)->create($this->unit, $this->client, $this->m);
    app(BookingService::class)->recordDeposit($b, 5000, now(), DepositMethod::Cash, $this->m);
    $this->unit->update(['custom_price' => $b->price + 100000]);
    $deal = $this->deals->create(($this->sale)(['booking' => $b->fresh()]), $this->m);
    expect($deal->status)->toBe(DealStatus::Active)
        ->and($deal->list_price)->toBe($b->price)
        ->and($deal->final_price)->toBe($b->price - (int) round($b->price * 5 / 100))
        ->and($deal->deposit)->toBe(5000)
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold)
        ->and($b->fresh()->status)->toBe(BookingStatus::Converted)
        ->and($lead->fresh()->status)->toBe(LeadStatus::Deal);
    Event::assertDispatched(DealActivated::class);
});

it('sends an own discount over the limit for approval and holds the unit', function () {
    Event::fake([DealSubmitted::class]);
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    expect($deal->status)->toBe(DealStatus::Pending)
        ->and($deal->approval_reasons)->toBe(['discount_over_limit'])
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Reserved);
    Event::assertDispatched(DealSubmitted::class);
    $this->deals->approve($deal, director());
    expect($deal->fresh()->status)->toBe(DealStatus::Active)->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('returns the unit to where it was after a rejection', function () {
    $free = $this->deals->create(($this->sale)(['discountType' => DiscountType::Percent, 'discountValue' => 3]), $this->m);
    expect(fn () => $this->deals->reject($free, '', director()))->toThrow(ActionRefused::class);
    $this->deals->reject($free, 'Скидка велика', director());
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free);

    $b = app(BookingService::class)->create($this->unit, $this->client, $this->m);
    $held = $this->deals->create(($this->sale)(['booking' => $b, 'discountType' => DiscountType::Percent, 'discountValue' => 3]), $this->m);
    $this->deals->reject($held, 'Нет', director());
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved)->and($b->fresh()->status)->toBe(BookingStatus::Active);
});

it('lets only the director decide', function () {
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1]), $this->m);
    expect(fn () => $this->deals->approve($deal, $this->m))->toThrow(ActionRefused::class);
});

it('sends priceless lots and leases for approval, but not the director\'s', function () {
    $lot = Unit::where('type', 'commercial')->whereNull('price')->firstOrFail();
    $lot->update(['deal_type' => DealType::SaleOrLease]);
    $priced = $this->deals->create(($this->sale)(['unit' => $lot, 'listPrice' => 900000]), $this->m);
    expect($priced->approval_reasons)->toBe(['no_list_price']);
    $this->deals->reject($priced, 'нет', director());

    $lease = ($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 12000,
        'leaseFrom' => today(), 'leaseTo' => today()->addYear()]);
    $pending = $this->deals->create($lease, $this->m);
    expect($pending->approval_reasons)->toBe(['lease']);
    $this->deals->reject($pending, 'нет', director());
    $d = $this->deals->create($lease, director());
    expect($d->status)->toBe(DealStatus::Active)->and($lot->fresh()->status)->toBe(UnitStatus::Leased);
});

it('checks installment terms', function () {
    $low = $this->deals->create(($this->sale)(['payment' => PaymentMethod::Installment, 'downPayment' => 1000, 'months' => 9]), $this->m);
    expect($low->approval_reasons)->toBe(['down_payment_below_min', 'months_not_allowed']);
});

it('refuses what the rules forbid', function () {
    expect(fn () => $this->deals->create(($this->sale)(['kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 1,
            'leaseFrom' => today(), 'leaseTo' => today()->addMonth()]), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->create(($this->sale)(['buyerIds' => [clientWith('+992900000009', manager())->id]]), $this->m))->toThrow(ActionRefused::class);
    app(BookingService::class)->create($this->unit, clientWith('+992900000008', $this->m), $this->m);
    expect(fn () => $this->deals->create(($this->sale)(), $this->m))->toThrow(ActionRefused::class, 'из брони');
});

it('moves leads of every buyer to deal', function () {
    $co = clientWith('+992900000007', $this->m, 'Мадина');
    $coLead = Lead::factory()->for($co)->create(['status' => LeadStatus::New]);
    $this->deals->create(($this->sale)(['buyerIds' => [$this->client->id, $co->id]]), $this->m);
    expect($coLead->fresh()->status)->toBe(LeadStatus::Deal);
});

it('lets the database refuse two live deals for one unit', function () {
    $deal = $this->deals->create(($this->sale)(), $this->m);
    expect(fn () => DB::table('deals')->insert(Arr::except($deal->getRawOriginal(), ['id', 'live_unit_id'])))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps a lot with history from being deleted', function () {
    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $b = app(BookingService::class)->create($lot, $this->client, $d = director());
    app(BookingService::class)->cancel($b, 'тест', $d);
    expect($lot->fresh()->status)->toBe(UnitStatus::Free)->and($d->can('delete', $lot->fresh()))->toBeFalse();
});

// Сверх брифа: решения контроллера (R10) и отказ снять бронь с живой сделкой.

it('refuses a second deal on a unit as a rule, not a database error', function () {
    $b = app(BookingService::class)->create($this->unit, $this->client, $this->m);
    $this->deals->create(($this->sale)(['booking' => $b, 'discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    expect(fn () => $this->deals->create(($this->sale)(['booking' => $b]), $this->m))->toThrow(ActionRefused::class, 'уже есть сделка');
});

it('keeps a booking with a pending deal from being cancelled or expired', function () {
    $b = app(BookingService::class)->create($this->unit, $this->client, $this->m);
    $this->deals->create(($this->sale)(['booking' => $b, 'discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    expect(fn () => app(BookingService::class)->cancel($b, 'Передумал', director()))->toThrow(ActionRefused::class, 'Сначала решите сделку');
    $this->travel(8)->days();
    expect(fn () => app(BookingService::class)->expire($b))->toThrow(ActionRefused::class, 'Сначала решите сделку')
        ->and($b->fresh()->status)->toBe(BookingStatus::Active);
});

it('refuses discounts and down payments out of bounds', function () {
    $price = $this->unit->price;
    expect(fn () => $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => -1]), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->create(($this->sale)(['discountType' => DiscountType::Percent, 'discountValue' => 101]), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => $price]), director()))->toThrow(ActionRefused::class, 'Скидка больше цены')
        ->and(fn () => $this->deals->create(($this->sale)(['payment' => PaymentMethod::Installment, 'downPayment' => 0, 'months' => 12]), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->create(($this->sale)(['payment' => PaymentMethod::Installment, 'downPayment' => $price + 1, 'months' => 12]), $this->m))->toThrow(ActionRefused::class);
    expect(Deal::count())->toBe(0)->and($this->unit->fresh()->status)->toBe(UnitStatus::Free);
});

it('signs a manager\'s deal to that manager and gives them unassigned buyers', function () {
    $other = manager('Другой');
    expect(fn () => $this->deals->create(($this->sale)(['manager' => $other]), $this->m))->toThrow(ActionRefused::class);
    $co = clientWith('+992900000005', name: 'Мадина');
    $deal = $this->deals->create(($this->sale)(['manager' => $other, 'buyerIds' => [$this->client->id, $co->id]]), director());
    expect($co->fresh()->manager_id)->toBe($other->id)
        ->and($this->client->fresh()->manager_id)->toBe($this->m->id)
        ->and($deal->manager_id)->toBe($other->id)
        ->and($deal->primaryBuyer()->id)->toBe($this->client->id);
});

it('takes a discount type without a size as no discount', function () {
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount]), $this->m);
    expect($deal->status)->toBe(DealStatus::Active)->and($deal->own_discount)->toBe(0)->and($deal->discount_type)->toBeNull();
});

it('writes the deal to the journal in plain words', function () {
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $log = Activity::forSubject($deal)->sole();
    $lines = ActivityPresenter::changes($log);
    expect(ActivityPresenter::object($log))->toBe("Сделка №{$deal->id}, 5-07")
        ->and($lines)->toContain('Статус: — → На согласовании')
        ->and($lines)->toContain('Причины согласования: — → Скидка сверх лимита')
        ->and($lines)->toContain('Своя скидка: — → '.Money::format(1000))
        ->and($lines)->toContain('Дата сделки: — → '.today()->format('d.m.Y'))
        ->and($lines)->toContain('Способ оплаты: — → Сразу');
});

it('refuses a deal manager who is not a manager or whose access is closed, but keeps the current one on edit', function () {
    $d = director();
    $blocked = manager('Борис');
    $blocked->forceFill(['blocked_at' => now()])->save();

    expect(fn () => $this->deals->create(($this->sale)(['manager' => $blocked]), $d))->toThrow(ActionRefused::class, 'закрыт доступ');
    expect(fn () => $this->deals->create(($this->sale)(['manager' => $d]), $d))->toThrow(ActionRefused::class, 'только менеджер');
    expect(Deal::count())->toBe(0);

    $deal = $this->deals->create(($this->sale)(), $d);
    $this->m->forceFill(['blocked_at' => now()])->save();
    $this->deals->update($deal, ($this->sale)(['manager' => $this->m->fresh()]), $d);
    expect($deal->fresh()->manager_id)->toBe($this->m->id);
    expect(fn () => $this->deals->update($deal->fresh(), ($this->sale)(['manager' => $blocked]), $d))->toThrow(ActionRefused::class, 'закрыт доступ');
    expect(fn () => $this->deals->update($deal->fresh(), ($this->sale)(['manager' => $d]), $d))->toThrow(ActionRefused::class, 'только менеджер');
});
