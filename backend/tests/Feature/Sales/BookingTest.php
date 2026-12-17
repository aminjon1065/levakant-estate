<?php

use App\Enums\BookingStatus;
use App\Enums\DepositMethod;
use App\Enums\LeadStatus;
use App\Enums\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\StatusTransitionNotAllowed;
use App\Filament\Resources\Activities\ActivityPresenter;
use App\Models\Lead;
use App\Models\Unit;
use App\Services\Bookings\BookingService;
use App\Services\Units\StatusChanger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->freezeSecond();
    seedSales();
    $this->unit = Unit::firstWhere('code', '5-07');
    $this->m = manager();
    $this->client = clientWith(manager: $this->m);
    $this->service = app(BookingService::class);
});

it('books a free unit at today\'s price for seven days', function () {
    $this->travelTo(now()->setTime(10, 0));
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $b = $this->service->create($this->unit, $this->client, $this->m);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved)
        ->and($b->price)->toBe($this->unit->price)
        ->and($b->expires_at->equalTo(now()->addDays(7)))->toBeTrue()
        ->and($lead->fresh()->status)->toBe(LeadStatus::Booked);
});

it('makes an unassigned client the booking manager\'s', function () {
    $c = clientWith('+992900000001');
    $this->service->create($this->unit, $c, $this->m);
    expect($c->fresh()->manager_id)->toBe($this->m->id);
});

it('leaves an unassigned client unassigned when the director books', function () {
    $c = clientWith('+992900000001');
    $this->service->create($this->unit, $c, director());
    expect($c->fresh()->manager_id)->toBeNull();
});

it('refuses a second booking even from a stale form', function () {
    $stale = Unit::find($this->unit->id);
    $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => $this->service->create($stale, clientWith('+992900000002', $this->m), $this->m))->toThrow(ActionRefused::class);
});

it('lets the database refuse two active bookings for one unit', function () {
    $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => DB::table('bookings')->insert([
        'unit_id' => $this->unit->id, 'client_id' => $this->client->id, 'status' => 'active',
        'starts_at' => now(), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('keeps a manager to own clients and the maximum term', function () {
    expect(fn () => $this->service->create($this->unit, clientWith('+992900000003', manager()), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->service->create($this->unit, $this->client, $this->m, now()->addDays(15)))->toThrow(ActionRefused::class);
    expect($this->service->create($this->unit, $this->client, director(), now()->addDays(30))->expires_at->isFuture())->toBeTrue();
});

it('extends within the limit and lets only the director go further or touch another booking', function () {
    $b = $this->service->create($this->unit, $this->client, $this->m);
    $this->service->extend($b, now()->addDays(14), 'Ждёт перевод', $this->m);
    expect(fn () => $this->service->extend($b, now()->addDays(20), 'ещё', $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->service->extend($b, now()->addDays(10), 'чужая', manager()))->toThrow(ActionRefused::class);
    $this->service->extend($b, now()->addDays(20), 'Решение руководителя', director());
    expect(Activity::forSubject($b)->where('event', 'extended')->count())->toBe(2);
});

it('cancels with a reason and returns leads to work', function () {
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $b = $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => $this->service->cancel($b, ' ', $this->m))->toThrow(ActionRefused::class);
    $this->service->cancel($b, 'Передумал', $this->m);
    expect($b->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Free)
        ->and($lead->fresh()->status)->toBe(LeadStatus::InProgress);
});

it('keeps the booking price when the rate changes', function () {
    $b = $this->service->create($this->unit, $this->client, $this->m);
    $this->unit->floor->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 9000]); // пересчёт цен — сам, как в этапе 1
    expect($this->unit->fresh()->price)->not->toBe($b->price)->and($b->fresh()->price)->toBe($b->price);
});

it('keeps booking and sale statuses out of manual changes', function () {
    $changer = app(StatusChanger::class);
    expect(fn () => $changer->change($this->unit, UnitStatus::Reserved, director(), 'x'))->toThrow(StatusTransitionNotAllowed::class);
    $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => $changer->change($this->unit->fresh(), UnitStatus::Free, director(), 'x'))->toThrow(StatusTransitionNotAllowed::class)
        ->and(fn () => $changer->change($this->unit->fresh(), UnitStatus::Sold, director(), 'x'))->toThrow(StatusTransitionNotAllowed::class);
});

it('expires only bookings without a deposit', function () {
    $plain = $this->service->create($this->unit, $this->client, $this->m);
    $other = $this->service->create(Unit::firstWhere('code', '5-08'), $this->client, $this->m);
    $this->service->recordDeposit($other, 5000, now(), DepositMethod::Cash, $this->m);
    $this->travel(8)->days();
    $this->service->expire($plain);
    expect($plain->fresh()->status)->toBe(BookingStatus::Expired)
        ->and(fn () => $this->service->expire($other))->toThrow(ActionRefused::class)
        ->and($other->fresh()->needsDecision())->toBeTrue();
});

it('keeps the lead booked while another booking of the client is active', function () {
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $a = $this->service->create($this->unit, $this->client, $this->m);
    $this->service->create(Unit::firstWhere('code', '5-08'), $this->client, $this->m);
    $this->service->cancel($a, 'Передумал', $this->m);
    expect($lead->fresh()->status)->toBe(LeadStatus::Booked);
});

it('refuses a deposit that is not positive', function () {
    $b = $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => $this->service->recordDeposit($b, 0, now(), DepositMethod::Cash, $this->m))->toThrow(ActionRefused::class);
});

it('shows booking history in Dushanbe time without duplicating the extension', function () {
    $this->travelTo(now()->setTime(10, 0));
    $b = $this->service->create($this->unit, $this->client, $this->m);
    $this->service->extend($b, now()->addDays(10), 'Ждёт перевод', $this->m);
    $this->service->recordDeposit($b, 5000, now(), DepositMethod::Transfer, $this->m);

    $lines = Activity::forSubject($b)->get()->flatMap(fn ($a) => ActivityPresenter::changes($a))->all();
    $expected = now()->addDays(10)->timezone('Asia/Dushanbe')->format('d.m.Y H:i');

    expect($lines)->toContain("Срок брони: {$b->starts_at->copy()->addDays(7)->timezone('Asia/Dushanbe')->format('d.m.Y H:i')} → {$expected}")
        ->and($lines)->toContain('Дата задатка: — → '.now()->format('d.m.Y'))
        ->and($lines)->toContain('Способ задатка: — → Перевод')
        ->and(collect($lines)->filter(fn ($l) => str_starts_with($l, 'Срок брони'))->count())->toBe(2); // создание и продление, обновление срока не дублируется
});

it('does not let a stale manual status change overwrite a reservation', function () {
    $stale = Unit::find($this->unit->id);
    $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => app(StatusChanger::class)->change($stale, UnitStatus::Unavailable, director(), 'x'))->toThrow(StatusTransitionNotAllowed::class);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved);
});

it('leaves a booking with a deposit past its term to the director', function () {
    $b = $this->service->create($this->unit, $this->client, $this->m);
    $this->service->recordDeposit($b, 5000, now(), DepositMethod::Cash, $this->m);
    $this->travel(8)->days();
    expect(fn () => $this->service->extend($b, now()->addDays(3), 'ещё', $this->m))->toThrow(ActionRefused::class, 'после срока решает руководитель')
        ->and(fn () => $this->service->cancel($b, 'отмена', $this->m))->toThrow(ActionRefused::class, 'после срока решает руководитель');
    $this->service->cancel($b, 'Решение руководителя', director());
    expect($b->fresh()->status)->toBe(BookingStatus::Cancelled)->and($this->unit->fresh()->status)->toBe(UnitStatus::Free);
});
