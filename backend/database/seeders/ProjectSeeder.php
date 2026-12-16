<?php

namespace Database\Seeders;

use App\Enums\UnitType;
use App\Models\Project;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        // Настройки проекта задаёт руководитель в админке: повторный запуск их не трогает.
        $project = Project::firstOrCreate(
            ['slug' => config('crm.project')],
            [
                'name' => 'Retan Plaza',
                'installment_down_min' => 30,
                'installment_months' => [6, 12, 18, 24],
                'full_pay_discount' => 5,
                'terrace_coef' => 0,
            ],
        );

        // key => [label, level, plan_key, apartment rate, commercial rate]
        $floors = [
            'M' => ['Мансардный уровень', 10, 'ph', 6200],
            '9' => ['9 этаж', 9, 'f9', 5800],
            '8' => ['8 этаж', 8, 'typ', 5500],
            '7' => ['7 этаж', 7, 'typ', 5500],
            '6' => ['6 этаж', 6, 'typ', 5500],
            '5' => ['5 этаж', 5, 'typ', 5500],
            '4' => ['4 этаж', 4, 'typ', 5500],
            '3' => ['3 этаж', 3, 'typ', 5500],
            '2' => ['2 этаж', 2, 'typ', 5500],
            '1' => ['1 этаж', 1, null, null],
            'B' => ['Нижний уровень (−1)', -1, null, null],
        ];

        foreach ($floors as $key => [$label, $level, $planKey, $apartmentRate]) {
            $floor = $project->floors()->updateOrCreate(
                ['key' => (string) $key],
                ['label' => $label, 'level' => $level, 'plan_key' => $planKey],
            );

            $type = $apartmentRate === null ? UnitType::Commercial : UnitType::Apartment;
            // Ставки — правка руководителя: только создаём недостающие, существующие не перезаписываем.
            $floor->rates()->firstOrCreate(
                ['unit_type' => $type->value],
                ['rate_per_m2' => $apartmentRate],
            );
        }
    }
}
