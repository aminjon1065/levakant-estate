<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'name' => fake()->company(),
            'installment_down_min' => 30,
            'installment_months' => [6, 12, 18, 24],
            'full_pay_discount' => 5,
            'terrace_coef' => 0,
        ];
    }
}
