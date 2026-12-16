<?php

use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DepositMethod;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\Bookings\Tables\BookingsTable;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Filament\Resources\Clients\Schemas\ClientPicker;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Units\Pages\ViewUnit;
use App\Models\Booking;
use App\Models\Unit;
use App\Models\User;
use App\Services\Bookings\BookingService;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealService;

use function Pest\Livewire\livewire;

beforeEach(function () {
    seedSales();
    $this->m = manager();
    $this->actingAs($this->m);
    $this->unit = Unit::firstWhere('code', '5-07');
});

it('books a unit from its card', function () {
    $c = clientWith(manager: $this->m);
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])->callAction('book', ['client_id' => $c->id]);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved);
});

it('shows the refusal when a manager extends past the limit', function () {
    $b = app(BookingService::class)->create($this->unit, clientWith(manager: $this->m), $this->m);
    livewire(ViewBooking::class, ['record' => $b->getKey()])
        ->callAction('extend', ['expires_at' => now()->addDays(30)->format('Y-m-d H:i'), 'reason' => 'просит'])
        ->assertNotified();
    expect($b->fresh()->expires_at->lt(now()->addDays(15)))->toBeTrue();
});

it('names the refusal of a booking past the manager limit', function () {
    $c = clientWith(manager: $this->m);
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])
        ->callAction('book', ['client_id' => $c->id, 'expires_at' => now()->addDays(20)->format('Y-m-d H:i')])
        ->assertNotified('Бронь дольше 14 дней ставит руководитель.');
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free)->and(Booking::count())->toBe(0);
});

it('lets a manager book only his own or unassigned clients', function () {
    $own = clientWith('+992900000001', $this->m, 'Фарход');
    $free = clientWith('+992900000002', name: 'Фаррух');
    $foreign = clientWith('+992900000003', manager(), 'Фаридун');
    $erased = clientWith('+992900000004', name: 'Фатима');
    $erased->forceFill(['erased_at' => now()])->save();

    expect(array_keys(ClientPicker::search($this->m, 'Фа')))->toEqualCanonicalizing([$own->id, $free->id])
        ->and(array_keys(ClientPicker::search($this->m, '90 000 00 02')))->toBe([$free->id])
        ->and(ClientPicker::search($this->m, '90 000 00 03'))->toBe([])
        ->and(array_keys(ClientPicker::search(director(), 'Фа')))->toEqualCanonicalizing([$own->id, $free->id, $foreign->id]);

    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])
        ->callAction('book', ['client_id' => $foreign->id])->assertHasActionErrors(['client_id']);
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])
        ->callAction('book', ['client_id' => $erased->id])->assertHasActionErrors(['client_id']);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free);
});

it('offers booking and selling only on a free unit', function () {
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])
        ->assertActionVisible('book')
        ->assertActionHasUrl('sell', DealResource::getUrl('create', ['unit' => $this->unit->id]));
    expect(DealResource::getUrl('create', ['unit' => $this->unit->id]))->toEndWith("/admin/deals/create?unit={$this->unit->id}");

    app(BookingService::class)->create($this->unit, clientWith(manager: $this->m), $this->m);
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])->assertActionHidden('book')->assertActionHidden('sell');
});

it('shows the active booking and the live deal on the unit card', function () {
    $c = clientWith(manager: $this->m, name: 'Зарина');
    $b = app(BookingService::class)->create($this->unit, $c, $this->m);
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])
        ->assertSee('Бронь / сделка')->assertSee('Зарина')
        ->assertSee(BookingResource::getUrl('view', ['record' => $b]));

    $deal = app(DealService::class)->create(new DealInput(unit: $this->unit, buyerIds: [$c->id], primaryBuyerId: $c->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000, booking: $b), $this->m);
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])
        ->assertSee('На согласовании')->assertSee(DealResource::getUrl('view', ['record' => $deal]));
});

it('books a free unit from the client card and offers a sale', function () {
    $c = clientWith(manager: $this->m);
    $reserved = Unit::firstWhere('code', '5-08');
    app(BookingService::class)->create($reserved, clientWith('+992900000009', $this->m), $this->m);

    livewire(ViewClient::class, ['record' => $c->getKey()])
        ->assertActionHasUrl('sell', DealResource::getUrl('create', ['client' => $c->id]))
        ->callAction('book', ['unit_id' => $reserved->id])->assertHasActionErrors(['unit_id']);
    livewire(ViewClient::class, ['record' => $c->getKey()])
        ->callAction('book', ['unit_id' => $this->unit->id])->assertHasNoActionErrors()->assertNotified('Помещение забронировано');
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved)
        ->and(Booking::where('unit_id', $this->unit->id)->sole()->client_id)->toBe($c->id);
});

it('hides booking and selling on another manager\'s client', function () {
    $foreign = clientWith(manager: manager());
    livewire(ViewClient::class, ['record' => $foreign->getKey()])->assertActionHidden('book')->assertActionHidden('sell');
});

it('records a deposit, asks a reason to cancel and links the sale', function () {
    $b = app(BookingService::class)->create($this->unit, clientWith(manager: $this->m), $this->m);
    livewire(ViewBooking::class, ['record' => $b->getKey()])
        ->assertActionHasUrl('sell', DealResource::getUrl('create', ['booking' => $b->id]))
        ->callAction('deposit', ['deposit_amount' => 5000, 'deposit_date' => today()->toDateString(), 'deposit_method' => 'cash'])
        ->assertHasNoActionErrors();
    expect($b->fresh()->deposit_amount)->toBe(5000)->and($b->fresh()->deposit_method)->toBe(DepositMethod::Cash);

    livewire(ViewBooking::class, ['record' => $b->getKey()])->callAction('cancel', ['reason' => ''])->assertHasActionErrors(['reason']);
    livewire(ViewBooking::class, ['record' => $b->getKey()])->callAction('cancel', ['reason' => 'Передумал']);
    expect($b->fresh()->status)->toBe(BookingStatus::Cancelled)->and($this->unit->fresh()->status)->toBe(UnitStatus::Free);
    livewire(ViewBooking::class, ['record' => $b->getKey()])
        ->assertActionHidden('extend')->assertActionHidden('cancel')->assertActionHidden('deposit')->assertActionHidden('sell');
});

it('leaves an overdue booking with a deposit to the director', function () {
    $b = app(BookingService::class)->create($this->unit, clientWith(manager: $this->m), $this->m);
    app(BookingService::class)->recordDeposit($b, 5000, today(), DepositMethod::Cash, $this->m);
    $this->travel(8)->days();

    // Скрытое действие не вызвать и прямым запросом Livewire: ни монтированием, ни подделанным состоянием.
    livewire(ViewBooking::class, ['record' => $b->getKey()])->assertActionHidden('extend')->assertActionHidden('cancel')
        ->call('mountAction', 'cancel')->assertSet('mountedActions', [])
        ->set('mountedActions', [['name' => 'cancel', 'arguments' => [], 'context' => [], 'data' => ['reason' => 'Сам решу']]])
        ->call('callMountedAction')->assertNotNotified();
    expect($b->fresh()->status)->toBe(BookingStatus::Active);

    $this->actingAs(director());
    livewire(ViewBooking::class, ['record' => $b->getKey()])
        ->callAction('extend', ['expires_at' => now()->addDays(30)->format('Y-m-d H:i'), 'reason' => 'Ждём перевод'])
        ->assertNotified('Бронь продлена');
    expect($b->fresh()->expires_at->gt(now()->addDays(29)))->toBeTrue();
});

it('keeps another manager away from the booking actions', function () {
    $b = app(BookingService::class)->create($this->unit, clientWith(manager: $this->m), $this->m);
    $this->actingAs(manager('Другой'));
    livewire(ViewBooking::class, ['record' => $b->getKey()])
        ->assertActionHidden('extend')->assertActionHidden('cancel')->assertActionHidden('deposit')->assertActionHidden('sell')
        ->set('mountedActions', [['name' => 'cancel', 'arguments' => [], 'context' => [], 'data' => ['reason' => 'Чужая']]])
        ->call('callMountedAction')->assertNotNotified();
    expect($b->fresh()->status)->toBe(BookingStatus::Active);
});

it('lists active bookings by default, mine and those to decide', function () {
    $service = app(BookingService::class);
    $mine = $service->create($this->unit, clientWith('+992900000001', $this->m), $this->m);
    $other = manager('Другой');
    $foreign = $service->create(Unit::firstWhere('code', '5-08'), clientWith('+992900000002', $other), $other);
    $closed = $service->create(Unit::firstWhere('code', '5-09'), clientWith('+992900000003', $this->m), $this->m);
    $service->cancel($closed, 'Передумал', $this->m);
    $toDecide = $service->create(Unit::firstWhere('code', '5-10'), clientWith('+992900000004', $this->m), $this->m, now()->addDay());
    $service->recordDeposit($toDecide, 1000, today(), DepositMethod::Cash, $this->m);
    $this->travel(2)->days();

    livewire(ListBookings::class)
        ->assertCanSeeTableRecords([$mine, $foreign, $toDecide])->assertCanNotSeeTableRecords([$closed])
        ->filterTable('mine')->assertCanSeeTableRecords([$mine, $toDecide])->assertCanNotSeeTableRecords([$foreign])
        ->resetTableFilters()->filterTable('needs_decision')->assertCanSeeTableRecords([$toDecide])->assertCanNotSeeTableRecords([$mine, $foreign])
        ->resetTableFilters()->removeTableFilter('active')->assertCanSeeTableRecords([$closed]);
    $this->get(BookingResource::getUrl('index'))->assertOk();
    $this->get(BookingResource::getUrl('view', ['record' => $toDecide]))->assertOk()->assertSee('Задаток')->assertSee('5-10');
});

it('colours the term red only for an active booking ending within a day', function () {
    $soon = Booking::factory()->make(['status' => BookingStatus::Active, 'expires_at' => now()->addHours(5)]);
    $later = Booking::factory()->make(['status' => BookingStatus::Active, 'expires_at' => now()->addDays(2)]);
    $overdue = Booking::factory()->make(['status' => BookingStatus::Active, 'expires_at' => now()->subHour()]);
    $closed = Booking::factory()->make(['status' => BookingStatus::Expired, 'expires_at' => now()->subHour()]);
    expect(BookingsTable::termColor($soon))->toBe('danger')->and(BookingsTable::termColor($overdue))->toBe('danger')
        ->and(BookingsTable::termColor($later))->toBeNull()->and(BookingsTable::termColor($closed))->toBeNull();
});

it('keeps the administrator out of bookings', function () {
    $b = app(BookingService::class)->create($this->unit, clientWith(manager: $this->m), $this->m);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(BookingResource::getUrl('view', ['record' => $b]))->assertForbidden();
    expect(BookingResource::getUrl('view', ['record' => $b]))->toEndWith("/admin/bookings/{$b->id}");
});
