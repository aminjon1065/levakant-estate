<?php

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use App\Services\Units\UnitImporter;
use Database\Seeders\ProjectSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
});
$get = fn (array $headers = []) => test()->getJson('/api/v1/inventory', $headers);

it('returns prices, rates and terms', function () use ($get) {
    $r = $get()->assertOk()
        ->assertJsonPath('currency', 'TJS')
        ->assertJsonPath('installment', ['down_min' => 30, 'months' => [6, 12, 18, 24], 'full_pay_discount' => 5])
        ->assertJsonPath('rates.apartment.5', 5500)
        ->assertJsonPath('rates.commercial.1', null)
        ->assertJsonCount(120, 'units');
    expect(collect($r->json('units'))->firstWhere('code', '5-10'))->toBe([
        'code' => '5-10', 'type' => 'apartment', 'floor' => '5', 'number' => '5-10', 'layout' => 'b8029',
        'area' => 80.29, 'rooms' => 2, 'status' => 'free', 'price' => 441595, 'deal_type' => null, 'plan_url' => null,
    ]);
    expect($r->headers->get('Cache-Control'))->toContain('max-age=30')->toContain('public');
});

it('shows leased as sold', function () use ($get) {
    Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'area' => 50, 'price_area' => 50, 'status' => UnitStatus::Leased]);
    expect(collect($get()->json('units'))->firstWhere('code', '1-01')['status'])->toBe('sold');
});

it('reflects a price change immediately', function () use ($get) {
    $get();
    Floor::firstWhere('key', '5')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 5665]);
    expect(collect($get()->json('units'))->firstWhere('code', '5-10')['price'])->toBe(454843);
});

it('allows only the site origin', function () use ($get) {
    expect($get(['Origin' => 'http://localhost:4321'])->headers->get('Access-Control-Allow-Origin'))->toBe('http://localhost:4321')
        ->and($get(['Origin' => 'https://evil.test'])->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});

it('limits request rate', function () use ($get) {
    foreach (range(1, 300) as $_) {
        $get()->assertOk();
    }
    $get()->assertStatus(429);
});

it('shows a status change on the next request', function () use ($get) {
    $get();
    Unit::firstWhere('code', '5-10')->update(['status' => UnitStatus::Reserved]);
    expect(collect($get()->json('units'))->firstWhere('code', '5-10')['status'])->toBe('reserved');
});

it('drops a deleted unit on the next request', function () use ($get) {
    $get();
    Unit::firstWhere('code', '5-10')->delete();
    $units = collect($get()->json('units'));
    expect($units)->toHaveCount(119)->and($units->firstWhere('code', '5-10'))->toBeNull();
});

it('reflects a project change on the next request', function () use ($get) {
    $get();
    Project::current()->update(['full_pay_discount' => 7]);
    $get()->assertJsonPath('installment.full_pay_discount', 7);
});

it('clears the cache only after the transaction commits', function () {
    $key = 'inventory:'.Project::current()->slug;
    Cache::put($key, ['sentinel' => true], 60);
    DB::transaction(function () use ($key) {
        Unit::firstWhere('code', '5-10')->update(['status' => UnitStatus::Reserved]);
        expect(Cache::has($key))->toBeTrue();
    });
    expect(Cache::has($key))->toBeFalse();
});

it('publishes the booking term', function () {
    Project::current()->update(['booking_days' => 9]);
    $this->getJson('/api/v1/inventory')->assertOk()->assertJsonPath('booking_days', 9);
});
