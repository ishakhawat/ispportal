<?php

namespace Tests;

use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * A staff member holding one of the seeded roles, e.g. "Support agent".
     */
    protected function staffWithRole(string $roleName, ?Region $region = null): User
    {
        if (! Role::exists()) {
            $this->seed(RoleSeeder::class);
        }

        return User::factory()->staff(Role::where('name', $roleName)->firstOrFail(), $region)->create();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
