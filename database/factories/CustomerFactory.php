<?php

namespace Database\Factories;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Pop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '0171'.fake()->numerify('#######'),
            'address' => fake()->streetAddress(),
            'pop_id' => Pop::factory(),
            // Region always follows the POP, as SaveCustomer does.
            'region_id' => fn (array $attributes) => Pop::query()->whereKey($attributes['pop_id'])->value('region_id'),
            'package_id' => Package::factory(),
            'status' => CustomerStatus::Active,
            'connection_type' => ConnectionType::Pppoe,
            'pppoe_username' => fake()->unique()->userName(),
            'pppoe_password' => fake()->password(8, 12),
        ];
    }
}
