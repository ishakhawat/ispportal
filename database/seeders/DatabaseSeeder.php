<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RegionSeeder::class, RoleSeeder::class]);

        // Local development only: a first owner account to sign in with.
        if (app()->isLocal()) {
            User::firstOrCreate(['email' => 'test@example.com'], [
                'name' => 'Test User',
                'password' => 'password',
                'email_verified_at' => now(),
            ])->forceFill(['role_id' => Role::where('is_owner', true)->value('id')])->save();
        }
    }
}
