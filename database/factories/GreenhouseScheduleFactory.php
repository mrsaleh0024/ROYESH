<?php

namespace Database\Factories;

use App\Models\GreenhouseSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GreenhouseSchedule>
 */
class GreenhouseScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'event',
            'status' => 'recorded',
            'title' => fake()->sentence(3),
            'scheduled_at' => now()->addDay(),
        ];
    }
}
