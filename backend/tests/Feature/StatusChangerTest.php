<?php

use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\StatusChanger;
use Database\Seeders\ProjectSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    $this->unit = Unit::factory()->onFloor('5')->create(['area' => 80.29, 'price_area' => 80.29]);
    $this->director = User::factory()->create(['role' => Role::Director]);
    $this->changer = app(StatusChanger::class);
});

it('takes a unit off sale with a reason', function () {
    $this->changer->change($this->unit, UnitStatus::Unavailable, $this->director, 'Резерв застройщика');
    $log = Activity::forSubject($this->unit)->where('event', 'status_changed')->first();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Unavailable)
        ->and($log->causer_id)->toBe($this->director->id)
        ->and($log->properties['reason'])->toBe('Резерв застройщика');
});

it('returns a unit to sale', function () {
    $this->changer->change($this->unit, UnitStatus::Unavailable, $this->director, 'Резерв');
    $this->changer->change($this->unit->fresh(), UnitStatus::Free, $this->director, 'Снова в продаже');
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free);
});

it('refuses sold by hand', fn () =>
    expect(fn () => $this->changer->change($this->unit, UnitStatus::Sold, $this->director, 'x'))
        ->toThrow(StatusTransitionNotAllowed::class));

it('refuses changing to the same status', fn () =>
    expect(fn () => $this->changer->change($this->unit, UnitStatus::Free, $this->director, 'x'))
        ->toThrow(StatusTransitionNotAllowed::class));

it('requires a reason', function () {
    expect(fn () => $this->changer->change($this->unit, UnitStatus::Unavailable, $this->director, '  '))
        ->toThrow(InvalidArgumentException::class);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free);
});

it('records no causer for a system change even when a user is logged in', function () {
    $this->actingAs($this->director);
    app(StatusChanger::class)->apply($this->unit, UnitStatus::Reserved, null, 'x');
    $activity = Activity::where('event', 'status_changed')->latest('id')->first();
    expect($activity->causer_id)->toBeNull();
});
