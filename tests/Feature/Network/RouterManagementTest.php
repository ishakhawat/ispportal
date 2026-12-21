<?php

namespace Tests\Feature\Network;

use App\Enums\RouterStatus;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Router;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RouterManagementTest extends TestCase
{
    use RefreshDatabase;

    private const RESOURCE = ['cpu-load' => '38', 'version' => '7.16.2 (stable)', 'board-name' => 'CCR2116-12G-4S+'];

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pop = Pop::factory()->create();
    }

    public function test_adding_a_router_checks_it_and_registers_it_with_freeradius()
    {
        $this->fakeRouter('10.0.1.1');

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.routers.store'), $this->form())
            ->assertRedirect(route('admin.network'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $router = Router::sole();
        $this->assertSame(RouterStatus::Online, $router->status);
        $this->assertSame(['7.16.2', 'CCR2116-12G-4S+', 38, 2], [$router->version, $router->model, $router->cpu_load, $router->sessions]);
        $this->assertSame('router-secret-1', $router->password);
        $this->assertNotSame('router-secret-1', DB::table('routers')->value('password'), 'stored encrypted');

        $nas = DB::table('nas')->sole();
        $this->assertSame(['10.0.1.1', $router->radius_secret], [$nas->nasname, $nas->secret]);
        $this->assertSame(32, strlen($router->radius_secret));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://10.0.1.1/rest/system/resource'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('portal:router-secret-1')));
    }

    public function test_routers_are_reached_only_on_a_private_management_address()
    {
        Http::fake();
        $noc = $this->staffWithRole('NOC engineer');

        foreach (['8.8.8.8', '127.0.0.1', 'router.example.com', '10.0.1.1; /system reboot'] as $host) {
            $this->actingAs($noc)
                ->post(route('admin.routers.store'), $this->form(['host' => $host]))
                ->assertSessionHasErrors('host');
        }

        Http::assertNothingSent();
    }

    public function test_a_router_that_does_not_answer_is_saved_as_unreachable_with_the_reason()
    {
        Http::fake(['*' => Http::response(null, 401)]);

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.routers.store'), $this->form())
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertSame(RouterStatus::Unreachable, Router::sole()->status);
        $this->assertStringContainsString(__('The router refused the username or password.'), session('inertia.flash_data.toast.message'));
    }

    public function test_editing_keeps_the_password_and_secret_when_left_blank()
    {
        $this->fakeRouter('10.0.1.2');
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        $secret = $router->radius_secret;

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->put(route('admin.routers.update', $router), $this->form(['host' => '10.0.1.2', 'password' => '']))
            ->assertSessionHasNoErrors();

        $router->refresh();
        $this->assertSame(['10.0.1.2', 'router-pass', $secret], [$router->host, $router->password, $router->radius_secret]);
        $this->assertSame('10.0.1.2', DB::table('nas')->where('router_id', $router->id)->value('nasname'));
    }

    public function test_cpu_at_the_high_load_mark_is_flagged()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        $this->fakeRouter('10.0.1.1', cpu: RouterStatus::HIGH_LOAD);

        $this->artisan('routers:check')->expectsOutput("{$router->name}: High load")->assertSuccessful();

        $this->assertSame(RouterStatus::HighLoad, $router->refresh()->status);
    }

    public function test_only_network_managers_see_setup_commands_and_staff_see_only_their_regions_routers()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id]);
        Router::factory()->create(['pop_id' => Pop::factory()->create(['region_id' => Region::factory()->create()])->id]);
        $technician = $this->staffWithRole('Field technician', $this->pop->region);

        $this->actingAs($technician)->get(route('admin.network'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('routers', 1)
                ->where('routers.0.id', $router->id)
                ->where('routers.0.setup', null)
                ->where('canManage', false));

        $this->actingAs($this->staffWithRole('NOC engineer'))->get(route('admin.network'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('routers', 2)
                ->where('routers', fn ($routers) => str_contains(collect($routers)->pluck('setup')->implode("\n"), "secret={$router->radius_secret} ")));

        $this->actingAs($technician)->post(route('admin.routers.check', $router))->assertForbidden();
    }

    public function test_disconnecting_a_customer_ends_their_session_on_the_pops_routers()
    {
        Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'pppoe_username' => 'rahim']);
        Http::fake([
            '10.0.1.1/rest/ppp/active/remove' => Http::response([]),
            '10.0.1.1/rest/ppp/active?*' => Http::response([['.id' => '*1A']]),
        ]);

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))
            ->post(route('admin.customers.kick', $customer))
            ->assertRedirect(route('admin.customers.show', $customer))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'ppp/active?name=rahim'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'ppp/active/remove') && $request['.id'] === '*1A');
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.kicked', 'subject_id' => $customer->id]);

        // Billing officers may see customers but not disconnect them.
        $this->actingAs($this->staffWithRole('Billing officer'))
            ->post(route('admin.customers.kick', $customer))
            ->assertForbidden();
    }

    public function test_disconnecting_a_dhcp_customer_ends_their_lease()
    {
        Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'connection_type' => 'dhcp', 'pppoe_username' => null, 'mac_address' => 'AA:BB:CC:00:11:22']);
        Http::fake([
            '10.0.1.1/rest/ip/dhcp-server/lease/remove' => Http::response([]),
            '10.0.1.1/rest/ip/dhcp-server/lease?*' => Http::response([['.id' => '*5']]),
        ]);

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))
            ->post(route('admin.customers.kick', $customer))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'lease?mac-address=AA%3ABB%3ACC%3A00%3A11%3A22'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'lease/remove') && $request['.id'] === '*5');
    }

    public function test_saved_dns_servers_go_to_every_ppp_profile_and_dhcp_network()
    {
        $this->fakeRouter('10.0.1.1');
        Http::fake([
            '10.0.1.1/rest/ppp/profile?*' => Http::response([['.id' => '*0'], ['.id' => '*3']]),
            '10.0.1.1/rest/ip/dhcp-server/network?*' => Http::response([['.id' => '*1']]),
            '10.0.1.1/rest/*/set' => Http::response([]),
        ]);

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.routers.store'), $this->form(['dns_servers' => ' 1.1.1.1  8.8.8.8 ']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $sets = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/set'))
            ->map(fn (array $pair) => [str($pair[0]->url())->after('/rest/')->value(), $pair[0]['.id'], $pair[0]['dns-server']])->values()->all();
        $this->assertSame([
            ['ppp/profile/set', '*0', '1.1.1.1,8.8.8.8'],
            ['ppp/profile/set', '*3', '1.1.1.1,8.8.8.8'],
            ['ip/dhcp-server/network/set', '*1', '1.1.1.1,8.8.8.8'],
        ], $sets);
        $this->assertSame('1.1.1.1,8.8.8.8', Router::sole()->dns_servers);

        // Saving again without changing them does not touch the router's DNS.
        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->put(route('admin.routers.update', Router::sole()), $this->form(['dns_servers' => '1.1.1.1, 8.8.8.8', 'password' => '']));
        $this->assertCount(3, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/set')));
    }

    public function test_dns_servers_must_be_at_most_two_ipv4_addresses()
    {
        Http::fake();

        foreach (['1.1.1.1, 8.8.8.8, 9.9.9.9', 'dns.google', '1.1.1.1; /system reboot', '2606:4700::1111'] as $dns) {
            $this->actingAs($this->staffWithRole('NOC engineer'))
                ->post(route('admin.routers.store'), $this->form(['dns_servers' => $dns]))
                ->assertSessionHasErrors('dns_servers');
        }

        Http::assertNothingSent();
    }

    public function test_v6_routers_get_api_ssl_setup_commands()
    {
        Router::factory()->create(['pop_id' => $this->pop->id, 'api' => 'api', 'port' => 8729]);

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->get(route('admin.network'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('routers.0.setup', fn (string $setup) => str_contains($setup, '/ip service set api-ssl') && ! str_contains($setup, 'rest-api')));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'NAS-01',
            'pop_id' => $this->pop->id,
            'host' => '10.0.1.1',
            'api' => 'rest',
            'port' => 443,
            'username' => 'portal',
            'password' => 'router-secret-1',
            'verify_tls' => 0,
            ...$overrides,
        ];
    }

    private function fakeRouter(string $host, int $cpu = 38): void
    {
        Http::fake([
            "{$host}/rest/system/resource" => Http::response([...self::RESOURCE, 'cpu-load' => (string) $cpu]),
            "{$host}/rest/ppp/active*" => Http::response([['.id' => '*1'], ['.id' => '*2']]),
        ]);
    }
}
