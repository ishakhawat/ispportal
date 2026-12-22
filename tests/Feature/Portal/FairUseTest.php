<?php

namespace Tests\Feature\Portal;

use App\Actions\Packages\SavePackage;
use App\Actions\Packages\UpgradePackage;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AfterLimit;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\CustomerStatus;
use App\Enums\PackageType;
use App\Jobs\DeliverSms;
use App\Jobs\UpdateLiveSessions;
use App\Models\Customer;
use App\Models\Package;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FairUseTest extends TestCase
{
    use RefreshDatabase;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-31 23:50', 'Asia/Dhaka'));
        $this->package = Package::factory()->create([
            'name' => 'Home 40M', 'type' => PackageType::Home, 'price' => 100000, 'download_kbps' => 40000, 'upload_kbps' => 40000,
            'fair_use_gb' => 100, 'after_limit' => AfterLimit::HalfSpeed,
        ]);
    }

    public function test_reaching_the_limit_halves_the_speed_and_texts_once_and_a_new_month_restores_it(): void
    {
        $over = $this->customer('over', 60, 40);
        $under = $this->customer('under', 60, 39.9);
        // Last month's data does not count.
        DB::table('usage_daily')->insert(['customer_id' => $under->id, 'day' => '2026-12-31', 'download' => 900 * Package::GB, 'upload' => 0]);

        $this->artisan('usage:collect');
        $this->artisan('usage:collect');

        $this->assertTrue($over->refresh()->over_fair_use);
        $this->assertSame(['over' => '20M/20M', 'under' => '40M/40M'], $this->speeds());
        Queue::assertPushedTimes(UpdateLiveSessions::class, 1);
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->usernames === ['over'] && $job->rateLimit === '20M/20M');
        Queue::assertPushedTimes(DeliverSms::class, 1);
        Queue::assertPushed(DeliverSms::class, fn (DeliverSms $job) => str_contains($job->text, '100 GB') && str_contains($job->text, 'until 1 Feb: 20Mbps'));

        $this->travel(15)->minutes();
        $this->artisan('usage:collect');

        $this->assertFalse($over->refresh()->over_fair_use);
        $this->assertSame(['over' => '40M/40M', 'under' => '40M/40M'], $this->speeds());
        Queue::assertPushedTimes(DeliverSms::class, 1);
    }

    public function test_a_suspended_customer_keeps_the_pay_page_speed_and_comes_back_slowed(): void
    {
        $customer = $this->customer('unpaid', 200, 0, CustomerStatus::Suspended);

        $this->artisan('usage:collect');
        $this->assertSame(['unpaid' => '256k/256k'], $this->speeds());
        Queue::assertNotPushed(DeliverSms::class);

        $customer->refresh()->update(['status' => CustomerStatus::Active]);
        app(SyncRadiusLogin::class)->handle($customer);
        $this->assertSame(['unpaid' => '20M/20M'], $this->speeds());
    }

    public function test_an_upgrade_decides_again_at_once(): void
    {
        $customer = $this->customer('rahim', 120, 0);
        $this->artisan('usage:collect');
        $bigger = Package::factory()->create(['type' => PackageType::Home, 'price' => 200000, 'download_kbps' => 60000, 'upload_kbps' => 60000, 'fair_use_gb' => 500, 'after_limit' => AfterLimit::HalfSpeed]);

        app(UpgradePackage::class)->handle($customer->refresh(), $bigger);

        $this->assertFalse($customer->refresh()->over_fair_use);
        $this->assertSame(['rahim' => '60M/60M'], $this->speeds());
    }

    public function test_a_raised_or_removed_limit_gives_the_speed_back(): void
    {
        $customer = $this->customer('rahim', 120, 0);
        $this->artisan('usage:collect');

        app(SavePackage::class)->handle(['fair_use_gb' => null, 'after_limit' => null], [], $this->package->refresh());
        $this->artisan('usage:collect');

        $this->assertFalse($customer->refresh()->over_fair_use);
        $this->assertSame(['rahim' => '40M/40M'], $this->speeds());
    }

    public function test_night_boost_does_not_lift_the_slower_speed(): void
    {
        $this->package->update(['night_boost' => true, 'night_start' => '00:00', 'night_end' => '08:00', 'night_speed' => BoostSpeed::Double, 'night_days' => BoostNights::Every]);
        $this->travelTo(CarbonImmutable::parse('2027-01-20 23:00', 'Asia/Dhaka'));
        $this->customer('over', 120, 0);
        $this->customer('under', 1, 0);
        $this->artisan('usage:collect');

        $this->travel(2)->hours();
        $this->artisan('bandwidth:night-boost');

        $this->assertSame(['over' => '20M/20M', 'under' => '80M/80M'], $this->speeds());
    }

    #[DataProvider('afterLimits')]
    public function test_customers_and_staff_see_it(AfterLimit $afterLimit, ?string $speed): void
    {
        $this->package->update(['after_limit' => $afterLimit]);
        $customer = $this->customer('rahim', 120, 0);
        $this->artisan('usage:collect');
        $expected = ['gb' => 100, 'over' => true, 'speed' => $speed, 'resets' => '1 Feb'];

        $this->actingAs($customer->refresh(), 'customer');
        $this->get(route('portal.usage'))->assertInertia(fn ($page) => $page->where('fairUse', $expected));
        $this->get(route('portal.home'))->assertInertia(fn ($page) => $page->where('fairUse', $expected));
        $this->actingAs($this->staffWithRole('Manager'), 'web')->get(route('admin.customers.show', $customer))
            ->assertInertia(fn ($page) => $page->where('customer.fair_use', $expected)->where('customer.used_this_month', 120 * Package::GB));
    }

    /** @return array<string, array{0: AfterLimit, 1: string|null}> */
    public static function afterLimits(): array
    {
        return [
            'quarter speed' => [AfterLimit::QuarterSpeed, '10M / 10M'],
            'only notify' => [AfterLimit::NotifyOnly, null],
        ];
    }

    private function customer(string $username, float $downloadGb, float $uploadGb, CustomerStatus $status = CustomerStatus::Active): Customer
    {
        $customer = Customer::factory()->create(['package_id' => $this->package->id, 'pppoe_username' => $username, 'status' => $status]);
        app(SyncRadiusLogin::class)->handle($customer);
        DB::table('usage_daily')->insert(['customer_id' => $customer->id, 'day' => now('Asia/Dhaka')->toDateString(), 'download' => (int) ($downloadGb * Package::GB), 'upload' => (int) ($uploadGb * Package::GB)]);

        return $customer;
    }

    /** @return array<string, string> username => rate limit */
    private function speeds(): array
    {
        return DB::table('radreply')->where('attribute', 'Mikrotik-Rate-Limit')->orderBy('username')->pluck('value', 'username')->all();
    }
}
