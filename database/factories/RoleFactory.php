<?php

namespace Database\Factories;

use App\Enums\Scope;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    public function definition(): array
    {
        return [
            // Never the name of a real role, such as "Manager".
            'name' => 'Test '.fake()->unique()->jobTitle(),
            'permissions' => [],
            'scope' => Scope::All,
        ];
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes) => ['name' => 'Owner', 'is_owner' => true]);
    }

    /**
     * @param  array<string, string>  $permissions  area => level
     */
    public function with(array $permissions, Scope $scope = Scope::All): static
    {
        return $this->state(fn (array $attributes) => ['permissions' => $permissions, 'scope' => $scope]);
    }
}
