<?php

use App\Enums\Role;
use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Pricing\BulkPriceChange;
use App\Services\Pricing\BulkPriceInput;
use App\Services\Units\UnitImporter;
use Database\Seeders\ProjectSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
    $this->director = User::factory()->create(['role' => Role::Director]);
    $this->bulk = app(BulkPriceChange::class);
});
$floors = fn (array $keys) => Floor::whereIn('key', $keys)->pluck('id')->all();
$input = fn (array $keys, string $mode, float $v, bool $custom = false, UnitType $t = UnitType::Apartment) =>
    new BulkPriceInput(Project::current(), $floors($keys), $t, $mode, $v, $custom);
$price = fn (string $code) => Unit::firstWhere('code', $code)->price;

it('previews +3% on floors 5–8 without writing', function () use ($input, $price) {
    $p = $this->bulk->preview($input(['5', '6', '7', '8'], 'percent', 3));
    expect($p->rates['5'])->toBe([5500, 5665])
        ->and($p->units['5-10'])->toBe([441595, 454843])
        ->and($p->count)->toBe(56)
        ->and($price('5-10'))->toBe(441595);
});

it('applies in one logged batch, other floors untouched', function () use ($input, $price) {
    $this->bulk->apply($input(['5', '6', '7', '8'], 'percent', 3), $this->director);
    expect($price('5-10'))->toBe(454843)->and($price('2-10'))->toBe(441595)
        ->and(Activity::whereNotNull('batch_uuid')->distinct()->count('batch_uuid'))->toBe(1);
});

it('leaves custom prices unless asked', function () use ($input, $price) {
    Unit::firstWhere('code', '6-10')->update(['custom_price' => 400000]);
    $this->bulk->apply($input(['6'], 'percent', 3), $this->director);
    expect($price('6-10'))->toBe(400000);
    $this->bulk->apply($input(['6'], 'percent', 3, true), $this->director);
    expect($price('6-10'))->toBe(412000);
});

it('sets a new rate', function () use ($input, $price) {
    $this->bulk->apply($input(['9'], 'rate', 6000), $this->director);
    expect($price('9-10'))->toBe(481740);
});

it('keeps null rates null on commercial floors', function () use ($input) {
    $lot = Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'area' => 100, 'price_area' => 100, 'custom_price' => 1000000]);
    $this->bulk->apply($input(['1'], 'percent', 3, true, UnitType::Commercial), $this->director);
    expect(Floor::firstWhere('key', '1')->rate(UnitType::Commercial))->toBeNull()
        ->and($lot->fresh()->price)->toBe(1030000);
});

it('applies against current rates, not a stale preview', function () use ($input) {
    $in = $input(['5'], 'percent', 3);
    $this->bulk->preview($in);
    Floor::firstWhere('key', '5')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 6000]);
    $this->bulk->apply($in, $this->director);
    expect(Floor::firstWhere('key', '5')->rate(UnitType::Apartment))->toBe(6180);
});

it('validates input', function () use ($input) {
    expect(fn () => $input(['5'], 'percent', 150))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $input(['5'], 'rate', 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $input([], 'percent', 3))->toThrow(InvalidArgumentException::class);
});

it('keeps preview and apply identical for custom prices on floors without a rate row', function () use ($input) {
    $lot = Unit::factory()->onFloor('5')->create(['type' => UnitType::Commercial, 'area' => 100, 'price_area' => 100, 'custom_price' => 1000000]);
    $in = $input(['5'], 'percent', 3, true, UnitType::Commercial);

    $preview = $this->bulk->preview($in);
    $applied = $this->bulk->apply($in, $this->director);

    expect($preview->units[$lot->code])->toBe([1000000, 1030000])
        ->and($applied->units[$lot->code])->toBe([1000000, 1030000])
        ->and($applied->newTotal)->toBe(1030000)
        ->and($preview->newTotal)->toBe(1030000)
        ->and($lot->fresh()->price)->toBe(1030000)
        ->and(Floor::firstWhere('key', '5')->rate(UnitType::Commercial))->toBeNull()
        ->and(Floor::firstWhere('key', '5')->rates()->where('unit_type', 'commercial')->exists())->toBeFalse();
});
