<?php

use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Filament\Pages\PricingSettings;
use App\Filament\Resources\Units\Pages\CreateUnit;
use App\Filament\Resources\Units\Pages\EditUnit;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Filament\Resources\Units\Pages\ViewUnit;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\UnitImporter;
use Database\Seeders\ProjectSeeder;
use Illuminate\Http\UploadedFile;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
    $this->unit = Unit::firstWhere('code', '5-10');
});

$as = fn (Role $r) => test()->actingAs(User::factory()->withMfa()->create(['role' => $r]));

function makeLot(): Unit
{
    return Unit::create([
        'project_id' => Project::current()->id,
        'floor_id' => Floor::firstWhere('key', '1')->id,
        'code' => '1-01', 'number' => '1-01', 'type' => 'commercial', 'position' => 1,
        'area' => 50, 'price_area' => 50, 'deal_type' => 'sale_or_lease', 'status' => 'free',
    ]);
}

it('shows managers the list, read-only', function () use ($as) {
    $as(Role::Manager);
    livewire(ListUnits::class)->set('tableRecordsPerPage', 'all')->assertCanSeeTableRecords([$this->unit])->assertCountTableRecords(120);
    $this->get(UnitResource::getUrl('edit', ['record' => $this->unit]))->assertForbidden();
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])->assertActionHidden('takeOffSale');
});

it('keeps admins out of units', function () use ($as) {
    $as(Role::Admin)->get(UnitResource::getUrl('index'))->assertForbidden();
    expect(UnitResource::canGloballySearch())->toBeFalse();
});

it('lets a director set a custom price', function () use ($as) {
    $as(Role::Director);
    livewire(EditUnit::class, ['record' => $this->unit->getRouteKey()])
        ->fillForm(['custom_price' => 400000])->call('save')->assertHasNoFormErrors();
    expect($this->unit->fresh()->price)->toBe(400000);
});

it('rejects invalid edit values', function () use ($as) {
    $as(Role::Director);
    livewire(EditUnit::class, ['record' => $this->unit->getRouteKey()])
        ->fillForm(['custom_price' => 0, 'price_area' => -1, 'terrace_area' => -1])
        ->call('save')->assertHasFormErrors(['custom_price', 'price_area', 'terrace_area']);
});

it('numbers commercial lots per floor', function () use ($as) {
    $as(Role::Director);
    $floor1 = Floor::firstWhere('key', '1')->id;
    foreach ([120.5, 80] as $area) {
        livewire(CreateUnit::class)->fillForm(['floor_id' => $floor1, 'area' => $area, 'deal_type' => 'sale_or_lease'])
            ->call('create')->assertHasNoFormErrors();
    }
    expect(Unit::where('type', 'commercial')->orderBy('position')->pluck('code')->all())->toBe(['1-01', '1-02']);
    $lot = Unit::firstWhere('code', '1-01');
    expect($lot->number)->toBe('1-01')->and($lot->status)->toBe(UnitStatus::Free)->and($lot->price)->toBeNull();
    livewire(CreateUnit::class)->fillForm(['floor_id' => Floor::firstWhere('key', '5')->id, 'area' => 10])
        ->call('create')->assertHasFormErrors(['floor_id']);
});

it('forbids managers to create lots', function () use ($as) {
    $as(Role::Manager)->get(UnitResource::getUrl('create'))->assertForbidden();
});

it('takes off sale with a reason shown in history', function () use ($as) {
    $as(Role::Director);
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])
        ->callAction('takeOffSale', ['reason' => 'Резерв застройщика'])->assertHasNoActionErrors();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Unavailable);
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])->assertSee('Резерв застройщика');
});

it('returns to sale after taking off', function () use ($as) {
    $as(Role::Director);
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])
        ->callAction('takeOffSale', ['reason' => 'Резерв'])
        ->assertActionHidden('takeOffSale')->assertActionVisible('returnToSale')
        ->callAction('returnToSale', ['reason' => 'Передумали'])->assertHasNoActionErrors();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free);
});

it('requires a reason for status actions', function () use ($as) {
    $as(Role::Director);
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])
        ->callAction('takeOffSale', ['reason' => ''])->assertHasActionErrors(['reason' => 'required']);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free);
});

it('shows who changed the custom price and from what to what', function () {
    $director = User::factory()->withMfa()->create(['role' => Role::Director, 'name' => 'Фарход Руководитель']);
    $this->actingAs($director);
    $this->unit->update(['custom_price' => 400000]);
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])
        ->assertSee('Фарход Руководитель')
        ->assertSee('Своя цена')
        ->assertSee("— → 400\u{00A0}000");
});

it('lets a director delete a free commercial lot but never an apartment', function () use ($as) {
    $as(Role::Director);
    $lot = makeLot();
    expect(auth()->user()->can('delete', $lot))->toBeTrue()
        ->and(auth()->user()->can('delete', $this->unit))->toBeFalse()
        ->and(auth()->user()->can('deleteAny', Unit::class))->toBeFalse();
    livewire(ViewUnit::class, ['record' => $lot->getRouteKey()])->callAction('delete');
    expect(Unit::find($lot->id))->toBeNull();

    $lot2 = makeLot();
    $lot2->update(['status' => 'sold']);
    expect(auth()->user()->can('delete', $lot2))->toBeFalse();
});

it('does not let managers delete lots', function () use ($as) {
    $as(Role::Manager);
    expect(auth()->user()->can('delete', makeLot()))->toBeFalse();
});

it('prices a lot created in the admin once a commercial rate is set', function () use ($as) {
    $as(Role::Director);
    $floor1 = Floor::firstWhere('key', '1');
    livewire(CreateUnit::class)->fillForm(['floor_id' => $floor1->id, 'area' => 80.5, 'deal_type' => 'sale_or_lease'])
        ->call('create')->assertHasNoFormErrors();
    $lot = Unit::firstWhere('code', '1-01');
    expect((float) $lot->price_area)->toBe(80.5);
    $floor1->rates()->where('unit_type', 'commercial')->delete();
    livewire(PricingSettings::class)->fillForm(['rates_commercial' => ['1' => 9000]])->call('save')->assertHasNoFormErrors();
    expect($lot->fresh()->price)->toBe((int) round(80.5 * 9000))->and($lot->fresh()->price)->not->toBe(0);
});

it('defaults a missing price area to the area on save', function () {
    $lot = Unit::create([
        'project_id' => Project::current()->id, 'floor_id' => Floor::firstWhere('key', '1')->id,
        'code' => '1-01', 'number' => '1-01', 'type' => 'commercial', 'position' => 1,
        'area' => 42, 'price_area' => 0, 'deal_type' => 'sale_or_lease', 'status' => 'free',
    ]);
    expect((float) $lot->fresh()->price_area)->toBe(42.0);
});

it('rejects an SVG plan upload for a lot', function () use ($as) {
    $as(Role::Director);
    $floor1 = Floor::firstWhere('key', '1')->id;
    $svg = UploadedFile::fake()->createWithContent('plan.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    livewire(CreateUnit::class)->fillForm(['floor_id' => $floor1, 'area' => 50, 'plan_image' => $svg])
        ->call('create')->assertHasFormErrors(['plan_image']);
    expect(Unit::where('type', 'commercial')->count())->toBe(0);
    $png = UploadedFile::fake()->image('plan.png', 100, 100);
    livewire(CreateUnit::class)->fillForm(['floor_id' => $floor1, 'area' => 50, 'plan_image' => $png])
        ->call('create')->assertHasNoFormErrors();
});
