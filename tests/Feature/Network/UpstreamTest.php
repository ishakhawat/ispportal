<?php

namespace Tests\Feature\Network;

use App\Enums\UpstreamStatus;
use App\Models\AuditLog;
use App\Models\Pop;
use App\Models\Router;
use App\Models\UpstreamLink;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class UpstreamTest extends TestCase
{
    use RefreshDatabase;

    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00', 'Asia/Dhaka'));
        $this->router = Router::factory()->create(['host' => '10.0.1.1']);
    }

    public function test_the_speed_is_what_the_port_moved_since_the_last_check()
    {
        $this->port(
            [['running' => 'true', 'rx-byte' => '1000', 'tx-byte' => '500']],
            [['running' => 'true', 'rx-byte' => '6150001000', 'tx-byte' => '750000500']],
            [['running' => 'false', 'rx-byte' => '10', 'tx-byte' => '10']], // restarted: counters start again
            [],
        );
        $link = $this->link();

        $this->artisan('routers:check')->assertSuccessful();
        $this->assertSame([UpstreamStatus::Up, null], [$link->refresh()->status, $link->download_bps]);

        $this->travel(30)->seconds();
        $this->artisan('routers:check');
        // 6,150,000,000 bytes received in 30 s is 1.64 Gbps of download.
        $this->assertSame([1_640_000_000, 200_000_000], [$link->refresh()->download_bps, $link->upload_bps]);

        $this->travel(30)->seconds();
        $this->artisan('routers:check');
        $this->assertSame([UpstreamStatus::Down, null, null], [$link->refresh()->status, $link->download_bps, $link->upload_bps]);

        $this->travel(30)->seconds();
        $this->artisan('routers:check');
        $this->assertSame(UpstreamStatus::Missing, $link->refresh()->status);
    }

    public function test_a_router_that_is_down_leaves_its_links_unknown()
    {
        Http::fake(['10.0.1.1/*' => Http::failedConnection()]);
        $link = $this->link(['status' => 'up', 'download_bps' => 5]);

        $this->artisan('routers:check');

        $this->assertSame([UpstreamStatus::Unknown, null], [$link->refresh()->status, $link->download_bps]);
        Http::assertSentCount(1);
    }

    public function test_noc_staff_add_and_edit_links_and_the_totals_count_only_links_in_use()
    {
        $this->port([['running' => 'true', 'rx-byte' => '1', 'tx-byte' => '1']]);
        $this->actingAs($this->staffWithRole('NOC engineer'));

        $this->post(route('admin.upstream-links.store'), $this->form())->assertSessionHasNoErrors();
        $link = UpstreamLink::query()->sole();
        $this->assertSame([25050, UpstreamStatus::Up], [$link->price, $link->status]);
        $this->assertSame(1, AuditLog::query()->where('action', 'upstream.created')->count());

        $this->post(route('admin.upstream-links.store'), $this->form(['name' => 'Other']))->assertSessionHasErrors('interface');
        $this->post(route('admin.upstream-links.store'), $this->form(['name' => 'Other', 'interface' => "ether1\n=x"]))->assertSessionHasErrors('interface');

        $this->get(route('admin.upstream'))->assertInertia(fn (AssertableInertia $page) => $page->component('admin/Upstream')
            // The first reading has no speed yet, so the use is not known.
            ->where('totals.iig', ['working' => 0, 'mbps' => 0, 'download_bps' => 0, 'down_mbps' => 0, 'unknown_mbps' => 2000, 'cost' => '৳501,000'])
            ->where('totals.cost', '৳501,000')
            ->where('links.0.price_each', '৳250.50')
            ->where('links.0.renew_days', 30));

        $this->put(route('admin.upstream-links.update', $link), $this->form(['in_use' => '0']))->assertSessionHasNoErrors();
        $this->get(route('admin.upstream'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totals.iig.unknown_mbps', 0)->where('totals.cost', '৳0')->where('links.0.status.label', 'Not in use'));
    }

    public function test_a_link_that_is_down_is_not_counted_as_free_capacity_and_comes_first()
    {
        $this->link(['status' => 'up', 'download_bps' => 1_640_000_000, 'checked_at' => now()->subSeconds(20)]);
        $this->link(['name' => 'IIG B', 'interface' => 'sfp2', 'status' => 'down', 'download_bps' => 0, 'checked_at' => now()->subSeconds(20)]);
        $this->link(['name' => 'BDIX', 'type' => 'bdix', 'interface' => 'sfp3', 'capacity_mbps' => 1000, 'status' => 'up', 'download_bps' => 0, 'contract_ends_at' => '2026-12-20', 'checked_at' => now()->subHour()]);
        $this->link(['name' => 'A old one', 'interface' => 'sfp4', 'status' => 'down', 'in_use' => false]);

        $this->actingAs($this->staffWithRole('NOC engineer'))->get(route('admin.upstream'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totals.iig', ['working' => 1, 'mbps' => 2000, 'download_bps' => 1_640_000_000, 'down_mbps' => 2000, 'unknown_mbps' => 0, 'cost' => '৳1,000,000'])
            ->where('totals.local.mbps', 1000)
            ->where('totals.stale', true)
            ->where('links', fn ($links) => $links->where('in_use', true)->pluck('name')->all() === ['IIG B', 'BDIX', 'IIG A'])
            ->where('links', fn ($links) => $links->firstWhere('name', 'BDIX')['renew_days'] === -2));
    }

    public function test_only_staff_with_upstream_access_see_links_and_only_of_their_region()
    {
        $link = $this->link();

        $this->actingAs($this->staffWithRole('Support agent', $this->router->pop->region))->get(route('admin.upstream'))->assertForbidden();

        $pop = Pop::factory()->create();
        $far = $this->staffWithRole('Support agent', $pop->region);
        $far->role?->update(['permissions' => ['upstream' => 'manage']]);
        $this->actingAs($far)->get(route('admin.upstream'))->assertInertia(fn (AssertableInertia $page) => $page->has('links', 0));
        $this->put(route('admin.upstream-links.update', $link), $this->form())->assertInvalid('router_id');
        $this->post(route('admin.upstream-links.store'), $this->form(['name' => 'Mine']))->assertInvalid('router_id');
        // Nor can they move it onto a router of their own.
        $this->put(route('admin.upstream-links.update', $link), $this->form(['router_id' => Router::factory()->for($pop)->create()->id]))->assertForbidden();
        $this->assertSame('IIG A', $link->refresh()->name);
    }

    /** @param  list<array<string, string>>  ...$answers  what the router says about the port, one per check */
    private function port(array ...$answers): void
    {
        $ports = Http::sequence();
        array_map(fn (array $answer) => $ports->push($answer), $answers);

        Http::fake([
            '10.0.1.1/rest/system/resource' => Http::response(['version' => '7.20', 'cpu-load' => '10']),
            '10.0.1.1/rest/ppp/active*' => Http::response([]),
            '10.0.1.1/rest/interface*' => $ports->whenEmpty(Http::response(end($answers))),
        ]);
    }

    /** @param  array<string, mixed>  $state */
    private function link(array $state = []): UpstreamLink
    {
        $link = new UpstreamLink(['router_id' => $this->router->id, 'name' => 'IIG A', 'type' => 'iig', 'interface' => 'sfp1', 'capacity_mbps' => 2000, 'price' => 25000, 'in_use' => true]);
        $link->forceFill($state)->save();

        return $link;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'IIG B', 'type' => 'iig', 'provider' => '', 'router_id' => $this->router->id, 'interface' => 'sfp-sfpplus1',
            'capacity_mbps' => '2000', 'price' => '250.50', 'contract_ends_at' => '2027-01-21', 'in_use' => '1', ...$overrides,
        ];
    }
}
