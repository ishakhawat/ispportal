<?php

namespace Tests\Feature;

use App\Enums\CheckoutStatus;
use App\Enums\ConnectionType;
use App\Enums\Currency;
use App\Enums\CustomerStatus;
use App\Enums\PaymentGateway;
use App\Enums\RouterStatus;
use App\Enums\UpstreamStatus;
use App\Enums\UpstreamType;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\Router;
use App\Models\UpstreamLink;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->owner()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_each_part_goes_only_to_staff_with_access_and_counts_only_their_customers()
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-22 10:00', 'Asia/Dhaka'));
        [$here, $away] = Pop::factory()->count(2)->create();
        $mine = Customer::factory()->for($here)->create(['region_id' => $here->region_id, 'status' => CustomerStatus::Active, 'pppoe_username' => 'mine', 'expires_at' => '2027-01-25']);
        $other = Customer::factory()->for($away)->create(['region_id' => $away->region_id, 'status' => CustomerStatus::Active, 'pppoe_username' => 'other', 'expires_at' => '2027-01-26']);
        Router::factory()->for($away)->create(['name' => 'Far router'])->forceFill(['status' => RouterStatus::Unreachable, 'checked_at' => now()])->save();

        foreach ([$mine, $other] as $customer) {
            $invoice = Invoice::query()->create(['customer_id' => $customer->id, 'period_start' => '2027-01-01', 'period_end' => '2027-02-01', 'due_at' => '2027-01-20', 'currency' => Currency::Bdt, 'subtotal' => 50000, 'vat' => 0, 'total' => 50000]);
            Payment::query()->create(['invoice_id' => $invoice->id, 'customer_id' => $customer->id, 'method' => PaymentGateway::Cash, 'amount' => 50000, 'paid_at' => now()]);
            DB::table('radacct')->insert(['acctuniqueid' => $customer->pppoe_username, 'username' => $customer->pppoe_username]);
            DB::table('usage_daily')->insert(['customer_id' => $customer->id, 'day' => '2027-01-22', 'download' => 3000, 'upload' => 200]);
        }
        DB::table('radacct')->insert(['acctuniqueid' => 'again', 'username' => 'mine']);

        $this->actingAs($this->staffWithRole('Support agent', $here->region))->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/Dashboard')
                ->where('customers', ['active' => 1, 'new' => 1, 'online' => 1])
                ->where('money.collected', '৳500')
                ->where('money.overdue_count', 1)
                ->has('payments', 1)
                ->where('zones.total', 1)
                ->where('zones.worst', [['id' => $here->id, 'name' => $here->name, 'customers' => 1, 'online' => 1, 'trouble' => null]])
                ->where('attention', fn ($items) => collect($items)->pluck('title')->all() === ['1 overdue bill'])
                ->loadDeferredProps(fn (AssertableInertia $page) => $page->has('traffic', 30)->where('traffic.29', ['label' => '22 Jan', 'download' => 3000, 'upload' => 200])));

        $this->actingAs($this->staffWithRole('NOC engineer'))->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('customers.active', 2)
                ->where('money', null)
                ->where('payments', null)
                ->where('zones.worst.0', ['id' => $away->id, 'name' => $away->name, 'customers' => 1, 'online' => 1, 'trouble' => 'Router down'])
                ->where('attention', fn ($items) => collect($items)->pluck('title')->all() === ['Far router is unreachable']));

        // "Ends soon" on the customer list. The other one's time ends a day too late.
        $this->get(route('admin.customers.index', ['status' => 'ending']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('ending', 1)->has('customers.data', 1)->where('customers.data.0.id', $mine->id));
    }

    public function test_static_ip_customers_do_not_count_as_offline()
    {
        $customer = Customer::factory()->create(['status' => CustomerStatus::Active, 'pppoe_username' => 'rahim']);
        Customer::factory()->for($customer->pop)->create(['region_id' => $customer->region_id, 'status' => CustomerStatus::Active, 'connection_type' => ConnectionType::Static, 'pppoe_username' => null]);
        DB::table('radacct')->insert(['acctuniqueid' => 'rahim', 'username' => 'rahim']);

        $this->actingAs($this->staffWithRole('Owner'))->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('customers.active', 1)->where('customers.online', 1)
                ->where('zones.worst.0.customers', 1)->where('zones.worst.0.online', 1));
    }

    public function test_a_refresh_works_out_only_what_it_asks_for()
    {
        $this->actingAs($this->staffWithRole('Owner'));
        // Sets the version the next request must have.
        $this->get(route('dashboard'));
        DB::enableQueryLog();
        $this->get(route('dashboard'), ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'admin/Dashboard', 'X-Inertia-Partial-Data' => 'zones', 'X-Inertia-Version' => Inertia::getVersion()])->assertOk();

        $this->assertStringNotContainsString('payments', implode(' ', array_column(DB::getQueryLog(), 'query')));
    }

    public function test_money_is_compared_with_the_same_day_of_last_month()
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-31 10:00', 'Asia/Dhaka'));
        $customer = Customer::factory()->create();
        $invoice = Invoice::query()->create(['customer_id' => $customer->id, 'period_start' => '2027-03-01', 'period_end' => '2027-04-01', 'due_at' => '2027-04-05', 'currency' => Currency::Bdt, 'subtotal' => 50000, 'vat' => 0, 'total' => 50000]);
        $pay = fn (string $at, int $amount) => Payment::query()->create(['invoice_id' => $invoice->id, 'customer_id' => $customer->id, 'method' => PaymentGateway::Cash, 'amount' => $amount, 'paid_at' => CarbonImmutable::parse($at, 'Asia/Dhaka')->utc()]);
        $pay('2027-02-01 00:30', 10000);
        $pay('2027-02-28 23:30', 20000);
        $money = fn () => $this->actingAs($this->staffWithRole('Owner'))->get(route('dashboard'))->inertiaProps('money');

        $pay('2027-03-01 09:00', 5050);
        $pay('2027-03-31 09:00', 15000);

        // February has 28 days, so day 31 is compared with all of it.
        $result = $money();
        $this->assertSame(['৳150', '৳0', '৳200.50'], [$result['today'], $result['yesterday'], $result['collected']]);
        $this->assertSame(['amount' => '৳99.50', 'sign' => -1, 'day' => '28 February'], $result['difference']);
        $this->assertCount(31, $result['days']);
        $this->assertEquals([50.5, 300], $result['days'][27]['values']);
        $this->assertEquals([200.5, null], $result['days'][30]['values']);

        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Asia/Dhaka'));
        $result = $money();
        $this->assertSame('৳200', $result['yesterday']);
        $this->assertSame(['amount' => '৳49.50', 'sign' => -1, 'day' => '1 February'], $result['difference']);
        $this->assertNull($result['days'][1]['values'][0]);

        // Nothing to compare with in a first month.
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Dhaka'));
        $this->assertNull($money()['difference']);
    }

    public function test_urgent_items_come_before_things_to_do()
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-22 10:00', 'Asia/Dhaka'));
        $router = Router::factory()->create();
        UpstreamLink::query()->forceCreate([
            'router_id' => $router->id, 'name' => 'IIG 1', 'type' => UpstreamType::Iig, 'interface' => 'sfp1',
            'capacity_mbps' => 1000, 'price' => 100, 'contract_ends_at' => '2027-01-25', 'status' => UpstreamStatus::Up,
        ]);
        $customer = Customer::factory()->create(['pop_id' => $router->pop_id]);
        $this->artisan('billing:invoice');
        Checkout::query()->create([
            'reference' => 'twice', 'invoice_id' => Invoice::query()->sole()->id, 'customer_id' => $customer->id, 'gateway' => PaymentGateway::Bkash,
            'amount' => 100, 'currency' => 'BDT', 'status' => CheckoutStatus::RefundDue,
        ]);

        $this->actingAs($this->staffWithRole('Owner'))->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('attention.0.title', '1 online payment to refund')
                ->where('attention.1.title', 'Renew upstream IIG 1'));
    }

    public function test_every_admin_menu_screen_opens_for_staff()
    {
        $this->actingAs(User::factory()->owner()->create());

        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (str_starts_with($name, 'admin.') && in_array('GET', $route->methods()) && $route->parameterNames() === []) {
                $this->get(route($name, $name === 'admin.header.search' ? ['search' => 'Rahim'] : []))->assertOk();
            }
        }
    }

    public function test_guests_cannot_open_admin_screens()
    {
        $this->get(route('admin.settings.edit', 'company'))->assertRedirect(route('login'));
    }

    public function test_a_live_system_warns_when_background_work_waits_or_fails()
    {
        config(['queue.default' => 'database']);
        $owner = User::factory()->owner()->create();
        $this->app['env'] = 'production';
        $job = fn (string $queue, int $minutes) => ['queue' => $queue, 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes($minutes)->timestamp, 'created_at' => now()->subMinutes($minutes)->timestamp];
        $titles = fn () => array_column($this->actingAs($owner)->get(route('dashboard'))->inertiaProps('attention'), 'title');

        // A large SMS run may take hours.
        DB::table('jobs')->insert([$job('default', 5), $job('low', 120)]);
        $this->assertNotContains('SMS and reconnections are waiting', $titles());

        DB::table('jobs')->insert($job('default', 11));
        DB::table('failed_jobs')->insert(['uuid' => 'a', 'connection' => 'database', 'queue' => 'low', 'payload' => '{}', 'exception' => 'No answer', 'failed_at' => now()->subHour()]);
        $this->assertContains('SMS and reconnections are waiting', $titles());
        $this->assertContains('1 background job failed in the last day', $titles());
    }
}
