<?php

namespace Database\Factories;

use App\Models\Pop;
use App\Models\Region;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pop>
 */
class PopFactory extends Factory
{
    public function definition(): array
    {
        return [
            'region_id' => Region::factory(),
            'name' => fake()->unique()->streetName(),
            'code' => strtoupper(fake()->unique()->lexify('????')),
        ];
    }
}
