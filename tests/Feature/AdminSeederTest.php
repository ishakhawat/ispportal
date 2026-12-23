<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_main_seeder_makes_one_owner_and_keeps_a_password_they_changed(): void
    {
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])
            ->expectsOutputToContain('with this password, shown only once:')
            ->assertSuccessful();

        $admin = User::query()->sole();
        $this->assertTrue($admin->role?->is_owner);
        $this->assertDatabaseCount('regions', 8);
        $this->assertDatabaseCount('customers', 0); // demo data is for development only

        $admin->update(['password' => 'changed later']);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($admin->password, User::query()->sole()->password);
    }
}
