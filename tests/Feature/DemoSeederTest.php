<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_makes_customers_in_every_state_and_leaves_an_existing_database_alone(): void
    {
        config(['auth.staff_two_factor' => false]); // as in local development
        $this->seed(DemoSeeder::class);

        $this->assertEqualsCanonicalizing(CustomerStatus::cases(), Customer::query()->distinct()->pluck('status')->all());
        $this->assertSame(CustomerStatus::Suspended, Customer::query()->where('phone', '01700000003')->sole()->status);
        $this->assertTrue(Customer::query()->where('phone', '01700000003')->sole()->suspended_unpaid);

        $this->assertTrue(Customer::query()->where('phone', DemoSeeder::HEAVY_PHONE)->sole()->over_fair_use);

        // The live map has a box where everyone is offline.
        $this->actingAs(User::query()->where('email', 'test@example.com')->sole(), 'web')->get(route('admin.fiber-boxes.index', ['search' => 'MRP-B4']))
            ->assertInertia(fn ($page) => $page->has('boxes.data', 1)->where('boxes.data.0.online', 0)->where('boxes.data.0.offline', fn ($offline) => $offline > 1));

        $payer = Customer::query()->where('phone', DemoSeeder::PHONE)->sole();
        $this->assertSame(CustomerStatus::Active, $payer->status);
        $this->assertSame(1, $payer->invoices()->where('status', InvoiceStatus::Unpaid)->count());
        $this->assertFalse(Invoice::query()->where('created_at', '>', now())->exists());

        $this->post(route('portal.login.attempt'), ['login' => DemoSeeder::PHONE, 'password' => DemoSeeder::PASSWORD])->assertRedirect(route('portal.home'));
        $this->actingAs(User::query()->where('email', 'test@example.com')->sole(), 'web')->get(route('admin.billing'))->assertOk();

        // Nothing waits to text the made-up numbers or call the made-up routers.
        $this->assertSame(0, DB::table('jobs')->count());

        $before = Customer::query()->count();
        $this->seed(DemoSeeder::class);
        $this->assertSame($before, Customer::query()->count());
    }

    public function test_it_refuses_to_run_on_a_live_server(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        (new DemoSeeder)->run();
    }
}
