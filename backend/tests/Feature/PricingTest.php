<?php

use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use Database\Seeders\ProjectSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => $this->seed(ProjectSeeder::class));
$unitOn = fn (string $floor, array $attrs = []) => Unit::factory()->onFloor($floor)->create($attrs);

it('prices by floor rate', fn () =>
    expect($unitOn('5', ['area' => 80.29, 'price_area' => 80.29])->price)->toBe(441595));

it('custom price wins', fn () =>
    expect($unitOn('5', ['area' => 80.29, 'price_area' => 80.29, 'custom_price' => 400000])->price)->toBe(400000));

it('no rate means no price', fn () =>
    expect($unitOn('1', ['type' => UnitType::Commercial, 'area' => 120, 'price_area' => 120])->price)->toBeNull());

it('adds terrace by coefficient', function () use ($unitOn) {
    $u = $unitOn('M', ['area' => 133.56, 'price_area' => 133.56, 'terrace_area' => 65.20]);
    expect($u->price)->toBe(828072);
    Project::current()->update(['terrace_coef' => 0.5]);
    expect($u->fresh()->price)->toBe(1030192);
});

it('reprices and logs when a floor rate changes', function () use ($unitOn) {
    $u = $unitOn('5', ['area' => 80.29, 'price_area' => 80.29]);
    $other = $unitOn('4', ['area' => 80.29, 'price_area' => 80.29]);
    Floor::firstWhere('key', '5')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 5665]);
    expect($u->fresh()->price)->toBe(454843)
        ->and($other->fresh()->price)->toBe(441595);
    $log = Activity::forSubject($u)->latest('id')->first();
    expect($log->properties['old']['price'])->toBe(441595)
        ->and($log->properties['attributes']['price'])->toBe(454843);
});
