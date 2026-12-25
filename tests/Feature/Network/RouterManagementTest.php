<?php

namespace Tests\Feature\Network;

use App\Enums\RouterStatus;
use App\Enums\SettingGroup;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Router;
use App\Network\RadiusClient;
use App\Network\RadiusReply;
use App\Network\RouterError;
use App\Network\RouterSetup;
use App\Network\RouterTls;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use Tests\TestCase;

class RouterManagementTest extends TestCase
{
    use RefreshDatabase;

    private const RESOURCE = ['cpu-load' => '38', 'version' => '7.16.2 (stable)', 'board-name' => 'CCR2116-12G-4S+'];

    private const SERVER_KEY = 'c2VydmVyLXNlcnZlci1zZXJ2ZXItc2VydmVyLXNlcnY=';

    private const ROUTER_KEY = 'cm91dGVyLXJvdXRlci1yb3V0ZXItcm91dGVyLXJvdXQ=';

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pop = Pop::factory()->create();
        $this->server([
            'portal_address' => '10.0.0.5',
            'radius_address' => '10.0.0.6',
            'public_address' => '8.8.4.4',
            'wireguard_address' => '10.99.0.1/29',
            'wireguard_public_key' => self::SERVER_KEY,
        ]);
    }

    /** @param array<string, mixed> $addresses */
    private function server(array $addresses): void
    {
        app(Settings::class)->put(SettingGroup::Network, $addresses);
    }

    public function test_a_new_router_gets_its_own_password_and_opens_its_commands()
    {
        Http::fake();

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.routers.store'), $this->form(['password' => '']))
            ->assertRedirect(route('admin.network'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.router_commands', Router::sole()->id);

        $router = Router::sole();
        $this->assertSame([RouterStatus::Unknown, 32, 32], [$router->status, strlen($router->password), strlen($router->radius_secret)]);
        $this->assertNotSame($router->password, DB::table('routers')->value('password'), 'stored encrypted');

        $nas = DB::table('nas')->sole();
        $this->assertSame(['10.0.1.1', $router->radius_secret], [$nas->nasname, $nas->secret]);
        Http::assertNothingSent(); // its commands have not run yet
    }

    public function test_the_first_check_saves_the_certificate_and_tries_everything_the_portal_needs()
    {
        $router = $this->newRouter();
        $this->fakeRouter('10.0.1.1');
        $this->fakeRadius('10.0.0.6', RadiusReply::Nak);
        $this->showsCertificate();

        $this->actingAs($this->staffWithRole('NOC engineer'))->post(route('admin.routers.check', $router))
            ->assertSessionHas('inertia.flash_data.router_check.checks', fn (array $checks) => array_column($checks, 'ok') === [true, true, true, true]);

        $router->refresh();
        $this->assertSame([RouterStatus::Online, '7.16.2', 'CCR2116-12G-4S+', 38, 2], [$router->status, $router->version, $router->model, $router->cpu_load, $router->sessions]);
        $this->assertSame($this->certificate(), $router->certificate);
    }

    public function test_a_check_says_which_part_fails()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        $this->fakeRouter('10.0.1.1');
        $this->fakeRadius('10.9.9.9', RadiusReply::NoAnswer); // points at some other server

        $this->actingAs($this->staffWithRole('NOC engineer'))->post(route('admin.routers.check', $router))
            ->assertSessionHas('inertia.flash_data.router_check.checks', fn (array $checks) => array_column($checks, 'ok') === [true, true, false, false]
                && str_contains($checks[2]['detail'], '10.0.0.6') && str_contains($checks[3]['detail'], '3799'));
    }

    public function test_a_wrong_password_is_told_apart_from_no_answer()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        Http::fake(['*' => Http::response(null, 401)]);
        $noc = $this->staffWithRole('NOC engineer');
        $states = fn (array $expected) => fn (array $checks) => array_column($checks, 'ok') === $expected;

        $this->showsCertificate();
        $this->actingAs($noc)->post(route('admin.routers.check', $router))
            ->assertSessionHas('inertia.flash_data.router_check.checks', $states([true, false, null, null]));
        $this->assertSame([RouterStatus::Unreachable, 'The router refused the username or password.'], [$router->refresh()->status, $router->problem]);

        $this->mock(RouterTls::class, fn (MockInterface $mock) => $mock->allows('certificate')->andThrow(RouterError::unreachable($router)));
        $this->actingAs($noc)->post(route('admin.routers.check', $router))
            ->assertSessionHas('inertia.flash_data.router_check.checks', $states([false, null, null, null]));
    }

    public function test_over_a_public_ip_no_password_is_sent_until_the_code_from_the_router_matches()
    {
        $router = $this->newRouter(['connection' => 'public', 'host' => '9.9.9.9']);
        $this->fakeRouter('9.9.9.9');
        $this->fakeRadius('8.8.4.4', RadiusReply::Nak);
        $this->showsCertificate();
        $noc = $this->staffWithRole('NOC engineer');

        // No code, someone else's certificate, and not a code at all.
        $this->actingAs($noc)->post(route('admin.routers.check', $router));
        $this->artisan('routers:check');
        $this->actingAs($noc)->post(route('admin.routers.check', $router), ['code' => str_repeat('ab', 32)]);
        $this->actingAs($noc)->post(route('admin.routers.check', $router), ['code' => 'portal-api'])->assertSessionHasErrors('code');
        Http::assertNothingSent();
        $this->assertNull($router->refresh()->certificate);

        $code = strtoupper(implode(':', str_split((string) openssl_x509_fingerprint($this->certificate(), 'sha256'), 2)));
        $this->actingAs($noc)->post(route('admin.routers.check', $router), ['code' => $code])->assertSessionHasNoErrors();
        $this->assertSame(RouterStatus::Online, $router->refresh()->status);
    }

    public function test_a_public_ip_must_be_public_and_not_the_servers_own()
    {
        foreach (['10.0.1.1', '127.0.0.1', '169.254.169.254', '100.64.0.1', '8.8.4.4', 'router.example.com'] as $host) {
            $this->actingAs($this->staffWithRole('NOC engineer'))
                ->post(route('admin.routers.store'), $this->form(['connection' => 'public', 'host' => $host]))
                ->assertSessionHasErrors('host');
        }
    }

    public function test_wireguard_routers_get_the_next_free_address_and_keep_their_private_key()
    {
        $first = $this->newRouter(['connection' => 'wireguard', 'host' => '']);
        $second = $this->newRouter(['connection' => 'wireguard', 'host' => '1.2.3.4', 'name' => 'NAS-02']);
        $this->assertSame(['10.99.0.2', '10.99.0.3'], [$first->host, $second->host]);

        $noc = $this->staffWithRole('NOC engineer');
        $setup = $this->actingAs($noc)->postJson(route('admin.routers.setup', $first))->assertOk()->json();
        $this->assertTrue($setup['needs_code']);
        $this->assertStringContainsString('address=10.99.0.2/29 interface=isp-portal', $setup['commands']);
        $this->assertStringContainsString('public-key="'.self::SERVER_KEY.'" endpoint-address=8.8.4.4 endpoint-port=51820 allowed-address=10.99.0.1/32', $setup['commands']);
        $this->assertStringNotContainsString('private-key', $setup['commands']);

        // The server's own key is refused; the router's is saved and put in the server's block.
        $this->mock(RouterTls::class, fn (MockInterface $mock) => $mock->allows('certificate')->andThrow(RouterError::unreachable($first)));
        $this->post(route('admin.routers.check', $first), ['code' => self::SERVER_KEY])->assertSessionHasErrors('code');
        $this->post(route('admin.routers.check', $first), ['code' => self::ROUTER_KEY])->assertSessionHasNoErrors();
        $this->post(route('admin.routers.check', $second), ['code' => self::ROUTER_KEY])->assertSessionHasErrors('code');
        $this->assertSame("# NAS-01\n[Peer]\nPublicKey = ".self::ROUTER_KEY."\nAllowedIPs = 10.99.0.2/32", app(RouterSetup::class)->server($first->refresh()));

        foreach (range(3, 5) as $number) {
            $this->newRouter(['connection' => 'wireguard', 'name' => "NAS-0{$number}"]);
        }

        // A /29 has six addresses: the server and five routers.
        $this->post(route('admin.routers.store'), $this->form(['connection' => 'wireguard']))->assertSessionHasErrors('connection');
    }

    public function test_wireguard_needs_v7_and_a_server_that_is_set_up()
    {
        $noc = $this->staffWithRole('NOC engineer');
        $this->actingAs($noc)->post(route('admin.routers.store'), $this->form(['connection' => 'wireguard', 'api' => 'api']))->assertSessionHasErrors('connection');

        $this->server(['wireguard_public_key' => null]);
        $this->actingAs($noc)->post(route('admin.routers.store'), $this->form(['connection' => 'wireguard']))
            ->assertSessionHasErrors(['connection' => 'Fill in WireGuard public key in Network settings first.']);
    }

    public function test_the_commands_let_only_the_portal_in_and_can_run_again()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1', 'password' => 'a"b\\c$d', 'dns_servers' => '1.1.1.1,8.8.8.8']);
        $commands = app(RouterSetup::class)->commands($router);

        // The rules stand above the router's own, so a drop rule does not hide them.
        $this->assertStringContainsString('/ip firewall filter add chain=input action=accept protocol=tcp dst-port=443 src-address=10.0.0.5 comment="ISP portal: API" place-before=$first', $commands);
        $this->assertStringContainsString('/ip firewall filter add chain=input action=accept protocol=udp dst-port=3799 src-address=10.0.0.5 comment="ISP portal: speed changes" place-before=$first', $commands);
        // FreeRADIUS is on another server here, and the router takes speed changes only from addresses in its list.
        $this->assertStringContainsString("/radius add address=10.0.0.5 secret=\"{$router->radius_secret}\"", $commands);
        $this->assertStringContainsString('password="a\\"b\\\\c\\$d"', $commands);
        $this->assertStringContainsString('/ppp profile set [find] dns-server=1.1.1.1,8.8.8.8', $commands);

        // Every rule it adds carries the comment that the next run removes it by.
        preg_match_all('/^\/ip firewall \S+ add .*$/m', $commands, $rules);
        $this->assertCount(8 + 8, $rules[0]);
        $this->assertSame($rules[0], array_values(array_filter($rules[0], fn (string $rule) => str_contains($rule, 'comment="ISP portal'))));
        $this->assertSame(substr_count($commands, '{'), substr_count($commands, '}'));
    }

    public function test_on_the_same_network_only_private_addresses_are_accepted()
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

    public function test_editing_keeps_the_password_and_secret_when_left_blank()
    {
        Http::fake();
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        $secret = $router->radius_secret;

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->put(route('admin.routers.update', $router), $this->form(['host' => '10.0.1.2', 'password' => '']))
            ->assertSessionHasNoErrors();

        $router->refresh();
        $this->assertSame(['10.0.1.2', 'router-pass', $secret], [$router->host, $router->password, $router->radius_secret]);
        $this->assertSame('10.0.1.2', DB::table('nas')->where('router_id', $router->id)->value('nasname'));
        $this->assertNull($router->certificate, 'another address may be another device');
        Http::assertNothingSent();
    }

    public function test_cpu_at_the_high_load_mark_is_flagged()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);
        $this->fakeRouter('10.0.1.1', cpu: RouterStatus::HIGH_LOAD);

        $this->artisan('routers:check')->expectsOutput("{$router->name}: High load")->assertSuccessful();

        $this->assertSame(RouterStatus::HighLoad, $router->refresh()->status);
    }

    public function test_a_router_moved_while_the_checks_run_is_checked_at_its_new_address()
    {
        $first = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1', 'certificate' => null]);
        $second = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.2', 'certificate' => null]);
        $asked = [];

        $this->mock(RouterTls::class, function (MockInterface $mock) use ($first, $second, &$asked) {
            $mock->allows('certificate')->andReturnUsing(function (Router $router) use ($first, $second, &$asked) {
                $asked[] = $router->host;

                if ($router->is($first)) {
                    Router::query()->whereKey($second->id)->update(['host' => '10.0.1.3']);
                }

                throw RouterError::unreachable($router);
            });
        });

        $this->artisan('routers:check');

        $this->assertSame(['10.0.1.1', '10.0.1.3'], $asked);
    }

    public function test_only_network_managers_get_the_commands_and_staff_see_only_their_regions_routers()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id]);
        $elsewhere = Router::factory()->create(['pop_id' => Pop::factory()->create(['region_id' => Region::factory()->create()])->id]);
        $technician = $this->staffWithRole('Field technician', $this->pop->region);

        $this->actingAs($technician)->get(route('admin.network'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('routers', 1)
                ->where('routers.0.id', $router->id)
                ->where('canManage', false));
        $this->actingAs($technician)->postJson(route('admin.routers.setup', $router))->assertForbidden();
        $this->actingAs($technician)->post(route('admin.routers.check', $router))->assertForbidden();

        $noc = $this->staffWithRole('NOC engineer');
        $page = $this->actingAs($noc)->get(route('admin.network'))->assertInertia(fn (AssertableInertia $page) => $page->has('routers', 2));
        $page->assertDontSee($router->radius_secret)->assertDontSee('router-pass');

        $setup = $this->actingAs($noc)->postJson(route('admin.routers.setup', $router))->assertOk();
        $this->assertStringContainsString('no-store', (string) $setup->headers->get('Cache-Control'));
        $this->assertStringContainsString($router->radius_secret, $setup->json('commands'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'router.commands_viewed', 'subject_id' => $router->id, 'user_id' => $noc->id]);

        // The same right in one region gives nothing in another.
        $regional = $this->staffWithRole('NOC engineer', $this->pop->region);
        $regional->update(['region_id' => $this->pop->region_id]);
        $regional->role->update(['scope' => 'region']);
        $this->actingAs($regional->refresh())->postJson(route('admin.routers.setup', $elsewhere))->assertForbidden();
        $this->actingAs($regional)->post(route('admin.routers.check', $elsewhere))->assertForbidden();
    }

    public function test_commands_wait_for_the_server_settings()
    {
        $this->server(['portal_address' => null]);
        $router = Router::factory()->create(['pop_id' => $this->pop->id]);

        $this->actingAs($this->staffWithRole('NOC engineer'))->postJson(route('admin.routers.setup', $router))
            ->assertJson(['missing' => ['Portal private IP'], 'commands' => null]);
    }

    public function test_a_blank_freeradius_address_means_the_portals_own_server()
    {
        $this->server(['radius_address' => null]);
        $router = Router::factory()->create(['pop_id' => $this->pop->id]);

        $setup = $this->actingAs($this->staffWithRole('NOC engineer'))->postJson(route('admin.routers.setup', $router));
        $commands = $setup->json('commands');
        $this->assertSame("sudo ufw allow proto udp from {$router->host} to any port 1812,1813", $setup->json('server'));
        $this->assertSame(1, substr_count($commands, '/radius add'));
        $this->assertStringContainsString('/radius add address=10.0.0.5 ', $commands);
    }

    public function test_the_page_says_when_the_checks_have_stopped()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id]);
        $noc = $this->staffWithRole('NOC engineer');

        foreach ([[1, null], [6, '6 minutes ago']] as [$minutes, $stale]) {
            $router->forceFill(['checked_at' => now()->subMinutes($minutes)])->save();
            $this->actingAs($noc)->get(route('admin.network'))->assertInertia(fn (AssertableInertia $page) => $page->where('stale', $stale));
        }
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
            ->from(route('admin.customers.index', ['search' => 'rahim']))
            ->post(route('admin.customers.kick', $customer))
            ->assertRedirect(route('admin.customers.index', ['search' => 'rahim']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'ppp/active?name=rahim'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'ppp/active/remove') && $request['.id'] === '*1A');
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.kicked', 'subject_id' => $customer->id]);

        $listed = fn (bool $canKick) => $this->get(route('admin.customers.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('customers.data.0.canKick', $canKick));
        $listed(true);

        // Before the installation there is no connection to restart.
        $customer->forceFill(['status' => 'pending'])->save();
        $this->get(route('admin.customers.show', $customer))->assertInertia(fn (AssertableInertia $page) => $page->where('canKick', false));
        $listed(false);
        $this->post(route('admin.customers.kick', $customer))->assertUnprocessable();

        // Nor after the customer has left.
        $customer->forceFill(['status' => 'closed'])->save();
        $listed(false);

        // Billing officers may see customers but not disconnect them.
        $customer->forceFill(['status' => 'active'])->save();
        $this->actingAs($this->staffWithRole('Billing officer'))
            ->post(route('admin.customers.kick', $customer))
            ->assertForbidden();
        $listed(false);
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

        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1']);

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->put(route('admin.routers.update', $router), $this->form(['dns_servers' => ' 1.1.1.1  8.8.8.8 ', 'password' => '']))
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
        $commands = app(RouterSetup::class)->commands(Router::factory()->create(['api' => 'api', 'port' => 8729]));

        $this->assertStringContainsString('/ip service set api-ssl', $commands);
        $this->assertStringNotContainsString('rest-api', $commands);
    }

    public function test_the_portals_user_is_never_the_routers_own_admin()
    {
        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.routers.store'), $this->form(['username' => 'Admin']))
            ->assertSessionHasErrors('username');
    }

    /** @param array<string, mixed> $overrides */
    private function newRouter(array $overrides = []): Router
    {
        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.routers.store'), $this->form($overrides))
            ->assertSessionHasNoErrors();

        return Router::query()->latest('id')->firstOrFail();
    }

    private function certificate(): string
    {
        return (string) file_get_contents(database_path('factories/router.pem'));
    }

    private function showsCertificate(): void
    {
        $this->mock(RouterTls::class, fn (MockInterface $mock) => $mock->allows('certificate')->andReturn($this->certificate()));
    }

    /** What the router says about RADIUS, and how it answers a disconnect. */
    private function fakeRadius(string $server, RadiusReply $reply): void
    {
        Http::fake([
            '*/rest/radius?*' => fn (Request $request) => Http::response(str_contains($request->url(), "address={$server}&") ? [['service' => 'ppp,dhcp', 'disabled' => 'false']] : []),
            '*/rest/ppp/aaa' => Http::response(['use-radius' => 'true']),
        ]);
        $this->mock(RadiusClient::class, fn (MockInterface $mock) => $mock->allows('disconnect')->andReturn($reply));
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
            'connection' => 'lan',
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
