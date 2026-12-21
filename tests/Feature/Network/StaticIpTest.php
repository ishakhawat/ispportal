<?php

namespace Tests\Feature\Network;

use App\Actions\Radius\SyncRadiusLogin;
use App\Jobs\UpdateLiveSessions;
use App\Models\Customer;
use App\Models\IpBlock;
use App\Models\Pop;
use App\Models\Router;
use App\Models\StaticIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StaticIpTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pop = Pop::factory()->create();
        $this->router = Router::factory()->create(['pop_id' => $this->pop->id]);
    }

    public function test_a_block_must_be_a_public_aligned_block_that_overlaps_no_other()
    {
        IpBlock::factory()->create(['router_id' => $this->router->id, 'network' => '203.0.113.0', 'prefix' => 27]);
        $noc = $this->staffWithRole('NOC engineer');

        foreach (['10.20.0.0/24', '203.0.113.5/27', '203.0.113.16/28', '198.51.100.0/31', '198.51.100.0/20', 'not a block'] as $cidr) {
            $this->actingAs($noc)
                ->post(route('admin.ip-blocks.store'), ['cidr' => $cidr, 'router_id' => $this->router->id, 'price' => '500'])
                ->assertSessionHasErrors('cidr');
        }

        $this->actingAs($noc)
            ->post(route('admin.ip-blocks.store'), ['cidr' => '203.0.113.32/27', 'router_id' => $this->router->id, 'price' => '499.50', 'upstream' => 'IIG 1'])
            ->assertRedirect(route('admin.static-ips'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ip_blocks', ['network' => '203.0.113.32', 'prefix' => 27, 'price' => 49950, 'upstream' => 'IIG 1']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_block.created']);
    }

    public function test_the_next_free_address_goes_to_the_customer_by_radius_and_an_online_session_reconnects()
    {
        $block = IpBlock::factory()->create(['router_id' => $this->router->id, 'network' => '203.0.113.0', 'prefix' => 27]);
        $customer = $this->customer();
        Queue::fake();

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.customers.static-ip.store', $customer), ['ip_block_id' => $block->id, 'price' => '600'])
            ->assertRedirect(route('admin.customers.show', $customer))
            ->assertSessionHasNoErrors();

        // .0 is the network and .1 the gateway, so the first customer address is .2.
        $this->assertDatabaseHas('static_ips', ['ip' => '203.0.113.2', 'customer_id' => $customer->id, 'price' => 60000]);
        $this->assertSame('203.0.113.2', DB::table('radreply')->where('attribute', 'Framed-IP-Address')->value('value'));
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->usernames === [$customer->pppoe_username] && $job->rateLimit === null);
        $this->assertDatabaseHas('audit_logs', ['action' => 'static_ip.assigned', 'subject_id' => $customer->id]);

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->get(route('admin.customers.show', $customer))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('staticIp.ip', '203.0.113.2')
                ->where('staticIp.gateway', '203.0.113.1')
                ->where('staticIp.netmask', '255.255.255.224'));
    }

    public function test_only_customer_addresses_in_the_block_and_not_taken_can_be_typed()
    {
        $block = IpBlock::factory()->create(['router_id' => $this->router->id, 'network' => '203.0.113.0', 'prefix' => 27]);
        $noc = $this->staffWithRole('NOC engineer');
        StaticIp::query()->create(['ip_block_id' => $block->id, 'ip' => '203.0.113.9', 'customer_id' => $this->customer()->id, 'price' => 50000, 'assigned_at' => now()]);
        $customer = $this->customer();

        // network, gateway, broadcast, outside the block, someone else's
        foreach (['203.0.113.0', '203.0.113.1', '203.0.113.31', '203.0.113.40', '203.0.113.9'] as $ip) {
            $this->actingAs($noc)
                ->post(route('admin.customers.static-ip.store', $customer), ['ip_block_id' => $block->id, 'ip' => $ip, 'price' => '500'])
                ->assertSessionHasErrors('ip');
        }

        $this->actingAs($noc)
            ->post(route('admin.customers.static-ip.store', $customer), ['ip_block_id' => $block->id, 'ip' => '203.0.113.20', 'price' => '500'])
            ->assertSessionHasNoErrors();

        // One address per customer.
        $this->actingAs($noc)
            ->post(route('admin.customers.static-ip.store', $customer), ['ip_block_id' => $block->id, 'price' => '500'])
            ->assertSessionHasErrors('ip');

        $this->assertSame(2, StaticIp::query()->whereNotNull('customer_id')->count());
    }

    public function test_a_released_address_rests_before_anyone_else_gets_it()
    {
        $block = IpBlock::factory()->create(['router_id' => $this->router->id, 'network' => '203.0.113.0', 'prefix' => 30]);
        $first = $this->customer();
        $noc = $this->staffWithRole('NOC engineer');
        $this->actingAs($noc)->post(route('admin.customers.static-ip.store', $first), ['ip_block_id' => $block->id, 'price' => '500']);
        $staticIp = StaticIp::query()->sole();

        $this->actingAs($noc)->delete(route('admin.static-ips.destroy', $staticIp))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('radreply')->where('attribute', 'Framed-IP-Address')->value('value'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'static_ip.released', 'subject_id' => $first->id]);

        // A /30 has one customer address, and it is resting.
        $second = $this->customer();
        $this->actingAs($noc)
            ->post(route('admin.customers.static-ip.store', $second), ['ip_block_id' => $block->id, 'price' => '500'])
            ->assertSessionHasErrors('ip');

        $this->travel(IpBlock::REST_DAYS)->days();
        $this->travel(1)->minutes();

        $this->actingAs($noc)
            ->post(route('admin.customers.static-ip.store', $second), ['ip_block_id' => $block->id, 'price' => '500'])
            ->assertSessionHasNoErrors();
        $this->assertSame($second->id, $staticIp->fresh()?->customer_id);
    }

    public function test_blocks_must_be_on_the_customers_pop_and_only_network_managers_in_the_region_assign()
    {
        $elsewhere = IpBlock::factory()->create(['network' => '198.51.100.0', 'prefix' => 28]);
        $block = IpBlock::factory()->create(['router_id' => $this->router->id, 'network' => '203.0.113.0', 'prefix' => 27]);
        $customer = $this->customer();

        $this->actingAs($this->staffWithRole('NOC engineer'))
            ->post(route('admin.customers.static-ip.store', $customer), ['ip_block_id' => $elsewhere->id, 'price' => '500'])
            ->assertSessionHasErrors('ip_block_id');

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))
            ->post(route('admin.customers.static-ip.store', $customer), ['ip_block_id' => $block->id, 'price' => '500'])
            ->assertForbidden();

        // Field technicians see the page but cannot change anything on it.
        $technician = $this->staffWithRole('Field technician', $this->pop->region);
        $this->actingAs($technician)
            ->get(route('admin.static-ips'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/static-ips/Index')
                ->where('canManage', false)
                ->where('stats.usable', 29)
                ->has('blocks', 1));
        $this->actingAs($technician)
            ->put(route('admin.ip-blocks.update', $block), ['price' => '1'])
            ->assertForbidden();
    }

    private function customer(): Customer
    {
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id]);
        app(SyncRadiusLogin::class)->handle($customer);

        return $customer;
    }
}
