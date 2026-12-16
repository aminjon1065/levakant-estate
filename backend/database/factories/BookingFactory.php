<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'client_id' => Client::factory(),
            'status' => BookingStatus::Active,
            'starts_at' => now()->startOfSecond(),
            'expires_at' => now()->startOfSecond()->addDays(7),
        ];
    }
}
