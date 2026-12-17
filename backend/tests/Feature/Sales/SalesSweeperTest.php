<?php

use App\Enums\BookingStatus;
use App\Enums\DealKind;
use App\Enums\DepositMethod;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\UnitStatus;
use App\Events\BookingEndingSoon;
use App\Events\BookingExpired;
use App\Events\BookingNeedsDecision;
use App\Events\ContactDue;
use App\Models\Unit;
use App\Services\Bookings\BookingService;
use App\Services\Deals\DealInput;
use App\Services\Deals\DealService;
use App\Services\Sales\SalesSweeper;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedSales();
    Event::fake([BookingExpired::class, BookingNeedsDecision::class, BookingEndingSoon::class, ContactDue::class]);
    $this->m = manager();
    $this->client = clientWith(manager: $this->m);
    $this->book = fn (string $code) => app(BookingService::class)->create(Unit::firstWhere('code', $code), $this->client, $this->m);
});

it('releases expired bookings once', function () {
    $b = ($this->book)('5-07');
    $this->travel(8)->days();
    expect(app(SalesSweeper::class)->run()['expired'])->toBe(1)->and(app(SalesSweeper::class)->run()['expired'])->toBe(0);
    expect($b->fresh()->status)->toBe(BookingStatus::Expired);
    Event::assertDispatchedTimes(BookingExpired::class, 1);
});

it('records no causer when the scheduler releases a unit', function () {
    $b = ($this->book)('5-07');
    $this->travel(8)->days();
    $this->actingAs($this->m);
    app(SalesSweeper::class)->run();
    $activity = Activity::where('event', 'status_changed')->where('subject_id', $b->unit_id)->latest('id')->first();
    expect($activity->causer_id)->toBeNull();
});

it('asks the director about an expired booking with a deposit once', function () {
    $b = ($this->book)('5-07');
    app(BookingService::class)->recordDeposit($b, 5000, now(), DepositMethod::Cash, $this->m);
    $this->travel(8)->days();
    app(SalesSweeper::class)->run();
    app(SalesSweeper::class)->run();
    expect($b->fresh()->status)->toBe(BookingStatus::Active);
    Event::assertDispatchedTimes(BookingNeedsDecision::class, 1);
});

it('leaves a booking with a pending deal alone', function () {
    $b = ($this->book)('5-07');
    app(DealService::class)->create(new DealInput(unit: $b->unit, buyerIds: [$this->client->id], primaryBuyerId: $this->client->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000, booking: $b), $this->m);
    $this->travel(8)->days();
    app(SalesSweeper::class)->run();
    expect($b->fresh()->status)->toBe(BookingStatus::Active)->and($b->unit->fresh()->status)->toBe(UnitStatus::Reserved);
});

it('does not ask the director to decide a deposit booking while its deal is pending, and asks once it is rejected', function () {
    $b = ($this->book)('5-07');
    app(BookingService::class)->recordDeposit($b, 5000, now(), DepositMethod::Cash, $this->m);
    $deal = app(DealService::class)->create(new DealInput(unit: $b->unit, buyerIds: [$this->client->id], primaryBuyerId: $this->client->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000, booking: $b), $this->m);
    $this->travel(8)->days();

    expect(app(SalesSweeper::class)->run()['to_decide'])->toBe(0)
        ->and($b->fresh()->decide_notified_at)->toBeNull();
    Event::assertNotDispatched(BookingNeedsDecision::class);

    app(DealService::class)->reject($deal, 'Скидка не согласована', director());
    expect(app(SalesSweeper::class)->run()['to_decide'])->toBe(1);
    Event::assertDispatchedTimes(BookingNeedsDecision::class, 1);
});

it('warns a day before the end, again after an extension', function () {
    $b = ($this->book)('5-07');
    $this->travel(6)->days();
    $this->travel(1)->hours();
    app(SalesSweeper::class)->run();
    app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(BookingEndingSoon::class, 1);
    app(BookingService::class)->extend($b, now()->addHours(12), 'Ещё полдня', $this->m);
    app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(BookingEndingSoon::class, 2);
});

it('reminds about a due contact once per date', function () {
    $this->client->update(['next_contact_at' => now()->addMinutes(3)]);
    app(SalesSweeper::class)->run();
    Event::assertNotDispatched(ContactDue::class);
    $this->travel(5)->minutes();
    app(SalesSweeper::class)->run();
    app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(ContactDue::class, 1);
    $this->client->update(['next_contact_at' => now()->subMinute()]);
    app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(ContactDue::class, 2);
});

it('does not remind about an erased client', function () {
    $this->client->update(['next_contact_at' => now()->subMinute()]);
    $this->client->forceFill(['erased_at' => now()])->saveQuietly();
    app(SalesSweeper::class)->run();
    Event::assertNotDispatched(ContactDue::class);
});

it('prints the counts', function () {
    $this->artisan('sales:tick')->expectsOutput('Снято: 0, решить: 0, кончаются: 0, контакты: 0')->assertSuccessful();
});
