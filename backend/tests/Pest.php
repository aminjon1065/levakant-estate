<?php

use App\Enums\Role;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Services\Units\UnitImporter;
use Database\Seeders\ProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function seedSales(): void
{
    test()->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
}

function director(): User
{
    return User::factory()->withMfa()->create(['role' => Role::Director]);
}

function manager(string $name = 'Менеджер'): User
{
    return User::factory()->create(['role' => Role::Manager, 'name' => $name]);
}

function clientWith(string $phone = '+992931234567', ?User $manager = null, string $name = 'Фарход'): Client
{
    $client = Client::factory()->create(['name' => $name, 'manager_id' => $manager?->id]);
    $client->phones()->create(['phone' => $phone]);

    return $client;
}
