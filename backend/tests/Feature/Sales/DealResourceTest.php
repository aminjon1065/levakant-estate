<?php

use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DealType;
use App\Enums\DepositMethod;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Deals\Pages\ViewDeal;
use App\Models\Deal;
use App\Models\Unit;
use App\Models\User;
use App\Services\Bookings\BookingService;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealService;
use App\Support\Money;
use Filament\Facades\Filament;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(function () {
    seedSales();
    $this->m = manager();
    $this->unit = Unit::firstWhere('code', '5-07');
    $this->c = clientWith(manager: $this->m);
    // seedSales() заводит только квартиры: лот «продажа или аренда» без цены по прайсу.
    $this->lot = fn () => Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'rooms' => null, 'area' => 80.5,
        'price_area' => 80.5, 'deal_type' => DealType::SaleOrLease]);
    $this->sale = fn (array $o = []) => new DealInput(...array_merge([
        'unit' => $this->unit, 'buyerIds' => [$this->c->id], 'primaryBuyerId' => $this->c->id,
        'manager' => $this->m, 'date' => today(), 'kind' => DealKind::Sale, 'payment' => PaymentMethod::Full,
    ], $o));
});

it('sells from a booking through the form', function () {
    $b = app(BookingService::class)->create($this->unit, $this->c, $this->m);
    $this->actingAs($this->m);
    Livewire::withQueryParams(['booking' => $b->id])->test(CreateDeal::class)
        ->fillForm(['payment' => 'full'])->call('create')->assertHasNoFormErrors();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('sends a discounted sale for approval and lets the director approve it', function () {
    $this->actingAs($this->m);
    Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'kind' => 'sale', 'payment' => 'full',
            'discount_type' => 'amount', 'discount_value' => 1000])
        ->call('create')->assertHasNoFormErrors();
    $deal = Deal::sole();
    expect($deal->status)->toBe(DealStatus::Pending);
    livewire(ViewDeal::class, ['record' => $deal->getKey()])->assertActionHidden('approve');
    $this->actingAs(director());
    livewire(ViewDeal::class, ['record' => $deal->getKey()])->callAction('approve');
    expect($deal->fresh()->status)->toBe(DealStatus::Active);
});

it('needs a reason to reject', function () {
    $deal = app(DealService::class)->create(new DealInput(unit: $this->unit, buyerIds: [$this->c->id], primaryBuyerId: $this->c->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000), $this->m);
    $this->actingAs(director());
    livewire(ViewDeal::class, ['record' => $deal->getKey()])->callAction('reject', ['reason' => ''])->assertHasActionErrors(['reason']);
});

it('keeps a manager out of editing an active deal', function () {
    $deal = app(DealService::class)->create(new DealInput(unit: $this->unit, buyerIds: [$this->c->id], primaryBuyerId: $this->c->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full), $this->m);
    $this->actingAs($this->m)->get(DealResource::getUrl('edit', ['record' => $deal]))->assertForbidden();
});

it('fills the form from a booking', function () {
    $b = app(BookingService::class)->create($this->unit, $this->c, $this->m);
    $expected = ['unit_id' => $this->unit->id, 'buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id,
        'manager_id' => $this->m->id, 'deal_date' => today()->toDateString(), 'kind' => 'sale'];

    $this->actingAs($this->m);
    Livewire::withQueryParams(['booking' => $b->id])->test(CreateDeal::class)
        ->assertFormSet($expected)->assertFormFieldDisabled('unit_id')->assertFormFieldDisabled('manager_id');

    $this->get(DealResource::getUrl('create', ['booking' => $b->id]))->assertOk()->assertSee('Расчёт')->assertSee('5-07');

    $this->actingAs(director());
    Livewire::withQueryParams(['booking' => $b->id])->test(CreateDeal::class)
        ->assertFormSet($expected)->assertFormFieldEnabled('manager_id');
    expect(DealResource::getUrl('create', ['booking' => $b->id]))->toEndWith("/admin/deals/create?booking={$b->id}");
});

it('fills the buyer from the client card and the unit from the unit card', function () {
    $this->actingAs($this->m);
    Livewire::withQueryParams(['client' => $this->c->id])->test(CreateDeal::class)
        ->assertFormSet(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'manager_id' => $this->m->id, 'unit_id' => null]);
    Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
        ->assertFormSet(['unit_id' => $this->unit->id, 'kind' => 'sale'])->assertFormFieldEnabled('unit_id');
});

it('calculates the price live and warns about the approval', function () {
    $this->actingAs($this->m);
    $price = $this->unit->price;
    $standard = (int) round($price * 5 / 100);

    $page = Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'payment' => 'full',
            'discount_type' => 'amount', 'discount_value' => 1000])
        ->assertSee(Money::format($price))->assertSee(Money::format($standard))
        ->assertSee(Money::format($price - $standard - 1000))
        ->assertSee('Сделка уйдёт на согласование: Скидка сверх лимита');

    $page->fillForm(['discount_value' => null])->assertSee(Money::format($price - $standard))->assertDontSee('уйдёт на согласование');

    $page->fillForm(['payment' => 'installment', 'down_payment' => 1000, 'installment_months' => 7])
        ->assertSee(Money::format($price))
        ->assertSee('Сделка уйдёт на согласование: Первый взнос ниже минимума, Срок рассрочки не из разрешённых')
        ->assertSee('Разрешённые сроки: 6, 12, 18, 24');

    $this->actingAs(director());
    Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'manager_id' => $this->m->id,
            'payment' => 'full', 'discount_type' => 'percent', 'discount_value' => 10])
        ->assertSee(Money::format($price - $standard - (int) round(($price - $standard) / 10)))
        ->assertDontSee('уйдёт на согласование');
});

it('shows the deposit of the booking and what is left to pay', function () {
    $b = app(BookingService::class)->create($this->unit, $this->c, $this->m);
    app(BookingService::class)->recordDeposit($b, 5000, today(), DepositMethod::Cash, $this->m);
    $final = $b->price - (int) round($b->price * 5 / 100);
    $this->actingAs($this->m);
    Livewire::withQueryParams(['booking' => $b->id])->test(CreateDeal::class)
        ->fillForm(['payment' => 'full'])
        ->assertSee(Money::format(5000))->assertSee(Money::format($final - 5000));
});

it('reports the sale, the lease and the approval after saving', function () {
    $lot = ($this->lot)();
    $this->actingAs($this->m);
    Livewire::withQueryParams(['booking' => app(BookingService::class)->create($this->unit, $this->c, $this->m)->id])
        ->test(CreateDeal::class)->fillForm(['payment' => 'full'])->call('create')->assertNotified('Продажа оформлена');

    Livewire::withQueryParams(['unit' => $lot->id])->test(CreateDeal::class)
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'kind' => 'lease',
            'lease_rate' => 12000, 'lease_from' => today()->toDateString(), 'lease_to' => today()->addYear()->toDateString()])
        ->assertSee(Money::format(12000).' в месяц')->assertSee('Сделка уйдёт на согласование: Аренда: ставка не из прайса')
        ->call('create')->assertHasNoFormErrors()->assertNotified('Отправлено на согласование: Аренда: ставка не из прайса');
    expect(Deal::where('unit_id', $lot->id)->sole()->status)->toBe(DealStatus::Pending);

    $second = ($this->lot)();
    $this->actingAs(director());
    Livewire::withQueryParams(['unit' => $second->id])->test(CreateDeal::class)
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'manager_id' => $this->m->id, 'kind' => 'lease',
            'lease_rate' => 12000, 'lease_from' => today()->toDateString(), 'lease_to' => today()->addYear()->toDateString()])
        ->assertDontSee('уйдёт на согласование')
        ->call('create')->assertHasNoFormErrors()->assertNotified('Аренда оформлена');
    expect($second->fresh()->status)->toBe(UnitStatus::Leased);
});

it('asks for the list price only when neither the booking nor the unit has one', function () {
    $lot = ($this->lot)();
    $this->actingAs($this->m);
    Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)->assertFormFieldHidden('list_price');
    Livewire::withQueryParams(['unit' => $lot->id])->test(CreateDeal::class)
        ->fillForm(['kind' => 'sale'])->assertFormFieldVisible('list_price')
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'payment' => 'full', 'list_price' => 900000])
        ->assertSee('Сделка уйдёт на согласование: Нет цены по прайсу')
        ->call('create')->assertHasNoFormErrors();
    expect(Deal::sole()->list_price)->toBe(900000)->and(Deal::sole()->manual_list_price)->toBeTrue();
});

it('keeps the manual price reason in the edit preview after the lot gets a price', function () {
    $lot = ($this->lot)();
    $deal = app(DealService::class)->create(($this->sale)(['unit' => $lot, 'listPrice' => 900000]), $this->m);
    $lot->update(['custom_price' => 1000000]);

    $this->actingAs($this->m);
    livewire(EditDeal::class, ['record' => $deal->getKey()])
        ->assertFormSet(['list_price' => 900000])->assertFormFieldVisible('list_price')->assertFormFieldDisabled('unit_id')
        ->assertSee('Сделка уйдёт на согласование: Нет цены по прайсу')
        ->fillForm(['list_price' => 950000])->call('save')->assertHasNoFormErrors()
        ->assertNotified('Отправлено на согласование: Нет цены по прайсу');
    expect($deal->fresh()->list_price)->toBe(950000)->and($deal->fresh()->status)->toBe(DealStatus::Pending);
});

it('activates a pending deal edited back within the rules', function () {
    $deal = app(DealService::class)->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $this->actingAs($this->m);
    livewire(EditDeal::class, ['record' => $deal->getKey()])
        ->assertFormSet(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'discount_value' => 1000])
        ->fillForm(['discount_value' => null])->call('save')->assertHasNoFormErrors()->assertNotified('Продажа оформлена');
    expect($deal->fresh()->status)->toBe(DealStatus::Active)->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('lets the manager of a reassigned pending deal edit it and keeps the author out', function () {
    $deal = app(DealService::class)->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $b = manager('Алишер');
    app(DealService::class)->update($deal, ($this->sale)(['manager' => $b, 'discountType' => DiscountType::Amount, 'discountValue' => 1000]), director());
    $deal->refresh();

    expect($deal->manager_id)->toBe($b->id)->and($deal->created_by)->toBe($this->m->id)
        ->and($this->m->can('update', $deal))->toBeFalse()->and($b->can('update', $deal))->toBeTrue();
    $this->actingAs($this->m)->get(DealResource::getUrl('edit', ['record' => $deal]))->assertForbidden();
    $this->actingAs($b)->get(DealResource::getUrl('edit', ['record' => $deal]))->assertOk();

    livewire(EditDeal::class, ['record' => $deal->getKey()])
        ->assertFormSet(['manager_id' => $b->id])->assertFormFieldDisabled('manager_id')
        ->fillForm(['note' => 'Клиент согласен'])->call('save')->assertHasNoFormErrors()
        ->assertNotified('Отправлено на согласование: Скидка сверх лимита');
    expect($deal->fresh()->manager_id)->toBe($b->id)->and($deal->fresh()->note)->toBe('Клиент согласен');
});

it('keeps foreign clients and inactive managers out of the pickers', function () {
    $foreign = clientWith('+992900000005', manager('Другой'));
    $this->actingAs($this->m);
    Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
        ->assertFormSet(['manager_id' => $this->m->id])->assertFormFieldDisabled('manager_id')
        ->fillForm(['buyer_ids' => [$foreign->id], 'primary_buyer_id' => $foreign->id, 'payment' => 'full'])
        ->call('create')->assertHasFormErrors(['buyer_ids.0', 'primary_buyer_id']);

    $blocked = manager('Ушедший');
    $blocked->forceFill(['blocked_at' => now()])->save();
    $admin = User::factory()->create(['role' => Role::Admin]);
    $this->actingAs(director());
    foreach ([$blocked, $admin] as $wrong) {
        Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
            ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'manager_id' => $wrong->id, 'payment' => 'full'])
            ->call('create')->assertHasFormErrors(['manager_id']);
    }
    expect(Deal::count())->toBe(0);
});

it('shows a refusal instead of saving', function () {
    app(BookingService::class)->create($this->unit, $this->c, $this->m);
    $this->actingAs(director());
    Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'manager_id' => $this->m->id, 'payment' => 'full'])
        ->call('create')->assertNotified('Помещение забронировано — оформите продажу из брони.');
    expect(Deal::count())->toBe(0);
});

it('refuses deal decisions to a manager even through a direct call', function () {
    $deal = app(DealService::class)->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $this->actingAs($this->m);
    livewire(ViewDeal::class, ['record' => $deal->getKey()])
        ->assertActionHidden('approve')->assertActionHidden('reject')->assertActionHidden('terminate')
        ->call('mountAction', 'approve')->assertSet('mountedActions', [])
        ->set('mountedActions', [['name' => 'approve', 'arguments' => [], 'context' => [], 'data' => []]])->call('callMountedAction')
        ->set('mountedActions', [['name' => 'reject', 'arguments' => [], 'context' => [], 'data' => ['reason' => 'Сам']]])->call('callMountedAction')
        // Дошло бы до сервиса — был бы его отказ; политика останавливает раньше.
        ->assertNotNotified();
    expect($deal->fresh()->status)->toBe(DealStatus::Pending);
});

it('terminates a sale and extends or completes a lease for the director', function () {
    $sale = app(DealService::class)->create(($this->sale)(), $this->m);
    $d = director();
    $this->actingAs($d);
    livewire(ViewDeal::class, ['record' => $sale->getKey()])
        ->assertActionHidden('approve')->assertActionHidden('extendLease')
        ->callAction('terminate', ['reason' => ''])->assertHasActionErrors(['reason']);
    livewire(ViewDeal::class, ['record' => $sale->getKey()])
        ->callAction('terminate', ['reason' => 'Отказ покупателя'])->assertHasNoActionErrors()->assertNotified('Сделка расторгнута');
    expect($sale->fresh()->status)->toBe(DealStatus::Terminated)->and($this->unit->fresh()->status)->toBe(UnitStatus::Free);

    $lot = ($this->lot)();
    $lease = app(DealService::class)->create(($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 12000,
        'leaseFrom' => today(), 'leaseTo' => today()->addMonths(6)]), $d);
    livewire(ViewDeal::class, ['record' => $lease->getKey()])
        ->callAction('extendLease', ['lease_to' => today()->addYear()->toDateString()])->assertHasNoActionErrors();
    expect($lease->fresh()->lease_to->toDateString())->toBe(today()->addYear()->toDateString());
    livewire(ViewDeal::class, ['record' => $lease->getKey()])->callAction('completeLease');
    expect($lease->fresh()->status)->toBe(DealStatus::Completed)->and($lot->fresh()->status)->toBe(UnitStatus::Free);
});

it('lists deals with the primary buyer, the total and the approval reasons', function () {
    $pending = app(DealService::class)->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $other = manager('Другой');
    $tenant = clientWith('+992900000006', $other, 'Арендатор');
    $lease = app(DealService::class)->create(($this->sale)(['unit' => ($this->lot)(), 'kind' => DealKind::Lease, 'payment' => null,
        'leaseRate' => 12000, 'leaseFrom' => today(), 'leaseTo' => today()->addMonths(6),
        'manager' => $other, 'buyerIds' => [$tenant->id], 'primaryBuyerId' => $tenant->id]), $other);
    $this->actingAs($this->m);
    livewire(ListDeals::class)
        ->assertCanSeeTableRecords([$pending, $lease])->assertSee('Скидка сверх лимита')->assertSee('Фарход')
        ->assertSee(Money::format($pending->final_price))->assertSee(Money::format(12000).' в месяц')
        ->filterTable('mine')->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$lease])
        ->resetTableFilters()->filterTable('status', 'pending')->assertCanSeeTableRecords([$pending, $lease]);
    $this->get(DealResource::getUrl('index'))->assertOk();
    $this->get(DealResource::getUrl('view', ['record' => $lease]))->assertOk()->assertSee('Арендатор')->assertSee('Аренда: ставка не из прайса');
});

it('runs sales actions outside a panel transaction so the deadlock retry works', function () {
    expect(Filament::getPanel('admin')->hasDatabaseTransactions())->toBeFalse();
});
