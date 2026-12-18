<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class TechnicianTeamFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('TIM-####??'),
            'name' => 'Tim '.fake()->city(),
            'leader_name' => fake()->name(),
            'is_active' => true,
        ];
    }
}
