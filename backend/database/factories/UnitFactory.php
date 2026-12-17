<?php

namespace Database\Factories;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Unit> */
class UnitFactory extends Factory
{
    public function definition(): array
    {
        $number = (string) fake()->unique()->numberBetween(1, 9999);
        $area = fake()->randomFloat(2, 40, 120);

        return [
            'project_id' => Project::factory(),
            'floor_id' => fn (array $a) => Floor::create([
                'project_id' => $a['project_id'],
                'key' => fake()->unique()->bothify('?#'),
                'label' => 'Этаж',
                'level' => fake()->numberBetween(2, 9),
            ])->id,
            'code' => $number,
            'number' => $number,
            'type' => UnitType::Apartment,
            'position' => fn () => fake()->unique()->numberBetween(1, 65535), // unsignedSmallInteger
            'rooms' => fake()->numberBetween(1, 4),
            'area' => $area,
            'price_area' => $area,
            'terrace_area' => 0,
            'status' => UnitStatus::Free,
        ];
    }

    public function onFloor(string $key): static
    {
        return $this->state(function () use ($key) {
            $project = Project::current();
            $floor = Floor::where('project_id', $project->id)->where('key', $key)->firstOrFail();
            $position = (int) Unit::where('floor_id', $floor->id)->max('position') + 1;
            $code = sprintf('%s-%02d', $key, $position);

            return [
                'project_id' => $project->id,
                'floor_id' => $floor->id,
                'position' => $position,
                'code' => $code,
                'number' => $code,
            ];
        });
    }
}
