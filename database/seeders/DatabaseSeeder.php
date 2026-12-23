<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Everything a new install needs. Settings and payment methods have defaults in code.
        $this->call([RegionSeeder::class, RoleSeeder::class, AdminSeeder::class]);

        // Development only: staff to sign in as, customers and months of bills to try.
        if (app()->isLocal()) {
            $this->call(DemoSeeder::class);
        }
    }
}
