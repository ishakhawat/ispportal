<?php

namespace Database\Factories;

use App\Models\IpBlock;
use App\Models\Router;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IpBlock>
 */
class IpBlockFactory extends Factory
{
    public function definition(): array
    {
        return [
            'router_id' => Router::factory(),
            // TEST-NET-3 (RFC 5737): documentation addresses, never a real block.
            'network' => '203.0.113.'.(fake()->unique()->numberBetween(0, 7) * 32),
            'prefix' => 27,
            'upstream' => null,
            'price' => 50000,
        ];
    }
}
