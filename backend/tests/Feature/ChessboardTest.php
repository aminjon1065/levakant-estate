<?php

use App\Enums\Role;
use App\Enums\UnitType;
use App\Filament\Pages\Chessboard;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\UnitImporter;
use Database\Seeders\ProjectSeeder;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));
});

it('draws all 120 apartments', function () {
    $html = livewire(Chessboard::class)->assertOk()->html();
    expect(substr_count($html, 'data-code="'))->toBe(120)
        ->and($html)->toContain('data-code="M-05"')
        ->and($html)->toContain(UnitResource::getUrl('view', ['record' => Unit::firstWhere('code', 'M-05')]));
});

it('dims what the filter excludes', function () {
    $html = livewire(Chessboard::class)->set('rooms', 4)->html();
    expect($html)->toMatch('/data-code="M-05"\s+data-dim="0"/')
        ->and($html)->toMatch('/data-code="M-08"\s+data-dim="0"/')
        ->and(substr_count($html, 'data-dim="1"'))->toBe(118);
});

it('switches to commercial floors', function () {
    Unit::factory()->onFloor('B')->create(['type' => UnitType::Commercial, 'area' => 200, 'price_area' => 200]);
    livewire(Chessboard::class)->set('type', 'commercial')->assertSee('Нижний уровень (−1)')->assertSee('B-01');
});

it('dims units by status', function () {
    Unit::firstWhere('code', 'M-05')->update(['status' => 'reserved']);
    $html = livewire(Chessboard::class)->set('status', 'reserved')->html();
    expect($html)->toMatch('/data-code="M-05"\s+data-dim="0"/')
        ->and(substr_count($html, 'data-dim="1"'))->toBe(119);
});

it('survives garbage query parameters', function () {
    $html = Livewire::withQueryParams(['type' => 'evil', 'rooms' => 'abc', 'status' => 'nope'])
        ->test(Chessboard::class)->assertOk()->html();
    expect(substr_count($html, 'data-code="'))->toBe(120)
        ->and(substr_count($html, 'data-dim="1"'))->toBe(0);

    $html = Livewire::withQueryParams(['rooms' => '12'])->test(Chessboard::class)->assertOk()->html();
    expect(substr_count($html, 'data-dim="1"'))->toBe(0);
});

it('shows status counters', function () {
    Unit::firstWhere('code', 'M-05')->update(['status' => 'sold']);
    livewire(Chessboard::class)->assertSee('Свободно')->assertSee('Продано')->assertSee('Не в продаже');
});

it('is the start page for a manager and hides nothing broken', function () {
    $this->get('/admin')->assertOk()->assertSee('data-code="M-05"', false);
});

it('redirects an admin from the start page to users', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get('/admin')->assertRedirect(UserResource::getUrl('index'));
});

it('falls back to defaults on array query parameters', function () {
    $html = Livewire::withQueryParams(['type' => ['x'], 'rooms' => ['1'], 'status' => ['sold']])
        ->test(Chessboard::class)->assertOk()->set('rooms', 4)->assertOk()->html();
    expect(substr_count($html, 'data-code="'))->toBe(120)
        ->and(substr_count($html, 'data-dim="1"'))->toBe(118);
});

it('marks units with a custom price', function () {
    Unit::firstWhere('code', 'M-05')->update(['custom_price' => 500000]);
    $html = livewire(Chessboard::class)->html();
    expect(substr_count($html, 'data-custom="1"'))->toBe(1)
        ->and($html)->toMatch('/data-code="M-05"[^>]*data-custom="1"/s')
        ->and(substr_count($html, 'title="Своя цена"'))->toBe(1)
        ->and($html)->toMatch('/data-code="M-08"[^>]*data-custom="0"/s');
});

it('formats the area with a comma and keeps the unit on the same line', function () {
    $unit = Unit::firstWhere('code', 'M-05');
    $unit->update(['area' => 82.48, 'price_area' => 82.48]);
    $html = livewire(Chessboard::class)->html();
    expect($html)->toContain("82,48\u{00A0}м²");
});

it('does not fail a real page request with array query parameters', function () {
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Director]));
    $this->get('/admin?type[]=x&rooms[]=1&status[]=sold')->assertOk();
});
