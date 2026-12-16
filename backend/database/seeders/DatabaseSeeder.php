<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Services\Units\UnitImporter;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProjectSeeder::class);

        $rows = json_decode(file_get_contents(database_path('data/units.json')), true, flags: JSON_THROW_ON_ERROR);
        app(UnitImporter::class)->import(Project::current(), $rows);

        if (app()->environment('local')) {
            $this->call(DemoUsersSeeder::class);
        }
    }
}
