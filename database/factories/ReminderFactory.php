<?php

namespace Database\Factories;

use App\Models\Reminder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reminder>
 */
class ReminderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'allChecker' . $this->faker->unique()->randomNumber(),
            'function' => '\App\Models\Reminder@allChecker',
            'schedule' => '30 17 * * *'
            //
        ];
    }
}
