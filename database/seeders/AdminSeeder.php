<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The main admin, with the Owner role. Safe to run again: an account that exists is left alone.
 * The password is made up and shown once: this repository is public.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->firstOrNew(['email' => 'shakhawat.flickmedia@gmail.com'], ['name' => 'Admin']);

        if ($admin->exists) {
            return;
        }

        $password = Str::password(20);
        $admin->forceFill([
            'password' => $password,
            'role_id' => Role::query()->where('is_owner', true)->firstOrFail()->id,
            'email_verified_at' => now(),
        ])->save();

        $this->command?->warn("Sign in as {$admin->email} with this password, shown only once: {$password}");
    }
}
