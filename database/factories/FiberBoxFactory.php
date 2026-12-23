<?php

namespace Database\Factories;

use App\Models\FiberBox;
use App\Models\Pop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FiberBox>
 */
class FiberBoxFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pop_id' => Pop::factory(),
            'code' => strtoupper(fake()->unique()->bothify('???-B##')),
            'ports' => 8,
        ];
    }
}
