<?php

namespace Tests\Feature\Packages;

use App\Actions\Approvals\RequestApproval;
use App\Enums\AfterLimit;
use App\Enums\ApprovalAction;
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
use Illuminate\Support\Arr;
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
            'fair_use_gb' => 400, 'after_limit' => AfterLimit::HalfSpeed,
        ]);
        $package->regions()->attach(Region::factory()->create());

        $this->actingAs(User::factory()->owner()->create())
            // The page leaves out the fields of what is switched off.
            ->put(route('admin.packages.update', $package), Arr::except($this->form([
                'name' => $package->name, 'night_boost' => '0', 'status' => 'archived',
            ]), ['burst_mbps', 'burst_seconds', 'night_start', 'night_end', 'night_speed', 'night_days', 'fair_use_gb', 'after_limit']))
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertNull($package->burst_kbps);
        $this->assertNull($package->burst_seconds);
        $this->assertFalse($package->night_boost);
        $this->assertNull($package->night_start);
        $this->assertSame([null, null], [$package->fair_use_gb, $package->after_limit]);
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

    public function test_list_goes_from_slow_to_fast_and_says_what_is_special()
    {
        $region = Region::factory()->create(['name' => 'Sylhet']);
        $fast = Package::factory()->create(['name' => 'Family 40M', 'download_kbps' => 40000, 'upload_kbps' => 20000, 'price' => 150000, 'reseller_price' => null, 'fair_use_gb' => 400, 'after_limit' => AfterLimit::HalfSpeed, 'self_upgrade' => false]);
        Package::factory()->create([
            'name' => 'Home 8M', 'download_kbps' => 8000, 'upload_kbps' => 8000, 'self_upgrade' => true,
            'night_boost' => true, 'night_start' => '22:00', 'night_end' => '06:00', 'night_speed' => BoostSpeed::Double, 'night_days' => BoostNights::Weekend,
        ])->regions()->attach($region);
        $asker = $this->staffWithRole('Manager');
        $this->staffWithRole('Manager'); // someone who can approve, so the price waits
        $this->actingAs($asker);
        app(RequestApproval::class)->handle(ApprovalAction::PriceChange, $fast, $asker, ['price' => 150000, 'reseller_price' => null], ['price' => 160000, 'reseller_price' => null]);

        $this->get(route('admin.packages.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('packages.0.name', 'Home 8M')
                ->where('packages.0.facts', [
                    ['kind' => 'place', 'text' => 'Only in Sylhet'],
                    ['kind' => 'night', 'text' => 'Night 2×, 10:00 PM to 6:00 AM, Thu & Fri nights only'],
                ])
                ->where('packages.1.name', 'Family 40M')
                ->where('packages.1.mbps', 40)
                ->where('packages.1.price', '৳1,500')
                ->where('packages.1.reseller_price', null)
                ->where('packages.1.facts', [
                    ['kind' => 'price', 'text' => 'New price ৳1,600.00 waits for approval'],
                    ['kind' => 'staff', 'text' => 'Only staff can give it'],
                    ['kind' => 'upload', 'text' => 'Upload 20M'],
                    ['kind' => 'limit', 'text' => '400 GB, then 50% speed'],
                ]));
    }

    public function test_the_switch_hides_a_package_and_puts_it_back_on_sale()
    {
        $package = Package::factory()->create();
        $switch = fn (mixed $on) => $this->put(route('admin.packages.sale', $package), ['on_sale' => $on]);

        $this->actingAs($this->staffWithRole('Manager'));
        $switch(false)->assertRedirect(route('admin.packages.index'));
        $this->assertSame(PackageStatus::Hidden, $package->refresh()->status);

        // Sent twice: nothing changes, so nothing more is logged.
        $switch(false);
        $log = AuditLog::where('action', AuditAction::PackageUpdated)->sole();
        $this->assertSame([['status' => 'active'], ['status' => 'hidden']], [$log->before, $log->after]);

        $switch(true);
        $this->assertSame(PackageStatus::Active, $package->refresh()->status);
        $switch('maybe')->assertSessionHasErrors('on_sale');

        // An old page must not bring an archived package back.
        $package->update(['status' => PackageStatus::Archived]);
        $switch(true)->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(PackageStatus::Archived, $package->refresh()->status);

        // Billing staff may only look.
        $this->actingAs($this->staffWithRole('Billing officer'));
        $switch(true)->assertForbidden();
    }
}
