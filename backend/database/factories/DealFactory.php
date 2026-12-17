<?php

namespace Database\Factories;

use App\Enums\DealKind;
use App\Enums\DealStatus;
use App\Enums\PaymentMethod;
use App\Models\Deal;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Deal> */
class DealFactory extends Factory
{
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'manager_id' => User::factory(),
            'created_by' => fn (array $a) => $a['manager_id'],
            'kind' => DealKind::Sale,
            'status' => DealStatus::Active,
            'deal_date' => today(),
            'area' => 50,
            'list_price' => 500000,
            'payment' => PaymentMethod::Full,
            'full_pay_discount' => 5,
            'standard_discount' => 25000,
            'own_discount' => 0,
            'final_price' => 475000,
            'approval_reasons' => [],
        ];
    }
}
