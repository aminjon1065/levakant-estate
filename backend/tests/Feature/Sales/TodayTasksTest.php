<?php

use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\DiscountType;
use App\Enums\LeadStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Pages\TodayTasksPage;
use App\Models\Booking;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Unit;
use App\Models\User;
use App\Services\Bookings\BookingService;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealService;
use App\Services\Tasks\TodayTasks;

beforeEach(function () {
    seedSales();
    $this->m = manager();
});

it('gives a manager own contacts, free leads and own ending bookings', function () {
    clientWith('+992900000001', $this->m)->update(['next_contact_at' => now()->subHour()]);
    clientWith('+992900000002', manager())->update(['next_contact_at' => now()->subHour()]);
    Lead::factory()->for(clientWith('+992900000003'))->create(['status' => LeadStatus::New]);
    $b = app(BookingService::class)->create(Unit::firstWhere('code', '5-07'), clientWith('+992900000004', $this->m), $this->m, now()->addHours(5));
    $t = app(TodayTasks::class)->for($this->m);
    expect($t['contacts'])->toHaveCount(1)->and($t['unassigned'])->toHaveCount(1)
        ->and($t['ending']->pluck('id')->all())->toBe([$b->id])->and($t['pendingDeals'])->toBeEmpty()
        ->and(app(TodayTasks::class)->count($this->m))->toBe(3);
});

it('adds decisions for the director', function () {
    $c = clientWith(manager: $this->m);
    app(DealService::class)->create(new DealInput(unit: Unit::firstWhere('code', '5-07'), buyerIds: [$c->id], primaryBuyerId: $c->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000), $this->m);
    expect(app(TodayTasks::class)->for(director())['pendingDeals'])->toHaveCount(1);
});

it('shows the page with a badge', function () {
    clientWith(manager: $this->m)->update(['next_contact_at' => now()->subHour()]);
    $this->actingAs($this->m);
    expect(TodayTasksPage::getNavigationBadge())->toBe('1');
    $this->get('/admin/tasks')->assertOk()->assertSee('Фарход');
});

it('skips erased clients, future contacts and non-new leads', function () {
    $erased = clientWith('+992900000011', $this->m);
    $erased->update(['next_contact_at' => now()->subHour(), 'erased_at' => now()]);
    clientWith('+992900000012', $this->m)->update(['next_contact_at' => now()->addDays(2)]);
    clientWith('+992900000013', $this->m)->update(['next_contact_at' => now()->endOfDay()->subMinute()]);
    Lead::factory()->for(clientWith('+992900000014'))->create(['status' => LeadStatus::InProgress]);
    $gone = clientWith('+992900000015');
    $gone->update(['erased_at' => now()]);
    Lead::factory()->for($gone)->create(['status' => LeadStatus::New]);
    $t = app(TodayTasks::class)->for($this->m);
    expect($t['contacts'])->toHaveCount(1)->and($t['unassigned'])->toBeEmpty();
});

it('lists director decisions and leaves them empty for managers', function () {
    $c = clientWith(manager: $this->m);
    $b = app(BookingService::class)->create(Unit::firstWhere('code', '5-07'), $c, $this->m, now()->addHours(5));
    $b->update(['deposit_amount' => 1000, 'expires_at' => now()->subMinute()]);
    $other = app(BookingService::class)->create(Unit::firstWhere('code', '5-08'), clientWith('+992900000021', $this->m), $this->m, now()->addDays(3));
    $other->update(['expires_at' => now()->subMinute()]);
    $lease = Deal::factory()->create(['kind' => DealKind::Lease, 'status' => DealStatus::Active, 'lease_to' => today()->subDay()]);
    Deal::factory()->create(['kind' => DealKind::Lease, 'status' => DealStatus::Active, 'lease_to' => today()]);

    $t = app(TodayTasks::class)->for(director());
    expect($t['toDecide']->pluck('id')->all())->toBe([$b->id])
        ->and($t['endedLeases']->pluck('id')->all())->toBe([$lease->id])
        ->and(Deal::whereLeaseEnded()->pluck('id')->all())->toBe([$lease->id])
        ->and(Booking::whereNeedsDecision()->pluck('id')->all())->toBe([$b->id]);
    $m = app(TodayTasks::class)->for($this->m);
    expect($m['toDecide'])->toBeEmpty()->and($m['endedLeases'])->toBeEmpty();
});

it('counts with a few queries and colours the badge by overdue contacts', function () {
    $c = clientWith(manager: $this->m);
    $c->update(['next_contact_at' => now()->addMinutes(5)]);
    $this->actingAs($this->m);
    expect(TodayTasksPage::getNavigationBadgeColor())->toBe('warning');
    $c->update(['next_contact_at' => now()->subMinute()]);
    expect(TodayTasksPage::getNavigationBadgeColor())->toBe('danger');
    $d = director();
    DB::enableQueryLog();
    app(TodayTasks::class)->count($d);
    expect(collect(DB::getQueryLog())->pluck('query')->all())->toHaveCount(6);
});

it('hides the badge at zero and closes the page for admins', function () {
    $this->actingAs($this->m);
    expect(TodayTasksPage::getNavigationBadge())->toBeNull();
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $this->get('/admin/tasks')->assertForbidden();
});
