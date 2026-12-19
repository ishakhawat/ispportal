<?php

namespace Tests\Feature\Packages;

use App\Enums\AuditAction;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\PackageStatus;
use App\Models\AuditLog;
use App\Models\Package;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PackageManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Home Plus 20M',
            'type' => 'home',
            'status' => 'active',
            'download_mbps' => '20',
            'upload_mbps' => '20',
            'burst_mbps' => '30',
            'burst_seconds' => '30',
            'night_boost' => '1',
            'night_start' => '22:00',
            'night_end' => '06:00',
            'night_speed' => '2',
            'night_days' => 'every',
            'price' => '1000',
            'reseller_price' => '850.50',
            'fair_use_gb' => '',
            'after_limit' => 'half',
            'self_upgrade' => '1',
            ...$overrides,
        ];
    }

    public function test_a_manager_creates_a_package_stored_in_kbps_and_paisa()
    {
        $regions = Region::factory()->count(2)->create();

        $this->actingAs($this->staffWithRole('Manager'))
            ->post(route('admin.packages.store'), $this->form(['regions' => $regions->pluck('id')->all()]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.packages.edit', Package::first()));

        $package = Package::first();
        $this->assertSame(20000, $package->download_kbps);
        $this->assertSame(30000, $package->burst_kbps);
        $this->assertSame(100000, $package->price);
        $this->assertSame(85050, $package->reseller_price);
        $this->assertSame(BoostSpeed::Double, $package->night_speed);
        $this->assertNull($package->fair_use_gb);
        $this->assertNull($package->after_limit, 'No limit means no after-limit rule.');
        $this->assertCount(2, $package->regions);

        $this->get(route('admin.packages.edit', $package))->assertInertia(fn (Assert $page) => $page
            ->component('admin/packages/Edit')
            ->where('package.rate_limits.normal', '20M/20M 30M/30M 15M/15M 30/30')
            ->where('package.rate_limits.boosted', '40M/40M')
            ->missing('package.rate_limits.over_fair_use')
            ->where('package.price', '1000.00')
            ->where('package.night_start', '22:00'));

        $this->assertSame(AuditAction::PackageCreated, AuditLog::sole()->action);
    }

    public function test_switching_options_off_clears_them()
    {
        $package = Package::factory()->create([
            'burst_kbps' => 30000, 'burst_seconds' => 30,
            'night_boost' => true, 'night_start' => '22:00', 'night_end' => '06:00',
            'night_speed' => BoostSpeed::Double, 'night_days' => BoostNights::Every,
        ]);
        $package->regions()->attach(Region::factory()->create());

        $this->actingAs(User::factory()->owner()->create())
            ->put(route('admin.packages.update', $package), $this->form([
                'name' => $package->name, 'burst_mbps' => '', 'night_boost' => '0', 'status' => 'archived',
            ]))
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertNull($package->burst_kbps);
        $this->assertNull($package->burst_seconds);
        $this->assertFalse($package->night_boost);
        $this->assertNull($package->night_start);
        $this->assertSame(PackageStatus::Archived, $package->status);
        $this->assertCount(0, $package->regions, 'No regions ticked means every region.');

        $log = AuditLog::where('action', AuditAction::PackageUpdated)->sole();
        $this->assertSame(30000, $log->before['burst_kbps']);
        $this->assertNull($log->after['burst_kbps']);
        $this->assertSame('All regions', $log->after['regions']);

        $this->get(route('admin.activity.index'))->assertSee('30 Mbps')->assertSee('Archived');
    }

    public function test_rejects_unsafe_packages()
    {
        Package::factory()->create(['name' => 'Taken']);

        $this->actingAs(User::factory()->owner()->create())
            ->post(route('admin.packages.store'), $this->form([
                'name' => 'Taken',
                'burst_mbps' => '20',
                'night_end' => '22:00',
                'reseller_price' => '1200',
                'fair_use_gb' => '500',
                'after_limit' => '',
                'download_mbps' => '20',
            ]))
            ->assertSessionHasErrors(['name', 'burst_mbps', 'night_end', 'after_limit']);

        $this->post(route('admin.packages.store'), $this->form(['reseller_price' => '1200']))
            ->assertSessionHasErrors(['reseller_price' => 'The reseller price cannot be above the customer price.']);

        $this->post(route('admin.packages.store'), $this->form(['download_mbps' => '0', 'price' => '-5', 'regions' => [999]]))
            ->assertSessionHasErrors(['download_mbps', 'price', 'regions.0']);

        $this->assertSame(1, Package::count());
    }

    public function test_view_only_staff_see_packages_but_cannot_change_them()
    {
        $package = Package::factory()->create();

        $this->actingAs($this->staffWithRole('Billing officer'))
            ->get(route('admin.packages.edit', $package))
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

        $this->get(route('admin.packages.create'))->assertForbidden();
        $this->post(route('admin.packages.store'), $this->form())->assertForbidden();
        $this->put(route('admin.packages.update', $package), $this->form())->assertForbidden();
    }

    public function test_staff_without_package_access_cannot_see_them()
    {
        $role = Role::factory()->with(['customers' => 'view'])->create();

        $this->actingAs(User::factory()->staff($role)->create())
            ->get(route('admin.packages.index'))
            ->assertForbidden();
    }

    public function test_packages_cannot_be_deleted()
    {
        $package = Package::factory()->create();

        $this->actingAs(User::factory()->owner()->create())
            ->delete("/admin/packages/{$package->id}")
            ->assertMethodNotAllowed();

        $this->assertModelExists($package);
    }

    public function test_list_shows_active_packages_first()
    {
        Package::factory()->create(['name' => 'Old 8M', 'status' => PackageStatus::Archived, 'download_kbps' => 8000]);
        Package::factory()->create(['name' => 'Family 40M', 'download_kbps' => 40000, 'price' => 150000]);

        $this->actingAs(User::factory()->owner()->create())
            ->get(route('admin.packages.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('packages.0.name', 'Family 40M')
                ->where('packages.0.price', '৳1,500.00')
                ->where('packages.1.status.label', 'Archived'));
    }
}
