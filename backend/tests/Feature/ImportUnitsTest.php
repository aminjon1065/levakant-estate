<?php

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Services\Units\UnitImporter;
use Database\Seeders\ProjectSeeder;

beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    $this->rows = json_decode(file_get_contents(database_path('data/units.json')), true);
});
$import = fn (array $rows) => app(UnitImporter::class)->import(Project::current(), $rows);

it('imports all 120 apartments with prices', function () use ($import) {
    $r = $import($this->rows);
    $u = Unit::firstWhere('code', '5-10');
    expect($r->created)->toBe(120)
        ->and(Unit::count())->toBe(120)
        ->and($u->number)->toBe('5-10')
        ->and($u->status)->toBe(UnitStatus::Free)
        ->and($u->layout_id)->toBe('b8029')
        ->and($u->price)->toBe(441595);
});

it('is idempotent', function () use ($import) {
    $import($this->rows);
    $r = $import($this->rows);
    expect([$r->created, $r->updated, $r->unchanged])->toBe([0, 0, 120]);
});

it('keeps manual edits and updates geometry', function () use ($import) {
    $import($this->rows);
    Unit::firstWhere('code', '5-10')->update(['number' => '510', 'custom_price' => 400000, 'price_area' => 79, 'status' => UnitStatus::Unavailable]);
    $rows = collect($this->rows)->map(fn ($r) => $r['code'] === '5-10' ? [...$r, 'area' => 80.5] : $r)->all();
    $r = $import($rows);
    $u = Unit::firstWhere('code', '5-10');
    expect($r->updated)->toBe(1)
        ->and((float) $u->area)->toBe(80.5)
        ->and([$u->number, $u->custom_price, (float) $u->price_area, $u->status])
        ->toBe(['510', 400000, 79.0, UnitStatus::Unavailable]);
});

it('reports but never deletes apartments missing from the file', function () use ($import) {
    $import($this->rows);
    Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'area' => 50, 'price_area' => 50]);
    $r = $import(array_values(array_filter($this->rows, fn ($r) => $r['code'] !== '2-01')));
    expect($r->missing)->toBe(['2-01'])->and(Unit::count())->toBe(121);
});

it('rejects unknown floors atomically', function () use ($import) {
    $rows = [...$this->rows, [...$this->rows[0], 'code' => 'X-01', 'floor' => 'X']];
    expect(fn () => $import($rows))->toThrow(InvalidArgumentException::class)
        ->and(Unit::count())->toBe(0);
});

it('runs as a command', function () {
    $this->artisan('units:import')->expectsOutputToContain('Создано: 120')->assertSuccessful();
});

it('reports a unit code that moves to another layout', function () use ($import) {
    $import($this->rows);
    $old = Unit::firstWhere('code', '5-10')->layout_id;
    $rows = collect($this->rows)->map(fn ($r) => $r['code'] === '5-10' ? [...$r, 'layout' => 'zz999'] : $r)->all();
    $r = $import($rows);
    expect($r->layoutChanges)->toBe(['5-10' => [$old, 'zz999']])
        ->and($import($rows)->layoutChanges)->toBe([]);
});

it('prints a warning for every layout change in the command', function () use ($import) {
    $import($this->rows);
    $old = Unit::firstWhere('code', '5-10')->layout_id;
    $file = tempnam(sys_get_temp_dir(), 'units').'.json';
    file_put_contents($file, json_encode(collect($this->rows)->map(fn ($r) => $r['code'] === '5-10' ? [...$r, 'layout' => 'zz999'] : $r)->all()));
    $this->artisan('units:import', ['path' => $file])
        ->expectsOutputToContain("5-10: планировка {$old} → zz999")
        ->expectsOutputToContain('Сменили планировку: 1')
        ->assertSuccessful();
    unlink($file);
});
