<?php

use App\Enums\Role;
use App\Enums\UnitType;
use App\Filament\Pages\BulkPricing;
use App\Filament\Pages\PricingSettings;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\UnitImporter;
use Database\Seeders\ProjectSeeder;
use Spatie\Activitylog\Models\Activity;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
});

$director = fn () => test()->actingAs(User::factory()->withMfa()->create(['role' => Role::Director]));

it('is director-only', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));
    $this->get(PricingSettings::getUrl())->assertForbidden();
    $this->get(BulkPricing::getUrl())->assertForbidden();
});

it('hides pricing screens and the journal from the admin role', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $this->get(PricingSettings::getUrl())->assertForbidden();
    $this->get(BulkPricing::getUrl())->assertForbidden();
    $this->get(ActivityResource::getUrl('index'))->assertForbidden();
    expect(PricingSettings::canAccess())->toBeFalse()
        ->and(BulkPricing::canAccess())->toBeFalse()
        ->and(ActivityResource::canAccess())->toBeFalse();
});

it('sets a group rate on every floor of the group', function () use ($director) {
    $director();
    livewire(PricingSettings::class)->fillForm(['group_typ' => 5600])->call('save')->assertHasNoFormErrors();
    expect(Floor::whereIn('key', ['2', '8'])->get()->map->rate(UnitType::Apartment)->all())->toBe([5600, 5600])
        ->and(Unit::firstWhere('code', '2-10')->price)->toBe(449624);
});

it('reprices a floor edited on its own', function () use ($director) {
    $director();
    $before = Unit::firstWhere('code', '5-10')->price;
    livewire(PricingSettings::class)->set('data.rates_apartment.5', 5600)->call('save')->assertHasNoFormErrors();
    expect(Floor::firstWhere('key', '5')->rate(UnitType::Apartment))->toBe(5600)
        ->and(Floor::firstWhere('key', '6')->rate(UnitType::Apartment))->toBe(5500)
        ->and(Unit::firstWhere('code', '5-10')->price)->not->toBe($before);
});

it('creates a commercial rate and prices the floor lots', function () use ($director) {
    $director();
    Unit::create([
        'project_id' => Project::current()->id, 'floor_id' => Floor::firstWhere('key', '1')->id,
        'code' => '1-01', 'number' => '1-01', 'type' => 'commercial', 'position' => 1,
        'area' => 50, 'price_area' => 50, 'deal_type' => 'sale_or_lease', 'status' => 'free',
    ]);
    Floor::firstWhere('key', '1')->rates()->where('unit_type', 'commercial')->delete();
    livewire(PricingSettings::class)->fillForm(['rates_commercial' => ['1' => 9000]])->call('save')->assertHasNoFormErrors();
    expect(Floor::firstWhere('key', '1')->rate(UnitType::Commercial))->toBe(9000)
        ->and(Unit::firstWhere('code', '1-01')->price)->toBe(450000);
});

it('writes one save as one activity batch', function () use ($director) {
    $director();
    Activity::query()->delete();
    livewire(PricingSettings::class)
        ->fillForm(['group_typ' => 5600, 'full_pay_discount' => 7])->call('save')->assertHasNoFormErrors();
    $uuids = Activity::query()->pluck('batch_uuid')->unique();
    expect(Activity::count())->toBeGreaterThan(2)
        ->and($uuids)->toHaveCount(1)
        ->and($uuids->first())->not->toBeNull()
        ->and(Activity::query()->whereNotNull('causer_id')->count())->toBeGreaterThan(0);
});

it('rejects invalid rates', function () use ($director) {
    $director();
    livewire(PricingSettings::class)->set('data.rates_apartment.5', 0)->fillForm(['group_f9' => 2000000])
        ->call('save')->assertHasFormErrors(['rates_apartment.5', 'group_f9']);
});

it('validates terms', function () use ($director) {
    $director();
    livewire(PricingSettings::class)->fillForm(['installment_months' => '6, 12, 24'])->call('save')->assertHasNoFormErrors();
    expect(Project::current()->installment_months)->toBe([6, 12, 24]);
    livewire(PricingSettings::class)->fillForm(['installment_months' => 'abc', 'terrace_coef' => 1.5])
        ->call('save')->assertHasFormErrors(['installment_months', 'terrace_coef']);
});

it('sorts and de-duplicates installment months', function () use ($director) {
    $director();
    livewire(PricingSettings::class)->fillForm(['installment_months' => '24, 6, 12, 12'])->call('save')->assertHasNoFormErrors();
    expect(Project::current()->installment_months)->toBe([6, 12, 24]);
});

it('previews then applies a bulk change', function () use ($director) {
    $director();
    livewire(BulkPricing::class)
        ->fillForm(['floors' => Floor::whereIn('key', ['5', '6', '7', '8'])->pluck('id')->all(), 'type' => 'apartment', 'mode' => 'percent', 'value' => 3])
        ->callAction('preview')->assertSee('5-10')->assertSee("454\u{00A0}843")
        ->callAction('apply');
    expect(Floor::firstWhere('key', '5')->rate(UnitType::Apartment))->toBe(5665);
});

it('applies the current state, not a stale preview', function () use ($director) {
    $director();
    $ids = Floor::whereIn('key', ['5'])->pluck('id')->all();
    $page = livewire(BulkPricing::class)
        ->fillForm(['floors' => $ids, 'type' => 'apartment', 'mode' => 'percent', 'value' => 3])
        ->callAction('preview');
    Floor::firstWhere('key', '5')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 6000]);
    $page->callAction('apply');
    expect(Floor::firstWhere('key', '5')->rate(UnitType::Apartment))->toBe(6180);
});

it('clears the preview when the form changes', function () use ($director) {
    $director();
    livewire(BulkPricing::class)
        ->fillForm(['floors' => Floor::whereIn('key', ['5'])->pluck('id')->all(), 'type' => 'apartment', 'mode' => 'percent', 'value' => 3])
        ->callAction('preview')->assertSee('5-10')
        ->set('data.value', 4)->assertDontSee('5-10');
});

it('reports invalid bulk input', function () use ($director) {
    $director();
    livewire(BulkPricing::class)
        ->fillForm(['floors' => Floor::whereIn('key', ['5'])->pluck('id')->all(), 'type' => 'apartment', 'mode' => 'percent', 'value' => 500])
        ->callAction('preview')->assertNotified();
});

it('shows rate changes in the journal to the director only', function () use ($director) {
    $director();
    Floor::firstWhere('key', '9')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 6000]);
    livewire(ListActivities::class)->assertOk()->assertSee('Ставка: 9 этаж')->assertSee("6\u{00A0}000");
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get(ActivityResource::getUrl('index'))->assertForbidden();
});

it('filters the journal to one bulk batch', function () use ($director) {
    $director();
    livewire(BulkPricing::class)
        ->fillForm(['floors' => Floor::whereIn('key', ['5'])->pluck('id')->all(), 'type' => 'apartment', 'mode' => 'percent', 'value' => 3])
        ->callAction('apply');
    $batch = Activity::query()->whereNotNull('batch_uuid')->value('batch_uuid');
    $own = Activity::query()->whereNull('batch_uuid')->count();
    expect($batch)->not->toBeNull()->and($own)->toBeGreaterThan(0);
    $page = livewire(ListActivities::class)->filterTable('batch', ['batch_uuid' => $batch]);
    $ids = Activity::where('batch_uuid', $batch)->pluck('id')->all();
    $page->assertCanSeeTableRecords(Activity::find($ids))->assertCountTableRecords(count($ids))
        ->assertSee('Массовое изменение');
});

it('labels unit changes and escapes the log', function () use ($director) {
    $director();
    $unit = Unit::firstWhere('code', '5-10');
    $unit->update(['custom_price' => 400000, 'note' => '<script>alert(1)</script>']);
    livewire(ListActivities::class)->assertSee('Квартира 5-10')->assertSee('Своя цена')->assertDontSee('<script>', false);
});

it('narrows the journal to a batch by clicking its badge', function () use ($director) {
    $director();
    livewire(BulkPricing::class)
        ->fillForm(['floors' => Floor::whereIn('key', ['5'])->pluck('id')->all(), 'type' => 'apartment', 'mode' => 'percent', 'value' => 3])
        ->callAction('apply');
    $record = Activity::query()->whereNotNull('batch_uuid')->first();
    $count = Activity::where('batch_uuid', $record->batch_uuid)->count();
    livewire(ListActivities::class)->callTableColumnAction('batch_uuid', $record)->assertCountTableRecords($count);
});
